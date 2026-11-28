<?php
declare(strict_types=1);

/**
 * 店铺与商品发现仓储（M04 F06）：sc_store_product_directory 的幂等写入 + keyset 游标分页。
 *
 * - 以 (store_id, part_no) 为业务唯一键幂等 upsert；
 * - 列表统一 keyset（id DESC），禁止 LIMIT OFFSET 深分页；
 * - 店铺维度按 store_id 分组游标；
 * - 非法参数抛 InvalidArgumentException，由领域服务转结构化错误。
 */
final class PdoStoreProductDirectoryRepository
{
    private const STATUSES = ['listed', 'delisted', 'draft'];
    private const GRADES = ['AAA', 'AA', 'A', 'B', 'C', 'NA'];
    private const MAX_LIMIT = 100;

    private const SELECT_COLUMNS = 'id,store_id,store_slug,store_name,part_no,title,category,brand,price,quantity,grade,status';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** 幂等 upsert：按 (store_id, part_no) 命中则更新，否则插入。 */
    public function upsert(array $row): int
    {
        $id = $this->upsertInternal($row);
        SearchCacheInvalidator::search();
        return $id;
    }

    /** @param bool|null $existed 批次调用时回传是否已存在，避免重复查询 */
    private function upsertInternal(array $row, ?bool &$existed = null): int
    {
        $storeId = (int) ($row['store_id'] ?? 0);
        $storeSlug = trim((string) ($row['store_slug'] ?? ''));
        $storeName = trim((string) ($row['store_name'] ?? ''));
        $partNo = trim((string) ($row['part_no'] ?? ''));
        $title = trim((string) ($row['title'] ?? ''));
        if ($storeId <= 0) { throw new InvalidArgumentException('店铺 ID 非法'); }
        if ($storeSlug === '' || $storeName === '') { throw new InvalidArgumentException('店铺标识/名称不能为空'); }
        if ($partNo === '' || $title === '') { throw new InvalidArgumentException('料号/商品标题不能为空'); }
        if (mb_strlen($storeSlug) > 120 || mb_strlen($storeName) > 200 || mb_strlen($partNo) > 120 || mb_strlen($title) > 200) {
            throw new InvalidArgumentException('店铺/商品字段超长');
        }
        $status = (string) ($row['status'] ?? 'listed');
        $grade = (string) ($row['grade'] ?? 'NA');
        if (!in_array($status, self::STATUSES, true)) { throw new InvalidArgumentException('商品状态非法'); }
        if (!in_array($grade, self::GRADES, true)) { throw new InvalidArgumentException('商品等级非法'); }
        $category = trim((string) ($row['category'] ?? ''));
        $brand = trim((string) ($row['brand'] ?? ''));
        if (mb_strlen($category) > 120 || mb_strlen($brand) > 120) { throw new InvalidArgumentException('类目/品牌超长'); }
        $price = (float) ($row['price'] ?? 0);
        $quantity = (int) ($row['quantity'] ?? 0);
        if ($price < 0) { throw new InvalidArgumentException('价格不能为负'); }
        if ($quantity < 0) { throw new InvalidArgumentException('库存不能为负'); }

        $existing = $this->findByPart($storeId, $partNo);
        $existed = $existing !== null;
        if ($existing !== null) {
            $stmt = $this->pdo->prepare('UPDATE sc_store_product_directory SET store_slug=?,store_name=?,title=?,category=?,brand=?,price=?,quantity=?,grade=?,status=? WHERE id=?');
            $stmt->execute([$storeSlug, $storeName, $title, $category, $brand, $price, $quantity, $grade, $status, (int) $existing['id']]);
            return (int) $existing['id'];
        }
        $stmt = $this->pdo->prepare('INSERT INTO sc_store_product_directory (store_id,store_slug,store_name,part_no,title,category,brand,price,quantity,grade,status) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        try {
            $stmt->execute([$storeId, $storeSlug, $storeName, $partNo, $title, $category, $brand, $price, $quantity, $grade, $status]);
            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                $existing = $this->findByPart($storeId, $partNo);
                if ($existing === null) { throw $e; }
                $existed = true;
                $upd = $this->pdo->prepare('UPDATE sc_store_product_directory SET store_slug=?,store_name=?,title=?,category=?,brand=?,price=?,quantity=?,grade=?,status=? WHERE id=?');
                $upd->execute([$storeSlug, $storeName, $title, $category, $brand, $price, $quantity, $grade, $status, (int) $existing['id']]);
                return (int) $existing['id'];
            }
            throw $e;
        }
    }

    /** 批量幂等写入。 */
    public function ingestBatch(array $rows): array
    {
        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        $ids = [];
        $inserted = 0;
        $updated = 0;
        try {
            foreach ($rows as $row) {
                if (!is_array($row)) { throw new InvalidArgumentException('批量数据必须为对象数组'); }
                $existed = false;
                $ids[] = $this->upsertInternal($row, $existed);
                if ($existed) { $updated++; } else { $inserted++; }
            }
            if ($own) { $this->pdo->commit(); }
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        if ($inserted > 0 || $updated > 0) { SearchCacheInvalidator::search(); }
        return ['ids' => $ids, 'inserted' => $inserted, 'updated' => $updated];
    }

    /**
     * 商品列表（keyset 游标）。
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int}
     */
    public function listProducts(array $filters = [], ?string $cursor = null, int $limit = 24): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        [$where, $args] = $this->productWhere($filters);
        if ($cursor !== null && $cursor !== '') {
            $decoded = CursorPaginator::decode($cursor);
            if ($decoded === null || !ctype_digit((string) $decoded['id'])) {
                throw new InvalidArgumentException('游标非法');
            }
            $where[] = 'id<?';
            $args[] = (int) $decoded['id'];
        }
        $sql = 'SELECT ' . self::SELECT_COLUMNS . ' FROM sc_store_product_directory WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT ' . ($limit + 1);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $result = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => $result['items'], 'next_cursor' => $result['next_cursor'], 'limit' => $limit];
    }

    /**
     * 店铺列表（按 store_id 分组 + 游标）。
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int}
     */
    public function listStores(array $filters = [], ?string $cursor = null, int $limit = 24): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $status = (string) ($filters['status'] ?? 'listed');
        $where = [];
        $args = [];
        if ($status !== '' && $status !== 'all') {
            if (!in_array($status, self::STATUSES, true)) { throw new InvalidArgumentException('商品状态非法'); }
            $where[] = 'status=?';
            $args[] = $status;
        }
        if ($cursor !== null && $cursor !== '') {
            $decoded = CursorPaginator::decode($cursor);
            if ($decoded === null || !ctype_digit((string) $decoded['id'])) {
                throw new InvalidArgumentException('游标非法');
            }
            $where[] = 'store_id<?';
            $args[] = (int) $decoded['id'];
        }
        if ($where === []) { $where[] = '1=1'; }
        $sql = 'SELECT store_id, MAX(store_slug) AS store_slug, MAX(store_name) AS store_name, COUNT(*) AS product_count, SUM(CASE WHEN quantity>0 THEN 1 ELSE 0 END) AS in_stock_count, MIN(price) AS min_price, MAX(id) AS max_id'
            . ' FROM sc_store_product_directory WHERE ' . implode(' AND ', $where)
            . ' GROUP BY store_id ORDER BY store_id DESC LIMIT ' . ($limit + 1);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $hasMore = count($rows) > $limit;
        if ($hasMore) { $rows = array_slice($rows, 0, $limit); }
        $next = $hasMore && $rows !== [] ? CursorPaginator::encode(['id' => (string) $rows[count($rows) - 1]['store_id'], 'sort' => 'desc']) : null;
        $items = [];
        foreach ($rows as $row) {
            $row['store_id'] = (int) $row['store_id'];
            $row['product_count'] = (int) $row['product_count'];
            $row['in_stock_count'] = (int) $row['in_stock_count'];
            $row['min_price'] = (float) $row['min_price'];
            unset($row['max_id']);
            $items[] = $row;
        }
        return ['items' => $items, 'next_cursor' => $next, 'limit' => $limit];
    }

    /** @return array<string,mixed>|null */
    public function findProduct(int $id): ?array
    {
        if ($id <= 0) { throw new InvalidArgumentException('商品 ID 非法'); }
        $stmt = $this->pdo->prepare('SELECT ' . self::SELECT_COLUMNS . ' FROM sc_store_product_directory WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    public function findByPart(int $storeId, string $partNo): ?array
    {
        if ($storeId <= 0) { throw new InvalidArgumentException('店铺 ID 非法'); }
        $partNo = trim($partNo);
        if ($partNo === '') { throw new InvalidArgumentException('料号不能为空'); }
        $stmt = $this->pdo->prepare('SELECT ' . self::SELECT_COLUMNS . ' FROM sc_store_product_directory WHERE store_id=? AND part_no=? LIMIT 1');
        $stmt->execute([$storeId, $partNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function count(array $filters = []): int
    {
        [$where, $args] = $this->productWhere($filters);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM sc_store_product_directory WHERE ' . implode(' AND ', $where));
        $stmt->execute($args);
        return (int) $stmt->fetchColumn();
    }

    /** @return array{categories:array<int,array{value:string,count:int}>,brands:array<int,array{value:string,count:int}>,stores:array<int,array{value:string,count:int}>} */
    public function facets(array $filters = []): array
    {
        [$where, $args] = $this->productWhere($filters);
        $columns = ['categories' => 'category', 'brands' => 'brand', 'stores' => 'store_slug'];
        $branches = [];
        $unionArgs = [];
        foreach ($columns as $facet => $column) {
            $branches[] = "SELECT * FROM (SELECT '{$facet}' AS facet, {$column} AS value, COUNT(*) AS cnt FROM sc_store_product_directory WHERE " . implode(' AND ', $where) . " AND {$column} IS NOT NULL AND {$column}<>'' GROUP BY {$column} ORDER BY cnt DESC, value ASC LIMIT 12) AS f";
            $unionArgs = array_merge($unionArgs, $args);
        }
        $stmt = $this->pdo->prepare(implode(' UNION ALL ', $branches));
        $stmt->execute($unionArgs);
        $out = ['categories' => [], 'brands' => [], 'stores' => []];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $facet = (string) ($row['facet'] ?? '');
            if (!isset($out[$facet]) || count($out[$facet]) >= 12) { continue; }
            $out[$facet][] = ['value' => (string) $row['value'], 'count' => (int) $row['cnt']];
        }
        return $out;
    }

    /** @return array{products:int,stores:int,listed:int,out_of_stock:int} */
    public function summary(): array
    {
        $row = $this->pdo->query("SELECT COUNT(*) AS products,
            COUNT(DISTINCT store_id) AS stores,
            COALESCE(SUM(CASE WHEN status='listed' THEN 1 ELSE 0 END),0) AS listed,
            COALESCE(SUM(CASE WHEN status='listed' AND quantity<=0 THEN 1 ELSE 0 END),0) AS out_of_stock
            FROM sc_store_product_directory")->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'products' => (int) ($row['products'] ?? 0),
            'stores' => (int) ($row['stores'] ?? 0),
            'listed' => (int) ($row['listed'] ?? 0),
            'out_of_stock' => (int) ($row['out_of_stock'] ?? 0),
        ];
    }

    public function setStatus(int $id, string $status): bool
    {
        if ($id <= 0) { throw new InvalidArgumentException('商品 ID 非法'); }
        if (!in_array($status, self::STATUSES, true)) { throw new InvalidArgumentException('商品状态非法'); }
        $stmt = $this->pdo->prepare('UPDATE sc_store_product_directory SET status=? WHERE id=?');
        $stmt->execute([$status, $id]);
        if ($stmt->rowCount() > 0) {
            SearchCacheInvalidator::search();
            return true;
        }
        // MySQL 同状态更新 rowCount=0：存在即幂等成功。
        $row = $this->findProduct($id);
        return $row !== null && (string) $row['status'] === $status;
    }

    /** @return array{0:array<int,string>,1:array<int,mixed>} */
    private function productWhere(array $filters): array
    {
        $where = [];
        $args = [];
        $status = (string) ($filters['status'] ?? 'listed');
        if ($status !== '' && $status !== 'all') {
            if (!in_array($status, self::STATUSES, true)) { throw new InvalidArgumentException('商品状态非法'); }
            $where[] = 'status=?';
            $args[] = $status;
        }
        $category = trim((string) ($filters['category'] ?? ''));
        if ($category !== '') { $where[] = 'category=?'; $args[] = $category; }
        $storeSlug = trim((string) ($filters['store_slug'] ?? ''));
        if ($storeSlug !== '') { $where[] = 'store_slug=?'; $args[] = $storeSlug; }
        $brand = trim((string) ($filters['brand'] ?? ''));
        if ($brand !== '') { $where[] = 'brand=?'; $args[] = $brand; }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            if (mb_strlen($q) > 60) { throw new InvalidArgumentException('关键词超长'); }
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $where[] = "(title LIKE ? ESCAPE '!' OR part_no LIKE ? ESCAPE '!' OR brand LIKE ? ESCAPE '!')";
            array_push($args, $like, $like, $like);
        }
        if ($where === []) { $where[] = '1=1'; }
        return [$where, $args];
    }

    public static function rules(): array
    {
        return [
            'upsert 以 (store_id, part_no) 为业务唯一键，重复写入幂等',
            '商品与店铺列表均使用 keyset 游标，禁止 LIMIT OFFSET 深分页',
            '非法状态/等级/游标/价格/库存抛 InvalidArgumentException',
            '只做幂等写入与只读查询，不提供物理删除方法',
        ];
    }
}

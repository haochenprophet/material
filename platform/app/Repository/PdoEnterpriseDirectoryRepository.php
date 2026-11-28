<?php
declare(strict_types=1);

/**
 * 企业名录仓储（M04 F05）：sc_enterprise 的幂等写入 + keyset 游标分页 + 分面/汇总。
 *
 * 约定：
 * - 列表禁用 LIMIT OFFSET 深分页，统一走 CursorPaginator（id DESC）；
 * - upsert 以 code 为业务唯一键，重复写入返回同一 id（幂等）；
 * - 非法参数抛 InvalidArgumentException，由领域服务转结构化错误。
 */
final class PdoEnterpriseDirectoryRepository
{
    private const TYPES = ['buyer', 'seller', 'both'];
    private const SCALES = ['micro', 'small', 'medium', 'large', 'key'];
    private const STATUSES = ['pending', 'active', 'paused', 'closed'];
    private const CREDIT_LEVELS = ['new', 'A', 'B', 'C', 'D'];
    private const MAX_LIMIT = 100;

    private const SELECT_COLUMNS = 'id,code,name,enterprise_type,status,industry,region,scale,employee_count,credit_level,public_summary,logo_path';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** 幂等 upsert：按 code 命中则更新，否则插入；返回企业 id。 */
    public function upsert(array $row, bool $invalidate = true): int
    {
        return $this->upsertInternal($row, $invalidate);
    }

    /** @param bool|null $existed 批次调用时回传是否已存在，避免重复查询 */
    private function upsertInternal(array $row, bool $invalidate, ?bool &$existed = null): int
    {
        $code = trim((string) ($row['code'] ?? ''));
        $name = trim((string) ($row['name'] ?? ''));
        if ($code === '' || $name === '') {
            throw new InvalidArgumentException('企业编码/名称不能为空');
        }
        if (mb_strlen($code) > 64 || mb_strlen($name) > 200) {
            throw new InvalidArgumentException('企业编码/名称超长');
        }
        $type = (string) ($row['enterprise_type'] ?? 'both');
        $scale = (string) ($row['scale'] ?? 'small');
        $status = (string) ($row['status'] ?? 'active');
        $credit = (string) ($row['credit_level'] ?? 'new');
        if (!in_array($type, self::TYPES, true)) { throw new InvalidArgumentException('企业类型非法'); }
        if (!in_array($scale, self::SCALES, true)) { throw new InvalidArgumentException('企业规模非法'); }
        if (!in_array($status, self::STATUSES, true)) { throw new InvalidArgumentException('企业状态非法'); }
        if (!in_array($credit, self::CREDIT_LEVELS, true)) { throw new InvalidArgumentException('信用等级非法'); }
        $industry = trim((string) ($row['industry'] ?? ''));
        $region = trim((string) ($row['region'] ?? ''));
        $summary = trim((string) ($row['public_summary'] ?? ''));
        $logo = trim((string) ($row['logo_path'] ?? ''));
        $employees = max(0, (int) ($row['employee_count'] ?? 0));
        if (mb_strlen($industry) > 120 || mb_strlen($region) > 120) { throw new InvalidArgumentException('行业/地区超长'); }
        if (mb_strlen($summary) > 1000) { $summary = mb_substr($summary, 0, 1000); }
        if (mb_strlen($logo) > 255) { $logo = mb_substr($logo, 0, 255); }

        $existing = $this->findByCode($code);
        $existed = $existing !== null;
        if ($existing !== null) {
            $stmt = $this->pdo->prepare('UPDATE sc_enterprise SET name=?,enterprise_type=?,status=?,industry=?,region=?,scale=?,employee_count=?,credit_level=?,public_summary=?,logo_path=? WHERE id=?');
            $stmt->execute([$name, $type, $status, $industry, $region, $scale, $employees, $credit, $summary, $logo, (int) $existing['id']]);
            if ($invalidate) { SearchCacheInvalidator::search(); }
            return (int) $existing['id'];
        }
        $stmt = $this->pdo->prepare('INSERT INTO sc_enterprise (code,name,enterprise_type,status,industry,region,scale,employee_count,credit_level,public_summary,logo_path) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        try {
            $stmt->execute([$code, $name, $type, $status, $industry, $region, $scale, $employees, $credit, $summary, $logo]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                $existing = $this->findByCode($code);
                if ($existing === null) { throw $e; }
                $existed = true;
                $upd = $this->pdo->prepare('UPDATE sc_enterprise SET name=?,enterprise_type=?,status=?,industry=?,region=?,scale=?,employee_count=?,credit_level=?,public_summary=?,logo_path=? WHERE id=?');
                $upd->execute([$name, $type, $status, $industry, $region, $scale, $employees, $credit, $summary, $logo, (int) $existing['id']]);
                if ($invalidate) { SearchCacheInvalidator::search(); }
                return (int) $existing['id'];
            }
            throw $e;
        }
        if ($invalidate) { SearchCacheInvalidator::search(); }
        return (int) $this->pdo->lastInsertId();
    }

    /** 批量 upsert，返回写入统计（幂等：重复行不产生新行）。 */
    public function upsertBatch(array $rows): array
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
                $id = $this->upsertInternal($row, false, $existed);
                $ids[] = $id;
                if ($existed) { $updated++; } else { $inserted++; }
            }
            if ($own) { $this->pdo->commit(); }
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        if ($inserted + $updated > 0) { SearchCacheInvalidator::search(); }
        return ['ids' => $ids, 'inserted' => $inserted, 'updated' => $updated];
    }

    /** @return array<string,mixed>|null */
    public function findById(int $id, bool $onlyActive = true): ?array
    {
        if ($id <= 0) { throw new InvalidArgumentException('企业 ID 非法'); }
        $sql = 'SELECT ' . self::SELECT_COLUMNS . ' FROM sc_enterprise WHERE id=?';
        if ($onlyActive) { $sql .= " AND status='active'"; }
        $stmt = $this->pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    public function findByCode(string $code): ?array
    {
        $code = trim($code);
        if ($code === '') { throw new InvalidArgumentException('企业编码不能为空'); }
        $stmt = $this->pdo->prepare('SELECT ' . self::SELECT_COLUMNS . ' FROM sc_enterprise WHERE code=? LIMIT 1');
        $stmt->execute([$code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * 游标分页列表。
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int}
     */
    public function list(array $filters = [], ?string $cursor = null, int $limit = 24): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        [$where, $args] = $this->where($filters);
        $hasCursor = false;
        if ($cursor !== null && $cursor !== '') {
            $decoded = CursorPaginator::decode($cursor);
            if ($decoded === null || !ctype_digit((string) $decoded['id'])) {
                throw new InvalidArgumentException('游标非法');
            }
            $where[] = 'id<?';
            $args[] = (int) $decoded['id'];
            $hasCursor = true;
        }
        $sql = 'SELECT ' . self::SELECT_COLUMNS . ' FROM sc_enterprise WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT ' . ($limit + 1);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $result = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => $result['items'], 'next_cursor' => $result['next_cursor'], 'limit' => $limit, 'cursor_applied' => $hasCursor];
    }

    public function count(array $filters = []): int
    {
        [$where, $args] = $this->where($filters);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM sc_enterprise WHERE ' . implode(' AND ', $where));
        $stmt->execute($args);
        return (int) $stmt->fetchColumn();
    }

    /** @return array{industries:array<int,array{value:string,count:int}>,regions:array<int,array{value:string,count:int}>,types:array<int,array{value:string,count:int}>,scales:array<int,array{value:string,count:int}>} */
    public function facets(array $filters = []): array
    {
        [$where, $args] = $this->where($filters);
        $columns = ['industries' => 'industry', 'regions' => 'region', 'types' => 'enterprise_type', 'scales' => 'scale'];
        $branches = [];
        $unionArgs = [];
        foreach ($columns as $facet => $column) {
            $branches[] = "SELECT * FROM (SELECT '{$facet}' AS facet, {$column} AS value, COUNT(*) AS cnt FROM sc_enterprise WHERE " . implode(' AND ', $where) . " AND {$column} IS NOT NULL AND {$column}<>'' GROUP BY {$column} ORDER BY cnt DESC, value ASC LIMIT 12) AS f";
            $unionArgs = array_merge($unionArgs, $args);
        }
        $stmt = $this->pdo->prepare(implode(' UNION ALL ', $branches));
        $stmt->execute($unionArgs);
        $out = ['industries' => [], 'regions' => [], 'types' => [], 'scales' => []];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $facet = (string) ($row['facet'] ?? '');
            if (!isset($out[$facet]) || count($out[$facet]) >= 12) { continue; }
            $out[$facet][] = ['value' => (string) $row['value'], 'count' => (int) $row['cnt']];
        }
        return $out;
    }

    /** @return array{total:int,active:int,buyers:int,sellers:int} */
    public function summary(): array
    {
        $row = $this->pdo->query("SELECT COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN status='active' THEN 1 ELSE 0 END),0) AS active,
            COALESCE(SUM(CASE WHEN status='active' AND enterprise_type IN ('buyer','both') THEN 1 ELSE 0 END),0) AS buyers,
            COALESCE(SUM(CASE WHEN status='active' AND enterprise_type IN ('seller','both') THEN 1 ELSE 0 END),0) AS sellers
            FROM sc_enterprise")->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'total' => (int) ($row['total'] ?? 0),
            'active' => (int) ($row['active'] ?? 0),
            'buyers' => (int) ($row['buyers'] ?? 0),
            'sellers' => (int) ($row['sellers'] ?? 0),
        ];
    }

    /** @return array<int,array{value:string,count:int}> */
    public function byScale(): array
    {
        $stmt = $this->pdo->query("SELECT scale AS value, COUNT(*) AS count FROM sc_enterprise WHERE status='active' GROUP BY scale ORDER BY count DESC, scale ASC");
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = ['value' => (string) $row['value'], 'count' => (int) $row['count']];
        }
        return $out;
    }

    public function setStatus(int $id, string $status): bool
    {
        if ($id <= 0) { throw new InvalidArgumentException('企业 ID 非法'); }
        if (!in_array($status, self::STATUSES, true)) { throw new InvalidArgumentException('企业状态非法'); }
        $stmt = $this->pdo->prepare('UPDATE sc_enterprise SET status=? WHERE id=?');
        $stmt->execute([$status, $id]);
        if ($stmt->rowCount() > 0) {
            SearchCacheInvalidator::search();
            return true;
        }
        // MySQL 同状态更新 rowCount=0：存在即幂等成功。
        $row = $this->findById($id, false);
        return $row !== null && (string) $row['status'] === $status;
    }

    /** @return array{0:array<int,string>,1:array<int,mixed>} */
    private function where(array $filters): array
    {
        $where = [];
        $args = [];
        $status = (string) ($filters['status'] ?? 'active');
        if ($status !== '' && $status !== 'all') {
            if (!in_array($status, self::STATUSES, true)) { throw new InvalidArgumentException('企业状态非法'); }
            $where[] = 'status=?';
            $args[] = $status;
        }
        $type = (string) ($filters['type'] ?? '');
        if ($type !== '') {
            if (!in_array($type, self::TYPES, true)) { throw new InvalidArgumentException('企业类型非法'); }
            $where[] = 'enterprise_type=?';
            $args[] = $type;
        }
        $scale = (string) ($filters['scale'] ?? '');
        if ($scale !== '') {
            if (!in_array($scale, self::SCALES, true)) { throw new InvalidArgumentException('企业规模非法'); }
            $where[] = 'scale=?';
            $args[] = $scale;
        }
        $industry = trim((string) ($filters['industry'] ?? ''));
        if ($industry !== '') {
            $where[] = 'industry=?';
            $args[] = $industry;
        }
        $region = trim((string) ($filters['region'] ?? ''));
        if ($region !== '') {
            $where[] = 'region=?';
            $args[] = $region;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            if (mb_strlen($q) > 60) { throw new InvalidArgumentException('关键词超长'); }
            $where[] = "(name LIKE ? ESCAPE '!' OR public_summary LIKE ? ESCAPE '!' OR industry LIKE ? ESCAPE '!')";
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            array_push($args, $like, $like, $like);
        }
        if ($where === []) { $where[] = '1=1'; }
        return [$where, $args];
    }

    public static function rules(): array
    {
        return [
            'upsert 以 code 为业务唯一键，重复写入幂等返回同一 id',
            '列表采用 keyset 游标（id DESC），禁止 LIMIT OFFSET 深分页',
            '非法参数（类型/规模/状态/游标/关键词）抛 InvalidArgumentException',
            '只读查询 + 幂等写入；不提供物理删除方法',
        ];
    }
}

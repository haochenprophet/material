<?php
declare(strict_types=1);

/**
 * 店铺与商品领域服务（M04 F06）：参数归一化、结构化错误、结果装饰。
 * 页面/API 只调用本服务，SQL 仅存在于仓储层；异常转换为固定文案错误。
 */
final class StoreProductDirectoryService
{
    public const DEFAULT_LIMIT = 24;
    public const MAX_LIMIT = 100;

    public function __construct(private readonly PdoStoreProductDirectoryRepository $directory)
    {
    }

    /** @throws InvalidArgumentException */
    public function products(array $query): array
    {
        $q = $this->validateQuery($query);
        $result = $this->directory->listProducts($q, $q['cursor'] !== '' ? $q['cursor'] : null, $q['limit']);
        $items = [];
        foreach ($result['items'] as $row) { $items[] = $this->decorateProduct($row); }
        return [
            'items' => $items,
            'count' => count($items),
            'next_cursor' => $result['next_cursor'],
            'has_more' => $result['next_cursor'] !== null,
            'limit' => $result['limit'],
            'total' => $this->directory->count($q),
            'facets' => $this->directory->facets($q),
            'query' => $q,
            'source' => 'sc_store_product_directory',
        ];
    }

    public function safeProducts(array $query): array
    {
        try {
            return ['ok' => true, 'data' => $this->products($query), 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (PDOException $e) {
            return $this->failure('directory_unavailable', '店铺商品数据暂时不可用，请稍后重试', 503);
        } catch (Throwable $e) {
            return $this->failure('directory_unavailable', '店铺商品服务异常，请稍后重试', 503);
        }
    }

    public function stores(array $query = []): array
    {
        $q = $this->validateQuery($query);
        $result = $this->directory->listStores($q, $q['cursor'] !== '' ? $q['cursor'] : null, $q['limit']);
        $items = [];
        foreach ($result['items'] as $row) { $items[] = $this->decorateStore($row); }
        return [
            'items' => $items,
            'count' => count($items),
            'next_cursor' => $result['next_cursor'],
            'has_more' => $result['next_cursor'] !== null,
            'limit' => $result['limit'],
            'total' => $this->directory->summary()['stores'],
            'query' => $q,
            'source' => 'sc_store_product_directory',
        ];
    }

    public function safeStores(array $query = []): array
    {
        try {
            return ['ok' => true, 'data' => $this->stores($query), 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (PDOException $e) {
            return $this->failure('directory_unavailable', '店铺数据暂时不可用，请稍后重试', 503);
        } catch (Throwable $e) {
            return $this->failure('directory_unavailable', '店铺服务异常，请稍后重试', 503);
        }
    }

    public function storeProducts(string $slug, array $query = []): array
    {
        $slug = trim($slug);
        if ($slug === '' || mb_strlen($slug) > 120) { throw new InvalidArgumentException('店铺标识非法'); }
        $query['store_slug'] = $slug;
        return $this->products($query);
    }

    public function safeStoreProducts(string $slug, array $query = []): array
    {
        try {
            return ['ok' => true, 'data' => $this->storeProducts($slug, $query), 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (Throwable $e) {
            return $this->failure('directory_unavailable', '店铺商品服务异常，请稍后重试', 503);
        }
    }

    /** @return array<string,mixed>|null */
    public function product(int $id): ?array
    {
        if ($id <= 0) { throw new InvalidArgumentException('商品 ID 非法'); }
        $row = $this->directory->findProduct($id);
        return $row === null ? null : $this->decorateProduct($row);
    }

    public function safeProduct(int $id): array
    {
        try {
            $row = $this->product($id);
            if ($row === null) {
                return ['ok' => false, 'data' => null, 'error' => ['code' => 'not_found', 'message' => '商品不存在', 'status' => 404]];
            }
            return ['ok' => true, 'data' => $row, 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (Throwable $e) {
            return $this->failure('directory_unavailable', '店铺商品服务异常，请稍后重试', 503);
        }
    }

    public function facets(array $query = []): array
    {
        return $this->directory->facets($this->validateQuery($query));
    }

    public function summary(): array
    {
        return $this->directory->summary();
    }

    /** @throws InvalidArgumentException */
    public function ingest(array $rows): array
    {
        if ($rows === []) { throw new InvalidArgumentException('导入数据不能为空'); }
        if (count($rows) > 500) { throw new InvalidArgumentException('单批最多 500 条'); }
        return $this->directory->ingestBatch($rows);
    }

    public function upsert(array $row): array
    {
        $storeId = (int) ($row['store_id'] ?? 0);
        $partNo = trim((string) ($row['part_no'] ?? ''));
        if ($storeId <= 0 || $partNo === '') { throw new InvalidArgumentException('店铺/料号必填'); }
        $existed = $this->directory->findByPart($storeId, $partNo) !== null;
        $id = $this->directory->upsert($row);
        return ['id' => $id, 'created' => !$existed];
    }

    public function safeUpsert(array $row): array
    {
        try {
            return ['ok' => true, 'data' => $this->upsert($row), 'error' => null];
        } catch (InvalidArgumentException $e) {
            return $this->failure('invalid_request', $e->getMessage(), 422);
        } catch (Throwable $e) {
            return $this->failure('directory_unavailable', '店铺商品写入暂时不可用，请稍后重试', 503);
        }
    }

    /** 查询参数归一化。 */
    public function validateQuery(array $query): array
    {
        foreach ($query as $key => $value) {
            if (is_array($value) || is_object($value)) { throw new InvalidArgumentException('参数 ' . $key . ' 非法'); }
        }
        $q = trim((string) ($query['q'] ?? ''));
        if (mb_strlen($q) > 60) { throw new InvalidArgumentException('关键词最长 60 个字符'); }
        $cursor = trim((string) ($query['cursor'] ?? ''));
        if ($cursor !== '' && !preg_match('/^[A-Za-z0-9_-]+$/', $cursor)) { throw new InvalidArgumentException('游标非法'); }
        $status = trim((string) ($query['status'] ?? 'listed'));
        if (!in_array($status, ['listed', 'delisted', 'draft', 'all'], true)) { throw new InvalidArgumentException('商品状态非法'); }
        return [
            'q' => $q,
            'category' => trim((string) ($query['category'] ?? '')),
            'brand' => trim((string) ($query['brand'] ?? '')),
            'store_slug' => trim((string) ($query['store_slug'] ?? '')),
            'status' => $status,
            'limit' => max(1, min(self::MAX_LIMIT, (int) ($query['limit'] ?? self::DEFAULT_LIMIT))),
            'cursor' => $cursor,
        ];
    }

    /** @return array<string,mixed> */
    public function decorateProduct(array $row): array
    {
        $row['id'] = (int) ($row['id'] ?? 0);
        $row['store_id'] = (int) ($row['store_id'] ?? 0);
        $row['price'] = (float) ($row['price'] ?? 0);
        $row['price_text'] = '¥' . number_format($row['price'], 2);
        $row['quantity'] = (int) ($row['quantity'] ?? 0);
        $row['in_stock'] = $row['quantity'] > 0;
        $row['stock_state'] = $row['in_stock'] ? 'in_stock' : 'out_of_stock';
        $row['grade_label'] = (string) ($row['grade'] ?? 'NA');
        $row['url'] = '/shop/' . rawurlencode((string) ($row['store_slug'] ?? '')) . '?part=' . rawurlencode((string) ($row['part_no'] ?? ''));
        $row['store_url'] = '/shop/' . rawurlencode((string) ($row['store_slug'] ?? ''));
        return $row;
    }

    /** @return array<string,mixed> */
    public function decorateStore(array $row): array
    {
        $row['store_id'] = (int) ($row['store_id'] ?? 0);
        $row['product_count'] = (int) ($row['product_count'] ?? 0);
        $row['in_stock_count'] = (int) ($row['in_stock_count'] ?? 0);
        $row['min_price'] = (float) ($row['min_price'] ?? 0);
        $row['min_price_text'] = '¥' . number_format($row['min_price'], 2);
        $row['url'] = '/shop/' . rawurlencode((string) ($row['store_slug'] ?? ''));
        return $row;
    }

    /** @return array{ok:false,data:null,error:array{code:string,message:string,status:int}} */
    private function failure(string $code, string $message, int $status): array
    {
        return ['ok' => false, 'data' => null, 'error' => ['code' => $code, 'message' => $message, 'status' => $status]];
    }

    public static function errorCatalog(): array
    {
        return [
            'invalid_request' => ['status' => 422, 'message' => '请求参数非法'],
            'not_found' => ['status' => 404, 'message' => '商品不存在'],
            'directory_unavailable' => ['status' => 503, 'message' => '店铺商品服务暂不可用'],
        ];
    }

    public static function rules(): array
    {
        return [
            '页面/API 只调用领域服务，SQL 仅在仓储层',
            '错误返回 {code,message,status}，不泄漏 SQL/堆栈',
            '商品/店铺列表 limit 1–100（默认 24），游标仅 base64url',
            '写入以 (store_id, part_no) 幂等，批量 ≤500 条/批',
        ];
    }
}

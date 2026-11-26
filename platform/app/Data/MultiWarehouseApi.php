<?php
declare(strict_types=1);

/**
 * 多仓库存 API（M06 多仓库存）：method + path → [status, payload]。
 *
 * 契约（4 个路由）：
 * - GET  /api/v1/inventory/warehouses     仓库列表（有余额的仓）
 * - GET  /api/v1/inventory/balances       多仓余额列表（warehouse_code/sku/cursor/limit）
 * - GET  /api/v1/inventory/summary        多仓汇总 + KPI
 * - POST /api/v1/inventory/allocate       跨仓分配（预留）；库存不足返回 409 并自动补偿
 *
 * 错误码：invalid_request(422) / procurement_not_found(404) / procurement_conflict(409) /
 * procurement_unavailable(503) / route_not_found(404) / method_not_allowed(405)。
 * 鉴权与限流由 Api 层（ApiAuth + ApiRateLimiter）统一处理。
 */
final class MultiWarehouseApi
{
    public function __construct(private readonly MultiWarehouseInventoryService $service)
    {
    }

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $body
     * @return array{0:int,1:array<string,mixed>}
     */
    public function handle(string $method, string $path, array $query = [], array $body = []): array
    {
        $method = strtoupper(trim($method));
        $path = '/' . trim($path, '/');
        $prefix = '/api/v1/inventory';

        if ($path === $prefix . '/warehouses') {
            return $method === 'GET' ? $this->respond($this->service->safeWarehouses()) : $this->methodNotAllowed();
        }
        if ($path === $prefix . '/balances') {
            return $method === 'GET'
                ? $this->respond($this->service->safeBalances($query, $this->cursor($query), $this->limit($query)))
                : $this->methodNotAllowed();
        }
        if ($path === $prefix . '/summary') {
            return $method === 'GET' ? $this->respond($this->service->safeSummary()) : $this->methodNotAllowed();
        }
        if ($path === $prefix . '/allocate') {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            $actor = trim((string) ($body['actor'] ?? 'api'));
            $result = $this->service->safeAllocate([
                'sku' => $body['sku'] ?? '',
                'qty' => $body['qty'] ?? 0,
                'preferred_warehouses' => $body['preferred_warehouses'] ?? [],
            ], $actor === '' ? 'api' : $actor);
            return $this->respond($result, $result['ok'] ? 200 : 0);
        }
        return [404, ['data' => null, 'error' => ['code' => 'route_not_found', 'message' => '接口不存在']]];
    }

    /**
     * @param array{ok:bool,data:mixed,error:?array<string,mixed>} $result
     * @return array{0:int,1:array<string,mixed>}
     */
    private function respond(array $result, int $okStatus = 200): array
    {
        if ($result['ok']) {
            return [$okStatus > 0 ? $okStatus : 200, ['data' => $result['data'], 'error' => null]];
        }
        $error = $result['error'] ?? ['code' => 'procurement_unavailable', 'message' => '库存服务异常', 'status' => 503];
        return [(int) ($error['status'] ?? 503), [
            'data' => null,
            'error' => ['code' => (string) $error['code'], 'message' => (string) $error['message']],
        ]];
    }

    /** @param array<string,mixed> $query */
    private function cursor(array $query): ?string
    {
        $cursor = trim((string) ($query['cursor'] ?? ''));
        return $cursor === '' ? null : $cursor;
    }

    /** @param array<string,mixed> $query */
    private function limit(array $query): int
    {
        return max(1, min(PdoMultiWarehouseRepository::MAX_LIMIT, (int) ($query['limit'] ?? PdoMultiWarehouseRepository::DEFAULT_LIMIT)));
    }

    /** @return array{0:int,1:array<string,mixed>} */
    private function methodNotAllowed(): array
    {
        return [405, ['data' => null, 'error' => ['code' => 'method_not_allowed', 'message' => '方法不允许']]];
    }

    /** @return array<int,array{method:string,path:string,purpose:string}> */
    public static function routes(): array
    {
        return [
            ['method' => 'GET', 'path' => '/api/v1/inventory/warehouses', 'purpose' => '仓库列表'],
            ['method' => 'GET', 'path' => '/api/v1/inventory/balances', 'purpose' => '多仓余额列表（游标分页）'],
            ['method' => 'GET', 'path' => '/api/v1/inventory/summary', 'purpose' => '多仓汇总与 KPI'],
            ['method' => 'POST', 'path' => '/api/v1/inventory/allocate', 'purpose' => '跨仓分配（预留，库存不足 409 且补偿）'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；未知路由 404 route_not_found，方法不符 405 method_not_allowed',
            '可用量 = on_hand − reserved；分配只做预留，不删除任何数据',
            '分配顺序：指定仓库优先 → 可用量降序；库存不足 409 且自动释放已预留部分',
            '每次预留写 append-only 库存流水（type=reserve），dedupe_key 幂等',
            '余额更新使用 version 乐观锁；流水 txn_no 唯一',
            '鉴权/限流由 Api 层统一处理；不删除库存数据',
        ];
    }
}

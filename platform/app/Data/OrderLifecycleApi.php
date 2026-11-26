<?php
declare(strict_types=1);

/**
 * 订单生命周期 API（M05 订单）：method + path → [status, payload]。
 *
 * 契约（10 个路由）：
 * - GET  /api/v1/trade/orders                        订单列表（status/contract_no/q/cursor/limit）
 * - POST /api/v1/trade/orders                        幂等创建订单（新建 201 / 重复 200）
 * - GET  /api/v1/trade/orders/summary                订单汇总 + KPI
 * - GET  /api/v1/trade/orders/{order_no}             订单详情 + 事件
 * - GET  /api/v1/trade/orders/{order_no}/events      事件时间线（游标分页）
 * - POST /api/v1/trade/orders/{order_no}/confirm     确认订单
 * - POST /api/v1/trade/orders/{order_no}/pay         记录支付
 * - POST /api/v1/trade/orders/{order_no}/ship        发货
 * - POST /api/v1/trade/orders/{order_no}/complete    完成
 * - POST /api/v1/trade/orders/{order_no}/cancel      取消
 *
 * 错误码：invalid_request(422) / procurement_not_found(404) / procurement_conflict(409) /
 * procurement_unavailable(503) / route_not_found(404) / method_not_allowed(405)。
 * 鉴权与限流由 Api 层（ApiAuth + ApiRateLimiter）统一处理。
 */
final class OrderLifecycleApi
{
    public function __construct(private readonly TradeOrderLifecycleService $service)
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
        $prefix = '/api/v1/trade/orders';

        if ($path === $prefix) {
            if ($method === 'GET') {
                return $this->respond($this->service->safeList($query, $this->cursor($query), $this->limit($query)));
            }
            if ($method === 'POST') {
                $result = $this->service->safeCreate($body);
                $status = $result['ok'] && ($result['data']['created'] ?? false) ? 201 : 200;
                return $this->respond($result, $status);
            }
            return $this->methodNotAllowed();
        }
        if ($path === $prefix . '/summary') {
            return $method === 'GET' ? $this->respond($this->service->safeSummary()) : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/(SO-[A-Z0-9-]{6,36})$#', $path, $m) === 1) {
            return $method === 'GET' ? $this->respond($this->service->safeDetail($m[1])) : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/(SO-[A-Z0-9-]{6,36})/events$#', $path, $m) === 1) {
            return $method === 'GET'
                ? $this->respond($this->service->safeEvents($m[1], $this->cursor($query), $this->limit($query)))
                : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/(SO-[A-Z0-9-]{6,36})/(confirm|pay|ship|complete|cancel)$#', $path, $m) === 1) {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            $actor = trim((string) ($body['actor'] ?? 'api'));
            return $this->respond($this->service->safeTransition($m[1], $m[2], $actor === '' ? 'api' : $actor));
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
            return [$okStatus, ['data' => $result['data'], 'error' => null]];
        }
        $error = $result['error'] ?? ['code' => 'procurement_unavailable', 'message' => '订单服务异常', 'status' => 503];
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
        return max(1, min(PdoOrderLifecycleRepository::MAX_LIMIT, (int) ($query['limit'] ?? PdoOrderLifecycleRepository::DEFAULT_LIMIT)));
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
            ['method' => 'GET', 'path' => '/api/v1/trade/orders', 'purpose' => '订单列表（游标分页）'],
            ['method' => 'POST', 'path' => '/api/v1/trade/orders', 'purpose' => '幂等创建订单'],
            ['method' => 'GET', 'path' => '/api/v1/trade/orders/summary', 'purpose' => '订单汇总与 KPI'],
            ['method' => 'GET', 'path' => '/api/v1/trade/orders/{order_no}', 'purpose' => '订单详情与事件'],
            ['method' => 'GET', 'path' => '/api/v1/trade/orders/{order_no}/events', 'purpose' => '事件时间线'],
            ['method' => 'POST', 'path' => '/api/v1/trade/orders/{order_no}/confirm', 'purpose' => '确认订单'],
            ['method' => 'POST', 'path' => '/api/v1/trade/orders/{order_no}/pay', 'purpose' => '记录支付'],
            ['method' => 'POST', 'path' => '/api/v1/trade/orders/{order_no}/ship', 'purpose' => '发货'],
            ['method' => 'POST', 'path' => '/api/v1/trade/orders/{order_no}/complete', 'purpose' => '完成订单'],
            ['method' => 'POST', 'path' => '/api/v1/trade/orders/{order_no}/cancel', 'purpose' => '取消订单'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；未知路由 404 route_not_found，方法不符 405 method_not_allowed',
            'POST trade/orders 以 order_no/dedupe_key 幂等：新建 201，重复 200 且 created=false',
            '状态流转只允许 confirm→pay→ship→complete 或 cancel，非法流转 409 procurement_conflict',
            '未知订单 404 procurement_not_found；参数非法 422 invalid_request',
            '事件按 order_no keyset 游标分页，limit 1–100；每次流转幂等追加事件',
            '不删除订单与事件；鉴权/限流由 Api 层统一处理',
        ];
    }
}

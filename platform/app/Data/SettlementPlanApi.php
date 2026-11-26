<?php
declare(strict_types=1);

/**
 * 结算分账 API（M05 结算分账）：method + path → [status, payload]。
 *
 * 契约（4 个路由）：
 * - GET  /api/v1/settlements/plans                     结算计划列表（status/cycle/order_no/cursor/limit）
 * - POST /api/v1/settlements/plans                     幂等创建结算计划（新建 201 / 重复 200）
 * - GET  /api/v1/settlements/plans/summary             结算汇总 + KPI
 * - GET  /api/v1/settlements/plans/{plan_no}           结算计划详情 + 事件
 *
 * 错误码：invalid_request(422) / procurement_not_found(404) / procurement_conflict(409) /
 * procurement_unavailable(503) / route_not_found(404) / method_not_allowed(405)。
 * 鉴权与限流由 Api 层（ApiAuth + ApiRateLimiter）统一处理。
 */
final class SettlementPlanApi
{
    public function __construct(private readonly SettlementPlanService $service)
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
        $prefix = '/api/v1/settlements/plans';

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
        if (preg_match('#^' . preg_quote($prefix, '#') . '/(STL-[A-Z0-9-]{6,36})$#', $path, $m) === 1) {
            return $method === 'GET' ? $this->respond($this->service->safeDetail($m[1])) : $this->methodNotAllowed();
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
        $error = $result['error'] ?? ['code' => 'procurement_unavailable', 'message' => '结算服务异常', 'status' => 503];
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
        return max(1, min(PdoSettlementPlanRepository::MAX_LIMIT, (int) ($query['limit'] ?? PdoSettlementPlanRepository::DEFAULT_LIMIT)));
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
            ['method' => 'GET', 'path' => '/api/v1/settlements/plans', 'purpose' => '结算计划列表（游标分页）'],
            ['method' => 'POST', 'path' => '/api/v1/settlements/plans', 'purpose' => '幂等创建结算计划'],
            ['method' => 'GET', 'path' => '/api/v1/settlements/plans/summary', 'purpose' => '结算汇总与 KPI'],
            ['method' => 'GET', 'path' => '/api/v1/settlements/plans/{plan_no}', 'purpose' => '结算计划详情与事件'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；未知路由 404 route_not_found，方法不符 405 method_not_allowed',
            'POST settlements/plans 以 plan_no/dedupe_key 幂等：新建 201，重复 200 且 created=false',
            '金额公式 seller_net = gross − commission − qc − logistics − refund，净额为负 422',
            '未知结算计划 404 procurement_not_found；参数非法 422 invalid_request',
            '列表 keyset 游标 + status/cycle/order_no/seller_code/关键词过滤，limit 1–100',
            '不删除结算计划与事件；鉴权/限流由 Api 层统一处理',
        ];
    }
}

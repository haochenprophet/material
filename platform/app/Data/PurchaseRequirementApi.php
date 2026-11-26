<?php
declare(strict_types=1);

/**
 * 采购需求 API（M05 F01）：method + path → [status, payload]，供 Api.php、CLI 与测试复用。
 *
 * 契约（8 个路由）：
 * - GET  /api/v1/procurement/requirements                 列表（status/priority/buyer_id/q/cursor/limit）
 * - POST /api/v1/procurement/requirements                 幂等创建（req_no 或 dedupe_key；新建 201 / 重复 200）
 * - GET  /api/v1/procurement/requirements/summary         汇总 + KPI + 状态分布
 * - GET  /api/v1/procurement/requirements/{req_no}        详情 + 事件 + 可用动作
 * - POST /api/v1/procurement/requirements/{req_no}/submit  提交审批
 * - POST /api/v1/procurement/requirements/{req_no}/approve 批准
 * - POST /api/v1/procurement/requirements/{req_no}/cancel  取消
 * - GET  /api/v1/procurement/requirements/{req_no}/events  事件时间线（cursor/limit）
 *
 * 错误码：invalid_request(422) / procurement_not_found(404) / procurement_conflict(409) /
 * procurement_unavailable(503) / route_not_found(404) / method_not_allowed(405)。
 * 鉴权（Bearer + scope）与限流（每 token 每分钟）由 Api 层 ApiAuth → ApiRateLimiter 统一处理。
 */
final class PurchaseRequirementApi
{
    public function __construct(private readonly PurchaseRequirementService $service)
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
        $prefix = '/api/v1/procurement/requirements';

        if ($path === $prefix || $path === $prefix . '/') {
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
            return $method === 'GET'
                ? $this->respond($this->service->safeSummary($query))
                : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/([A-Z0-9-]{6,40})$#', $path, $m) === 1) {
            return $method === 'GET'
                ? $this->respond($this->service->safeDetail($m[1]))
                : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/([A-Z0-9-]{6,40})/events$#', $path, $m) === 1) {
            return $method === 'GET'
                ? $this->respond($this->service->safeEvents($m[1], $this->cursor($query), $this->limit($query)))
                : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/([A-Z0-9-]{6,40})/(submit|approve|cancel)$#', $path, $m) === 1) {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            $action = $m[2] === 'approve' ? 'approve' : $m[2];
            return $this->respond($this->service->safeTransition($m[1], $action, (string) ($body['actor'] ?? 'api')));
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
        $error = $result['error'] ?? ['code' => 'procurement_unavailable', 'message' => '采购需求服务异常', 'status' => 503];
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
        $limit = (int) ($query['limit'] ?? PdoPurchaseRequirementRepository::DEFAULT_LIMIT);
        return max(1, min(PdoPurchaseRequirementRepository::MAX_LIMIT, $limit));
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
            ['method' => 'GET', 'path' => '/api/v1/procurement/requirements', 'purpose' => '需求列表（游标分页）'],
            ['method' => 'POST', 'path' => '/api/v1/procurement/requirements', 'purpose' => '幂等创建采购需求'],
            ['method' => 'GET', 'path' => '/api/v1/procurement/requirements/summary', 'purpose' => '汇总与 KPI'],
            ['method' => 'GET', 'path' => '/api/v1/procurement/requirements/{req_no}', 'purpose' => '需求详情'],
            ['method' => 'POST', 'path' => '/api/v1/procurement/requirements/{req_no}/submit', 'purpose' => '提交审批'],
            ['method' => 'POST', 'path' => '/api/v1/procurement/requirements/{req_no}/approve', 'purpose' => '批准需求'],
            ['method' => 'POST', 'path' => '/api/v1/procurement/requirements/{req_no}/cancel', 'purpose' => '取消需求'],
            ['method' => 'GET', 'path' => '/api/v1/procurement/requirements/{req_no}/events', 'purpose' => '事件时间线'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；未知路由 404 route_not_found，方法不符 405 method_not_allowed',
            'GET 列表支持 status/priority/buyer_id/q/cursor/limit；limit 1–100（超出截断）',
            'POST 创建以 req_no 或 dedupe_key 幂等：新建 201，重复返回 200 且 created=false',
            'submit/approve/cancel 走状态机：非法流转 409 procurement_conflict，未知单 404',
            '字段非法 422 invalid_request；仓储不可用 503 procurement_unavailable',
            '鉴权与限流由 Api 层统一处理（ApiAuth Bearer/scope + ApiRateLimiter）',
        ];
    }
}

<?php
declare(strict_types=1);

/**
 * 售后工单 API（M05 售后）：method + path → [status, payload]。
 *
 * 契约（10 个路由）：
 * - GET  /api/v1/after-sales/cases                         工单列表（status/type/priority/order_no/cursor/limit）
 * - POST /api/v1/after-sales/cases                         幂等创建工单（新建 201 / 重复 200）
 * - GET  /api/v1/after-sales/cases/summary                  售后汇总 + KPI
 * - GET  /api/v1/after-sales/cases/{case_no}                工单详情 + 事件 + dry-run 通知预览
 * - GET  /api/v1/after-sales/cases/{case_no}/events         事件时间线（游标分页）
 * - POST /api/v1/after-sales/cases/{case_no}/review         受理审核
 * - POST /api/v1/after-sales/cases/{case_no}/approve        审核通过
 * - POST /api/v1/after-sales/cases/{case_no}/reject         拒绝售后
 * - POST /api/v1/after-sales/cases/{case_no}/refund         确认退款（refund_amount 可部分）
 * - POST /api/v1/after-sales/cases/{case_no}/close          关闭工单
 *
 * 错误码：invalid_request(422) / procurement_not_found(404) / procurement_conflict(409) /
 * procurement_unavailable(503) / route_not_found(404) / method_not_allowed(405)。
 * 鉴权与限流由 Api 层（ApiAuth + ApiRateLimiter）统一处理；外部通知 dry-run（不发送请求）。
 */
final class AfterSalesCaseApi
{
    public function __construct(private readonly AfterSalesCaseService $service)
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
        $prefix = '/api/v1/after-sales/cases';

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
        if (preg_match('#^' . preg_quote($prefix, '#') . '/(AS-[A-Z0-9-]{6,36})$#', $path, $m) === 1) {
            if ($method !== 'GET') {
                return $this->methodNotAllowed();
            }
            $result = $this->service->safeDetail($m[1]);
            if ($result['ok'] && is_array($result['data'])) {
                $result['data']['notify_preview'] = $this->service->notify($m[1], (string) ($result['data']['case']['status'] ?? ''));
            }
            return $this->respond($result);
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/(AS-[A-Z0-9-]{6,36})/events$#', $path, $m) === 1) {
            return $method === 'GET'
                ? $this->respond($this->service->safeEvents($m[1], $this->cursor($query), $this->limit($query)))
                : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/(AS-[A-Z0-9-]{6,36})/(review|approve|reject|refund|close)$#', $path, $m) === 1) {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            $actor = trim((string) ($body['actor'] ?? 'api'));
            $result = $this->service->safeTransition($m[1], $m[2], $actor === '' ? 'api' : $actor, [
                'refund_amount' => $body['refund_amount'] ?? null,
            ]);
            return $this->respond($result);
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
        $error = $result['error'] ?? ['code' => 'procurement_unavailable', 'message' => '售后服务异常', 'status' => 503];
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
        return max(1, min(PdoAfterSalesCaseRepository::MAX_LIMIT, (int) ($query['limit'] ?? PdoAfterSalesCaseRepository::DEFAULT_LIMIT)));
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
            ['method' => 'GET', 'path' => '/api/v1/after-sales/cases', 'purpose' => '售后工单列表（游标分页）'],
            ['method' => 'POST', 'path' => '/api/v1/after-sales/cases', 'purpose' => '幂等创建售后工单'],
            ['method' => 'GET', 'path' => '/api/v1/after-sales/cases/summary', 'purpose' => '售后汇总与 KPI'],
            ['method' => 'GET', 'path' => '/api/v1/after-sales/cases/{case_no}', 'purpose' => '售后工单详情与事件'],
            ['method' => 'GET', 'path' => '/api/v1/after-sales/cases/{case_no}/events', 'purpose' => '售后事件时间线'],
            ['method' => 'POST', 'path' => '/api/v1/after-sales/cases/{case_no}/review', 'purpose' => '受理审核'],
            ['method' => 'POST', 'path' => '/api/v1/after-sales/cases/{case_no}/approve', 'purpose' => '审核通过'],
            ['method' => 'POST', 'path' => '/api/v1/after-sales/cases/{case_no}/reject', 'purpose' => '拒绝售后'],
            ['method' => 'POST', 'path' => '/api/v1/after-sales/cases/{case_no}/refund', 'purpose' => '确认退款'],
            ['method' => 'POST', 'path' => '/api/v1/after-sales/cases/{case_no}/close', 'purpose' => '关闭工单'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；未知路由 404 route_not_found，方法不符 405 method_not_allowed',
            'POST after-sales/cases 以 case_no/dedupe_key 幂等：新建 201，重复 200 且 created=false',
            '状态流转 pending→reviewing→approved→refunded→closed；非法流转 409 procurement_conflict',
            '退款金额必须 >0 且不超过申请金额，否则 422 invalid_request',
            '未知工单 404 procurement_not_found；参数非法 422 invalid_request',
            '外部通知一律 dry-run：详情 notify_preview 只返回待发送内容，不发起网络请求',
            '不删除售后工单与事件；鉴权/限流由 Api 层统一处理',
        ];
    }
}

<?php
declare(strict_types=1);

/**
 * 支付意图 API（M05 支付）：method + path → [status, payload]。
 *
 * 契约（10 个路由）：
 * - GET  /api/v1/payments/intents                        支付单列表（status/channel/order_no/cursor/limit）
 * - POST /api/v1/payments/intents                        幂等创建支付意图（新建 201 / 重复 200）
 * - GET  /api/v1/payments/intents/summary                支付汇总 + KPI
 * - GET  /api/v1/payments/intents/{payment_no}           支付单详情 + 事件 + dry-run 通知预览
 * - GET  /api/v1/payments/intents/{payment_no}/events    事件时间线（游标分页）
 * - POST /api/v1/payments/intents/{payment_no}/authorize 预授权
 * - POST /api/v1/payments/intents/{payment_no}/capture   扣款
 * - POST /api/v1/payments/intents/{payment_no}/refund    退款（可部分，dry-run 通知）
 * - POST /api/v1/payments/intents/{payment_no}/cancel    取消
 * - POST /api/v1/payments/intents/{payment_no}/fail      标记失败
 *
 * 错误码：invalid_request(422) / procurement_not_found(404) / procurement_conflict(409) /
 * procurement_unavailable(503) / route_not_found(404) / method_not_allowed(405)。
 * 鉴权与限流由 Api 层（ApiAuth + ApiRateLimiter）统一处理；外部通知 dry-run（不发送请求）。
 */
final class PaymentApi
{
    public function __construct(private readonly PaymentIntentService $service)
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
        $prefix = '/api/v1/payments/intents';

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
        if (preg_match('#^' . preg_quote($prefix, '#') . '/(PAY-[A-Z0-9-]{6,36})$#', $path, $m) === 1) {
            if ($method !== 'GET') {
                return $this->methodNotAllowed();
            }
            $result = $this->service->safeDetail($m[1]);
            if ($result['ok'] && is_array($result['data'])) {
                $result['data']['notify_preview'] = $this->service->notify($m[1], 'payment_status');
            }
            return $this->respond($result);
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/(PAY-[A-Z0-9-]{6,36})/events$#', $path, $m) === 1) {
            return $method === 'GET'
                ? $this->respond($this->service->safeEvents($m[1], $this->cursor($query), $this->limit($query)))
                : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/(PAY-[A-Z0-9-]{6,36})/(authorize|capture|refund|cancel|fail)$#', $path, $m) === 1) {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            $actor = trim((string) ($body['actor'] ?? 'api'));
            $result = $this->service->safeTransition($m[1], $m[2], [
                'actor' => $actor === '' ? 'api' : $actor,
                'external_ref' => (string) ($body['external_ref'] ?? ''),
                'failure_reason' => (string) ($body['failure_reason'] ?? ''),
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
        $error = $result['error'] ?? ['code' => 'procurement_unavailable', 'message' => '支付服务异常', 'status' => 503];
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
        return max(1, min(PdoPaymentIntentRepository::MAX_LIMIT, (int) ($query['limit'] ?? PdoPaymentIntentRepository::DEFAULT_LIMIT)));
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
            ['method' => 'GET', 'path' => '/api/v1/payments/intents', 'purpose' => '支付单列表（游标分页）'],
            ['method' => 'POST', 'path' => '/api/v1/payments/intents', 'purpose' => '幂等创建支付意图'],
            ['method' => 'GET', 'path' => '/api/v1/payments/intents/summary', 'purpose' => '支付汇总与 KPI'],
            ['method' => 'GET', 'path' => '/api/v1/payments/intents/{payment_no}', 'purpose' => '支付单详情与事件'],
            ['method' => 'GET', 'path' => '/api/v1/payments/intents/{payment_no}/events', 'purpose' => '事件时间线'],
            ['method' => 'POST', 'path' => '/api/v1/payments/intents/{payment_no}/authorize', 'purpose' => '预授权'],
            ['method' => 'POST', 'path' => '/api/v1/payments/intents/{payment_no}/capture', 'purpose' => '扣款'],
            ['method' => 'POST', 'path' => '/api/v1/payments/intents/{payment_no}/refund', 'purpose' => '退款'],
            ['method' => 'POST', 'path' => '/api/v1/payments/intents/{payment_no}/cancel', 'purpose' => '取消支付'],
            ['method' => 'POST', 'path' => '/api/v1/payments/intents/{payment_no}/fail', 'purpose' => '标记失败'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；未知路由 404 route_not_found，方法不符 405 method_not_allowed',
            'POST payments/intents 以 payment_no/idempotency_key 幂等：新建 201，重复 200 且 created=false',
            '状态流转只允许 authorize→capture→refund 或 cancel/fail，非法流转 409 procurement_conflict',
            '未知支付单 404 procurement_not_found；参数非法 422 invalid_request',
            '外部渠道通知一律 dry-run：不发起网络请求，仅在详情 notify_preview 返回待发送内容',
            '不删除支付单与事件；鉴权/限流由 Api 层统一处理',
        ];
    }
}

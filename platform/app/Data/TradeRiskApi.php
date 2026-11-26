<?php
declare(strict_types=1);

/**
 * 交易风控 API（M05/M06 交易风控）：method + path → [status, payload]。
 *
 * 契约（10 个路由）：
 * - GET  /api/v1/risk/events                        风控事件列表（status/decision/risk_level/cursor/limit）
 * - POST /api/v1/risk/evaluate                      幂等风控评估（新建 201 / 重复 200）
 * - GET  /api/v1/risk/events/summary                 风控汇总 + KPI
 * - GET  /api/v1/risk/events/{event_no}              事件详情 + 命中规则 + dry-run 黑名单预览
 * - GET  /api/v1/risk/rules                          规则列表（含启停状态）
 * - POST /api/v1/risk/rules/{rule_key}/toggle        启用/停用规则（不删除规则）
 * - POST /api/v1/risk/events/{event_no}/review       进入复核
 * - POST /api/v1/risk/events/{event_no}/release      放行
 * - POST /api/v1/risk/events/{event_no}/block        拦截（通知 dry-run）
 * - POST /api/v1/risk/events/{event_no}/close        关闭事件
 *
 * 错误码：invalid_request(422) / procurement_not_found(404) / procurement_conflict(409) /
 * procurement_unavailable(503) / route_not_found(404) / method_not_allowed(405)。
 * 鉴权与限流由 Api 层（ApiAuth + ApiRateLimiter）统一处理；外部黑名单通知 dry-run。
 */
final class TradeRiskApi
{
    public function __construct(private readonly TradeRiskService $service)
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
        $prefix = '/api/v1/risk';

        if ($path === $prefix . '/events') {
            if ($method === 'GET') {
                return $this->respond($this->service->safeList($query, $this->cursor($query), $this->limit($query)));
            }
            return $this->methodNotAllowed();
        }
        if ($path === $prefix . '/events/summary') {
            return $method === 'GET' ? $this->respond($this->service->safeSummary()) : $this->methodNotAllowed();
        }
        if ($path === $prefix . '/evaluate') {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            $result = $this->service->safeEvaluate($body);
            $status = $result['ok'] && ($result['data']['created'] ?? false) ? 201 : 200;
            return $this->respond($result, $status);
        }
        if ($path === $prefix . '/rules') {
            return $method === 'GET' ? $this->respond($this->service->safeRules()) : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/rules/([a-z][a-z0-9._-]{2,40})/toggle$#', $path, $m) === 1) {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            $enabled = array_key_exists('enabled', $body) ? (bool) filter_var($body['enabled'], FILTER_VALIDATE_BOOLEAN) : null;
            return $this->respond($this->service->safeToggleRule($m[1], $enabled, (string) ($body['actor'] ?? 'api')));
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/events/(RK-[A-Z0-9-]{6,36})$#', $path, $m) === 1) {
            if ($method !== 'GET') {
                return $this->methodNotAllowed();
            }
            $result = $this->service->safeDetail($m[1]);
            if ($result['ok'] && is_array($result['data'])) {
                $result['data']['notify_preview'] = $this->service->notify($m[1], (string) ($result['data']['event']['status'] ?? ''));
            }
            return $this->respond($result);
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/events/(RK-[A-Z0-9-]{6,36})/(review|release|block|close)$#', $path, $m) === 1) {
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
        $error = $result['error'] ?? ['code' => 'procurement_unavailable', 'message' => '风控服务异常', 'status' => 503];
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
        return max(1, min(PdoTradeRiskRepository::MAX_LIMIT, (int) ($query['limit'] ?? PdoTradeRiskRepository::DEFAULT_LIMIT)));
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
            ['method' => 'GET', 'path' => '/api/v1/risk/events', 'purpose' => '风控事件列表（游标分页）'],
            ['method' => 'POST', 'path' => '/api/v1/risk/evaluate', 'purpose' => '幂等风控评估'],
            ['method' => 'GET', 'path' => '/api/v1/risk/events/summary', 'purpose' => '风控汇总与 KPI'],
            ['method' => 'GET', 'path' => '/api/v1/risk/events/{event_no}', 'purpose' => '风控事件详情与命中规则'],
            ['method' => 'GET', 'path' => '/api/v1/risk/rules', 'purpose' => '风控规则列表'],
            ['method' => 'POST', 'path' => '/api/v1/risk/rules/{rule_key}/toggle', 'purpose' => '启用/停用规则'],
            ['method' => 'POST', 'path' => '/api/v1/risk/events/{event_no}/review', 'purpose' => '进入复核'],
            ['method' => 'POST', 'path' => '/api/v1/risk/events/{event_no}/release', 'purpose' => '放行'],
            ['method' => 'POST', 'path' => '/api/v1/risk/events/{event_no}/block', 'purpose' => '拦截（通知 dry-run）'],
            ['method' => 'POST', 'path' => '/api/v1/risk/events/{event_no}/close', 'purpose' => '关闭事件'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；未知路由 404 route_not_found，方法不符 405 method_not_allowed',
            'POST risk/evaluate 以 event_no/dedupe_key 幂等：新建 201，重复 200 且 created=false',
            '风险分 = 基础分 10 + 命中规则权重（封顶 100）；allow<40 / review 40-69 / block≥70',
            '状态机 open → reviewing → released/blocked → closed；非法流转 409 procurement_conflict',
            '未知事件/规则 404 procurement_not_found；参数非法 422 invalid_request',
            '拦截时外部黑名单通知一律 dry-run：notify_preview 只返回待发送内容',
            '规则启停只改状态不删除；不删除风控事件；鉴权/限流由 Api 层统一处理',
        ];
    }
}

<?php
declare(strict_types=1);

/**
 * 信用与账期 API（M05 信用与账期）：method + path → [status, payload]。
 *
 * 契约（Batch #21 交付 4 个路由；Batch #22 扩展到 10 个）：
 * - GET  /api/v1/credit/accounts                    信用账户列表（status/risk_level/buyer_id/cursor/limit）
 * - POST /api/v1/credit/accounts                    幂等开户（新建 201 / 重复 200）
 * - GET  /api/v1/credit/accounts/summary             信用汇总 + KPI
 * - GET  /api/v1/credit/accounts/{account_no}        账户详情 + 事件 + 可用动作
 *
 * 错误码：invalid_request(422) / procurement_not_found(404) / procurement_conflict(409) /
 * procurement_unavailable(503) / route_not_found(404) / method_not_allowed(405)。
 * 鉴权与限流由 Api 层（ApiAuth + ApiRateLimiter）统一处理。
 */
final class CreditAccountApi
{
    public function __construct(private readonly CreditAccountService $service)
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
        $prefix = '/api/v1/credit/accounts';

        if ($path === $prefix) {
            if ($method === 'GET') {
                return $this->respond($this->service->safeList($query, $this->cursor($query), $this->limit($query)));
            }
            if ($method === 'POST') {
                $result = $this->service->safeOpen($body);
                $status = $result['ok'] && ($result['data']['created'] ?? false) ? 201 : 200;
                return $this->respond($result, $status);
            }
            return $this->methodNotAllowed();
        }
        if ($path === $prefix . '/summary') {
            return $method === 'GET' ? $this->respond($this->service->safeSummary()) : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/(CR-[A-Z0-9-]{6,36})$#', $path, $m) === 1) {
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
        $error = $result['error'] ?? ['code' => 'procurement_unavailable', 'message' => '信用服务异常', 'status' => 503];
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
        return max(1, min(PdoCreditAccountRepository::MAX_LIMIT, (int) ($query['limit'] ?? PdoCreditAccountRepository::DEFAULT_LIMIT)));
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
            ['method' => 'GET', 'path' => '/api/v1/credit/accounts', 'purpose' => '信用账户列表（游标分页）'],
            ['method' => 'POST', 'path' => '/api/v1/credit/accounts', 'purpose' => '幂等开户'],
            ['method' => 'GET', 'path' => '/api/v1/credit/accounts/summary', 'purpose' => '信用汇总与 KPI'],
            ['method' => 'GET', 'path' => '/api/v1/credit/accounts/{account_no}', 'purpose' => '信用账户详情与事件'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；未知路由 404 route_not_found，方法不符 405 method_not_allowed',
            'POST credit/accounts 以 account_no/dedupe_key 幂等：新建 201，重复 200 且 created=false',
            '额度口径 available = credit_limit − used_amount；调额不得低于已用额度（422）',
            '未知账户 404 procurement_not_found；参数非法 422 invalid_request',
            '列表 keyset 游标 + status/risk_level/buyer_id/关键词过滤，limit 1–100',
            '不删除信用账户与事件；鉴权/限流由 Api 层统一处理',
        ];
    }
}

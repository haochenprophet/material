<?php
declare(strict_types=1);

/**
 * 合同 API（M05 合同）：method + path → [status, payload]。
 *
 * 契约（11 个路由）：
 * - GET  /api/v1/contracts                          合同列表（status/q/cursor/limit）
 * - POST /api/v1/contracts                          幂等创建合同（新建 201 / 重复 200）
 * - GET  /api/v1/contracts/summary                  合同汇总 + KPI
 * - GET  /api/v1/contracts/{contract_no}            合同详情 + 事件
 * - GET  /api/v1/contracts/{contract_no}/events     事件时间线（游标分页）
 * - POST /api/v1/contracts/{contract_no}/submit     提交签署
 * - POST /api/v1/contracts/{contract_no}/sign       签署
 * - POST /api/v1/contracts/{contract_no}/activate   生效
 * - POST /api/v1/contracts/{contract_no}/complete   完成
 * - POST /api/v1/contracts/{contract_no}/terminate  终止
 * - POST /api/v1/contracts/{contract_no}/cancel     取消
 *
 * 错误码：invalid_request(422) / procurement_not_found(404) / procurement_conflict(409) /
 * procurement_unavailable(503) / route_not_found(404) / method_not_allowed(405)。
 * 鉴权与限流由 Api 层（ApiAuth + ApiRateLimiter）统一处理。
 */
final class ContractApi
{
    public function __construct(private readonly ContractService $service)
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
        $prefix = '/api/v1/contracts';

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
        if (preg_match('#^' . preg_quote($prefix, '#') . '/(CT-[A-Z0-9-]{6,36})$#', $path, $m) === 1) {
            return $method === 'GET' ? $this->respond($this->service->safeDetail($m[1])) : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/(CT-[A-Z0-9-]{6,36})/events$#', $path, $m) === 1) {
            return $method === 'GET'
                ? $this->respond($this->service->safeEvents($m[1], $this->cursor($query), $this->limit($query)))
                : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/(CT-[A-Z0-9-]{6,36})/(submit|sign|activate|complete|terminate|cancel)$#', $path, $m) === 1) {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            $actor = trim((string) ($body['actor'] ?? 'api'));
            $action = $m[2] === 'submit' ? 'submit_sign' : $m[2];
            return $this->respond($this->service->safeTransition($m[1], $action, $actor === '' ? 'api' : $actor));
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
        $error = $result['error'] ?? ['code' => 'procurement_unavailable', 'message' => '合同服务异常', 'status' => 503];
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
        return max(1, min(PdoContractRepository::MAX_LIMIT, (int) ($query['limit'] ?? PdoContractRepository::DEFAULT_LIMIT)));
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
            ['method' => 'GET', 'path' => '/api/v1/contracts', 'purpose' => '合同列表（游标分页）'],
            ['method' => 'POST', 'path' => '/api/v1/contracts', 'purpose' => '幂等创建合同'],
            ['method' => 'GET', 'path' => '/api/v1/contracts/summary', 'purpose' => '合同汇总与 KPI'],
            ['method' => 'GET', 'path' => '/api/v1/contracts/{contract_no}', 'purpose' => '合同详情与事件'],
            ['method' => 'GET', 'path' => '/api/v1/contracts/{contract_no}/events', 'purpose' => '事件时间线'],
            ['method' => 'POST', 'path' => '/api/v1/contracts/{contract_no}/submit', 'purpose' => '提交签署'],
            ['method' => 'POST', 'path' => '/api/v1/contracts/{contract_no}/sign', 'purpose' => '签署合同'],
            ['method' => 'POST', 'path' => '/api/v1/contracts/{contract_no}/activate', 'purpose' => '合同生效'],
            ['method' => 'POST', 'path' => '/api/v1/contracts/{contract_no}/complete', 'purpose' => '完成合同'],
            ['method' => 'POST', 'path' => '/api/v1/contracts/{contract_no}/terminate', 'purpose' => '终止合同'],
            ['method' => 'POST', 'path' => '/api/v1/contracts/{contract_no}/cancel', 'purpose' => '取消合同'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；未知路由 404 route_not_found，方法不符 405 method_not_allowed',
            'POST contracts 以 contract_no/dedupe_key 幂等：新建 201，重复 200 且 created=false',
            '状态流转只允许 submit→sign→activate→complete 或 terminate/cancel，非法流转 409 procurement_conflict',
            '未知合同 404 procurement_not_found；参数非法 422 invalid_request',
            '事件按 contract_no keyset 游标分页，limit 1–100；dedupe_key 保证幂等',
            '不删除合同与事件；鉴权/限流由 Api 层统一处理',
        ];
    }
}

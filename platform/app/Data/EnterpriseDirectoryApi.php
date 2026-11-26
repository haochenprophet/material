<?php
declare(strict_types=1);

/**
 * 企业名录 API（M04 F05）：method+path → [status,payload]，供 Api.php、CLI 与测试复用。
 *
 * 契约：
 * - GET  /api/v1/directory/enterprises           列表（q/type/industry/region/scale/status/cursor/limit）
 * - GET  /api/v1/directory/enterprises/{id}      详情
 * - POST /api/v1/directory/enterprises           幂等 upsert（code 为业务唯一键）
 */
final class EnterpriseDirectoryApi
{
    public function __construct(private readonly EnterpriseDirectoryService $service)
    {
    }

    /** @return array{0:int,1:array<string,mixed>} */
    public function handle(string $method, string $path, array $query = [], array $body = []): array
    {
        $method = strtoupper(trim($method));
        $path = '/' . trim($path, '/');
        if ($path === '/api/v1/directory/enterprises') {
            if ($method === 'GET') {
                return $this->respond($this->service->safeDirectory($query));
            }
            if ($method === 'POST') {
                $result = $this->service->safeUpsert($body);
                $status = $result['ok'] && ($result['data']['created'] ?? false) ? 201 : 200;
                return $this->respond($result, $status);
            }
            return $this->methodNotAllowed();
        }
        if (preg_match('#^/api/v1/directory/enterprises/(\d+)$#', $path, $m) === 1) {
            if ($method !== 'GET') {
                return $this->methodNotAllowed();
            }
            return $this->respond($this->service->safeDetail((int) $m[1]));
        }
        return [404, ['data' => null, 'error' => ['code' => 'route_not_found', 'message' => '接口不存在']]];
    }

    /** @param array{ok:bool,data:mixed,error:?array<string,mixed>} $result */
    private function respond(array $result, int $okStatus = 200): array
    {
        if ($result['ok']) {
            return [$okStatus, ['data' => $result['data'], 'error' => null]];
        }
        $error = $result['error'] ?? ['code' => 'internal', 'message' => '服务异常', 'status' => 500];
        return [(int) ($error['status'] ?? 503), [
            'data' => null,
            'error' => ['code' => (string) $error['code'], 'message' => (string) $error['message']],
        ]];
    }

    /** @return array{0:int,1:array<string,mixed>} */
    private function methodNotAllowed(): array
    {
        return [405, ['data' => null, 'error' => ['code' => 'method_not_allowed', 'message' => '方法不允许']]];
    }

    public static function routes(): array
    {
        return [
            ['method' => 'GET', 'path' => '/api/v1/directory/enterprises', 'purpose' => '企业名录列表（游标分页）'],
            ['method' => 'GET', 'path' => '/api/v1/directory/enterprises/{id}', 'purpose' => '企业公开详情'],
            ['method' => 'POST', 'path' => '/api/v1/directory/enterprises', 'purpose' => '企业幂等 upsert（code 唯一）'],
        ];
    }

    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；错误含 code/message，不泄漏 SQL',
            'GET 参数 q/type/industry/region/scale/status/cursor/limit；limit 1–100',
            'POST 以 code 幂等：新建返回 201，重复写入返回 200 与同一 id',
            '未知路由 404，方法不符 405；鉴权与限流由 Api 层统一处理',
        ];
    }
}

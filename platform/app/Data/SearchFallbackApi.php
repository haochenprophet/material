<?php
declare(strict_types=1);

/**
 * 搜索降级与兜底 API（M04 F10）：method+path → [status,payload]，供 Api.php、CLI 与测试复用。
 *
 * 契约：
 * - GET  /api/v1/search/degradation/status      当前降级模式 + 依赖健康 + 快照统计
 * - GET  /api/v1/search/degradation/history     健康探针历史（游标分页）
 * - GET  /api/v1/search/degradation/snapshots   结果快照列表（mode/q/cursor/limit）
 * - POST /api/v1/search/degradation/snapshots   幂等 upsert 结果快照（cache_key 唯一）
 * - POST /api/v1/search/degradation/probe       记录健康探针（snapshot_id 幂等）
 * - GET  /api/v1/search/fallback                按降级链执行搜索（主搜索→缓存→DB→筛选）
 */
final class SearchFallbackApi
{
    public function __construct(
        private readonly SearchFallbackService $service,
        private readonly ?Closure $primary = null,
        private readonly ?Closure $dbFallback = null,
    ) {
    }

    /** @param array<string,mixed> $query @param array<string,mixed> $body @return array{0:int,1:array<string,mixed>} */
    public function handle(string $method, string $path, array $query = [], array $body = []): array
    {
        $method = strtoupper(trim($method));
        $path = '/' . trim($path, '/');
        if ($path === '/api/v1/search/degradation/status') {
            if ($method !== 'GET') {
                return $this->methodNotAllowed();
            }
            return $this->respond($this->service->safeStatus());
        }
        if ($path === '/api/v1/search/degradation/history') {
            if ($method !== 'GET') {
                return $this->methodNotAllowed();
            }
            return $this->respond($this->service->safeHistory($query));
        }
        if ($path === '/api/v1/search/degradation/snapshots') {
            if ($method === 'GET') {
                return $this->respond($this->service->safeSnapshots($query));
            }
            if ($method === 'POST') {
                $result = $this->service->safeRecordSnapshot($body);
                $status = $result['ok'] && ($result['data']['created'] ?? false) ? 201 : 200;
                return $this->respond($result, $status);
            }
            return $this->methodNotAllowed();
        }
        if ($path === '/api/v1/search/degradation/probe') {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            $result = $this->service->safeProbe($body);
            $status = $result['ok'] && ($result['data']['snapshot']['created'] ?? false) ? 201 : 200;
            return $this->respond($result, $status);
        }
        if ($path === '/api/v1/search/fallback' && $method === 'GET') {
            $primary = $this->primary ?? static function (): array {
                throw new RuntimeException('主搜索通道未配置');
            };
            $result = $this->service->safeResolve($query, $primary, $this->dbFallback);
            return $this->respond($result, 200, true);
        }
        return [404, ['data' => null, 'error' => ['code' => 'route_not_found', 'message' => '接口不存在']]];
    }

    /**
     * @param array{ok:bool,data:mixed,error:?array<string,mixed>} $result
     * @return array{0:int,1:array<string,mixed>}
     */
    private function respond(array $result, int $okStatus = 200, bool $alwaysOk = false): array
    {
        if ($result['ok'] || $alwaysOk) {
            $data = $result['ok'] ? $result['data'] : ['mode' => 'filters_only', 'degraded' => true, 'source' => 'filters', 'items' => [], 'count' => 0, 'total' => 0, 'notice' => '搜索暂不可用，已降级为分类筛选'];
            return [$okStatus, ['data' => $data, 'error' => null]];
        }
        $error = $result['error'] ?? ['code' => 'degradation_error', 'message' => '服务异常', 'status' => 503];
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

    /** @return array<int,array{method:string,path:string,purpose:string}> */
    public static function routes(): array
    {
        return [
            ['method' => 'GET', 'path' => '/api/v1/search/degradation/status', 'purpose' => '当前降级模式与依赖健康'],
            ['method' => 'GET', 'path' => '/api/v1/search/degradation/history', 'purpose' => '健康探针历史（游标分页）'],
            ['method' => 'GET', 'path' => '/api/v1/search/degradation/snapshots', 'purpose' => '结果快照列表'],
            ['method' => 'POST', 'path' => '/api/v1/search/degradation/snapshots', 'purpose' => '结果快照幂等 upsert'],
            ['method' => 'POST', 'path' => '/api/v1/search/degradation/probe', 'purpose' => '记录健康探针'],
            ['method' => 'GET', 'path' => '/api/v1/search/fallback', 'purpose' => '按降级链执行搜索'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；降级结果始终 200 并带 degraded/mode/notice',
            'GET 参数 mode/q/cursor/limit；mode ∈ normal/cache_only/db_fallback/filters_only，limit 1–100',
            'POST snapshots 以 cache_key 幂等：新建 201，重复 200 同一 id；TTL 1–3600',
            'POST probe 以 snapshot_id 幂等；健康判定由 SearchDegradationPolicy 统一计算',
            '未知路由 404，方法不符 405；鉴权与限流由 Api 层统一处理',
        ];
    }
}

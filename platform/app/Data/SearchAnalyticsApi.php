<?php
declare(strict_types=1);

/**
 * 搜索埋点 API（M04 F09）：method+path → [status,payload]，供 Api.php、CLI 与测试复用。
 *
 * 契约：
 * - GET  /api/v1/search/analytics/events          事件列表（event/surface/q/window/cursor/limit）
 * - POST /api/v1/search/analytics/events          受理事件（event_id 幂等；201 新建 / 200 重复）
 * - GET  /api/v1/search/analytics/summary         汇总 + 热词 + 零结果榜
 * - GET  /api/v1/search/analytics/queries         高频查询词
 * - GET  /api/v1/search/analytics/zero-results    零结果查询词
 */
final class SearchAnalyticsApi
{
    public function __construct(private readonly SearchAnalyticsService $service)
    {
    }

    /** @param array<string,mixed> $query @param array<string,mixed> $body @return array{0:int,1:array<string,mixed>} */
    public function handle(string $method, string $path, array $query = [], array $body = []): array
    {
        $method = strtoupper(trim($method));
        $path = '/' . trim($path, '/');
        if ($path === '/api/v1/search/analytics/events') {
            if ($method === 'GET') {
                return $this->respond($this->service->safeList($query));
            }
            if ($method === 'POST') {
                $result = $this->service->safeRecord($body);
                $status = $result['ok'] && ($result['data']['created'] ?? false) ? 201 : 200;
                return $this->respond($result, $status);
            }
            return $this->methodNotAllowed();
        }
        if ($path === '/api/v1/search/analytics/summary' && $method === 'GET') {
            return $this->respond($this->service->safeSummary($query));
        }
        if ($path === '/api/v1/search/analytics/queries' && $method === 'GET') {
            $result = $this->service->safeSummary($query);
            if (!$result['ok']) {
                return $this->respond($result);
            }
            return $this->respond(['ok' => true, 'data' => [
                'window' => $result['data']['query']['window'],
                'items' => $result['data']['top_queries'],
                'count' => count($result['data']['top_queries']),
            ], 'error' => null]);
        }
        if ($path === '/api/v1/search/analytics/zero-results' && $method === 'GET') {
            $result = $this->service->safeSummary($query);
            if (!$result['ok']) {
                return $this->respond($result);
            }
            return $this->respond(['ok' => true, 'data' => [
                'window' => $result['data']['query']['window'],
                'items' => $result['data']['zero_results'],
                'count' => count($result['data']['zero_results']),
            ], 'error' => null]);
        }
        return [404, ['data' => null, 'error' => ['code' => 'route_not_found', 'message' => '接口不存在']]];
    }

    /** @param array{ok:bool,data:mixed,error:?array<string,mixed>} $result @return array{0:int,1:array<string,mixed>} */
    private function respond(array $result, int $okStatus = 200): array
    {
        if ($result['ok']) {
            return [$okStatus, ['data' => $result['data'], 'error' => null]];
        }
        $error = $result['error'] ?? ['code' => 'analytics_error', 'message' => '服务异常', 'status' => 503];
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
            ['method' => 'GET', 'path' => '/api/v1/search/analytics/events', 'purpose' => '搜索事件列表（游标分页）'],
            ['method' => 'POST', 'path' => '/api/v1/search/analytics/events', 'purpose' => '受理搜索事件（event_id 幂等）'],
            ['method' => 'GET', 'path' => '/api/v1/search/analytics/summary', 'purpose' => '埋点汇总 + 热词 + 零结果'],
            ['method' => 'GET', 'path' => '/api/v1/search/analytics/queries', 'purpose' => '高频查询词榜'],
            ['method' => 'GET', 'path' => '/api/v1/search/analytics/zero-results', 'purpose' => '零结果查询词榜'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；错误含 code/message，不泄漏 SQL',
            'GET 参数 event/surface/q/window/cursor/limit；window ∈ 1h/24h/7d/30d/all，limit 1–100',
            'POST 以 event_id 幂等：新建 201，重复写入 200 且返回同一事件',
            '未知路由 404，方法不符 405；鉴权与限流由 Api 层统一处理',
        ];
    }
}

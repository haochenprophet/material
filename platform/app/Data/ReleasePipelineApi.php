<?php
declare(strict_types=1);

/**
 * 发布流水线 API（M10 F07）：method+path → [status,payload]，供 Api.php、CLI 与测试复用。
 *
 * 契约（10 个路由）：
 * - GET  /api/v1/ops/release-pipeline/status               流水线状态 + 最近批次 + 门禁
 * - GET  /api/v1/ops/release-pipeline/summary              批次统计 + 阶段/门禁定义 + 灰度阈值
 * - GET  /api/v1/ops/release-pipeline/stages               阶段定义（固定 5 段）
 * - GET  /api/v1/ops/release-pipeline/gates                门禁定义（固定 4 项）
 * - GET  /api/v1/ops/release-pipeline/runs                 批次列表（status/stage/env/q/cursor/limit）
 * - POST /api/v1/ops/release-pipeline/runs                 幂等创建批次（run_key 唯一）
 * - GET  /api/v1/ops/release-pipeline/runs/{run_key}       批次详情 + 门禁 + 事件
 * - POST /api/v1/ops/release-pipeline/runs/{run_key}/advance  推进阶段（门禁阻塞时 200 带 blocked）
 * - POST /api/v1/ops/release-pipeline/runs/{run_key}/canary   设置灰度比例 + SLO 判定
 * - POST /api/v1/ops/release-pipeline/runs/{run_key}/rollback 回滚（只改状态不删数据）
 *
 * 错误码：invalid_request(422) / release_not_found(404) / release_conflict(409) /
 * release_unavailable(503) / route_not_found(404) / method_not_allowed(405)。
 * 鉴权与限流由 Api 层（ApiAuth：Bearer + scope + ApiRateLimiter）统一处理。
 */
final class ReleasePipelineApi
{
    public function __construct(private readonly ReleasePipelineService $service)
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
        $prefix = '/api/v1/ops/release-pipeline';

        if ($path === $prefix . '/status') {
            return $method === 'GET' ? $this->respond($this->service->safeStatus()) : $this->methodNotAllowed();
        }
        if ($path === $prefix . '/summary') {
            return $method === 'GET' ? $this->respond($this->service->safeSummary()) : $this->methodNotAllowed();
        }
        if ($path === $prefix . '/stages') {
            return $method === 'GET'
                ? $this->respond($this->success(ReleasePipelineService::stages()))
                : $this->methodNotAllowed();
        }
        if ($path === $prefix . '/gates') {
            return $method === 'GET'
                ? $this->respond($this->success(ReleasePipelineService::gateDefinitions()))
                : $this->methodNotAllowed();
        }
        if ($path === $prefix . '/runs') {
            if ($method === 'GET') {
                return $this->respond($this->service->safeListRuns($query));
            }
            if ($method === 'POST') {
                $result = $this->service->safeCreateRun($body);
                $status = $result['ok'] && ($result['data']['created'] ?? false) ? 201 : 200;
                return $this->respond($result, $status);
            }
            return $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/runs/([a-z0-9][a-z0-9._-]{2,63})$#', $path, $m) === 1) {
            return $method === 'GET'
                ? $this->respond($this->service->safeDetail($m[1]))
                : $this->methodNotAllowed();
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/runs/([a-z0-9][a-z0-9._-]{2,63})/advance$#', $path, $m) === 1) {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            return $this->respond($this->service->safeAdvanceRun($m[1], [
                'actor' => (string) ($body['actor'] ?? 'api'),
                'force' => (bool) ($body['force'] ?? false),
            ]));
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/runs/([a-z0-9][a-z0-9._-]{2,63})/canary$#', $path, $m) === 1) {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            $percent = (int) ($body['percent'] ?? $body['canary_percent'] ?? 0);
            $metrics = is_array($body['metrics'] ?? null) ? $body['metrics'] : [];
            return $this->respond($this->service->safeSetCanary($m[1], $percent, $metrics, (string) ($body['actor'] ?? 'api')));
        }
        if (preg_match('#^' . preg_quote($prefix, '#') . '/runs/([a-z0-9][a-z0-9._-]{2,63})/rollback$#', $path, $m) === 1) {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            return $this->respond($this->service->safeRollbackRun($m[1], (string) ($body['reason'] ?? ''), (string) ($body['actor'] ?? 'api')));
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
        $error = $result['error'] ?? ['code' => 'release_unavailable', 'message' => '发布流水线服务异常', 'status' => 503];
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

    /** @param array<string,mixed> $data @return array{ok:bool,data:array<string,mixed>,error:null} */
    private function success(array $data): array
    {
        return ['ok' => true, 'data' => $data, 'error' => null];
    }

    /** @return array<int,array{method:string,path:string,purpose:string}> */
    public static function routes(): array
    {
        return [
            ['method' => 'GET', 'path' => '/api/v1/ops/release-pipeline/status', 'purpose' => '流水线状态与门禁'],
            ['method' => 'GET', 'path' => '/api/v1/ops/release-pipeline/summary', 'purpose' => '批次统计与阶段/门禁定义'],
            ['method' => 'GET', 'path' => '/api/v1/ops/release-pipeline/stages', 'purpose' => '阶段定义'],
            ['method' => 'GET', 'path' => '/api/v1/ops/release-pipeline/gates', 'purpose' => '门禁定义'],
            ['method' => 'GET', 'path' => '/api/v1/ops/release-pipeline/runs', 'purpose' => '批次列表（游标分页）'],
            ['method' => 'POST', 'path' => '/api/v1/ops/release-pipeline/runs', 'purpose' => '幂等创建发布批次'],
            ['method' => 'GET', 'path' => '/api/v1/ops/release-pipeline/runs/{run_key}', 'purpose' => '批次详情'],
            ['method' => 'POST', 'path' => '/api/v1/ops/release-pipeline/runs/{run_key}/advance', 'purpose' => '推进阶段'],
            ['method' => 'POST', 'path' => '/api/v1/ops/release-pipeline/runs/{run_key}/canary', 'purpose' => '灰度比例与 SLO 判定'],
            ['method' => 'POST', 'path' => '/api/v1/ops/release-pipeline/runs/{run_key}/rollback', 'purpose' => '回滚批次'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；未知路由 404，方法不符 405',
            'GET runs 支持 status/stage/environment/q/cursor/limit；limit 1–100',
            'POST runs 以 run_key 幂等：新建 201，重复 200 同一批次',
            'advance 门禁未通过返回 200 且 blocked=true / missing_gates；已结束批次 409',
            'canary 比例 ∈ 0/1/5/10/25/50/100；指标超阈值自动 BLOCKED',
            'rollback 必须带 reason；只更新状态不删除数据；鉴权与限流由 Api 层统一处理',
        ];
    }
}

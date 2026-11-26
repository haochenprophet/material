<?php
declare(strict_types=1);

/**
 * 回滚演练 API（M10 F08）：method+path → [status,payload]，供 Api.php、CLI 与测试复用。
 *
 * 契约（10 个路由）：
 * - GET  /api/v1/ops/rollback-drills                         演练列表（status/service/cursor/limit）
 * - POST /api/v1/ops/rollback-drills                         幂等创建演练（drill_key 唯一）
 * - GET  /api/v1/ops/rollback-drills/summary                 汇总 + 状态/指标定义
 * - GET  /api/v1/ops/rollback-drills/{drill_key}             演练详情 + 步骤 + 校验点
 * - GET  /api/v1/ops/rollback-drills/{drill_key}/steps       步骤列表
 * - GET  /api/v1/ops/rollback-drills/{drill_key}/checkpoints 校验点（游标分页）
 * - POST /api/v1/ops/rollback-drills/{drill_key}/checkpoints 记录校验点（幂等，超阈值 BLOCKED）
 * - POST /api/v1/ops/rollback-drills/{drill_key}/start       开始演练
 * - POST /api/v1/ops/rollback-drills/{drill_key}/advance     推进一步（全部完成自动 COMPLETED）
 * - POST /api/v1/ops/rollback-drills/{drill_key}/finish      完成或中止（action=complete|abort）
 *
 * 错误码：invalid_request(422) / drill_not_found(404) / drill_conflict(409) /
 * drill_unavailable(503) / route_not_found(404) / method_not_allowed(405)。
 * 鉴权与限流由 Api 层（ApiAuth + ApiRateLimiter）统一处理。
 */
final class RollbackDrillApi
{
    public function __construct(private readonly RollbackDrillService $service)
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
        $prefix = '/api/v1/ops/rollback-drills';
        $keyPattern = '#^' . preg_quote($prefix, '#') . '/([a-z0-9][a-z0-9._-]{2,63})(?:/(steps|checkpoints|start|advance|finish))?$#';

        if ($path === $prefix) {
            if ($method === 'GET') {
                return $this->respond($this->service->safeListDrills($query));
            }
            if ($method === 'POST') {
                $result = $this->service->safeCreateDrill($body);
                $status = $result['ok'] && ($result['data']['created'] ?? false) ? 201 : 200;
                return $this->respond($result, $status);
            }
            return $this->methodNotAllowed();
        }
        if ($path === $prefix . '/summary') {
            return $method === 'GET' ? $this->respond($this->service->safeSummary()) : $this->methodNotAllowed();
        }
        if (preg_match($keyPattern, $path, $m) !== 1) {
            return [404, ['data' => null, 'error' => ['code' => 'route_not_found', 'message' => '接口不存在']]];
        }
        $drillKey = (string) $m[1];
        $sub = (string) ($m[2] ?? '');
        if ($sub === '') {
            return $method === 'GET' ? $this->respond($this->service->safeDetail($drillKey)) : $this->methodNotAllowed();
        }
        if ($sub === 'steps') {
            if ($method !== 'GET') {
                return $this->methodNotAllowed();
            }
            $detail = $this->service->safeDetail($drillKey);
            if (!$detail['ok']) {
                return $this->respond($detail);
            }
            return $this->respond($this->success(['items' => $detail['data']['steps'], 'count' => count($detail['data']['steps'])]));
        }
        if ($sub === 'checkpoints') {
            if ($method === 'GET') {
                $detail = $this->service->safeDetail($drillKey);
                if (!$detail['ok']) {
                    return $this->respond($detail);
                }
                return $this->respond($this->success(['items' => $detail['data']['checkpoints'], 'count' => count($detail['data']['checkpoints'])]));
            }
            if ($method === 'POST') {
                $checkpoint = [
                    'checkpoint_key' => (string) ($body['checkpoint_key'] ?? ''),
                    'metric' => (string) ($body['metric'] ?? ''),
                    'baseline' => $body['baseline'] ?? null,
                    'observed' => $body['observed'] ?? null,
                    'tolerance' => $body['tolerance'] ?? null,
                ];
                if ($checkpoint['tolerance'] === null) {
                    unset($checkpoint['tolerance']);
                }
                $result = $this->service->safeRecordCheckpoint($drillKey, $checkpoint, (string) ($body['actor'] ?? 'api'));
                $status = $result['ok'] && ($result['data']['recorded']['created'] ?? false) ? 201 : 200;
                return $this->respond($result, $status);
            }
            return $this->methodNotAllowed();
        }
        if ($sub === 'start') {
            return $method === 'POST'
                ? $this->respond($this->service->safeStartDrill($drillKey, (string) ($body['actor'] ?? 'api')))
                : $this->methodNotAllowed();
        }
        if ($sub === 'advance') {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            $stepNo = (int) ($body['step_no'] ?? 0);
            if ($stepNo < 1 || $stepNo > 10) {
                return [422, ['data' => null, 'error' => ['code' => 'invalid_request', 'message' => 'step_no 需为 1–10']]];
            }
            return $this->respond($this->service->safeAdvanceStep($drillKey, $stepNo, (string) ($body['detail'] ?? ''), (string) ($body['actor'] ?? 'api')));
        }
        if ($sub === 'finish') {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            $action = strtolower(trim((string) ($body['action'] ?? 'complete')));
            if ($action === 'abort') {
                return $this->respond($this->service->safeAbortDrill($drillKey, (string) ($body['reason'] ?? ''), (string) ($body['actor'] ?? 'api')));
            }
            return $this->respond($this->service->safeCompleteDrill($drillKey, (string) ($body['actor'] ?? 'api')));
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
        $error = $result['error'] ?? ['code' => 'drill_unavailable', 'message' => '回滚演练服务异常', 'status' => 503];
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
            ['method' => 'GET', 'path' => '/api/v1/ops/rollback-drills', 'purpose' => '演练列表（游标分页）'],
            ['method' => 'POST', 'path' => '/api/v1/ops/rollback-drills', 'purpose' => '幂等创建演练'],
            ['method' => 'GET', 'path' => '/api/v1/ops/rollback-drills/summary', 'purpose' => '汇总与定义'],
            ['method' => 'GET', 'path' => '/api/v1/ops/rollback-drills/{drill_key}', 'purpose' => '演练详情'],
            ['method' => 'GET', 'path' => '/api/v1/ops/rollback-drills/{drill_key}/steps', 'purpose' => '步骤列表'],
            ['method' => 'GET', 'path' => '/api/v1/ops/rollback-drills/{drill_key}/checkpoints', 'purpose' => '校验点列表'],
            ['method' => 'POST', 'path' => '/api/v1/ops/rollback-drills/{drill_key}/checkpoints', 'purpose' => '记录校验点'],
            ['method' => 'POST', 'path' => '/api/v1/ops/rollback-drills/{drill_key}/start', 'purpose' => '开始演练'],
            ['method' => 'POST', 'path' => '/api/v1/ops/rollback-drills/{drill_key}/advance', 'purpose' => '推进一步'],
            ['method' => 'POST', 'path' => '/api/v1/ops/rollback-drills/{drill_key}/finish', 'purpose' => '完成或中止'],
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；未知路由 404，方法不符 405',
            'POST 创建以 drill_key 幂等：新建 201，重复 200 同一演练',
            'POST advance 需要 step_no（1–20），重复推进幂等（advanced=false）',
            'POST checkpoints 以 checkpoint_key 幂等；超阈值返回 blocked=true 且演练 BLOCKED',
            'POST finish action=complete|abort；complete 要求步骤全部完成且校验点全部通过',
            '鉴权与限流由 Api 层统一处理（Bearer + scope + 每分钟限流）',
        ];
    }
}

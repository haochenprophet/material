<?php
declare(strict_types=1);

/**
 * 规模 API 统一门面：/api/v1/scale/{plan,capacity,alerts,gate,kpi} 的只读响应契约。
 * 返回 [status, body]；不直连外部服务、不写库，便于 API 层与 CLI/测试复用。
 */
final class ScaleApiFacade
{
    public function __construct(private readonly string $storagePath = '')
    {
    }

    private function storage(): string
    {
        return $this->storagePath !== '' ? $this->storagePath : (defined('STORAGE_PATH') ? STORAGE_PATH : sys_get_temp_dir());
    }

    /** GET /api/v1/scale/plan */
    public function plan(): array
    {
        $csv = $this->storage() . '/scale-plan-10000.csv';
        $out = ['total' => 0, 'done' => 0, 'pending' => 0, 'blocked' => 0, 'progress_pct' => 0.0];
        if (is_file($csv)) {
            $fp = fopen($csv, 'rb');
            fgetcsv($fp, 0, ',', '"', '');
            while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
                if ($r === [null] || count($r) < 13) { continue; }
                $out['total']++;
                if (($r[12] ?? '') === 'DONE') { $out['done']++; }
                elseif (($r[12] ?? '') === 'BLOCKED') { $out['blocked']++; }
                else { $out['pending']++; }
            }
            fclose($fp);
        }
        $out['progress_pct'] = $out['total'] > 0 ? round($out['done'] * 100 / $out['total'], 2) : 0.0;
        return [200, ['ok' => true, 'data' => $out]];
    }

    /** GET /api/v1/scale/capacity */
    public function capacity(): array
    {
        $svc = new CapacityService(new PdoShardRegistryRepository(new PDO('sqlite::memory:')));
        $dash = $svc->dashboard();
        return [200, ['ok' => true, 'data' => ['shards' => $dash['shards'], 'capacity' => $dash['capacity'], 'health' => $dash['health']]]];
    }

    /** GET /api/v1/scale/alerts */
    public function alerts(): array
    {
        try {
            $tail = (new AlertSink())->tail(20);
        } catch (Throwable) {
            $tail = [];
        }
        return [200, ['ok' => true, 'data' => ['alerts' => $tail, 'count' => count($tail)]]];
    }

    /** POST /api/v1/scale/gate  {slo_services, search_quality, audit_trend, alerts} */
    public function gate(array $payload): array
    {
        if (!is_array($payload) || $payload === []) {
            return [400, ['ok' => false, 'error' => 'invalid_payload']];
        }
        $allowedKeys = ['slo_services', 'search_quality', 'audit_trend', 'alerts'];
        foreach (array_keys($payload) as $k) {
            if (!in_array($k, $allowedKeys, true)) {
                return [422, ['ok' => false, 'error' => 'unknown_field:' . $k]];
            }
        }
        $result = SloReleaseGate::decide([
            'slo_services' => (array) ($payload['slo_services'] ?? []),
            'search_quality' => (array) ($payload['search_quality'] ?? []),
            'audit_trend' => (array) ($payload['audit_trend'] ?? []),
            'alerts' => (array) ($payload['alerts'] ?? []),
        ]);
        return [200, ['ok' => true, 'data' => $result]];
    }

    /** GET /api/v1/scale/kpi */
    public function kpi(): array
    {
        $plan = $this->plan()[1]['data'];
        $report = CapacityReportBuilder::build($plan);
        return [200, ['ok' => true, 'data' => [
            'plan' => $plan,
            'health' => $report['health'],
            'slo' => $report['slo']['fleet']['worst'] ?? null,
            'generated_at' => date('c'),
        ]]];
    }

    public static function routes(): array
    {
        return ['GET /api/v1/scale/plan', 'GET /api/v1/scale/capacity', 'GET /api/v1/scale/alerts', 'POST /api/v1/scale/gate', 'GET /api/v1/scale/kpi'];
    }

    public static function rules(): array
    {
        return [
            '只读端点默认公开（无敏感数据），gate 需 POST 且字段白名单',
            '未知字段返回 422，非法载荷返回 400',
            '响应统一 {ok, data} / {ok, error}',
            '门面不写库、不发外部请求，便于测试与 CLI 复用',
        ];
    }
}

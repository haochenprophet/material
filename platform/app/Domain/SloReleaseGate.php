<?php
declare(strict_types=1);

/**
 * 发布门禁：汇总 SLO 预算 + 搜索质量 + 慢查询趋势 + 容量告警，输出单一放行结论。
 * 只读判定，不执行发布。
 */
final class SloReleaseGate
{
    /**
     * @param array{slo_services?:array<string,array<string,mixed>>,search_quality?:array<string,mixed>,audit_trend?:array<string,mixed>,alerts?:array<int,array{level:string,message:string}>} $signals
     * @return array{allowed:bool,reasons:array<int,string>,checks:array<string,string>}
     */
    public static function decide(array $signals): array
    {
        $reasons = [];
        $checks = [];

        $sloServices = (array) ($signals['slo_services'] ?? []);
        $sloOk = true;
        foreach ($sloServices as $name => $s) {
            $status = (string) ($s['status'] ?? 'healthy');
            $checks['slo:' . $name] = $status;
            if ($status === 'exhausted') {
                $sloOk = false;
                $reasons[] = 'slo_exhausted:' . $name;
            } elseif ($status === 'at_risk') {
                $reasons[] = 'slo_at_risk:' . $name;
            }
        }
        if ($sloServices === []) {
            $checks['slo'] = 'not_configured';
        }

        if (!empty($signals['search_quality']) && is_array($signals['search_quality'])) {
            $gate = SearchQualityGate::decide((array) $signals['search_quality']);
            $checks['search_quality'] = $gate['decision'];
            if ($gate['decision'] === 'block') {
                $sloOk = false;
                foreach ($gate['reasons'] as $r) {
                    $reasons[] = 'search:' . $r;
                }
            }
        }

        if (!empty($signals['audit_trend']) && is_array($signals['audit_trend'])) {
            $trend = (array) $signals['audit_trend'];
            $decision = (string) ($trend['decision'] ?? 'pass');
            $checks['query_trend'] = $decision;
            if ($decision === 'block') {
                $sloOk = false;
                foreach ((array) ($trend['reasons'] ?? []) as $r) {
                    $reasons[] = 'query:' . (string) $r;
                }
            }
        }

        $criticalAlerts = 0;
        foreach ((array) ($signals['alerts'] ?? []) as $a) {
            if ((string) ($a['level'] ?? '') === 'critical') {
                $criticalAlerts++;
            }
        }
        $checks['capacity_alerts'] = $criticalAlerts === 0 ? 'ok' : 'critical:' . $criticalAlerts;
        if ($criticalAlerts > 0) {
            $sloOk = false;
            $reasons[] = 'capacity_critical:' . $criticalAlerts;
        }

        return ['allowed' => $sloOk, 'reasons' => array_values(array_unique($reasons)), 'checks' => $checks];
    }

    public static function rules(): array
    {
        return [
            '任一 SLO 预算耗尽 / 搜索质量 block / 查询 critical / 容量 critical → 阻断',
            'at_risk 只告警不阻断',
            '门禁只读信号，不执行发布或回滚',
            '所有阻断原因写入发布记录',
        ];
    }
}

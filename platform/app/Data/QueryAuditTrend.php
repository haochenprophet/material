<?php
declare(strict_types=1);

/**
 * 慢查询趋势对比：两期巡检报告的 warn/critical/rows_critical 变化，输出趋势与门禁。
 */
final class QueryAuditTrend
{
    /**
     * @param array{ok:int,warn:int,critical:int,by_code?:array<string,int>} $before
     * @param array{ok:int,warn:int,critical:int,by_code?:array<string,int>} $after
     * @return array{direction:string,delta:array<string,int>,decision:string,reasons:array<int,string>}
     */
    public static function compare(array $before, array $after): array
    {
        $delta = [
            'warn' => (int) ($after['warn'] ?? 0) - (int) ($before['warn'] ?? 0),
            'critical' => (int) ($after['critical'] ?? 0) - (int) ($before['critical'] ?? 0),
            'rows_critical' => (int) (($after['by_code']['rows_critical'] ?? 0) - ($before['by_code']['rows_critical'] ?? 0)),
        ];
        $afterCritical = (int) ($after['critical'] ?? 0);
        $reasons = [];
        if ($afterCritical > 0) {
            $reasons[] = 'critical_present:' . $afterCritical;
        }
        if ($delta['critical'] > 0) {
            $reasons[] = 'critical_worsened:+' . $delta['critical'];
        }
        if ($delta['warn'] > 5) {
            $reasons[] = 'warn_grew:+' . $delta['warn'];
        }
        $direction = 'stable';
        if ($delta['critical'] < 0 || $delta['warn'] < 0) {
            $direction = 'improved';
        } elseif ($delta['critical'] > 0 || $delta['warn'] > 0) {
            $direction = 'worse';
        }
        $decision = $afterCritical > 0 || $delta['critical'] > 0 ? 'block' : ($reasons === [] ? 'pass' : 'warn');
        return ['direction' => $direction, 'delta' => $delta, 'decision' => $decision, 'reasons' => $reasons];
    }

    public static function rules(): array
    {
        return [
            '对比上一期报告：critical 增加或仍存在 → 阻断发布',
            'warn 增长 >5 条 → 告警',
            '趋势按 warn/critical/rows_critical 三项计',
            '只读报告文件，不执行 EXPLAIN/DDL',
        ];
    }
}

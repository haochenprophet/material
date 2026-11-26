<?php
declare(strict_types=1);

/**
 * 慢查询规则：把 EXPLAIN 结果分类成问题级别与索引建议（CI/巡检用）。
 * 只做判定，不执行 SQL，不自动建索引。
 */
final class QueryPlanRules
{
    public const ROWS_WARN = 100_000;
    public const ROWS_CRITICAL = 1_000_000;

    /**
     * @param array{table:string,type:string,key:?string,rows:int,extra:string} $plan EXPLAIN 行
     * @return array{level:string,codes:array<int,string>,suggest:array<int,string>}
     */
    public static function classify(array $plan): array
    {
        $type = strtolower((string) ($plan['type'] ?? ''));
        $key = $plan['key'] ?? null;
        $rows = (int) ($plan['rows'] ?? 0);
        $extra = strtolower((string) ($plan['extra'] ?? ''));
        $codes = [];
        $suggest = [];
        $level = 'ok';

        if ($type === 'all' || $key === null || $key === '') {
            $codes[] = 'full_scan';
            $suggest[] = '为过滤列建复合索引（高选择性列在前）';
            $level = 'warn';
        }
        if (str_contains($extra, 'filesort')) {
            $codes[] = 'filesort';
            $suggest[] = '排序/分组列纳入索引顺序，避免额外排序';
            $level = 'warn';
        }
        if (str_contains($extra, 'temporary')) {
            $codes[] = 'temporary_table';
            $suggest[] = '拆分聚合或增加覆盖索引';
            $level = 'warn';
        }
        if ($rows >= self::ROWS_CRITICAL) {
            $codes[] = 'rows_critical';
            $suggest[] = '立即优化：限制扫描行数（游标分页 + 更严格过滤）';
            $level = 'critical';
        } elseif ($rows >= self::ROWS_WARN) {
            $codes[] = 'rows_warn';
            if ($level !== 'critical') {
                $level = 'warn';
            }
        }
        return ['level' => $level, 'codes' => $codes, 'suggest' => $suggest];
    }

    /**
     * 批量巡检并汇总。
     * @param array<int,array<string,mixed>> $plans
     * @return array{checked:int,ok:int,warn:int,critical:int,by_code:array<string,int>,top:array<int,array<string,mixed>>}
     */
    public static function audit(array $plans, int $topLimit = 10): array
    {
        $out = ['checked' => 0, 'ok' => 0, 'warn' => 0, 'critical' => 0, 'by_code' => [], 'top' => []];
        foreach ($plans as $plan) {
            $out['checked']++;
            $r = self::classify($plan);
            $out[$r['level']]++;
            foreach ($r['codes'] as $code) {
                $out['by_code'][$code] = ($out['by_code'][$code] ?? 0) + 1;
            }
            if (in_array($r['level'], ['warn', 'critical'], true) && count($out['top']) < $topLimit) {
                $out['top'][] = ['table' => (string) ($plan['table'] ?? ''), 'type' => (string) ($plan['type'] ?? ''), 'key' => $plan['key'] ?? null, 'rows' => (int) ($plan['rows'] ?? 0), 'codes' => $r['codes'], 'level' => $r['level']];
            }
        }
        return $out;
    }

    public static function thresholds(): array
    {
        return ['rows_warn' => self::ROWS_WARN, 'rows_critical' => self::ROWS_CRITICAL];
    }
}

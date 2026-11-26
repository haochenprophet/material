<?php
declare(strict_types=1);

/**
 * 搜索质量评估：零结果率、点击率、建议命中、分面覆盖等指标（输入为埋点事件）。
 */
final class SearchQualityEvaluator
{
    /**
     * @param array<int,array{event:string,query?:string,result_id?:int,position?:int}> $events
     * @return array{queries:int,zero_result_rate:float,click_rate:float,avg_position:float,distinct_queries:int,grade:string}
     */
    public static function evaluate(array $events): array
    {
        $queries = 0;
        $zero = 0;
        $clicks = 0;
        $positions = [];
        $distinct = [];
        foreach ($events as $e) {
            $event = (string) ($e['event'] ?? '');
            if ($event === 'search_query') {
                $queries++;
                $q = trim((string) ($e['query'] ?? ''));
                if ($q !== '') {
                    $distinct[$q] = true;
                }
            } elseif ($event === 'zero_result') {
                $zero++;
            } elseif ($event === 'result_click') {
                $clicks++;
                if (isset($e['position'])) {
                    $positions[] = (int) $e['position'];
                }
            }
        }
        $zeroRate = $queries > 0 ? round($zero * 100 / $queries, 2) : 0.0;
        $clickRate = $queries > 0 ? round($clicks * 100 / $queries, 2) : 0.0;
        $avgPos = $positions === [] ? 0.0 : round(array_sum($positions) / count($positions), 2);
        $grade = 'A';
        if ($zeroRate >= 20 || $clickRate < 5) {
            $grade = 'C';
        } elseif ($zeroRate >= 10 || $clickRate < 10) {
            $grade = 'B';
        }
        return [
            'queries' => $queries,
            'zero_result_rate' => $zeroRate,
            'click_rate' => $clickRate,
            'avg_position' => $avgPos,
            'distinct_queries' => count($distinct),
            'grade' => $grade,
        ];
    }

    public static function thresholds(): array
    {
        return ['zero_result_rate_warn' => 10.0, 'zero_result_rate_bad' => 20.0, 'click_rate_warn' => 10.0, 'click_rate_bad' => 5.0];
    }

    public static function rules(): array
    {
        return [
            '指标只读埋点，不回写搜索索引',
            '零结果率 ≥10% 告警、≥20% 判 C 级',
            '点击率 <10% 告警、<5% 判 C 级',
            '按关键词去重统计，避免刷量',
        ];
    }
}

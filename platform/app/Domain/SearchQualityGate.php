<?php
declare(strict_types=1);

/**
 * 搜索质量门禁：把 SearchQualityEvaluator 指标接入发布门禁（A/B/C → 放行/告警/阻断）。
 */
final class SearchQualityGate
{
    /**
     * @param array{queries:int,zero_result_rate:float,click_rate:float,grade:string} $quality
     * @return array{decision:string,reasons:array<int,string>,grade:string}
     */
    public static function decide(array $quality): array
    {
        $reasons = [];
        $zero = (float) ($quality['zero_result_rate'] ?? 0);
        $click = (float) ($quality['click_rate'] ?? 0);
        $t = SearchQualityEvaluator::thresholds();
        if ($zero >= $t['zero_result_rate_bad']) {
            $reasons[] = 'zero_result_rate_bad:' . $zero;
        } elseif ($zero >= $t['zero_result_rate_warn']) {
            $reasons[] = 'zero_result_rate_warn:' . $zero;
        }
        if ($click > 0 && $click < $t['click_rate_bad']) {
            $reasons[] = 'click_rate_bad:' . $click;
        } elseif ($click > 0 && $click < $t['click_rate_warn']) {
            $reasons[] = 'click_rate_warn:' . $click;
        }
        if ((int) ($quality['queries'] ?? 0) < 10) {
            $reasons[] = 'sample_too_small';
        }
        $blocked = false;
        foreach ($reasons as $r) {
            if (str_contains($r, '_bad') || $r === 'sample_too_small') {
                $blocked = true;
            }
        }
        return [
            'decision' => $blocked ? 'block' : ($reasons === [] ? 'pass' : 'warn'),
            'reasons' => $reasons,
            'grade' => (string) ($quality['grade'] ?? 'C'),
        ];
    }

    public static function rules(): array
    {
        return [
            '零结果率 ≥20% 或点击率 <5% 阻断发布',
            '样本 <10 次查询视为无效，阻断',
            '告警级问题不阻断，但写入发布记录',
            '门禁只读指标，不修改搜索索引',
        ];
    }
}

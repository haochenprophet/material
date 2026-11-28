<?php
declare(strict_types=1);

/**
 * 品类页结果排序：把“角色真正关心的顺序”落成排序。
 *
 * 依据 1200 轮模拟搜索的结论（rank=persona 明显优于统一按价格/交期）：
 *  - 工程师：批次等级 → 价格（先保证可用，再谈便宜）
 *  - 采购：交期 → 价格（现货优先，价格其次）
 *  - 质检：批次等级 → 成色（全新/余料优先）
 */
final class MaterialFacetRanker
{
    private const GRADE = ['A' => 0, 'B' => 1, 'C' => 2, 'D' => 3, 'NA' => 4];
    private const CONDITION = ['new' => 0, 'surplus' => 1, 'refurb' => 2, 'used' => 3, 'scrap' => 4];

    /**
     * @param array<int,array<string,mixed>> $rows
     * @param string $mode price|lead|persona
     * @param string $persona engineer|buyer|quality
     * @return array<int,array<string,mixed>>
     */
    public static function sort(array $rows, string $mode = 'persona', string $persona = 'engineer'): array
    {
        usort($rows, static function (array $a, array $b) use ($mode, $persona): int {
            $pa = self::num($a['price'] ?? null);
            $pb = self::num($b['price'] ?? null);
            $la = self::num($a['lead_time_days'] ?? null, 9999);
            $lb = self::num($b['lead_time_days'] ?? null, 9999);
            $ga = self::GRADE[(string) ($a['grade'] ?? 'NA')] ?? 9;
            $gb = self::GRADE[(string) ($b['grade'] ?? 'NA')] ?? 9;
            $ca = self::CONDITION[(string) ($a['item_condition'] ?? '')] ?? 9;
            $cb = self::CONDITION[(string) ($b['item_condition'] ?? '')] ?? 9;

            if ($mode === 'price') {
                return [$pa, $la] <=> [$pb, $lb];
            }
            if ($mode === 'lead') {
                return [$la, $pa] <=> [$lb, $pb];
            }
            return match ($persona) {
                'buyer' => [$la, $pa, $ga] <=> [$lb, $pb, $gb],
                'quality' => [$ga, $ca, $pa] <=> [$gb, $cb, $pb],
                default => [$ga, $pa, $la] <=> [$gb, $pb, $lb],
            };
        });
        return $rows;
    }

    private static function num(mixed $v, float $default = INF): float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        if (is_string($v) && is_numeric($v)) {
            return (float) $v;
        }
        return $default;
    }
}

<?php
declare(strict_types=1);

/**
 * 分面聚合：把 sc_material_attr_index 的筛选结果聚合成页面可用的 facet 桶。
 * 用于物料列表页"按属性筛选"与搜索结果侧栏；纯内存聚合，不查库。
 */
final class FacetAggregator
{
    /**
     * @param array<int,array{attr_code:string,value_text?:?string,value_num?:?float}> $rows
     * @param array<string,int> $attrWhitelist attr_code => 期望桶数（0 表示不限）
     * @return array<string,array<int,array{value:string,count:int}>> attr_code => buckets（按 count 降序）
     */
    public static function byAttr(array $rows, array $attrWhitelist = [], int $bucketLimit = 10): array
    {
        $bucketLimit = max(1, min(50, $bucketLimit));
        $counts = [];
        foreach ($rows as $r) {
            $code = (string) ($r['attr_code'] ?? '');
            if ($code === '') {
                continue;
            }
            if ($attrWhitelist !== [] && !array_key_exists($code, $attrWhitelist)) {
                continue;
            }
            $value = self::bucketValue($r);
            if ($value === '') {
                continue;
            }
            $counts[$code][$value] = ($counts[$code][$value] ?? 0) + 1;
        }
        $out = [];
        foreach ($counts as $code => $values) {
            arsort($values);
            $limit = isset($attrWhitelist[$code]) && $attrWhitelist[$code] > 0 ? (int) $attrWhitelist[$code] : $bucketLimit;
            $out[$code] = [];
            foreach (array_slice($values, 0, $limit, true) as $value => $count) {
                $out[$code][] = ['value' => (string) $value, 'count' => (int) $count];
            }
        }
        ksort($out);
        return $out;
    }

    /**
     * 区间分桶（数值属性）：如价格/电压，返回 [label, from, to, count]。
     * @param array<int,array{attr_code:string,value_num?:?float}> $rows
     * @return array<int,array{label:string,from:float,to:float,count:int}>
     */
    public static function numericRanges(array $rows, string $attrCode, array $edges): array
    {
        if (count($edges) < 2) {
            throw new InvalidArgumentException('区间边界至少 2 个');
        }
        sort($edges, SORT_NUMERIC);
        $buckets = [];
        for ($i = 0; $i < count($edges) - 1; $i++) {
            $buckets[] = ['label' => $edges[$i] . '–' . $edges[$i + 1], 'from' => (float) $edges[$i], 'to' => (float) $edges[$i + 1], 'count' => 0];
        }
        foreach ($rows as $r) {
            if ((string) ($r['attr_code'] ?? '') !== $attrCode || !isset($r['value_num']) || $r['value_num'] === null) {
                continue;
            }
            $v = (float) $r['value_num'];
            foreach ($buckets as $i => $b) {
                if ($v >= $b['from'] && $v < $b['to']) {
                    $buckets[$i]['count']++;
                    break;
                }
            }
        }
        return $buckets;
    }

    public static function bucketValue(array $row): string
    {
        if (isset($row['value_text']) && $row['value_text'] !== null && trim((string) $row['value_text']) !== '') {
            return trim((string) $row['value_text']);
        }
        if (isset($row['value_num']) && $row['value_num'] !== null && is_numeric((string) $row['value_num'])) {
            return (string) (0 + (float) $row['value_num']);
        }
        return '';
    }
}

<?php
declare(strict_types=1);

/**
 * 找料速度模拟器：把“以最快速度找到最想要的规格”变成可计算的指标。
 *
 * 指标（对齐分面检索文献的 navigational cost / success percentage 口径）：
 *  - success_rate：≤K 步内、Top3 中出现满足意图的报价
 *  - avg_cost：达成意图所需动作数（点击/输入）
 *  - top1_rate：目标直接落在首位
 *  - unreachable：意图在步数上限内无法满足
 *
 * 说明：旧库样本没有价格/库存/交期/成色，这里按 part_number 哈希生成**确定性的模拟交易字段**，
 * 只用于评估策略优劣，不进入运行时页面数据。
 */
final class SpecFinderSimulator
{
    public const MAX_STEPS = 4;

    /** 认知成本：点一次分面要扫标签再点击，输入一次规格串更省事（navigational cost 常用近似） */
    public const COST_FACET = 1.15;

    /** @var array<string,array<int,array<string,mixed>>>|null */
    private static ?array $corpus = null;

    /** @var array<string,array<string,array<string,mixed>>> facet 定义缓存（按品类） */
    private static array $defCache = [];

    /** 策略基线：当前线上行为（无规格直达、无 chips、schema 顺序、价格优先排序） */
    public static function baselinePolicy(): array
    {
        return [
            'query' => false,
            'chips' => 0,
            'visible' => 6,
            'order' => 'schema',
            'rank' => 'price',
        ];
    }

    /** @return array<int,array<string,mixed>> 全部模拟目标（24 类 × 样本 × 3 意图） */
    public static function targets(): array
    {
        $out = [];
        foreach (array_keys(MaterialCategory::all()) as $cat) {
            foreach (self::rows((string) $cat) as $i => $row) {
                foreach (['engineer', 'buyer', 'quality'] as $persona) {
                    $intent = self::intent($row, $persona, (string) $cat);
                    if ($intent === null) {
                        continue;
                    }
                    $out[] = [
                        'id' => $cat . '-' . $i . '-' . $persona,
                        'cat' => (string) $cat,
                        'persona' => $persona,
                        'row' => $row,
                        'constraints' => $intent,
                    ];
                }
            }
        }
        return $out;
    }

    /**
     * 评估一组策略。
     * @param array<int,array<string,mixed>> $targets
     * @return array{reward:float,success:float,steps:float,top1:float,unreachable:float,n:int}
     */
    public static function evaluate(array $policy, array $targets): array
    {
        $success = 0;
        $top1 = 0;
        $costSum = 0;
        $unreachable = 0;
        $n = 0;
        foreach ($targets as $t) {
            $n++;
            $r = self::navigate($t, $policy);
            if ($r['ok']) {
                $success++;
                $top1 += $r['top1'] ? 1 : 0;
                $costSum += $r['cost'];
            } else {
                $unreachable++;
            }
        }
        if ($n === 0) {
            return ['reward' => 0.0, 'success' => 0.0, 'steps' => 0.0, 'top1' => 0.0, 'unreachable' => 0.0, 'n' => 0];
        }
        $successRate = $success / $n;
        $avgCost = $success > 0 ? $costSum / $success : self::MAX_STEPS;
        $top1Rate = $success > 0 ? $top1 / $success : 0.0;
        $reward = $successRate - 0.06 * $avgCost + 0.03 * $top1Rate;
        return [
            'reward' => round($reward, 5),
            'success' => round($successRate, 4),
            'steps' => round($avgCost, 3),
            'top1' => round($top1Rate, 4),
            'unreachable' => round($unreachable / $n, 4),
            'n' => $n,
        ];
    }

    /**
     * 模拟单个意图的找料过程。
     * @return array{ok:bool,cost:int,top1:bool,path:array<int,string>}
     */
    public static function navigate(array $target, array $policy): array
    {
        $cat = (string) $target['cat'];
        $rows = self::rows($cat);
        $persona = (string) $target['persona'];
        $constraints = (array) $target['constraints'];
        $path = [];
        $cost = 0;

        // 1) 规格直达（工程师最常用）
        if (!empty($policy['query']) && $persona === 'engineer') {
            $q = SpecQueryParser::toQueryFor((array) $target['row']['spec'], $cat, array_keys((array) ($constraints['facets'] ?? [])));
            if ($q !== '') {
                $parsed = SpecQueryParser::parse($q, $cat);
                $cost = 1.0;
                $path[] = 'q:' . $q;
                $candidates = self::filterSim($rows, $cat, (array) $parsed['selected']);
                $ranked = self::rank($candidates, $persona, $policy);
                foreach (array_slice($ranked, 0, 3) as $i => $row) {
                    if (self::satisfies($row, $constraints, $cat)) {
                        return ['ok' => true, 'cost' => $cost, 'top1' => $i === 0, 'path' => $path];
                    }
                }
                // 解析不全：退回分面导航（已花的 1 步保留）
            }
        }

        // 2) 分面导航
        $order = self::facetOrder($cat, $persona, (string) ($policy['order'] ?? 'schema'));
        $candidates = $rows;
        $visible = (int) ($policy['visible'] ?? 6);
        $chips = (int) ($policy['chips'] ?? 0);
        $usedChip = false;
        foreach ($order as $idx => $facet) {
            if ($cost >= self::MAX_STEPS) {
                break;
            }
            $want = $constraints['facets'][$facet] ?? null;
            if ($want === null) {
                continue;
            }
            $extra = 0;
            if ($idx >= $visible) {
                $extra = 1; // 需要展开“更多筛选”
            }
            $candidates = self::filterByFacet($candidates, $cat, $facet, $want);
            $cost += self::COST_FACET + $extra;
            $path[] = $facet . '=' . $want;
            if ($chips > 0 && !$usedChip && $idx < $chips) {
                $cost = max(1, $cost - self::COST_FACET); // 首屏 chips 相当于一次点击直达
                $usedChip = true;
            }
            $ranked = self::rank($candidates, $persona, $policy);
            foreach (array_slice($ranked, 0, 3) as $i => $row) {
                if (self::satisfies($row, $constraints, $cat)) {
                    return ['ok' => true, 'cost' => $cost, 'top1' => $i === 0, 'path' => $path];
                }
            }
        }
        return ['ok' => false, 'cost' => $cost, 'top1' => false, 'path' => $path];
    }

    // ---------------------------------------------------------------- 语料

    /**
     * 合成语料：按 schema 的分档做确定性组合，每类 60 行。
     * 目的不是伪造业务数据，而是让“候选集规模”接近真实品类页（几十到上百条），
     * 这样导航成本才有区分度；旧库样本每类只有 8 条，无法评估分面收益。
     *
     * @return array<int,array<string,mixed>>
     */
    public static function rows(string $categoryKey): array
    {
        if (self::$corpus === null) {
            self::$corpus = [];
        }
        if (isset(self::$corpus[$categoryKey])) {
            return self::$corpus[$categoryKey];
        }
        $facets = [];
        foreach (MaterialFacetSchema::for($categoryKey) as $def) {
            if (($def['mode'] ?? '') === 'bucket') {
                $facets[(string) $def['key']] = $def;
            }
        }
        $fpPool = self::footprintPool($categoryKey);
        $rows = [];
        for ($i = 0; $i < 60; $i++) {
            $seed = $categoryKey . ':' . $i;
            $spec = ['footprint' => null, 'footprint_coarse' => false, 'mount' => null];
            $buckets = [];
            foreach ($facets as $key => $def) {
                $list = (array) $def['buckets'];
                $pick = $list[self::hash($seed . $key) % max(1, count($list))];
                $buckets[$key] = (string) $pick['id'];
                $spec[(string) $def['metric']] = self::bucketRep($pick);
            }
            if ($fpPool !== [] && isset($facets['footprint']) === false) {
                // 品类有封装 facet 时才给封装
            }
            if ($fpPool !== []) {
                $spec['footprint'] = $fpPool[self::hash($seed . 'fp') % count($fpPool)];
            }
            $hv = self::hash($seed . 'com');
            $rows[] = [
                'row' => ['part_number' => strtoupper(substr(md5($seed), 0, 10)), 'title' => ''],
                'spec' => $spec,
                'buckets' => $buckets,
                'price' => round(0.05 + 500 * (($hv % 1000) / 1000) ** 3, 2),
                'lead' => 1 + ($hv % 15),
                'stock' => 20 + ($hv % 5000),
                'moq' => [1, 10, 100, 1000][$hv % 4],
                'cond' => ['new', 'surplus', 'refurb', 'used'][intdiv($hv, 7) % 4],
                'grade' => ['A', 'B', 'C'][intdiv($hv, 11) % 3],
            ];
        }
        self::$corpus[$categoryKey] = $rows;
        return $rows;
    }

    private static function hash(string $seed): int
    {
        return (int) (hexdec(substr(md5($seed), 0, 7)) ?: 1);
    }

    private static function bucketRep(array $bucket): float
    {
        $min = $bucket['min'] ?? null;
        $max = $bucket['max'] ?? null;
        if ($min === null && $max === null) {
            return 1.0;
        }
        if ($min === null) {
            return max(1e-12, (float) $max * 0.5);
        }
        if ($max === null) {
            return (float) $min <= 0 ? 1.0 : (float) $min * 2.5;
        }
        return ((float) $min + (float) $max) / 2;
    }

    /** @return array<int,string> */
    private static function footprintPool(string $categoryKey): array
    {
        $common = ['0402', '0603', '0805', '1206', 'SOT-23', 'SOIC-8', 'QFN40', 'BGA84'];
        foreach (MaterialFacetSchema::for($categoryKey) as $def) {
            if ((string) $def['metric'] === 'footprint') {
                return $common;
            }
        }
        return [];
    }
    // ---------------------------------------------------------------- 意图

    /** @return array{facets:array<string,string>,desc:string}|null */
    private static function intent(array $row, string $persona, string $cat): ?array
    {
        $facets = [];
        $fp = $row['spec']['footprint'] ?? null;
        if (is_string($fp) && $fp !== '') {
            $facets['footprint'] = $fp;
        }
        // 选一个最有辨识度的数值规格（schema 顺序里第一个有值且分档唯一的）
        foreach (MaterialFacetSchema::for($cat) as $def) {
            $key = (string) $def['key'];
            if (($def['mode'] ?? '') !== 'bucket' || !isset($row['buckets'][$key])) {
                continue;
            }
            $facets[$key] = (string) $row['buckets'][$key];
            break;
        }
        if ($facets === []) {
            return null;
        }
        if ($persona === 'buyer') {
            $facets['lead'] = 'l3';
        } elseif ($persona === 'quality') {
            $facets['grade'] = 'A';
        }
        return ['facets' => $facets, 'desc' => $persona];
    }
    /** 是否满足意图（同一组 facet 约束 + 排序合理） */
    private static function satisfies(array $simRow, array $constraints, string $cat): bool
    {
        foreach ((array) ($constraints['facets'] ?? []) as $facet => $want) {
            if (!self::matchFacet($simRow, $cat, (string) $facet, (string) $want)) {
                return false;
            }
        }
        return true;
    }

    // ---------------------------------------------------------------- 分面

    /** @return array<int,string> */
    private static function facetOrder(string $cat, string $persona, string $mode): array
    {
        $defs = MaterialFacetSchema::ordered($cat, $persona);
        $keys = array_map(static fn (array $d): string => (string) $d['key'], $defs);
        if ($mode !== 'gain') {
            return $keys;
        }
        // 信息增益排序：按该组在语料中的取值熵从高到低（越能区分越靠前）
        $scores = [];
        foreach ($keys as $k) {
            $scores[$k] = self::entropy($cat, $k);
        }
        usort($keys, static fn (string $a, string $b): int => ($scores[$b] ?? 0) <=> ($scores[$a] ?? 0));
        return $keys;
    }

    private static function entropy(string $cat, string $facetKey): float
    {
        $counts = [];
        $total = 0;
        foreach (self::rows($cat) as $row) {
            $v = self::facetValue($row, $cat, $facetKey);
            if ($v === null) {
                continue;
            }
            $counts[$v] = ($counts[$v] ?? 0) + 1;
            $total++;
        }
        if ($total === 0) {
            return 0.0;
        }
        $h = 0.0;
        foreach ($counts as $c) {
            $p = $c / $total;
            $h -= $p * log($p, 2);
        }
        return $h;
    }

    /** @return array<int,array<string,mixed>> */
    private static function filterByFacet(array $rows, string $cat, string $facetKey, string $id): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (self::matchFacet($row, $cat, $facetKey, $id)) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /**
     * 按 MaterialFacetIndex 的 selected 结构过滤（多组 AND、组内 OR）。
     * @param array<string,array<int,string>> $selected
     * @return array<int,array<string,mixed>>
     */
    private static function filterSim(array $rows, string $cat, array $selected): array
    {
        if ($selected === []) {
            return $rows;
        }
        $out = [];
        foreach ($rows as $row) {
            $ok = true;
            foreach ($selected as $facetKey => $ids) {
                $hit = false;
                foreach ($ids as $id) {
                    if (self::matchFacet($row, $cat, (string) $facetKey, (string) $id)) {
                        $hit = true;
                        break;
                    }
                }
                if (!$hit) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $out[] = $row;
            }
        }
        return $out;
    }

    private static function matchFacet(array $simRow, string $cat, string $facetKey, string $id): bool
    {
        $def = self::defByKey($cat, $facetKey);
        if ($def === null) {
            return false;
        }
        $metric = (string) $def['metric'];
        if ($def['mode'] === 'bucket') {
            $v = self::metricValue($simRow, $metric);
            if ($v === null) {
                return false;
            }
            foreach ((array) $def['buckets'] as $bucket) {
                if ((string) $bucket['id'] !== $id) {
                    continue;
                }
                return ($bucket['min'] === null || $v >= (float) $bucket['min'])
                    && ($bucket['max'] === null || $v < (float) $bucket['max']);
            }
            return false;
        }
        return (string) self::facetValue($simRow, $cat, $facetKey) === $id;
    }

    private static function facetValue(array $simRow, string $cat, string $facetKey): ?string
    {
        $def = self::defByKey($cat, $facetKey);
        if ($def === null) {
            return null;
        }
        return match ((string) $def['metric']) {
            'footprint' => is_string($simRow['spec']['footprint'] ?? null) && empty($simRow['spec']['footprint_coarse'])
                ? (string) $simRow['spec']['footprint'] : null,
            'grade' => (string) $simRow['grade'],
            'condition' => (string) $simRow['cond'],
            'store_name' => null,
            default => is_scalar($simRow['spec'][(string) $def['metric']] ?? null)
                ? (string) $simRow['spec'][(string) $def['metric']] : null,
        };
    }

    private static function metricValue(array $simRow, string $metric): ?float
    {
        $map = ['price' => 'price', 'lead_time_days' => 'lead', 'quantity' => 'stock', 'moq' => 'moq'];
        if (isset($map[$metric])) {
            return (float) $simRow[$map[$metric]];
        }
        $v = $simRow['spec'][$metric] ?? null;
        return is_numeric($v) ? (float) $v : null;
    }

    private static function defByKey(string $cat, string $key): ?array
    {
        if (!isset(self::$defCache[$cat])) {
            $map = [];
            foreach (MaterialFacetSchema::ordered($cat, 'engineer') as $def) {
                $map[(string) $def['key']] = $def;
            }
            self::$defCache[$cat] = $map;
        }
        return self::$defCache[$cat][$key] ?? null;
    }

    // ---------------------------------------------------------------- 排序

    /** @return array<int,array<string,mixed>> */
    private static function rank(array $rows, string $persona, array $policy): array
    {
        $mode = (string) ($policy['rank'] ?? 'price');
        $gradeRank = ['A' => 0, 'B' => 1, 'C' => 2, 'D' => 3, 'NA' => 4];
        $condRank = ['new' => 0, 'surplus' => 1, 'refurb' => 2, 'used' => 3, 'scrap' => 4];
        usort($rows, static function (array $a, array $b) use ($mode, $persona, $gradeRank, $condRank): int {
            if ($mode === 'persona') {
                if ($persona === 'buyer') {
                    return [$a['lead'], $a['price']] <=> [$b['lead'], $b['price']];
                }
                if ($persona === 'quality') {
                    return [$gradeRank[$a['grade']] ?? 9, $condRank[$a['cond']] ?? 9] <=> [$gradeRank[$b['grade']] ?? 9, $condRank[$b['cond']] ?? 9];
                }
                return [$gradeRank[$a['grade']] ?? 9, $a['price']] <=> [$gradeRank[$b['grade']] ?? 9, $b['price']];
            }
            if ($mode === 'lead') {
                return [$a['lead'], $a['price']] <=> [$b['lead'], $b['price']];
            }
            return [$a['price'], $a['lead']] <=> [$b['price'], $b['lead']];
        });
        return $rows;
    }
}

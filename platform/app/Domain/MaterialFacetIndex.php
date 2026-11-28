<?php
declare(strict_types=1);

/**
 * 规格分面索引：把一批报价行变成“带计数的可点击筛选项”，并支持筛选。
 *
 * 语义遵循分面检索惯例：
 *  - 同组多选 = OR；跨组 = AND；
 *  - 每个选项的计数按“排除本组已选”计算，避免选了 A 之后其它选项全变 0；
 *  - 零结果时给出“放宽哪个条件能出结果”的建议。
 *
 * 纯函数，便于单测；不直接读库。
 */
final class MaterialFacetIndex
{
    /** 一次建议最多回填的行数上限（防止超大品类把内存打满） */
    public const MAX_ROWS = 4000;

    /**
     * @param array<int,array<string,mixed>> $rows
     * @param array<string,array<int,string>> $selected
     * @param array<string,string> $subLabels 子类 key → 中文名
     */
    public static function build(array $rows, string $categoryKey, array $selected = [], string $role = 'engineer', array $subLabels = []): array
    {
        $selected = self::normalizeSelection($selected);
        $parsed = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $parsed[] = self::facts($row, $categoryKey);
        }

        $defs = MaterialFacetSchema::ordered($categoryKey, $role);
        $defs = self::applyPolicyOrder($defs, $categoryKey);
        $groups = [];
        $matchedRows = 0;
        foreach ($parsed as $facts) {
            if (self::matchesAll($facts, $selected, $categoryKey)) {
                $matchedRows++;
            }
        }

        foreach ($defs as $def) {
            $key = (string) $def['key'];
            $options = [];
            if (($def['mode'] ?? 'bucket') === 'bucket') {
                foreach ((array) ($def['buckets'] ?? []) as $bucket) {
                    $count = 0;
                    foreach ($parsed as $facts) {
                        if (!self::matchesAll($facts, $selected, $categoryKey, $key) ) {
                            continue;
                        }
                        if (self::matchBucket($facts, (string) $def['metric'], $bucket)) {
                            $count++;
                        }
                    }
                    $isSel = in_array((string) $bucket['id'], $selected[$key] ?? [], true);
                    if ($count === 0 && !$isSel) {
                        continue;
                    }
                    $options[] = [
                        'id' => (string) $bucket['id'],
                        'label' => (string) $bucket['label'],
                        'count' => $count,
                        'selected' => $isSel,
                    ];
                }
            } else {
                $counts = [];
                foreach ($parsed as $facts) {
                    if (!self::matchesAll($facts, $selected, $categoryKey, $key)) {
                        continue;
                    }
                    $val = self::exactValue($facts, (string) $def['metric'], $categoryKey);
                    if ($val === null || $val === '') {
                        continue;
                    }
                    $counts[$val] = ($counts[$val] ?? 0) + 1;
                }
                foreach ($selected[$key] ?? [] as $sid) {
                    $counts[$sid] = $counts[$sid] ?? 0;
                }
                uasort($counts, static fn (int $a, int $b): int => $b <=> $a);
                $limit = (int) ($def['limit'] ?? 10);
                $i = 0;
                foreach ($counts as $val => $count) {
                    $isSel = in_array((string) $val, $selected[$key] ?? [], true);
                    if (!$isSel && $i >= $limit) {
                        continue;
                    }
                    $options[] = [
                        'id' => (string) $val,
                        'label' => self::exactLabel((string) $def['metric'], (string) $val, $def, $subLabels),
                        'count' => $count,
                        'selected' => $isSel,
                    ];
                    $i++;
                }
            }
            if ($options === [] && ($selected[$key] ?? []) === []) {
                // 交易/质量维度在旧库样本里没有字段：仍保留分组，避免“换视角没反应”的错觉
                if (in_array((string) ($def['group'] ?? ''), ['commercial', 'quality'], true)) {
                    $groups[] = [
                        'key' => $key,
                        'label' => (string) $def['label'],
                        'group' => (string) $def['group'],
                        'mode' => (string) ($def['mode'] ?? 'bucket'),
                        'who' => (array) ($def['who'] ?? []),
                        'hint' => (string) ($def['hint'] ?? ''),
                        'options' => [],
                        'selected' => [],
                        'empty_note' => '当前数据源没有该字段（旧库样本不含价格/库存/交期/成色）',
                    ];
                }
                continue;
            }
            $groups[] = [
                'key' => $key,
                'label' => (string) $def['label'],
                'group' => (string) ($def['group'] ?? 'spec'),
                'mode' => (string) ($def['mode'] ?? 'bucket'),
                'who' => (array) ($def['who'] ?? []),
                'hint' => (string) ($def['hint'] ?? ''),
                'options' => $options,
                'selected' => $selected[$key] ?? [],
            ];
        }

        $zero = null;
        if ($matchedRows === 0 && $selected !== []) {
            $zero = self::zeroHint($parsed, $selected, $categoryKey, $defs);
        }

        return [
            'groups' => $groups,
            'selected' => $selected,
            'total' => count($parsed),
            'matched' => $matchedRows,
            'capped' => count($rows) >= self::MAX_ROWS,
            'zero' => $zero,
            'role' => $role,
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @param array<string,array<int,string>> $selected
     * @return array<int,array<string,mixed>>
     */
    public static function filter(array $rows, string $categoryKey, array $selected): array
    {
        $selected = self::normalizeSelection($selected);
        if ($selected === []) {
            return array_values($rows);
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $facts = self::facts($row, $categoryKey);
            if (self::matchesAll($facts, $selected, $categoryKey)) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /**
     * 应用训练得到的规格顺序（只重排 spec 组，交易/质量组保持角色顺序）。
     * @param array<int,array<string,mixed>> $defs
     * @return array<int,array<string,mixed>>
     */
    private static function applyPolicyOrder(array $defs, string $categoryKey): array
    {
        if (!class_exists('MaterialFacetPolicy')) {
            return $defs;
        }
        $order = MaterialFacetPolicy::specOrder($categoryKey);
        if ($order === []) {
            return $defs;
        }
        $pos = array_flip($order);
        $spec = [];
        foreach ($defs as $def) {
            if (($def['group'] ?? 'spec') === 'spec') {
                $spec[] = $def;
            }
        }
        if (count($spec) < 2) {
            return $defs;
        }
        usort($spec, static fn (array $a, array $b): int => ($pos[(string) $a['key']] ?? 999) <=> ($pos[(string) $b['key']] ?? 999));
        $out = [];
        $i = 0;
        foreach ($defs as $def) {
            if (($def['group'] ?? 'spec') === 'spec') {
                $out[] = $spec[$i] ?? $def;
                $i++;
            } else {
                $out[] = $def;
            }
        }
        return $out;
    }

    /** @return array<string,array<int,string>> */
    public static function normalizeSelection(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $key => $vals) {
            if (!is_string($key) || preg_match('/^[a-z0-9_]{1,32}$/', $key) !== 1) {
                continue;
            }
            $list = is_array($vals) ? $vals : [$vals];
            $clean = [];
            foreach ($list as $v) {
                if (!is_scalar($v)) {
                    continue;
                }
                $s = trim((string) $v);
                if ($s !== '' && preg_match('/^[A-Za-z0-9._\-]{1,40}$/', $s) === 1) {
                    $clean[$s] = $s;
                }
            }
            if ($clean !== []) {
                $out[$key] = array_values(array_slice($clean, 0, 12));
            }
        }
        return $out;
    }

    /**
     * 移除某一组全部选择（用于“放宽该条件”建议）。
     * @param array<string,array<int,string>> $selected
     * @return array<string,array<int,string>>
     */
    public static function withoutGroup(array $selected, string $key): array
    {
        $selected = self::normalizeSelection($selected);
        unset($selected[$key]);
        return $selected;
    }

    /**
     * 生成“点一下某个选项”后的选择集（已选则取消）。
     * @param array<string,array<int,string>> $selected
     * @return array<string,array<int,string>>
     */
    public static function toggled(array $selected, string $key, string $id): array
    {
        $selected = self::normalizeSelection($selected);
        $cur = $selected[$key] ?? [];
        if (in_array($id, $cur, true)) {
            $cur = array_values(array_filter($cur, static fn (string $x): bool => $x !== $id));
        } else {
            $cur[] = $id;
        }
        if ($cur === []) {
            unset($selected[$key]);
        } else {
            $selected[$key] = array_values($cur);
        }
        return $selected;
    }

    /**
     * “规格直达”：把一串自然输入（0402 10k 1% 25v sot-23）解析成筛选条件。
     * @return array{selected:array<string,array<int,string>>,matched:array<int,string>,unmatched:array<int,string>}
     */
    public static function fromQuery(string $q, string $categoryKey): array
    {
        return SpecQueryParser::parse($q, $categoryKey);
    }

    /**
     * 卡片/详情页的“关键规格”摘要。
     * @return array<int,array{key:string,label:string,value:string}>
     */
    public static function keySpecs(array $row, string $categoryKey, int $limit = 5): array
    {
        $facts = self::facts($row, $categoryKey);
        $spec = $facts['spec'];
        $out = [];
        foreach (MaterialFacetSchema::for($categoryKey) as $def) {
            $metric = (string) $def['metric'];
            if (($def['mode'] ?? '') === 'bucket') {
                $v = $spec[$metric] ?? null;
                if ($v === null || !is_numeric($v)) {
                    continue;
                }
                $text = MaterialSpecFormat::metric($metric, (float) $v);
            } else {
                $text = self::exactValue($facts, $metric, $categoryKey);
                if ($text === null || $text === '') {
                    continue;
                }
                if ($metric === 'subcategory') {
                    continue; // 子类在卡片上已单列，避免重复
                }
                $text = (string) $text;
            }
            $out[] = ['key' => (string) $def['key'], 'label' => (string) $def['label'], 'value' => $text];
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    /** 单行 → 解析后的规格 + 交易字段 */
    public static function facts(array $row, string $categoryKey): array
    {
        $attrs = $row['attrs'] ?? null;
        if (!is_array($attrs)) {
            $attrs = [];
            if (isset($row['attributes_summary']) && is_string($row['attributes_summary'])) {
                $decoded = json_decode($row['attributes_summary'], true);
                $attrs = is_array($decoded) ? $decoded : [];
            }
        }
        $spec = MaterialSpecParser::parse([
            'value' => $attrs['value'] ?? ($row['value'] ?? ''),
            'component_name' => $row['name'] ?? ($row['component_name'] ?? ($attrs['parameter_hint'] ?? '')),
            'title' => $row['title'] ?? '',
            'description' => $row['description'] ?? '',
            'package' => $attrs['package'] ?? ($row['package'] ?? ''),
            'subcategory' => $row['subcategory_key'] ?? ($row['subcategory'] ?? ($attrs['subcategory'] ?? '')),
        ], $categoryKey);
        return [
            'spec' => $spec,
            'price' => isset($row['price']) && is_numeric($row['price']) ? (float) $row['price'] : null,
            'lead_time_days' => isset($row['lead_time_days']) && is_numeric($row['lead_time_days']) ? (float) $row['lead_time_days'] : null,
            'quantity' => isset($row['quantity']) && is_numeric($row['quantity']) ? (float) $row['quantity'] : null,
            'moq' => isset($row['moq']) && is_numeric($row['moq']) ? (float) $row['moq'] : null,
            'item_condition' => (string) ($row['item_condition'] ?? ''),
            'grade' => (string) ($row['grade'] ?? ''),
            'store_name' => (string) ($row['store_name'] ?? ''),
            'subcategory' => (string) ($row['subcategory_key'] ?? ($row['subcategory'] ?? '')),
        ];
    }

    // ---------------------------------------------------------------- 内部

    private static function matchesAll(array $facts, array $selected, string $categoryKey, ?string $exceptKey = null): bool
    {
        foreach ($selected as $key => $ids) {
            if ($exceptKey !== null && $key === $exceptKey) {
                continue;
            }
            if ($ids === []) {
                continue;
            }
            $def = self::defByKey($categoryKey, (string) $key);
            if ($def === null) {
                continue;
            }
            $ok = false;
            foreach ($ids as $id) {
                if (($def['mode'] ?? 'bucket') === 'bucket') {
                    foreach ((array) $def['buckets'] as $bucket) {
                        if ((string) $bucket['id'] === (string) $id && self::matchBucket($facts, (string) $def['metric'], $bucket)) {
                            $ok = true;
                            break 2;
                        }
                    }
                } else {
                    $val = self::exactValue($facts, (string) $def['metric'], $categoryKey);
                    if ($val !== null && (string) $val === (string) $id) {
                        $ok = true;
                        break;
                    }
                }
            }
            if (!$ok) {
                return false;
            }
        }
        return true;
    }

    private static function matchBucket(array $facts, string $metric, array $bucket): bool
    {
        $v = self::numericFact($facts, $metric);
        if ($v === null) {
            return false;
        }
        $min = $bucket['min'] ?? null;
        $max = $bucket['max'] ?? null;
        // 精确值的桶（如间距 2.54mm）：min/max 为一个极窄区间
        if ($min !== null && $v < (float) $min) {
            return false;
        }
        if ($max !== null && $v >= (float) $max) {
            return false;
        }
        return true;
    }

    private static function numericFact(array $facts, string $metric): ?float
    {
        $map = [
            'price' => 'price', 'lead_time_days' => 'lead_time_days', 'quantity' => 'quantity', 'moq' => 'moq',
        ];
        if (isset($map[$metric])) {
            $v = $facts[$map[$metric]] ?? null;
            return $v === null ? null : (float) $v;
        }
        $v = $facts['spec'][$metric] ?? null;
        return is_numeric($v) ? (float) $v : null;
    }

    private static function exactValue(array $facts, string $metric, string $categoryKey): ?string
    {
        return match ($metric) {
            'footprint' => self::footprintValue($facts['spec']),
            'mount' => $facts['spec']['mount'] ?? null,
            'subcategory' => $facts['subcategory'] !== '' ? $facts['subcategory'] : ($facts['spec']['subcategory'] ?: null),
            'resolution' => is_string($facts['spec']['resolution'] ?? null) ? $facts['spec']['resolution'] : null,
            'item_condition' => $facts['item_condition'] !== '' ? $facts['item_condition'] : null,
            'grade' => $facts['grade'] !== '' ? $facts['grade'] : null,
            'store_name' => $facts['store_name'] !== '' ? $facts['store_name'] : null,
            default => is_scalar($facts['spec'][$metric] ?? null) ? (string) $facts['spec'][$metric] : null,
        };
    }

    private static function footprintValue(array $spec): ?string
    {
        $fp = $spec['footprint'] ?? null;
        if (!is_string($fp) || $fp === '') {
            return null;
        }
        // 粗封装 SMD/DIP 不进入规格筛选项（另有“贴装方式”facet）
        if (in_array($fp, ['SMD', 'DIP'], true) && !empty($spec['footprint_coarse'])) {
            return null;
        }
        return $fp;
    }

    private static function exactLabel(string $metric, string $value, array $def, array $subLabels): string
    {
        return match ($metric) {
            'item_condition' => (string) (($def['labels'] ?? [])[$value] ?? $value),
            'grade' => (string) (($def['labels'] ?? [])[$value] ?? $value),
            'subcategory' => (string) ($subLabels[$value] ?? $value),
            default => $value,
        };
    }

    private static function defByKey(string $categoryKey, string $key): ?array
    {
        foreach (MaterialFacetSchema::ordered($categoryKey, 'engineer') as $def) {
            if ((string) $def['key'] === $key) {
                return $def;
            }
        }
        return null;
    }

    /**
     * @param array<int,array<string,mixed>> $parsed
     * @return array{hint:string,suggest:array{key:string,label:string,count:int}}|null
     */
    private static function zeroHint(array $parsed, array $selected, string $categoryKey, array $defs): ?array
    {
        $best = null;
        $labels = [];
        foreach ($defs as $def) {
            $labels[(string) $def['key']] = (string) $def['label'];
        }
        foreach (array_keys($selected) as $key) {
            $count = 0;
            foreach ($parsed as $facts) {
                if (self::matchesAll($facts, $selected, $categoryKey, (string) $key)) {
                    $count++;
                }
            }
            if ($count > 0 && ($best === null || $count > $best['count'])) {
                $best = ['key' => (string) $key, 'label' => $labels[(string) $key] ?? (string) $key, 'count' => $count];
            }
        }
        if ($best === null) {
            return ['hint' => '当前组合没有匹配，可先清空全部条件再逐步收窄。', 'suggest' => ['key' => '', 'label' => '', 'count' => 0]];
        }
        return [
            'hint' => '放宽「' . $best['label'] . '」可得到 ' . $best['count'] . ' 条结果。',
            'suggest' => $best,
        ];
    }

}

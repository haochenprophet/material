<?php
declare(strict_types=1);

/**
 * 规格查询理解：把工程师口语化的规格串解析成 facet 选择。
 *
 * 支持：
 *  - RKM 记法：4k7 → 4.7kΩ、2r2 → 2.2Ω、1n0 → 1.0nF、4u7 → 4.7µF
 *  - 单位别名：ohm/Ω/r、uF/µF/mc、nF、pF、uH/µH、mH、V、mA/A、W、%/ppm、℃/C、mm、Pin/P、AWG
 *  - 封装：0402/0603/…、SOT23/SOT-23、QFN40、SOIC8、BGA84、SC70-5、DFN1006
 *  - 中文：阻值/容值/耐压 等单位词可忽略，数字+单位足够
 *
 * 输出与 MaterialFacetIndex::fromQuery 兼容：
 *  ['selected' => [facetKey => [optionId]], 'matched' => [...], 'unmatched' => [...]]
 */
final class SpecQueryParser
{
    /** 每个 metric 对应的单位正则片段（长的放前面，避免 V 抢先匹配 VDC） */
    private const UNIT_METRIC = [
        'ohm' => 'resistance_ohm', 'Ω' => 'resistance_ohm', 'r' => 'resistance_ohm',
        'f' => 'capacitance_f', 'h' => 'inductance_h',
        'v' => 'voltage_v', 'a' => 'current_a', 'w' => 'power_w',
        '%' => 'tolerance_pct', 'c' => 'temp_max_c', '℃' => 'temp_max_c',
        'mm' => 'pitch_mm', 'awg' => 'awg',
    ];

    /**
     * @return array{selected:array<string,array<int,string>>,matched:array<int,string>,unmatched:array<int,string>}
     */
    public static function parse(string $query, string $categoryKey): array
    {
        $query = trim($query);
        if ($query === '') {
            return ['selected' => [], 'matched' => [], 'unmatched' => []];
        }
        $defs = MaterialFacetSchema::for($categoryKey);
        $byMetric = [];
        foreach ($defs as $def) {
            $byMetric[(string) $def['metric']] = $def;
        }
        $hint = self::categoryHint($categoryKey, $defs);

        $selected = [];
        $matched = [];
        $unmatched = [];
        foreach (self::tokens($query) as $token) {
            $hit = self::matchToken($token, $defs, $hint);
            if ($hit === null) {
                $unmatched[] = $token;
                continue;
            }
            [$facetKey, $optionId] = $hit;
            if (!in_array($optionId, $selected[$facetKey] ?? [], true)) {
                $selected[$facetKey][] = $optionId;
            }
            $matched[] = $token;
        }
        return ['selected' => $selected, 'matched' => $matched, 'unmatched' => $unmatched];
    }

    /** 反向：把一行物料的规格变成可检索的查询串（用于模拟真实用户输入） */
    public static function toQuery(array $spec, string $categoryKey, int $maxTokens = 3): string
    {
        return self::toQueryFor($spec, $categoryKey, []);
    }

    /**
     * 只针对指定 facet 生成查询 token（模拟“用户就按这两三个规格找”）。
     * @param array<int,string> $facetKeys 为空表示按 schema 顺序取前 maxTokens 个
     */
    public static function toQueryFor(array $spec, string $categoryKey, array $facetKeys = [], int $maxTokens = 3): string
    {
        $tokens = [];
        $map = [
            'resistance_ohm' => 'r', 'capacitance_f' => 'f', 'inductance_h' => 'h',
            'voltage_v' => 'v', 'current_a' => 'a', 'power_w' => 'w',
            'tolerance_pct' => '%', 'temp_max_c' => 'c', 'pitch_mm' => 'mm', 'capacity' => 'b',
        ];
        foreach (MaterialFacetSchema::for($categoryKey) as $def) {
            $key = (string) $def['key'];
            if ($facetKeys !== [] && !in_array($key, $facetKeys, true)) {
                continue;
            }
            $metric = (string) $def['metric'];
            if ($def['mode'] === 'exact') {
                if ($metric === 'footprint' && is_string($spec['footprint'] ?? null) && empty($spec['footprint_coarse'])) {
                    $tokens[] = strtolower((string) $spec['footprint']);
                }
                continue;
            }
            if (!isset($map[$metric])) {
                continue;
            }
            $v = $spec[$metric] ?? null;
            if (!is_numeric($v)) {
                continue;
            }
            $tokens[] = self::shortNumber((float) $v, $map[$metric], $metric);
            if (count($tokens) >= $maxTokens) {
                break;
            }
        }
        return implode(' ', array_slice($tokens, 0, $maxTokens));
    }

    // ---------------------------------------------------------------- 内部

    /** @return array<int,string> */
    private static function tokens(string $query): array
    {
        $raw = preg_split('/[\s,，、;；|\/]+/u', $query) ?: [];
        $out = [];
        foreach ($raw as $t) {
            $t = trim($t);
            if ($t !== '') {
                $out[] = $t;
            }
        }
        return $out;
    }

    /** @return array{0:string,1:string}|null */
    private static function matchToken(string $token, array $defs, array $hint): ?array
    {
        $t = trim($token);

        // 1) 封装
        $fp = MaterialSpecParser::footprint($t);
        if ($fp !== null) {
            foreach ($defs as $def) {
                if ((string) $def['metric'] === 'footprint') {
                    return [(string) $def['key'], $fp];
                }
            }
        }

        // 2) RKM / 数值 + 单位
        $parsed = self::number($t);
        if ($parsed === null) {
            return null;
        }
        [$value, $unit] = $parsed;
        $metric = self::unitMetric($unit, $hint);
        if ($metric === null) {
            return null;
        }
        foreach ($defs as $def) {
            if ((string) $def['metric'] !== $metric || $def['mode'] !== 'bucket') {
                continue;
            }
            // 上界正好等于输入时优先（10k 属于 1k–10k）
            foreach ((array) $def['buckets'] as $bucket) {
                $max = $bucket['max'] ?? null;
                if ($max !== null && abs($value - (float) $max) < 1e-9) {
                    return [(string) $def['key'], (string) $bucket['id']];
                }
            }
            foreach ((array) $def['buckets'] as $bucket) {
                if ($value >= (float) ($bucket['min'] ?? -INF) && $value < (float) ($bucket['max'] ?? INF)) {
                    return [(string) $def['key'], (string) $bucket['id']];
                }
            }
        }
        return null;
    }

    /**
     * 解析单 token 为 [数值, 单位]。
     * @return array{0:float,1:string}|null
     */
    public static function number(string $t): ?array
    {
        $t = trim($t);
        if ($t === '') {
            return null;
        }
        // 容量：512mb / 1GB / 256kb（bit 语义：M=mega，不是 milli）
        if (preg_match('/^(\d+(?:\.\d+)?)(k|m|g)b$/i', $t, $m) === 1) {
            $mult = match (strtolower($m[2])) { 'k' => 1e3, 'm' => 1e6, 'g' => 1e9, default => 1.0 };
            return [(float) $m[1] * $mult, 'b'];
        }
        // RKM：4k7 / 2R2 / 1n0 / 4u7 / 33p / 0r1
        if (preg_match('/^(\d+)(k|K|m|M|r|R|u|U|n|N|p|P)(\d+)$/', $t, $m) === 1) {
            $mult = self::prefix($m[2]);
            $unit = match (strtolower($m[2])) {
                'k', 'm', 'r' => 'ohm',
                'u', 'n', 'p' => 'f',
                default => '',
            };
            return [((float) ($m[1] . '.' . $m[3])) * $mult, $unit];
        }
        // 100nf / 10k / 25v / 1% / 2.54mm / 8p / 22awg（大小写保留：M=mega，m=milli）
        if (preg_match('/^(\d+(?:\.\d+)?)(k|K|m|M|g|G|u|U|n|N|p|P|µ)?(ohm|Ω|r|f|h|v|vac|vdc|a|ma|w|%|c|℃|mm|pin|pins|p|awg)?$/i', $t, $m) !== 1) {
            return null;
        }
        $num = (float) $m[1];
        $prefix = $m[2] ?? '';
        $unit = strtolower($m[3] ?? '');
        $mult = self::prefix($prefix);
        // 无单位：数值按前缀缩放，单位交给品类默认（电阻 10k / 电容 33p / 连接器 2.54）
        return [$num * $mult, $unit];
    }
    private static function prefix(string $p): float
    {
        return match ($p) {
            'k', 'K' => 1e3, 'M' => 1e6, 'm' => 1e-3, 'G', 'g' => 1e9,
            'u', 'U', 'µ' => 1e-6, 'n', 'N' => 1e-9, 'p', 'P' => 1e-12,
            default => 1.0,
        };
    }

    private static function unitMetric(string $unit, array $hint): ?string
    {
        $u = strtolower(trim($unit));
        if ($u === '') {
            return $hint['unit'] ?? null;
        }
        if (in_array($u, ['ma'], true)) {
            return 'current_a';
        }
        if (in_array($u, ['pin', 'pins', 'p'], true)) {
            return 'pins';
        }
        if (in_array($u, ['vac', 'vdc'], true)) {
            return 'voltage_v';
        }
        if ($u === 'b') {
            return 'capacity';
        }
        return self::UNIT_METRIC[$u] ?? null;
    }

    /** 品类默认单位（用于无单位数字） */
    private static function categoryHint(string $categoryKey, array $defs): array
    {
        $metrics = array_map(static fn (array $d): string => (string) $d['metric'], $defs);
        if (in_array('resistance_ohm', $metrics, true)) {
            return ['unit' => 'resistance_ohm'];
        }
        if (in_array('capacitance_f', $metrics, true)) {
            return ['unit' => 'capacitance_f'];
        }
        if (in_array('pitch_mm', $metrics, true)) {
            return ['unit' => 'pitch_mm'];
        }
        return [];
    }

    /** 反向生成查询 token：10000Ω → "10k"，1e-7F → "100n"，25V → "25v" */
    private static function shortNumber(float $v, string $unit, string $metric): string
    {
        $u = match ($metric) {
            'resistance_ohm' => 'r',
            'capacitance_f' => 'f',
            'inductance_h' => 'h',
            'voltage_v' => 'v',
            'current_a' => 'a',
            'power_w' => 'w',
            'tolerance_pct' => '%',
            'temp_max_c' => 'c',
            'pitch_mm' => 'mm',
            default => '',
        };
        if ($u === '%' || $u === 'mm' || $u === 'c') {
            return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') . $u;
        }
        if ($metric === 'capacity') {
            foreach ([[1e9, 'G'], [1e6, 'M'], [1e3, 'K']] as [$scale, $ptx]) {
                $scaled = $v / $scale;
                if ($scaled >= 1 && $scaled < 1000) {
                    return rtrim(rtrim(number_format($scaled, 2, '.', ''), '0'), '.') . $ptx . 'b';
                }
            }
            return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') . 'b';
        }
        // 选合适前缀（用成对数组，避免浮点做数组键被转成 int）
        $prefixes = [
            [1e9, 'G'], [1e6, 'M'], [1e3, 'k'], [1.0, ''],
            [1e-3, 'm'], [1e-6, 'u'], [1e-9, 'n'], [1e-12, 'p'],
        ];
        foreach ($prefixes as [$scale, $ptx]) {
            $scaled = $v / $scale;
            if ($scaled >= 1 && $scaled < 1000) {
                return rtrim(rtrim(number_format($scaled, 2, '.', ''), '0'), '.') . $ptx . $u;
            }
        }
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') . $u;
    }
}

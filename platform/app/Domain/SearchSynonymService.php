<?php
declare(strict_types=1);

/** 全站搜索轻量同义词：命中零结果时扩展召回；只用于检索，不改写展示关键词。 */
final class SearchSynonymService
{
    private const MAP = [
        '连接器' => ['connector', 'connectors'],
        'connector' => ['连接器'],
        '电阻' => ['resistor', 'resistors'],
        'resistor' => ['电阻'],
        '电容' => ['capacitor', 'capacitors'],
        'capacitor' => ['电容'],
        '电感' => ['inductor'],
        'inductor' => ['电感'],
        '芯片' => ['ic', 'chip'],
        'ic' => ['芯片'],
        'pcb' => ['电路板', '线路板'],
        '电路板' => ['pcb'],
        'bom' => ['物料清单'],
        '物料清单' => ['bom'],
        '二极管' => ['diode'],
        'diode' => ['二极管'],
        '发光二极管' => ['led'],
        'led' => ['发光二极管'],
        'mos' => ['mosfet'],
        'mosfet' => ['mos'],
        '继电器' => ['relay'],
        'relay' => ['继电器'],
        '晶振' => ['crystal', 'oscillator'],
    ];

    /** @return array<int,string> */
    public static function variants(string $query): array
    {
        $query = trim($query);
        if ($query === '') { return []; }
        $out = [];
        $lower = mb_strtolower($query);
        foreach (self::MAP as $term => $synonyms) {
            if ($lower === mb_strtolower($term)) { foreach ($synonyms as $synonym) { $out[] = $synonym; } }
        }
        // 复合查询：逐词替换/追加同义词。
        $parts = preg_split('/\s+/u', $query) ?: [];
        if (count($parts) > 1) {
            foreach ($parts as $part) {
                $key = mb_strtolower($part);
                foreach (self::MAP as $term => $synonyms) {
                    if ($key === mb_strtolower($term)) { foreach ($synonyms as $synonym) { $out[] = $synonym; } }
                }
            }
        }
        return array_values(array_unique(array_filter($out, static fn (string $word): bool => $word !== '')));
    }
}

<?php
declare(strict_types=1);

/**
 * 本地规则 AI 需求解析（无需外部 Key，可离线运行）。
 * 目标：把一段采购描述解析为标题、品类、物料行、数量、目标价、交期、风险提示。
 */
final class MockRequirementAiProvider implements RequirementAiProviderInterface
{
    private const CATEGORY_WORDS = [
        'connector' => ['连接器', '端子', '排针', '排母', '接插件', 'connector', 'TE ', 'Molex', 'JST'],
        'resistor' => ['电阻', 'resistor', '0402', '0603', '0805', '1206'],
        'capacitor' => ['电容', 'capacitor', 'MLCC', '钽电容'],
        'ic' => ['IC', '芯片', 'MCU', '单片机', 'STM32', 'GD32', '运放', '电源芯片'],
        'diode' => ['二极管', 'diode', 'TVS', '肖特基', '稳压'],
        'sensor' => ['传感器', 'sensor', '温湿度', '压力'],
        'pcb' => ['PCB', '线路板', '板卡'],
        'relay' => ['继电器', 'relay'],
    ];

    public function code(): string { return 'mock'; }

    public function label(): string { return '本地规则解析（离线）'; }

    public function parse(string $text): array
    {
        $text = trim($text);
        $warnings = [];
        if ($text === '') { return ['title' => '', 'category_key' => '', 'lines' => [], 'deadline' => '', 'confidence' => 0, 'warnings' => ['请输入需求描述'], 'provider' => 'mock']; }
        $parts = preg_split('/[\n;；]+/u', $text) ?: [];
        $lines = [];
        $category = '';
        foreach (self::CATEGORY_WORDS as $key => $words) {
            foreach ($words as $word) { if (mb_stripos($text, $word) !== false) { $category = $key; break 2; } }
        }
        $deadline = '';
        if (preg_match('/(20\d{2}-\d{2}-\d{2})/u', $text, $m) === 1) { $deadline = $m[1]; }
        elseif (preg_match('/(\d{1,2})月(\d{1,2})日/u', $text, $m) === 1) { $deadline = date('Y') . '-' . str_pad($m[1], 2, '0', STR_PAD_LEFT) . '-' . str_pad($m[2], 2, '0', STR_PAD_LEFT); }
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') { continue; }
            $qty = null; $unit = '个';
            if (preg_match('/(?:数量|需要|采购|买|qty|quantity)?\s*([0-9][0-9,]*)\s*(个|只|片|颗|米|卷|套|件|pcs|PCS|K|k)/u', $part, $qm) === 1) {
                $qty = (float) str_replace(',', '', $qm[1]);
                $unit = $qm[2];
                if (in_array($qm[2], ['K', 'k'], true)) { $qty *= 1000; $unit = '个'; }
            }
            $price = null;
            if (preg_match('/(?:目标价|单价|预算|价格|报价|price|target price)\s*[:：]?\s*[¥￥]?\s*([0-9]+(?:\.[0-9]+)?)/iu', $part, $pm) === 1) {
                $price = (float) $pm[1];
            } elseif (preg_match('/[¥￥]\s*([0-9]+(?:\.[0-9]+)?)/u', $part, $pm) === 1) {
                $price = (float) $pm[1];
            }
            $mpn = '';
            if (preg_match('/(?:料号|型号|MPN|物料|part_no|part)\s*[:：]?\s*([A-Za-z0-9][A-Za-z0-9._\/-]{2,40})/iu', $part, $mm) === 1) { $mpn = trim($mm[1]); }
            elseif (preg_match('/\b([A-Za-z]{1,10}[\s-]?[0-9][A-Za-z0-9._\/-]{2,40})\b/u', $part, $mm) === 1) { $mpn = trim($mm[1]); }
            elseif (preg_match('/\b([A-Z]{2,10}[\s-]?[0-9][A-Z0-9._\/-]{2,40})\b/u', $part, $mm) === 1) { $mpn = trim($mm[1]); }
            if ($mpn === '') {
                $candidate = trim((string) preg_replace('/[0-9,.]+\s*(个|只|片|颗|米|卷|套|件|pcs|PCS|K|k)?|[¥￥].*$/u', '', $part));
                $candidate = trim((string) preg_replace('/^(?:请|帮我|需要|采购|购买|part|pcs)\s*/iu', '', $candidate));
                if ($candidate !== '') { $mpn = mb_substr($candidate, 0, 40); }
            }
            $name = trim((string) preg_replace('/(?:数量|需要|采购|目标价|单价|预算|价格|报价|qty|quantity|price|target price)[:：]?\s*[0-9¥￥].*$/iu', '', $part));
            $name = trim((string) preg_replace('/(?:^|[\s，,])' . preg_quote($mpn, '/') . '/u', '', $name));
            $name = trim($name, " \t\n\r\0\x0B，,。.;；:：");
            if ($name === '') { $name = $mpn; }
            if ($qty === null) { $warnings[] = '「' . mb_substr($part, 0, 24) . '」未识别数量，请补充'; }
            $lines[] = ['material_part' => mb_substr($mpn, 0, 80), 'material_name' => mb_substr($name, 0, 120), 'quantity' => $qty ?? 1.0, 'unit' => $unit, 'target_price' => $price ?? 0.0, 'need_date' => $deadline];
        }
        $lines = array_slice($lines, 0, 50);
        $confidence = 35 + (count($lines) > 0 ? 20 : 0) + ($category !== '' ? 15 : 0) + ($deadline !== '' ? 10 : 0);
        if ($warnings === []) { $confidence = min(95, $confidence + 10); }
        $title = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, 80);
        if ($title === '') { $title = '采购需求'; }
        return ['title' => $title, 'category_key' => $category, 'lines' => $lines, 'deadline' => $deadline, 'confidence' => min(99, $confidence), 'warnings' => $warnings, 'provider' => 'mock'];
    }
}

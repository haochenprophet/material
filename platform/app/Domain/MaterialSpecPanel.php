<?php
declare(strict_types=1);

/**
 * 详情页规格面板：把标题/参数表里的自由文本按品类拆成
 * 「工程师关注 / 采购关注 / 合规与溯源」三组，并给出关键规格摘要与同类跳转。
 *
 * 目标：让工程师 3 秒内确认“是不是我要的规格”，让采购 3 秒内确认“能不能买、多久到”。
 */
final class MaterialSpecPanel
{
    /** @var array<string,string> 中文参数名 → 解析 metric */
    private const LABEL_METRIC = [
        '阻值' => 'resistance_ohm', '电阻' => 'resistance_ohm',
        '容值' => 'capacitance_f', '电容' => 'capacitance_f',
        '电感量' => 'inductance_h', '电感' => 'inductance_h',
        '阻抗' => 'impedance_ohm',
        '耐压' => 'voltage_v', '额定电压' => 'voltage_v', '电压' => 'voltage_v', '供电' => 'voltage_v',
        '额定电流' => 'current_a', '电流' => 'current_a',
        '功率' => 'power_w', '额定功率' => 'power_w',
        '精度' => 'tolerance_pct', '容差' => 'tolerance_pct',
        '工作温度' => 'temp_max_c', '耐温' => 'temp_max_c', '温度' => 'temp_max_c',
        '间距' => 'pitch_mm', '螺距' => 'pitch_mm',
        'pin 数' => 'pins', '引脚' => 'pins', '引脚数' => 'pins',
        '封装' => 'footprint',
        '频率' => 'frequency_hz', '频段' => 'frequency_hz',
        '容量' => 'capacity',
        '线规' => 'awg', '芯数' => 'cores', '长度' => 'length_mm',
        '尺寸' => 'size_inch', '分辨率' => 'resolution',
    ];

    private const GROUP_TITLE = [
        'engineer' => '工程师关注',
        'buyer' => '采购关注',
        'quality' => '合规与溯源',
    ];

    /**
     * @param array{title?:string,package?:string,specs?:array<int,array{0:string,1:string}>,description?:string,category_key?:string} $product
     * @return array{category:string,strip:array<int,array{label:string,value:string}>,groups:array<int,array{key:string,title:string,rows:array<int,array{0:string,1:string}>}>,same:array<int,array{label:string,href:string}>}
     */
    public static function build(array $product, string $categoryKey = ''): array
    {
        $title = (string) ($product['title'] ?? '');
        $package = (string) ($product['package'] ?? '');
        $desc = (string) ($product['description'] ?? '');
        $specs = is_array($product['specs'] ?? null) ? $product['specs'] : [];
        $key = $categoryKey !== '' ? $categoryKey : self::guessCategory($title . ' ' . $desc . ' ' . $package);

        // 1) 先从标题+封装抽一遍（封装/引脚/间距常在这里）
        $base = MaterialSpecParser::parse([
            'component_name' => $title,
            'package' => $package,
            'description' => $desc,
        ], $key);

        // 2) 参数表逐行解析，按中文标签映射到 metric
        $derived = [];
        $other = [];
        foreach ($specs as $row) {
            $label = trim((string) ($row[0] ?? ''));
            $value = trim((string) ($row[1] ?? ''));
            if ($label === '' || $value === '') {
                continue;
            }
            $metric = self::LABEL_METRIC[mb_strtolower($label)] ?? self::LABEL_METRIC[$label] ?? null;
            if ($metric === 'footprint') {
                $fp = MaterialSpecParser::footprint($value);
                if ($fp !== null) {
                    $base['footprint'] = $fp;
                }
                $other[] = [$label, $value];
                continue;
            }
            if ($metric !== null) {
                $parsed = MaterialSpecParser::parse(['component_name' => $label . ' ' . $value, 'value' => $value], $key);
                $v = $parsed[$metric] ?? null;
                if (is_numeric($v)) {
                    $derived[$metric] = (float) $v;
                    // 归一后仍保留人类可读形式，避免“额定电流 3A”这类信息在面板里丢失
                    $other[] = [$label, MaterialSpecFormat::metric($metric, (float) $v)];
                } else {
                    $other[] = [$label, $value];
                }
                continue;
            }
            $other[] = [$label, $value];
        }
        $merged = array_merge($base, $derived);

        // 3) 关键规格摘要（按品类 facet 顺序），同名/同值去重
        $strip = [];
        $seenValue = [];
        foreach (MaterialFacetSchema::keySpecs($key) as $fkey) {
            $def = self::defByKey($key, $fkey);
            if ($def === null) {
                continue;
            }
            $metric = (string) $def['metric'];
            if ($def['mode'] === 'bucket') {
                $v = $merged[$metric] ?? null;
                if (is_numeric($v)) {
                    $text = MaterialSpecFormat::metric($metric, (float) $v);
                    if (!isset($seenValue[$text])) {
                        $seenValue[$text] = true;
                        $strip[] = ['label' => (string) $def['label'], 'value' => $text];
                    }
                }
                continue;
            }
            if ($metric === 'footprint' && is_string($merged['footprint'] ?? null)) {
                // 粗封装 SMD/DIP 与“贴装方式”重复，只保留一个
                $fp = (string) $merged['footprint'];
                if (!empty($merged['footprint_coarse']) && isset($merged['mount'])) {
                    continue;
                }
                if (!isset($seenValue[$fp])) {
                    $seenValue[$fp] = true;
                    $strip[] = ['label' => '封装', 'value' => $fp];
                }
            } elseif ($metric === 'mount' && is_string($merged['mount'] ?? null)) {
                $mt = (string) $merged['mount'];
                if (!isset($seenValue[$mt])) {
                    $seenValue[$mt] = true;
                    $strip[] = ['label' => '贴装', 'value' => $mt];
                }
            }
        }
        if ($strip === [] && $package !== '') {
            $strip[] = ['label' => '封装', 'value' => $package];
        }

        // 4) 三组参数表
        $engineerRows = [];
        $seenValues = [];
        foreach ($strip as $s) {
            $engineerRows[] = [$s['label'], $s['value']];
            $seenValues[(string) $s['value']] = true;
        }
        $qualityLabels = ['rohs', 'reach', '认证', '质保', '批次', '溯源码', '包装'];
        foreach ($other as $row) {
            if (in_array(mb_strtolower($row[0]), $qualityLabels, true)) {
                continue;
            }
            if (isset($seenValues[(string) $row[1]])) {
                continue; // 与关键规格摘要重复
            }
            if (count($engineerRows) >= 10) {
                break;
            }
            $engineerRows[] = $row;
            $seenValues[(string) $row[1]] = true;
        }
        $qualityRows = [];
        foreach ($other as $row) {
            if (in_array(mb_strtolower($row[0]), $qualityLabels, true)) {
                $qualityRows[] = $row;
            }
        }
        $groups = [];
        if ($engineerRows !== []) {
            $groups[] = ['key' => 'engineer', 'title' => self::GROUP_TITLE['engineer'], 'rows' => $engineerRows];
        }
        $groups[] = ['key' => 'buyer', 'title' => self::GROUP_TITLE['buyer'], 'rows' => []];
        if ($qualityRows !== []) {
            $groups[] = ['key' => 'quality', 'title' => self::GROUP_TITLE['quality'], 'rows' => $qualityRows];
        }

        // 5) 同类同规格跳转：把可筛的规格映射成品类页 facet 链接
        $same = [];
        $selection = [];
        foreach (MaterialFacetSchema::for($key) as $def) {
            $metric = (string) $def['metric'];
            if (($def['mode'] ?? '') !== 'bucket') {
                if ($metric === 'footprint' && is_string($merged['footprint'] ?? null)) {
                    $selection[(string) $def['key']] = [(string) $merged['footprint']];
                }
                continue;
            }
            $v = $merged[$metric] ?? null;
            if (!is_numeric($v)) {
                continue;
            }
            foreach ((array) $def['buckets'] as $bucket) {
                $min = $bucket['min'] ?? null;
                $max = $bucket['max'] ?? null;
                if (($min === null || $v >= (float) $min) && ($max === null || $v < (float) $max)) {
                    $selection[(string) $def['key']] = [(string) $bucket['id']];
                    break;
                }
            }
        }
        if ($key !== '' && $selection !== []) {
            $same[] = [
                'label' => '看同类同规格在售',
                'href' => '/category/' . rawurlencode($key) . MaterialFacetSource::query($selection),
            ];
            $same[] = [
                'label' => '按此规格发起询价',
                'href' => '/buyer/rfqs?from=detail&cat=' . rawurlencode($key),
            ];
        }

        return ['category' => $key, 'strip' => array_slice($strip, 0, 5), 'groups' => $groups, 'same' => $same];
    }

    /** 从文本猜 24 大类（详情页无 category_key 时用） */
    public static function guessCategory(string $text): string
    {
        $t = mb_strtolower($text);
        $rules = [
            'connector' => ['连接器', '排针', '排母', '端子', 'socket', 'header', 'usb', 'fpc', 'ffc'],
            'resistor' => ['电阻', 'resistor', 'ohm', '电位器', '热敏'],
            'capacitor' => ['电容', 'capacitor', 'mlcc', '钽'],
            'inductor' => ['电感', '磁珠', 'inductor', 'bead'],
            'discrete' => ['二极管', '三极管', 'mosfet', 'tvs', 'igbt', 'diode', 'bjt'],
            'memory' => ['ddr', 'sdram', 'flash', 'eeprom', 'sram', 'nand'],
            'cpu' => ['cpu', '处理器', '至强', 'ryzen', 'core i'],
            'display-touch' => ['lcd', 'oled', '触控', '显示屏'],
            'sensors' => ['传感器', 'sensor', 'camera', 'imu'],
            'power-battery' => ['电池', 'battery', '充电', 'charger'],
            'rf-antenna' => ['天线', 'antenna', '射频', 'rf'],
            'cable-wire' => ['线束', '电缆', 'cable', 'wire'],
            'mechanical' => ['螺母', '螺丝', '结构件', 'standoff'],
            'optoelectronics' => ['led', '光耦', '光电'],
            'communication' => ['wifi', '蓝牙', 'bluetooth', 'lora', '蜂窝'],
        ];
        foreach ($rules as $cat => $words) {
            foreach ($words as $w) {
                if (mb_strpos($t, $w) !== false) {
                    return $cat;
                }
            }
        }
        return '';
    }

    private static function defByKey(string $categoryKey, string $key): ?array
    {
        foreach (MaterialFacetSchema::for($categoryKey) as $def) {
            if ((string) $def['key'] === $key) {
                return $def;
            }
        }
        return null;
    }
}

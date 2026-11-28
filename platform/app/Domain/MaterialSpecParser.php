<?php
declare(strict_types=1);

/**
 * 规格解析器：把旧库/卖家提报的脏字段归一成可比较、可筛选的规格。
 *
 * 输入来自 material.attributes_summary（legacy_type/package/value/parameter_hint）
 * 与商品标题；旧库的 package 只有 SMD/DIP 两级，真实封装（0402/SOT-23/QFN40…）
 * 混在 component_name 里，因此本类做“封装抽取 + 单位归一 + 容差/耐压/功率识别”。
 *
 * 纯函数、无副作用；解析失败一律返回 null 并写入 residual，不抛异常。
 */
final class MaterialSpecParser
{
    /** @var array<string,float> SI 前缀 */
    private const PREFIX = ['p' => 1e-12, 'n' => 1e-9, 'u' => 1e-6, 'µ' => 1e-6, 'm' => 1e-3, 'k' => 1e3, 'K' => 1e3, 'M' => 1e6, 'G' => 1e9];

    /**
     * @param array<string,mixed> $row 需要 value/component_name/package 之一
     * @param string $categoryKey 24 大类 key（用于选择解析侧重）
     * @return array<string,mixed> 归一结果；含 footprint/mount/residual/raw
     */
    public static function parse(array $row, string $categoryKey = ''): array
    {
        $value = self::str($row['value'] ?? '');
        $name = self::str($row['component_name'] ?? ($row['title'] ?? ($row['name'] ?? '')));
        $desc = self::str($row['description'] ?? '');
        $package = self::str($row['package'] ?? '');
        $sub = self::str($row['subcategory'] ?? ($row['subcategory_name'] ?? ''));
        $text = trim($value . ' ' . $name . ' ' . $desc);

        $out = [
            'raw' => ['value' => $value, 'name' => $name, 'package' => $package, 'subcategory' => $sub],
            'residual' => [],
        ];

        $out['footprint'] = self::footprint($name . ' ' . $value . ' ' . $desc);
        $out['mount'] = self::mount($package, $text);
        if ($out['footprint'] === null) {
            $out['footprint'] = $out['mount'];
            $out['footprint_coarse'] = true;
        }

        $out['tolerance_pct'] = self::percent($text);
        $out['voltage_v'] = self::voltage($text);
        $out['current_a'] = self::current($text);
        $out['power_w'] = self::power($text);
        $out['resistance_ohm'] = self::resistance($text);
        $out['capacitance_f'] = self::capacitance($text);
        $out['inductance_h'] = self::inductance($text);
        $out['impedance_ohm'] = self::impedance($text, $freq);
        $out['impedance_freq_hz'] = $freq ?? null;
        // 磁珠的“470Ω/100MHz”是阻抗而非阻值，避免被当成电阻筛选
        if ($out['impedance_ohm'] !== null) {
            $out['resistance_ohm'] = null;
        }
        $out['frequency_hz'] = self::frequency($text);
        $out['temp_max_c'] = self::temp($text);
        $out['pitch_mm'] = self::pitch($text);
        $out['pins'] = self::pins($text, $out['footprint']);
        $out['awg'] = self::awg($text);
        $out['cores'] = self::cores($text);
        $out['length_mm'] = self::length($text);
        $out['capacity'] = self::capacity($text);
        $out['rds_on_ohm'] = self::rdsOn($text);
        $out['isolation_kv'] = self::isolation($text);
        $out['brightness_nit'] = self::brightness($text);
        $out['size_inch'] = self::screenInch($text);
        $out['resolution'] = self::resolution($text);
        $out['subcategory'] = $sub;
        $out['category'] = $categoryKey;

        foreach ($out as $k => $v) {
            if ($v === null && !in_array($k, ['residual', 'raw', 'footprint', 'footprint_coarse', 'mount', 'subcategory', 'category'], true)) {
                $out['residual'][] = $k;
            }
        }
        return $out;
    }

    /** 纯数值比较用的规格（供 facet 分档） */
    public static function numeric(array $spec, string $key): ?float
    {
        $v = $spec[$key] ?? null;
        return is_float($v) || is_int($v) ? (float) $v : null;
    }

    // ---------------------------------------------------------------- 封装

    /**
     * 从自由文本抽封装：优先贴片尺寸码，其次带引脚数的封装族，最后 SMD/DIP。
     * 返回规范化 id（如 "0402"、"SOT-23"、"QFN40"），无法识别返回 null。
     */
    public static function footprint(string $text): ?string
    {
        $t = strtoupper($text);
        // 0201/0402/0603/0805/1206/1210/1812/2010/2512 等贴片尺寸
        if (preg_match('/(?<![0-9])(0201|0402|0603|0805|1206|1210|1218|1812|2010|2512|2920|3216|3528)(?![0-9])/', $t, $m) === 1) {
            return $m[1];
        }
        // 封装族 + 引脚数：SOIC-8 / SOP8 / TSSOP-16 / QFN-32 / DFN1006 / BGA84 / WSON8 / SOT-23 / SC70-5
        $fam = '(SOIC|SOP|SSOP|TSSOP|MSOP|QSOP|HSOP|QFN|VQFN|DFN|WSON|SON|BGA|FBGA|FCBGA|UBGA|VFBGA|LGA|PLCC|QFP|LQFP|TQFP|SOT|SOD|SC70|SC-70|TO|DIP|PDIP|SIP|PGA|CPGA|rPGA)';
        if (preg_match('/' . $fam . '[-_ ]?([0-9]{1,4})?(?:[-_ ]?([0-9]{3,4}))?/i', $t, $m) === 1) {
            $family = strtoupper(str_replace('-', '', $m[1]));
            $family = match ($family) {
                'SC70' => 'SC70',
                'FBGA', 'FCBGA', 'UBGA', 'VFBGA' => 'BGA',
                'PDIP' => 'DIP', 'SIP' => 'SIP', 'PGA', 'CPGA', 'RPGA' => 'PGA',
                default => $family,
            };
            $num = $m[2] ?? '';
            $extra = $m[3] ?? '';
            if ($family === 'SC70') {
                return $num !== '' ? 'SC70-' . $num : 'SC70';
            }
            // DFN1006 / SOD123 这类“族+尺寸码”不当作引脚数
            if (in_array($family, ['DFN', 'SON', 'WSON', 'SOD', 'SOT'], true) && $num !== '') {
                if (in_array($family, ['SOD', 'SOT'], true) && strlen($num) <= 3) {
                    return $family . '-' . $num;
                }
                if ($family === 'DFN' || $family === 'SON' || $family === 'WSON') {
                    return $family . ($num !== '' ? $num : '');
                }
            }
            if ($num !== '') {
                return $family . $num;
            }
            return $family;
        }
        return null;
    }

    private static function mount(string $package, string $text): ?string
    {
        $p = strtoupper(trim($package));
        if ($p === 'SMD' || $p === 'SMT') {
            return 'SMD';
        }
        if ($p === 'DIP' || $p === 'THT') {
            return 'DIP';
        }
        if (preg_match('/\b(SMD|SMT|贴片)\b/u', $text) === 1) {
            return 'SMD';
        }
        if (preg_match('/\b(DIP|THT|插件|直插)\b/u', $text) === 1) {
            return 'DIP';
        }
        return null;
    }

    // ---------------------------------------------------------------- 电气

    public static function resistance(string $text): ?float
    {
        // 2KOHM / 470K OHM / 50OHM / 0R / 4R7 / 10R0
        if (preg_match('/(?<![0-9A-Z])([0-9]+(?:\.[0-9]+)?)\s*([KMR])?\s*(?:OHM|Ω|OHMS)(?![A-Z])/i', $text, $m) === 1) {
            return self::scaled((float) $m[1], $m[2] ?? '');
        }
        if (preg_match('/(?<![0-9A-Z])([0-9]+)R([0-9]+)(?![0-9])/i', $text, $m) === 1) {
            return (float) ($m[1] . '.' . $m[2]);
        }
        if (preg_match('/(?<![0-9A-Z])([0-9]+(?:\.[0-9]+)?)\s*R(?![A-Z0-9])/i', $text, $m) === 1) {
            return (float) $m[1];
        }
        return null;
    }

    public static function capacitance(string $text): ?float
    {
        // 33UF / 100NF / 4.7PF / 1MF
        if (preg_match('/(?<![0-9A-Z])([0-9]+(?:\.[0-9]+)?)\s*([PNUM]|µ)\s*F(?![A-Z])/i', $text, $m) === 1) {
            return self::scaled((float) $m[1], $m[2]);
        }
        return null;
    }

    public static function voltage(string $text): ?float
    {
        // 25V / 1.5KV；排除 3.3V 之外的“V”误配（如 VR）
        if (preg_match('/(?<![0-9A-Z])([0-9]+(?:\.[0-9]+)?)\s*(K)?\s*V(?![A-Z])/i', $text, $m) === 1) {
            return self::scaled((float) $m[1], $m[2] ?? '');
        }
        return null;
    }

    public static function current(string $text): ?float
    {
        // 175MA / 2.34A / 200mA
        if (preg_match('/(?<![0-9A-Z])([0-9]+(?:\.[0-9]+)?)\s*([M])?\s*A(?![A-Z])/i', $text, $m) === 1) {
            $v = (float) $m[1];
            return strtoupper($m[2] ?? '') === 'M' ? $v / 1000 : $v;
        }
        return null;
    }

    public static function power(string $text): ?float
    {
        if (preg_match('#(?<![0-9A-Z])([0-9]+)\s*/\s*([0-9]+)\s*W(?![A-Z])#i', $text, $m) === 1) {
            return (float) $m[1] / max(1.0, (float) $m[2]);
        }
        if (preg_match('/(?<![0-9A-Z])([0-9]+(?:\.[0-9]+)?)\s*W(?![A-Z])/i', $text, $m) === 1) {
            return (float) $m[1];
        }
        return null;
    }

    public static function inductance(string $text): ?float
    {
        // 1UH / 100NH / 4.7MH；排除 MHZ
        if (preg_match('/(?<![0-9A-Z])([0-9]+(?:\.[0-9]+)?)\s*([NU]|µ|M)?\s*H(?![A-Z])/i', $text, $m) === 1) {
            if (preg_match('/\d\s*' . preg_quote((string) ($m[2] ?? ''), '/') . 'HZ/i', $text) === 1) {
                return null;
            }
            return self::scaled((float) $m[1], $m[2] ?? '');
        }
        return null;
    }

    public static function impedance(string $text, ?float &$freq = null): ?float
    {
        $freq = null;
        if (preg_match('/(?<![0-9A-Z])([0-9]+(?:\.[0-9]+)?)\s*(?:OHM|Ω)\s*\/\s*([0-9]+(?:\.[0-9]+)?)\s*(M|G)?\s*HZ/i', $text, $m) === 1) {
            $freq = self::scaled((float) $m[2], $m[3] ?? '');
            return (float) $m[1];
        }
        return null;
    }

    public static function frequency(string $text): ?float
    {
        if (preg_match('/(?<![0-9A-Z])([0-9]+(?:\.[0-9]+)?)\s*(K|M|G)?\s*HZ(?![A-Z])/i', $text, $m) === 1) {
            return self::scaled((float) $m[1], $m[2] ?? '');
        }
        return null;
    }

    public static function temp(string $text): ?float
    {
        // 温区 -40°C ~ +105°C 取上限（“耐温”语义），避免抓到下限
        if (preg_match_all('/(?<![0-9])([-+]?[0-9]{2,3})\s*(?:°\s*C|℃|DEG\s*C)/iu', $text, $all) > 0) {
            $vals = array_map(static fn ($v): float => (float) $v, $all[1]);
            return $vals === [] ? null : max($vals);
        }
        if (preg_match('/-?[0-9]{2}\s*[~\-+]\s*([0-9]{2,3})\s*(?:C\b|℃)/u', $text, $m) === 1) {
            return (float) $m[1];
        }
        return null;
    }

    public static function percent(string $text): ?float
    {
        if (preg_match('/(?<![0-9.])([0-9]+(?:\.[0-9]+)?)\s*%/', $text, $m) === 1) {
            return (float) $m[1];
        }
        if (preg_match('/\+?\-?\s*([0-9]+(?:\.[0-9]+)?)\s*PPM/i', $text, $m) === 1) {
            return null; // ppm 单独字段，不当百分比
        }
        return null;
    }

    // ---------------------------------------------------------------- 结构

    public static function pitch(string $text): ?float
    {
        if (preg_match('/(?<![0-9.])([0-9]+(?:\.[0-9]+))\s*MM(?![A-Z])/i', $text, $m) === 1) {
            return (float) $m[1];
        }
        foreach (['0.5', '0.8', '1.0', '1.25', '1.27', '1.5', '2.0', '2.54', '3.96'] as $std) {
            if (preg_match('/(?<![0-9.])' . preg_quote($std, '/') . '(?![0-9])/', $text) === 1) {
                return (float) $std;
            }
        }
        return null;
    }

    public static function pins(string $text, ?string $footprint = null): ?int
    {
        // HEADER 2X3P => 6
        if (preg_match('/([0-9]+)\s*[X*]\s*([0-9]+)\s*P(?![A-Z])/i', $text, $m) === 1) {
            return (int) $m[1] * (int) $m[2];
        }
        // 4Pin / 8 Pins / 16PIN
        if (preg_match('/(?<![0-9])([0-9]{1,3})\s*PINS?(?![A-Z])/i', $text, $m) === 1) {
            return (int) $m[1];
        }
        if (preg_match('/(?<![0-9X*])([0-9]{1,3})\s*P(?![A-Z0-9])/i', $text, $m) === 1) {
            return (int) $m[1];
        }
        if (preg_match('/SOCKET\s*([0-9]{3,4})/i', $text, $m) === 1) {
            return (int) $m[1];
        }
        if ($footprint !== null) {
            $fp = strtoupper($footprint);
            if (preg_match('/^SC70-([0-9]{1,2})$/', $fp, $m) === 1) {
                return (int) $m[1];
            }
            if (preg_match('/^(SOT|SOD)-([0-9]{1,3})$/', $fp, $m) === 1) {
                $n = (int) $m[2];
                return ($n >= 2 && $n <= 8) ? $n : null;
            }
            if (preg_match('/^([A-Z]{2,6})([0-9]{1,4})$/', $fp, $m) === 1) {
                // 只有“族+引脚数”的封装才能反推 Pin 数；0402/DFN1006 这类尺寸码不参与
                $pinFamilies = ['SOIC', 'SOP', 'SSOP', 'TSSOP', 'MSOP', 'QSOP', 'HSOP', 'QFN', 'VQFN', 'BGA', 'QFP', 'LQFP', 'TQFP', 'PLCC', 'DIP', 'SIP', 'PGA'];
                $n = (int) $m[2];
                if (in_array($m[1], $pinFamilies, true) && $n >= 3 && $n <= 2000) {
                    return $n;
                }
            }
        }
        return null;
    }

    public static function awg(string $text): ?int
    {
        if (preg_match('/([0-9]{1,2})\s*AWG/i', $text, $m) === 1) {
            return (int) $m[1];
        }
        return null;
    }

    public static function cores(string $text): ?int
    {
        if (preg_match('/([0-9]{1,2})\s*(?:芯|CORE|CORES)/iu', $text, $m) === 1) {
            return (int) $m[1];
        }
        return null;
    }

    public static function length(string $text): ?float
    {
        if (preg_match('/([0-9]+(?:\.[0-9]+)?)\s*MM\s*(?:长|L\b|LENGTH)/iu', $text, $m) === 1) {
            return (float) $m[1];
        }
        if (preg_match('/L\s*=\s*([0-9]+(?:\.[0-9]+)?)\s*MM/i', $text, $m) === 1) {
            return (float) $m[1];
        }
        return null;
    }

    public static function capacity(string $text): ?float
    {
        // 512M*32 / 128K*8 / 256Mb / 32M*16
        if (preg_match('/([0-9]+(?:\.[0-9]+)?)\s*([KMG])\s*[*X]\s*([0-9]+)/i', $text, $m) === 1) {
            return self::scaled((float) $m[1], $m[2]) * (float) $m[3];
        }
        if (preg_match('/([0-9]+(?:\.[0-9]+)?)\s*([KMG])\s*B(?![A-Z])/i', $text, $m) === 1) {
            return self::scaled((float) $m[1], $m[2]);
        }
        return null;
    }

    public static function rdsOn(string $text): ?float
    {
        if (preg_match('/RDS\s*\(?ON\)?\s*[:=]?\s*([0-9]+(?:\.[0-9]+)?)\s*(M)?\s*(?:OHM|Ω)/i', $text, $m) === 1) {
            $v = (float) $m[1];
            return strtoupper($m[2] ?? '') === 'M' ? $v / 1000 : $v;
        }
        return null;
    }

    public static function isolation(string $text): ?float
    {
        if (preg_match('/([0-9]+(?:\.[0-9]+)?)\s*K\s*V\s*(?:RMS)?/i', $text, $m) === 1) {
            return (float) $m[1];
        }
        return null;
    }

    public static function brightness(string $text): ?float
    {
        if (preg_match('/([0-9]+)\s*(?:NIT|CD\/M2)/i', $text, $m) === 1) {
            return (float) $m[1];
        }
        return null;
    }

    public static function screenInch(string $text): ?float
    {
        if (preg_match('/([0-9]+(?:\.[0-9]+)?)\s*(?:寸|INCH|")/iu', $text, $m) === 1) {
            return (float) $m[1];
        }
        return null;
    }

    public static function resolution(string $text): ?string
    {
        if (preg_match('/([0-9]{3,4})\s*[*X]\s*([0-9]{3,4})/', $text, $m) === 1) {
            return $m[1] . '×' . $m[2];
        }
        return null;
    }

    // ---------------------------------------------------------------- 工具

    private static function scaled(float $v, string $prefix): float
    {
        $p = $prefix === '' ? 1.0 : (self::PREFIX[$prefix] ?? self::PREFIX[strtolower($prefix)] ?? 1.0);
        return $v * $p;
    }

    private static function str(mixed $v): string
    {
        return is_scalar($v) ? trim((string) $v) : '';
    }
}

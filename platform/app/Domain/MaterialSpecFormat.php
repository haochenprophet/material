<?php
declare(strict_types=1);

/**
 * 规格展示格式化：把归一后的数值变成工程/采购一眼能读的标签。
 * 例：4700Ω → "4.7kΩ"；0.25W → "1/4W"；1e-7F → "100nF"。
 */
final class MaterialSpecFormat
{
    /** @var array<string,string> 规格 key → 中文单位标签 */
    private const LABEL = [
        'resistance' => '阻值', 'capacitance' => '容值', 'inductance' => '电感量', 'impedance' => '阻抗',
        'voltage' => '耐压', 'current' => '电流', 'power' => '功率', 'tolerance' => '精度',
        'temp' => '温度', 'pitch' => '间距', 'pins' => '引脚', 'frequency' => '频率', 'capacity' => '容量',
        'footprint' => '封装', 'mount' => '贴装', 'subcategory' => '类型', 'rds' => '导通电阻',
        'awg' => '线规', 'cores' => '芯数', 'length' => '长度', 'size' => '尺寸', 'resolution' => '分辨率',
        'dielectric' => '介质',
    ];

    public static function label(string $key): string
    {
        return self::LABEL[$key] ?? $key;
    }

    /** 把 metric 数值格式化；未知 metric 原样返回 */
    public static function metric(string $metric, float|int|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (is_string($value)) {
            return $value;
        }
        $v = (float) $value;
        return match ($metric) {
            'resistance_ohm' => self::ohm($v),
            'capacitance_f' => self::farad($v),
            'inductance_h' => self::henry($v),
            'impedance_ohm' => self::ohm($v) . '@100MHz',
            'voltage_v' => self::trim($v) . 'V',
            'current_a' => self::amp($v),
            'power_w' => self::watt($v),
            'tolerance_pct' => '±' . self::trim($v) . '%',
            'temp_max_c' => self::trim($v) . '℃',
            'pitch_mm' => self::trim($v) . 'mm',
            'length_mm' => self::trim($v) . 'mm',
            'pins' => (int) $v . 'P',
            'frequency_hz' => self::hertz($v),
            'capacity' => self::bits($v),
            'rds_on_ohm' => self::ohm($v),
            'awg' => (int) $v . 'AWG',
            'size_inch' => self::trim($v) . '"',
            'price' => '¥' . self::trim($v),
            'lead_time_days' => (int) $v . ' 天',
            'quantity' => self::qty($v),
            'moq' => 'MOQ ' . self::qty($v),
            default => self::trim($v),
        };
    }

    public static function ohm(float $v): string
    {
        if ($v >= 1e6) {
            return self::trim($v / 1e6) . 'MΩ';
        }
        if ($v >= 1e3) {
            return self::trim($v / 1e3) . 'kΩ';
        }
        if ($v < 1 && $v > 0) {
            return self::trim($v * 1000) . 'mΩ';
        }
        return self::trim($v) . 'Ω';
    }

    public static function farad(float $v): string
    {
        if ($v >= 1e-6) {
            return self::trim($v * 1e6) . 'µF';
        }
        if ($v >= 1e-9) {
            return self::trim($v * 1e9) . 'nF';
        }
        return self::trim($v * 1e12) . 'pF';
    }

    public static function henry(float $v): string
    {
        if ($v >= 1e-3) {
            return self::trim($v * 1e3) . 'mH';
        }
        if ($v >= 1e-6) {
            return self::trim($v * 1e6) . 'µH';
        }
        return self::trim($v * 1e9) . 'nH';
    }

    public static function amp(float $v): string
    {
        if ($v >= 1) {
            return self::trim($v) . 'A';
        }
        return self::trim($v * 1000) . 'mA';
    }

    public static function watt(float $v): string
    {
        return match (true) {
            abs($v - 0.0625) < 1e-9 => '1/16W',
            abs($v - 0.1) < 1e-9 => '1/10W',
            abs($v - 0.125) < 1e-9 => '1/8W',
            abs($v - 0.25) < 1e-9 => '1/4W',
            abs($v - 0.5) < 1e-9 => '1/2W',
            $v >= 1 => self::trim($v) . 'W',
            default => self::trim($v) . 'W',
        };
    }

    public static function hertz(float $v): string
    {
        if ($v >= 1e9) {
            return self::trim($v / 1e9) . 'GHz';
        }
        if ($v >= 1e6) {
            return self::trim($v / 1e6) . 'MHz';
        }
        if ($v >= 1e3) {
            return self::trim($v / 1e3) . 'kHz';
        }
        return self::trim($v) . 'Hz';
    }

    public static function bits(float $v): string
    {
        if ($v >= 1e9) {
            return self::trim($v / 1e9) . 'Gb';
        }
        if ($v >= 1e6) {
            return self::trim($v / 1e6) . 'Mb';
        }
        if ($v >= 1e3) {
            return self::trim($v / 1e3) . 'Kb';
        }
        return self::trim($v) . 'b';
    }

    public static function qty(float $v): string
    {
        if ($v >= 10000) {
            return self::trim($v / 10000) . '万';
        }
        return self::trim($v);
    }

    public static function trim(float $v): string
    {
        if (abs($v - round($v)) < 1e-9) {
            return (string) (int) round($v);
        }
        $s = rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.');
        return $s === '' ? '0' : $s;
    }
}

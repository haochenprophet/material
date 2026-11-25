<?php
declare(strict_types=1);

/**
 * Greatwall CIS legacy Part Type / 关键词 → 13 品类与子类。
 */
final class LegacyPartClassifier
{
    /** @return array<string, string> */
    public static function typeMap(): array
    {
        return [
            '01CPU' => 'cpu', '02CHIPSET' => 'chipset', '03MEMORY_IC' => 'memory',
            '04SYSTEM_COMPONENT' => 'system', '05PROGRAMMABLE_IC' => 'programmable',
            '06IC' => 'ic', '07DISCRETE' => 'discrete', '09INDUCTOR' => 'inductor',
            '0CCOMMUNCATION' => 'communication', '10RESISTOR' => 'resistor',
            '11CAPACITOR' => 'capacitor', '12CONNECTOR' => 'connector', '13MECHANICAL' => 'mechanical',
        ];
    }

    public static function category(string $partType): string
    {
        return self::typeMap()[strtoupper(trim($partType))] ?? 'ic';
    }

    public static function subcategory(string $category, string $text): string
    {
        $t = strtoupper($text);
        return match ($category) {
            'resistor' => preg_match('/\b(VR|POT|TRIMMER|POTENTIOMETER)\b/', $t) ? 'potentiometer' : (preg_match('/THERMISTOR|NTC|PTC/', $t) ? 'thermistor' : (preg_match('/NETWORK|ARRAY/', $t) ? 'network' : (preg_match('/SHUNT|CURRENT SENSE/', $t) ? 'shunt' : (preg_match('/DIP|AXIAL|THROUGH/', $t) ? 'through_hole' : 'chip_resistor')))),
            'capacitor' => preg_match('/CAP\s*EL|ELECTROLYTIC|ALUMIN/', $t) ? 'aluminum' : (preg_match('/TANT|POSCAP|POLYMER/', $t) ? 'tantalum' : (preg_match('/FILM|MKP|MKT/', $t) ? 'film' : (preg_match('/SUPERCAP|EDLC/', $t) ? 'supercap' : (preg_match('/SAFETY|X2|Y2/', $t) ? 'safety' : 'mlcc')))),
            'inductor' => preg_match('/FERRITE\s*BEAD|\bBEAD\b/', $t) ? 'ferrite' : (preg_match('/TRANSFORMER/', $t) ? 'transformer' : (preg_match('/COMMON\s*MODE/', $t) ? 'common_mode' : (preg_match('/POWER/', $t) ? 'power' : 'chip_inductor'))),
            'connector' => preg_match('/SOCKET|PGA|BGA/', $t) ? 'ic_socket' : (preg_match('/BOARD\s*TO\s*BOARD|BTB/', $t) ? 'board_to_board' : (preg_match('/WAFER|HOUSING|WIRE\s*TO/', $t) ? 'wire_to_board' : (preg_match('/PIN\s*HEADER|HEADER/', $t) ? 'header' : (preg_match('/TERMINAL/', $t) ? 'terminal' : (preg_match('/USB/', $t) ? 'usb' : (preg_match('/RF|COAX|SMA/', $t) ? 'rf' : (preg_match('/FPC|FFC/', $t) ? 'fpc' : 'other'))))))),
            'discrete' => preg_match('/TVS|ESD/', $t) ? 'tvs' : (preg_match('/MOSFET|\bMOS\b/', $t) ? 'mosfet' : (preg_match('/IGBT/', $t) ? 'igbt' : (preg_match('/THYRISTOR|SCR|TRIAC/', $t) ? 'thyristor' : (preg_match('/DIODE|RECTIFIER|SCHOTTKY|ZENER/', $t) ? 'diode' : (preg_match('/TRANSISTOR|BJT/', $t) ? 'bjt' : 'other'))))),
            'ic' => preg_match('/POWER|PMIC|LDO|REGULATOR|DC-DC|CHARGER/', $t) ? 'pmic' : (preg_match('/OPAMP|OP\s*AMP|AMPLIFIER|COMPARATOR/', $t) ? 'amplifier' : (preg_match('/LOGIC|GATE|FLIP/', $t) ? 'logic' : (preg_match('/USB|UART|RS232|RS485|I2C|SPI|HDMI|INTERFACE|CAN|ETH/', $t) ? 'interface' : (preg_match('/RTC|CLOCK|OSC|CRYSTAL|TIMING/', $t) ? 'clock' : (preg_match('/DRIVER/', $t) ? 'driver' : (preg_match('/AUDIO|AMP/', $t) ? 'audio' : (preg_match('/RF|WIFI|BLUETOOTH/', $t) ? 'rf' : (preg_match('/SENSOR/', $t) ? 'sensor' : 'general_ic')))))))),
            'cpu' => preg_match('/XEON|SERVER/', $t) ? 'server' : (preg_match('/ATOM|CORE|PENWELL|IVY|HASWELL|BAY|Z37|MOBILE|BGA/', $t) ? 'mobile' : 'embedded'),
            'chipset' => preg_match('/PMIC|POWER/', $t) ? 'pmic' : (preg_match('/CLOCK|RTC/', $t) ? 'clock' : (preg_match('/USB|INTERFACE/', $t) ? 'interface' : 'chipset')),
            'memory' => preg_match('/DDR|SDRAM|DRAM|LPDDR/', $t) ? 'dram' : (preg_match('/NAND|FLASH/', $t) ? 'flash' : (preg_match('/EEPROM/', $t) ? 'eeprom' : (preg_match('/SRAM/', $t) ? 'sram' : 'memory'))),
            'programmable' => preg_match('/EEPROM/', $t) ? 'eeprom' : (preg_match('/FPGA/', $t) ? 'fpga' : (preg_match('/CPLD/', $t) ? 'cpld' : (preg_match('/MCU|MICRO/', $t) ? 'mcu' : 'programmable'))),
            'communication' => preg_match('/WIFI|WLAN|802\.11/', $t) ? 'wifi' : (preg_match('/BLUETOOTH|\bBT\b/', $t) ? 'bluetooth' : (preg_match('/LTE|GSM|3G|4G|5G|CELL/', $t) ? 'cellular' : (preg_match('/GPS|GNSS/', $t) ? 'gps' : (preg_match('/NFC/', $t) ? 'nfc' : 'communication')))),
            'system' => preg_match('/VIBRAT/', $t) ? 'vibrator' : (preg_match('/BUZZER|SPEAKER/', $t) ? 'buzzer' : (preg_match('/FAN/', $t) ? 'fan' : (preg_match('/BATTERY/', $t) ? 'battery' : (preg_match('/ANTENNA/', $t) ? 'antenna' : 'module')))),
            'mechanical' => preg_match('/\bNUT\b/', $t) ? 'nut' : (preg_match('/\bSCREW\b/', $t) ? 'screw' : (preg_match('/STANDOFF|SPACER/', $t) ? 'standoff' : (preg_match('/HEATSINK|COOLER/', $t) ? 'heatsink' : (preg_match('/SHIELD/', $t) ? 'shield' : 'mechanical')))),
            'optoelectronics' => preg_match('/LED\s*DRIVER/', $t) ? 'led_driver' : (preg_match('/OPTO|COUPLER|PHOTOCOUPLER/', $t) ? 'optocoupler' : (preg_match('/PHOTO\s*SENSOR|LIGHT\s*SENSOR|PHOTODIODE|PHOTOTRANS/', $t) ? 'photo_sensor' : (preg_match('/LASER/', $t) ? 'laser' : (preg_match('/DISPLAY|LCD|OLED|SEGMENT/', $t) ? 'display' : (preg_match('/\bLED\b/', $t) ? 'led' : 'other'))))),
            default => 'other',
        };
    }
}

<?php
declare(strict_types=1);
/**
 * 全站搜索同义词（运营可维护）。
 * 结构：核心词 => 同义词数组；大小写不敏感，逐词匹配。
 */
return [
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

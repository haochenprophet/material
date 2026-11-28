<?php
declare(strict_types=1);

/**
 * 自动生成的找料策略（bin/spec-finder-train.php）。
 * 只放“学出来的参数”，运行时不依赖训练脚本。
 */
return array (
  'meta' => 
  array (
    'generated_at' => '2026-11-28T22:27:01+08:00',
    'rounds' => 1200,
    'seed' => 20261128,
    'baseline' => 
    array (
      'reward' => 0.64153,
      'success' => 0.75,
      'steps' => 2.111,
      'top1' => 0.6056,
      'unreachable' => 0.25,
      'n' => 480,
    ),
    'best' => 
    array (
      'reward' => 0.70976,
      'success' => 0.75,
      'steps' => 1.073,
      'top1' => 0.8056,
      'unreachable' => 0.25,
      'n' => 480,
    ),
    'improvement' => 10.6,
    'knobs' => 
    array (
      'query' => true,
      'chips' => 3,
      'visible' => 4,
      'order' => 'gain',
      'rank' => 'persona',
    ),
  ),
  'query' => true,
  'chips' => 3,
  'visible' => 4,
  'rank' => 'persona',
  'spec_order' => 
  array (
    'resistor' => 
    array (
      0 => 'resistance',
      1 => 'tolerance',
      2 => 'power',
      3 => 'footprint',
      4 => 'subcategory',
    ),
    'capacitor' => 
    array (
      0 => 'capacitance',
      1 => 'tolerance',
      2 => 'voltage',
      3 => 'dielectric',
      4 => 'footprint',
    ),
    'inductor' => 
    array (
      0 => 'impedance',
      1 => 'current',
      2 => 'inductance',
      3 => 'footprint',
      4 => 'subcategory',
    ),
    'connector' => 
    array (
      0 => 'pitch',
      1 => 'pins',
      2 => 'footprint',
      3 => 'mount',
      4 => 'subcategory',
    ),
    'discrete' => 
    array (
      0 => 'voltage',
      1 => 'current',
      2 => 'rds',
      3 => 'subcategory',
      4 => 'footprint',
    ),
    'ic' => 
    array (
      0 => 'voltage',
      1 => 'pins',
      2 => 'subcategory',
      3 => 'footprint',
    ),
    'cpu' => 
    array (
      0 => 'pins',
      1 => 'subcategory',
      2 => 'footprint',
      3 => 'subcategory',
    ),
    'chipset' => 
    array (
      0 => 'voltage',
      1 => 'subcategory',
      2 => 'footprint',
    ),
    'memory' => 
    array (
      0 => 'capacity',
      1 => 'voltage',
      2 => 'subcategory',
      3 => 'footprint',
    ),
    'programmable' => 
    array (
      0 => 'pins',
      1 => 'capacity',
      2 => 'subcategory',
      3 => 'footprint',
    ),
    'communication' => 
    array (
      0 => 'frequency',
      1 => 'subcategory',
      2 => 'footprint',
      3 => 'mount',
    ),
    'system' => 
    array (
      0 => 'current',
      1 => 'voltage',
      2 => 'subcategory',
      3 => 'footprint',
    ),
    'mechanical' => 
    array (
      0 => 'length',
      1 => 'pitch',
      2 => 'subcategory',
      3 => 'footprint',
    ),
    'optoelectronics' => 
    array (
      0 => 'voltage',
      1 => 'current',
      2 => 'subcategory',
      3 => 'footprint',
    ),
    'mobile-parts' => 
    array (
      0 => 'voltage',
      1 => 'pins',
      2 => 'subcategory',
      3 => 'footprint',
    ),
    'automotive' => 
    array (
      0 => 'voltage',
      1 => 'current',
      2 => 'temp',
      3 => 'subcategory',
      4 => 'footprint',
    ),
    'robotics' => 
    array (
      0 => 'voltage',
      1 => 'current',
      2 => 'pins',
      3 => 'subcategory',
    ),
    'home-appliances' => 
    array (
      0 => 'voltage',
      1 => 'current',
      2 => 'subcategory',
      3 => 'footprint',
    ),
    'iot' => 
    array (
      0 => 'frequency',
      1 => 'voltage',
      2 => 'subcategory',
      3 => 'footprint',
    ),
    'power-battery' => 
    array (
      0 => 'voltage',
      1 => 'current',
      2 => 'subcategory',
      3 => 'footprint',
    ),
    'sensors' => 
    array (
      0 => 'voltage',
      1 => 'pins',
      2 => 'subcategory',
      3 => 'footprint',
    ),
    'display-touch' => 
    array (
      0 => 'size',
      1 => 'pins',
      2 => 'subcategory',
      3 => 'resolution',
    ),
    'rf-antenna' => 
    array (
      0 => 'frequency',
      1 => 'subcategory',
      2 => 'footprint',
    ),
    'cable-wire' => 
    array (
      0 => 'cores',
      1 => 'length',
      2 => 'awg',
      3 => 'subcategory',
    ),
  ),
);

<?php
declare(strict_types=1);

/**
 * 自动生成的找料策略（bin/spec-finder-train.php）。
 * 只放“学出来的参数”，运行时不依赖训练脚本。
 */
return array (
  'meta' => 
  array (
    'generated_at' => '2026-11-28T22:11:13+08:00',
    'rounds' => 60,
    'seed' => 7,
    'baseline' => 
    array (
      'reward' => 0.49613,
      'success' => 0.5352,
      'steps' => 1.057,
      'top1' => 0.8114,
      'unreachable' => 0.4648,
      'n' => 426,
    ),
    'best' => 
    array (
      'reward' => 0.49574,
      'success' => 0.5352,
      'steps' => 1.11,
      'top1' => 0.9035,
      'unreachable' => 0.4648,
      'n' => 426,
    ),
    'improvement' => -0.1,
    'knobs' => 
    array (
      'query' => true,
      'chips' => 2,
      'visible' => 8,
      'order' => 'gain',
      'rank' => 'price',
    ),
  ),
  'query' => true,
  'chips' => 2,
  'visible' => 8,
  'rank' => 'price',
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
      1 => 'voltage',
      2 => 'tolerance',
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
      0 => 'pins',
      1 => 'pitch',
      2 => 'footprint',
      3 => 'mount',
      4 => 'subcategory',
    ),
    'discrete' => 
    array (
      0 => 'subcategory',
      1 => 'voltage',
      2 => 'current',
      3 => 'rds',
      4 => 'footprint',
    ),
    'ic' => 
    array (
      0 => 'pins',
      1 => 'subcategory',
      2 => 'footprint',
      3 => 'voltage',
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
      0 => 'subcategory',
      1 => 'footprint',
      2 => 'voltage',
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
      1 => 'subcategory',
      2 => 'capacity',
      3 => 'footprint',
    ),
    'communication' => 
    array (
      0 => 'subcategory',
      1 => 'frequency',
      2 => 'footprint',
      3 => 'mount',
    ),
    'system' => 
    array (
      0 => 'subcategory',
      1 => 'voltage',
      2 => 'current',
      3 => 'footprint',
    ),
    'mechanical' => 
    array (
      0 => 'subcategory',
      1 => 'pitch',
      2 => 'length',
      3 => 'footprint',
    ),
    'optoelectronics' => 
    array (
      0 => 'subcategory',
      1 => 'voltage',
      2 => 'current',
      3 => 'footprint',
    ),
    'mobile-parts' => 
    array (
      0 => 'pins',
      1 => 'subcategory',
      2 => 'footprint',
      3 => 'voltage',
    ),
    'automotive' => 
    array (
      0 => 'subcategory',
      1 => 'voltage',
      2 => 'current',
      3 => 'temp',
      4 => 'footprint',
    ),
    'robotics' => 
    array (
      0 => 'pins',
      1 => 'subcategory',
      2 => 'voltage',
      3 => 'current',
    ),
    'home-appliances' => 
    array (
      0 => 'subcategory',
      1 => 'voltage',
      2 => 'current',
      3 => 'footprint',
    ),
    'iot' => 
    array (
      0 => 'subcategory',
      1 => 'frequency',
      2 => 'voltage',
      3 => 'footprint',
    ),
    'power-battery' => 
    array (
      0 => 'subcategory',
      1 => 'voltage',
      2 => 'current',
      3 => 'footprint',
    ),
    'sensors' => 
    array (
      0 => 'subcategory',
      1 => 'voltage',
      2 => 'footprint',
      3 => 'pins',
    ),
    'display-touch' => 
    array (
      0 => 'pins',
      1 => 'subcategory',
      2 => 'size',
      3 => 'resolution',
    ),
    'rf-antenna' => 
    array (
      0 => 'subcategory',
      1 => 'frequency',
      2 => 'footprint',
    ),
    'cable-wire' => 
    array (
      0 => 'subcategory',
      1 => 'awg',
      2 => 'cores',
      3 => 'length',
    ),
  ),
);

<?php
declare(strict_types=1);

/** Pricing A/B experiment: conversion, revenue per visitor, significance and winner. */
final class PricingExperimentEngine
{
    /** @return array{variants:array<string,array{visitors:int,conversions:int,conversion_rate:float,revenue:float,rpv:float}>,winner:string,lift:float,significant:bool,z:float} */
    public function evaluate(array $variants): array
    {
        if (count($variants) < 2) { throw new InvalidArgumentException('至少两个定价变体'); }
        $out = [];
        foreach ($variants as $name => $v) {
            $visitors = (int) ($v['visitors'] ?? 0);
            $conversions = (int) ($v['conversions'] ?? 0);
            $revenue = (float) ($v['revenue'] ?? 0);
            if ($visitors < 1 || $conversions < 0 || $conversions > $visitors || $revenue < 0) { throw new InvalidArgumentException('实验数据非法'); }
            $cr = $conversions / $visitors;
            $out[(string) $name] = ['visitors' => $visitors, 'conversions' => $conversions, 'conversion_rate' => round($cr, 4), 'revenue' => round($revenue, 2), 'rpv' => round($revenue / $visitors, 4)];
        }
        uasort($out, static fn(array $a, array $b): int => $b['rpv'] <=> $a['rpv']);
        $names = array_keys($out);
        $winner = (string) $names[0];
        $control = (string) $names[array_key_last($names)];
        $a = $out[$winner]; $b = $out[$control];
        $p1 = $a['conversion_rate']; $p2 = $b['conversion_rate'];
        $pool = ($a['conversions'] + $b['conversions']) / max(1, $a['visitors'] + $b['visitors']);
        $se = sqrt(max(1e-9, $pool * (1 - $pool) * (1 / $a['visitors'] + 1 / $b['visitors'])));
        $z = round(($p1 - $p2) / $se, 3);
        $lift = $b['rpv'] > 0 ? round(($a['rpv'] - $b['rpv']) / $b['rpv'], 4) : 0.0;
        return ['variants' => $out, 'winner' => $winner, 'control' => $control, 'lift' => $lift, 'z' => $z, 'significant' => abs($z) >= 1.96];
    }
}

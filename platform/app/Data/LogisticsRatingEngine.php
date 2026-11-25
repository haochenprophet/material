<?php
declare(strict_types=1);

/** Logistics rating: volumetric weight, zone rates, fuel, SLA and tracking state machine. */
final class LogisticsRatingEngine
{
    /** @param array<string,array{zones:array<string,float>,min:float,fuel_rate:float,sla_days:int,healthy?:bool}> $carriers */
    public function __construct(private readonly array $carriers)
    {
        if ($carriers === []) { throw new InvalidArgumentException('承运商为空'); }
    }

    /** @return array<int,array{carrier:string,fee:float,sla_days:int}> */
    public function quote(float $weightKg, float $length, float $width, float $height, string $zone): array
    {
        if ($weightKg <= 0 || $length <= 0 || $width <= 0 || $height <= 0) { throw new InvalidArgumentException('重量/尺寸非法'); }
        $volumetric = $length * $width * $height / 6000;
        $chargeable = max($weightKg, $volumetric);
        $out = [];
        foreach ($this->carriers as $name => $c) {
            if (($c['healthy'] ?? true) !== true) { continue; }
            if (!isset($c['zones'][$zone])) { continue; }
            $fee = (float) $c['zones'][$zone] * $chargeable + (float) ($c['min'] ?? 0);
            $fee *= 1 + (float) ($c['fuel_rate'] ?? 0);
            if ($fee < 0) { throw new InvalidArgumentException('费率非法'); }
            $out[] = ['carrier' => (string) $name, 'fee' => round($fee, 2), 'sla_days' => (int) ($c['sla_days'] ?? 3)];
        }
        usort($out, static fn(array $a, array $b): int => $a['fee'] <=> $b['fee'] ?: $a['sla_days'] <=> $b['sla_days']);
        return $out;
    }

    public function fastest(float $weightKg, float $length, float $width, float $height, string $zone): array
    {
        $quotes = $this->quote($weightKg, $length, $width, $height, $zone);
        if ($quotes === []) { throw new RuntimeException('无可用承运商'); }
        usort($quotes, static fn(array $a, array $b): int => $a['sla_days'] <=> $b['sla_days'] ?: $a['fee'] <=> $b['fee']);
        return $quotes[0];
    }

    public function trackStatus(string $status, string $event): array
    {
        $allowed = [
            'created' => ['picked_up', 'cancelled'],
            'picked_up' => ['in_transit', 'exception'],
            'in_transit' => ['out_for_delivery', 'exception', 'returned'],
            'out_for_delivery' => ['delivered', 'exception'],
            'exception' => ['in_transit', 'returned', 'cancelled'],
            'returned' => ['received'],
            'delivered' => [], 'received' => [], 'cancelled' => [],
        ];
        if (!isset($allowed[$status])) { throw new InvalidArgumentException('未知物流状态'); }
        if (!in_array($event, $allowed[$status], true)) { throw new RuntimeException('非法状态流转'); }
        return ['from' => $status, 'to' => $event, 'at' => date('c')];
    }
}

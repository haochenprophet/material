<?php
declare(strict_types=1);

/** Landed cost / total cost of ownership calculator. */
final class CostModel
{
    /** @param array<string,float> $components @return array<string,mixed> */
    public function landedCost(float $unitPrice, float $qty, array $components = [], float $fxRate = 1.0): array
    {
        if ($unitPrice < 0 || $qty <= 0 || $fxRate <= 0) { throw new InvalidArgumentException('价格/数量/汇率非法'); }
        $base = $unitPrice * $qty * $fxRate;
        $allowed = ['freight', 'duty', 'tax', 'handling', 'insurance', 'other'];
        $extra = [];
        foreach ($components as $k => $v) {
            if (!in_array($k, $allowed, true)) { throw new InvalidArgumentException('成本项非法: ' . $k); }
            if (!is_numeric($v) || $v < 0) { throw new InvalidArgumentException('成本金额非法'); }
            $extra[$k] = (float) $v;
        }
        $total = $base + array_sum($extra);
        return ['base' => round($base, 4), 'components' => $extra, 'total' => round($total, 4), 'unit_landed' => round($total / $qty, 4), 'fx_rate' => $fxRate];
    }

    /** @param array<string,float> $annual */
    public function tco(array $annual, int $years = 3): array
    {
        if ($years < 1 || $years > 20) { throw new InvalidArgumentException('年限 1–20'); }
        $sum = 0.0;
        foreach ($annual as $k => $v) {
            if (!is_numeric($v) || $v < 0) { throw new InvalidArgumentException('TCO 金额非法'); }
            $sum += (float) $v;
        }
        return ['annual' => round($sum, 2), 'years' => $years, 'total' => round($sum * $years, 2), 'per_year' => round($sum, 2)];
    }

    public function margin(float $revenue, float $cost): array
    {
        if ($revenue < 0 || $cost < 0) { throw new InvalidArgumentException('收入/成本非法'); }
        $profit = $revenue - $cost;
        return ['profit' => round($profit, 4), 'margin' => $revenue > 0 ? round($profit / $revenue, 4) : 0.0, 'markup' => $cost > 0 ? round($profit / $cost, 4) : 0.0];
    }
}

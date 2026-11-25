<?php
declare(strict_types=1);

/** Inventory quantity/price/cost forecasting + replenishment recommendation. */
final class InventoryForecastEngine
{
    /** @param array<int,float> $usage @param array<int,float> $prices @param array<int,float> $costs */
    public function forecast(array $usage, array $prices, array $costs, float $stock, int $leadDays = 30, int $safetyDays = 14, array $horizons = [7, 30, 90, 180, 365]): array
    {
        if ($stock < 0 || $leadDays < 0 || $safetyDays < 0 || $horizons === []) { throw new InvalidArgumentException('预测参数非法'); }
        $avgDemand = $this->avg($usage);
        $demandSlope = $this->slope($usage);
        $priceSlope = $this->slope($prices);
        $costSlope = $this->slope($costs);
        $priceNow = $prices !== [] ? (float) end($prices) : 0.0;
        $costNow = $costs !== [] ? (float) end($costs) : 0.0;
        $coverageDays = $avgDemand > 0 ? $stock / $avgDemand : ($stock > 0 ? 3650.0 : 0.0);
        $rows = [];
        foreach ($horizons as $h) {
            $h = (int) $h;
            if ($h < 1 || $h > 3650) { throw new InvalidArgumentException('horizon 非法'); }
            $demand = max(0.0, $avgDemand * $h + 0.5 * $demandSlope * $h * $h);
            $qty = $stock - $demand;
            $price = max(0.0, $priceNow + $priceSlope * $h);
            $cost = max(0.0, $costNow + $costSlope * $h);
            $recommend = '维持';
            $orderQty = 0.0;
            if ($qty < 0 || $coverageDays < $leadDays + $safetyDays) {
                $recommend = '补货';
                $orderQty = max(0.0, round($avgDemand * ($leadDays + $safetyDays) - $stock + $demand, 4));
            } elseif ($coverageDays > max(180, $h * 2)) { $recommend = '去库存'; }
            $rows[] = ['horizon_days' => $h, 'qty_forecast' => round($qty, 4), 'demand_forecast' => round($demand, 4), 'price_forecast' => round($price, 4), 'cost_forecast' => round($cost, 4), 'coverage_days' => round($coverageDays, 1), 'recommendation' => $recommend, 'order_qty' => $orderQty];
        }
        return ['stock' => round($stock, 4), 'avg_daily_demand' => round($avgDemand, 4), 'demand_slope' => round($demandSlope, 6), 'price_slope' => round($priceSlope, 6), 'cost_slope' => round($costSlope, 6), 'confidence' => $this->confidence($usage), 'horizons' => $rows];
    }

    private function avg(array $v): float
    {
        if ($v === []) { return 0.0; }
        $sum = 0.0; foreach ($v as $x) { $sum += (float) $x; }
        return $sum / count($v);
    }

    private function slope(array $v): float
    {
        $n = count($v);
        if ($n < 2) { return 0.0; }
        $xs = 0.0; $ys = 0.0; $xy = 0.0; $xx = 0.0;
        foreach (array_values($v) as $i => $y) { $x = $i + 1; $y = (float) $y; $xs += $x; $ys += $y; $xy += $x * $y; $xx += $x * $x; }
        $den = $n * $xx - $xs * $xs;
        return $den == 0.0 ? 0.0 : ($n * $xy - $xs * $ys) / $den;
    }

    private function confidence(array $usage): float
    {
        $n = count($usage);
        if ($n === 0) { return 0.0; }
        $avg = $this->avg($usage); $variance = 0.0;
        foreach ($usage as $x) { $variance += (($x - $avg) ** 2); }
        $variance /= $n;
        $cv = $avg > 0 ? sqrt($variance) / $avg : 1.0;
        return round(max(0.0, min(1.0, 0.5 * min(1.0, $n / 30) + 0.5 * max(0.0, 1 - $cv))), 4);
    }
}

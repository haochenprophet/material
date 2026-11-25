<?php
declare(strict_types=1);

/** Unified platform revenue: commission, service fee, subscription, leads, data products. */
final class RevenueEngine
{
    public function commission(float $gmv, float $rate, float $min = 0.0, ?float $max = null): float
    {
        if ($gmv < 0 || $rate < 0 || $rate > 1 || $min < 0) { throw new InvalidArgumentException('佣金参数非法'); }
        $fee = $gmv * $rate;
        if ($fee < $min) { $fee = $min; }
        if ($max !== null && $fee > $max) { $fee = $max; }
        return round($fee, 2);
    }

    public function serviceFee(float $gmv, float $rate = 0.0, float $fixed = 0.0): float
    {
        if ($gmv < 0 || $rate < 0 || $fixed < 0) { throw new InvalidArgumentException('服务费参数非法'); }
        return round($gmv * $rate + $fixed, 2);
    }

    public function subscription(string $cycle, float $monthlyPrice, int $seats = 1): float
    {
        if (!in_array($cycle, ['monthly', 'yearly'], true) || $monthlyPrice < 0 || $seats < 1) { throw new InvalidArgumentException('订阅参数非法'); }
        return round(($cycle === 'yearly' ? $monthlyPrice * 12 * 0.8 : $monthlyPrice) * $seats, 2);
    }

    public function leadFee(int $leads, float $unitPrice): float
    {
        if ($leads < 0 || $unitPrice < 0) { throw new InvalidArgumentException('线索计费参数非法'); }
        return round($leads * $unitPrice, 2);
    }

    /** @param array<int,array{type:string,amount:float}> $lines @return array{lines:array<int,array{type:string,amount:float}>,total:float} */
    public function statement(array $lines): array
    {
        $total = 0.0; $clean = [];
        foreach ($lines as $l) {
            $type = (string) ($l['type'] ?? '');
            $amount = (float) ($l['amount'] ?? 0);
            if ($type === '' || $amount < 0) { throw new InvalidArgumentException('账单行非法'); }
            $clean[] = ['type' => $type, 'amount' => round($amount, 2)];
            $total += $amount;
        }
        return ['lines' => $clean, 'total' => round($total, 2)];
    }
}

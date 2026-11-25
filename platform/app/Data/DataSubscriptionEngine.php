<?php
declare(strict_types=1);

/** Data subscription products: catalog, entitlements, API quota and overage billing. */
final class DataSubscriptionEngine
{
    /** @param array<string,array{name:string,monthly:float,included_calls:int,overage_per_1k:float,seats?:int}> $catalog */
    public function __construct(private readonly array $catalog)
    {
        if ($catalog === []) { throw new InvalidArgumentException('数据产品目录为空'); }
    }

    public function subscribe(string $product, string $cycle = 'monthly', int $seats = 1, int $months = 1): array
    {
        $p = $this->product($product);
        if (!in_array($cycle, ['monthly', 'yearly'], true) || $seats < 1 || $months < 1) { throw new InvalidArgumentException('订阅参数非法'); }
        $unit = (float) $p['monthly'];
        $price = $cycle === 'yearly' ? $unit * 12 * 0.8 * $months : $unit * $months;
        return ['product' => $product, 'cycle' => $cycle, 'seats' => $seats, 'months' => $months, 'price' => round($price * $seats, 2), 'included_calls' => (int) $p['included_calls'] * $months, 'entitled' => true];
    }

    public function usageBill(string $product, int $calls, int $months = 1): array
    {
        $p = $this->product($product);
        $included = max(0, (int) $p['included_calls'] * max(1, $months));
        $over = max(0, $calls - $included);
        $overage = round(ceil($over / 1000) * (float) $p['overage_per_1k'], 2);
        return ['calls' => $calls, 'included' => $included, 'overage_calls' => $over, 'overage_fee' => $overage, 'billable' => $overage > 0];
    }

    public function entitle(string $product, int $calls): bool
    {
        $p = $this->product($product);
        return $calls >= 0 && $calls <= (int) $p['included_calls'];
    }

    /** @return array<string,mixed> */
    public function quote(array $products, string $cycle = 'monthly', int $seats = 1, int $months = 1): array
    {
        $total = 0.0; $lines = [];
        foreach ($products as $product) {
            $s = $this->subscribe((string) $product, $cycle, $seats, $months);
            $lines[] = $s; $total += (float) $s['price'];
        }
        return ['lines' => $lines, 'total' => round($total, 2)];
    }

    private function product(string $product): array
    {
        if (!isset($this->catalog[$product])) { throw new InvalidArgumentException('未知数据产品'); }
        return $this->catalog[$product];
    }
}

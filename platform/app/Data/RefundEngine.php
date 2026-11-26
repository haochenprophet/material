<?php
declare(strict_types=1);

/** Refunds: partial refunds, cumulative cap, idempotency and reason audit. */
final class RefundEngine
{
    /** @var array<string,array{refunded:float,keys:array<string,float>}> */
    private array $orders = [];

    /** @param array<string,float> $priorRefunds */
    public function request(string $orderId, float $orderTotal, float $amount, string $reason, string $idempotencyKey, array $priorRefunds = []): array
    {
        if ($orderId === '' || $idempotencyKey === '') { throw new InvalidArgumentException('订单/幂等键不能为空'); }
        if ($orderTotal <= 0 || $amount <= 0 || $amount > $orderTotal) { throw new InvalidArgumentException('退款金额非法'); }
        if (trim($reason) === '') { throw new InvalidArgumentException('退款原因不能为空'); }
        $state = $this->orders[$orderId] ?? ['refunded' => 0.0, 'keys' => []];
        if (!isset($this->orders[$orderId])) {
            foreach ($priorRefunds as $key => $value) { $state['keys'][(string) $key] = (float) $value; $state['refunded'] += (float) $value; }
        }
        if (isset($state['keys'][$idempotencyKey])) {
            return ['order_id' => $orderId, 'amount' => $state['keys'][$idempotencyKey], 'duplicate' => true, 'remaining' => round($orderTotal - $state['refunded'], 2), 'cumulative' => round($state['refunded'], 2)];
        }
        $remaining = round($orderTotal - $state['refunded'], 2);
        if ($amount > $remaining) { throw new RuntimeException('退款超过可退余额'); }
        $state['refunded'] += $amount; $state['keys'][$idempotencyKey] = $amount;
        $this->orders[$orderId] = $state;
        return ['order_id' => $orderId, 'amount' => round($amount, 2), 'reason' => $reason, 'duplicate' => false, 'remaining' => round($orderTotal - $state['refunded'], 2), 'cumulative' => round($state['refunded'], 2)];
    }
}

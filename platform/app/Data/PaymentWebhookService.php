<?php
declare(strict_types=1);

/** Payment callback verification and idempotent order transition. */
final class PaymentWebhookService
{
    public function __construct(private readonly PDO $pdo, private readonly string $secret, private readonly int $toleranceSeconds = 300)
    {
        if (strlen($secret) < 16) { throw new InvalidArgumentException('回调密钥过短'); }
    }

    public static function fromEnvironment(PDO $pdo): self
    {
        $secret = (string) getenv('PAYMENT_CALLBACK_SECRET');
        if ($secret === '') { throw new RuntimeException('PAYMENT_CALLBACK_SECRET 未配置'); }
        return new self($pdo, $secret);
    }

    public function canonical(array $p): string
    {
        return implode("\n", [
            (string) ($p['provider'] ?? ''),
            (string) ($p['event_id'] ?? ''),
            (string) ($p['payment_no'] ?? ''),
            (string) ($p['external_id'] ?? ''),
            number_format((float) ($p['amount'] ?? 0), 4, '.', ''),
            (string) ($p['status'] ?? ''),
            (string) (int) ($p['timestamp'] ?? 0),
        ]);
    }

    public function sign(array $p): string
    {
        return hash_hmac('sha256', $this->canonical($p), $this->secret);
    }

    public function handle(array $payload, string $signature): array
    {
        $required = ['provider', 'event_id', 'payment_no', 'external_id', 'amount', 'status', 'timestamp'];
        foreach ($required as $k) { if (!array_key_exists($k, $payload)) { throw new InvalidArgumentException('回调缺少字段: ' . $k); } }
        if (!in_array((string) $payload['status'], ['succeeded', 'failed'], true)) { throw new InvalidArgumentException('回调状态非法'); }
        if (abs(time() - (int) $payload['timestamp']) > $this->toleranceSeconds) { throw new RuntimeException('回调时间戳过期'); }
        $expected = $this->sign($payload);
        if ($signature === '' || !hash_equals($expected, $signature)) { throw new RuntimeException('回调签名失败'); }
        $events = new PdoPaymentCallbackRepository($this->pdo);
        $event = $events->record((string) $payload['provider'], (string) $payload['event_id'], 'payment.' . (string) $payload['status'], (string) $payload['payment_no'], (string) $payload['external_id'], (float) $payload['amount'], (string) ($payload['currency'] ?? 'CNY'), (string) json_encode($payload, JSON_UNESCAPED_UNICODE), []);
        if (($event['duplicate'] ?? false) === true && ($event['process_status'] ?? '') === 'processed') {
            return ['ok' => true, 'status' => (string) ($payload['status']), 'duplicate' => true];
        }
        $stmt = $this->pdo->prepare('SELECT id,order_id,amount,currency,status FROM payment WHERE payment_no=?');
        $stmt->execute([(string) $payload['payment_no']]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($payment)) { throw new RuntimeException('支付单不存在'); }
        $order = $this->pdo->prepare('SELECT total,currency,status FROM sales_order WHERE id=?');
        $order->execute([(int) $payment['order_id']]);
        $orderRow = $order->fetch(PDO::FETCH_ASSOC);
        if (!is_array($orderRow)) { throw new RuntimeException('订单不存在'); }
        if (abs((float) $payment['amount'] - (float) $payload['amount']) > 0.0001) { throw new RuntimeException('回调金额不一致'); }
        if (abs((float) $orderRow['total'] - (float) $payload['amount']) > 0.0001) { throw new RuntimeException('回调金额与订单不一致'); }
        if (isset($payload['currency']) && (string) $payload['currency'] !== (string) $orderRow['currency']) { throw new RuntimeException('回调币种不一致'); }
        if ((string) $payload['status'] === 'failed') {
            $this->pdo->prepare("UPDATE payment SET status='failed' WHERE payment_no=? AND status IN ('created','processing')")->execute([(string) $payload['payment_no']]);
            $events->markProcessed((int) $event['id'], 'processed');
            return ['ok' => true, 'status' => 'failed', 'duplicate' => false];
        }
        if ((string) $payment['status'] === 'succeeded') {
            $events->markProcessed((int) $event['id'], 'duplicate');
            return ['ok' => true, 'status' => 'succeeded', 'duplicate' => true];
        }
        if (!in_array((string) $payment['status'], ['created', 'processing'], true)) {
            $events->markProcessed((int) $event['id'], 'failed');
            throw new RuntimeException('支付状态不可回调成功');
        }
        (new OrderLifecycleService($this->pdo))->pay((string) $payload['payment_no'], (string) $payload['external_id']);
        $events->markProcessed((int) $event['id'], 'processed');
        return ['ok' => true, 'status' => 'succeeded', 'duplicate' => false];
    }
}

<?php
declare(strict_types=1);

/** 保证金支付回调：provider+event_id 幂等，验签/金额校验/支付/台账/保证金联动。 */
final class DemandDepositCallbackService
{
    private const STATUSES = ['succeeded', 'failed'];

    public function __construct(private readonly PDO $pdo, private readonly string $secret, private readonly int $toleranceSeconds = 300)
    {
        if (strlen($secret) < 16) { throw new InvalidArgumentException('保证金回调密钥过短'); }
    }

    public static function fromEnvironment(PDO $pdo): self
    {
        $secret = (string) (getenv('DEMAND_CALLBACK_SECRET') ?: getenv('PAYMENT_CALLBACK_SECRET'));
        if ($secret === '') { throw new RuntimeException('DEMAND_CALLBACK_SECRET 未配置'); }
        return new self($pdo, $secret);
    }

    /** @param array<string,mixed> $payload */
    public function canonical(array $payload): string
    {
        return implode("\n", [
            (string) ($payload['provider'] ?? ''), (string) ($payload['event_id'] ?? ''),
            (string) ($payload['payment_no'] ?? ''), (string) ($payload['external_id'] ?? ''),
            number_format((float) ($payload['amount'] ?? 0), 4, '.', ''), (string) ($payload['status'] ?? ''),
            (string) (int) ($payload['timestamp'] ?? 0),
        ]);
    }

    /** @param array<string,mixed> $payload */
    public function sign(array $payload): string
    {
        return hash_hmac('sha256', $this->canonical($payload), $this->secret);
    }

    /** @param array<string,mixed> $payload @return array<string,mixed> */
    public function handle(array $payload, string $signature): array
    {
        foreach (['provider', 'event_id', 'payment_no', 'external_id', 'amount', 'status', 'timestamp'] as $key) {
            if (!array_key_exists($key, $payload)) { throw new InvalidArgumentException('回调缺少字段：' . $key); }
        }
        if (!in_array((string) $payload['status'], self::STATUSES, true)) { throw new InvalidArgumentException('回调状态非法'); }
        if (abs(time() - (int) $payload['timestamp']) > $this->toleranceSeconds) { throw new RuntimeException('回调时间戳过期'); }
        if ($signature === '' || !hash_equals($this->sign($payload), $signature)) { throw new RuntimeException('回调签名失败'); }

        $provider = (string) $payload['provider'];
        $eventId = (string) $payload['event_id'];
        $paymentNo = strtoupper(trim((string) $payload['payment_no']));
        $amount = round((float) $payload['amount'], 2);
        $now = date('Y-m-d H:i:s');
        try {
            $this->pdo->prepare('INSERT INTO sc_demand_deposit_callback (provider,event_id,payment_no,external_id,amount,status,raw_json,process_status,created_at) VALUES (?,?,?,?,?,?,?,\'received\',?)')
                ->execute([$provider, $eventId, $paymentNo, (string) $payload['external_id'], $amount, (string) $payload['status'], json_encode($payload, JSON_UNESCAPED_UNICODE), $now]);
            $callbackId = (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') { throw $e; }
            $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_deposit_callback WHERE provider=? AND event_id=? LIMIT 1');
            $stmt->execute([$provider, $eventId]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($existing) && (string) $existing['process_status'] === 'processed') {
                return ['ok' => true, 'duplicate' => true, 'status' => (string) $existing['status']];
            }
            $callbackId = (int) ($existing['id'] ?? 0);
        }

        $stmt = $this->pdo->prepare('SELECT * FROM sc_trade_payment WHERE payment_no=? LIMIT 1');
        $stmt->execute([$paymentNo]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($payment)) { $this->mark($callbackId, 'failed'); throw new RuntimeException('支付单不存在'); }
        if (abs((float) $payment['amount'] - $amount) > 0.0001) { $this->mark($callbackId, 'failed'); throw new RuntimeException('回调金额与支付单不一致'); }

        $dp = $this->pdo->prepare('SELECT * FROM sc_demand_deposit_payment WHERE payment_no=? LIMIT 1');
        $dp->execute([$paymentNo]);
        $depositPayment = $dp->fetch(PDO::FETCH_ASSOC);
        if (!is_array($depositPayment)) { $this->mark($callbackId, 'failed'); throw new RuntimeException('保证金支付记录不存在'); }

        if ((string) $payload['status'] === 'failed') {
            try {
                $intent = new PaymentIntentService(new PdoPaymentIntentRepository($this->pdo));
                if (in_array((string) $payment['status'], ['created', 'authorized'], true)) { $intent->transition($paymentNo, 'fail', ['failure_reason' => '渠道回调失败']); }
            } catch (Throwable) { /* 状态已不可迁移时保持幂等 */ }
            $this->pdo->prepare('UPDATE sc_demand_deposit_payment SET status=\'failed\',note=?,updated_at=? WHERE id=?')->execute(['渠道回调失败', $now, (int) $depositPayment['id']]);
            $this->mark($callbackId, 'processed');
            return ['ok' => true, 'duplicate' => false, 'status' => 'failed'];
        }

        if ((string) $depositPayment['status'] === 'paid' && (string) ($payment['status'] ?? '') === 'captured') {
            $this->mark($callbackId, 'processed');
            return ['ok' => true, 'duplicate' => true, 'status' => 'succeeded'];
        }
        $intent = new PaymentIntentService(new PdoPaymentIntentRepository($this->pdo));
        try {
            if ((string) $payment['status'] === 'created') { $intent->transition($paymentNo, 'authorize', ['actor' => 'callback']); }
            $fresh = $intent->detail($paymentNo)['payment'] ?? [];
            if ((string) ($fresh['status'] ?? '') === 'authorized') { $intent->transition($paymentNo, 'capture', ['actor' => 'callback']); }
        } catch (Throwable $e) {
            $this->mark($callbackId, 'failed');
            throw new RuntimeException('支付状态回调迁移失败：' . UserError::message($e, '请稍后重试'));
        }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE sc_demand_deposit_payment SET status=\'paid\',paid_at=?,updated_at=? WHERE id=?')->execute([$now, $now, (int) $depositPayment['id']]);
            $this->pdo->prepare('UPDATE sc_demand_deposit SET status=\'confirmed\',note=\'渠道回调确认\',confirmed_at=?,updated_at=? WHERE rfq_no=? AND supplier_id=?')
                ->execute([$now, $now, (string) $depositPayment['rfq_no'], (int) $depositPayment['supplier_id']]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            $this->mark($callbackId, 'failed');
            throw $e;
        }
        $this->postLedger((string) $depositPayment['rfq_no'], (int) $depositPayment['supplier_id'], $amount);
        (new PdoDemandCenterRepository($this->pdo))->traceEvent((string) $depositPayment['rfq_no'], 'deposit_paid', 0, 'system', '保证金渠道回调支付成功', ['payment_no' => $paymentNo]);
        $this->mark($callbackId, 'processed');
        return ['ok' => true, 'duplicate' => false, 'status' => 'succeeded'];
    }

    private function mark(int $id, string $status): void
    {
        if ($id > 0) { $this->pdo->prepare('UPDATE sc_demand_deposit_callback SET process_status=?,processed_at=? WHERE id=?')->execute([$status, date('Y-m-d H:i:s'), $id]); }
    }

    private function postLedger(string $rfqNo, int $supplierId, float $amount): void
    {
        try {
            (new PdoLedgerRepository($this->pdo))->post('demand-deposit-pay:' . $rfqNo . ':' . $supplierId, 'demand_deposit', $rfqNo, [
                ['account_id' => 1, 'debit' => $amount, 'credit' => 0],
                ['account_id' => 4, 'debit' => 0, 'credit' => $amount],
            ]);
        } catch (Throwable) { /* 台账表/科目未就绪时不阻断支付回调 */ }
    }
}

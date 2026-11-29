<?php
declare(strict_types=1);

/**
 * 需求承接保证金支付/退款：复用交易支付意图（沙箱/微信/支付宝通道），
 * 支付成功确认保证金，退款回写保证金与需求 Trace。
 */
final class DemandDepositPaymentService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 供应商缴纳保证金：创建支付单并完成预授权+扣款（沙箱闭环）。
     * @return array<string,mixed>
     */
    public function pay(string $rfqNo, int $supplierId, int $actorId, string $channel = 'sandbox'): array
    {
        $deposit = $this->deposit($rfqNo, $supplierId);
        if ($deposit === null) { throw new RuntimeException('请先承接需求生成保证金记录'); }
        if ((float) $deposit['amount'] <= 0) { throw new RuntimeException('该需求无需缴纳保证金'); }
        if ((string) $deposit['status'] === 'confirmed') {
            return ['paid' => true, 'duplicate' => true, 'deposit' => $deposit, 'payment' => $this->payment($rfqNo, $supplierId)];
        }
        if (!in_array((string) $deposit['status'], ['pending'], true)) {
            throw new RuntimeException('保证金当前状态不可支付：' . (string) $deposit['status']);
        }
        $intent = new PaymentIntentService(new PdoPaymentIntentRepository($this->pdo));
        $payment = $intent->create([
            'payment_no' => 'PAY-DEP-' . strtoupper(substr(hash('sha256', $rfqNo . ':' . $supplierId), 0, 12)),
            'order_no' => 'SO-DEP-' . strtoupper(substr(hash('sha256', $rfqNo . ':' . $supplierId), 0, 12)),
            'buyer_id' => $supplierId,
            'channel' => $channel,
            'amount' => (float) $deposit['amount'],
            'currency' => 'CNY',
            'idempotency_key' => 'demand-deposit:' . $rfqNo . ':' . $supplierId,
            'note' => '需求承接保证金 ' . $rfqNo,
            'actor' => 'user:' . $actorId,
        ]);
        $paymentNo = (string) $payment['payment']['payment_no'];
        $status = (string) $payment['payment']['status'];
        if ($status === 'created') { $status = (string) ($intent->transition($paymentNo, 'authorize', ['actor' => 'user:' . $actorId])['payment']['status'] ?? $status); }
        if ($status === 'authorized') { $status = (string) ($intent->transition($paymentNo, 'capture', ['actor' => 'user:' . $actorId])['payment']['status'] ?? $status); }
        if ($status !== 'captured') { throw new RuntimeException('保证金支付未完成，请稍后重试'); }
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            (new PdoDemandCenterRepository($this->pdo))->confirmDeposit($rfqNo, $supplierId, $actorId, '在线支付成功');
            $this->pdo->prepare('UPDATE sc_demand_deposit SET note=?,updated_at=? WHERE rfq_no=? AND supplier_id=?')
                ->execute(['保证金已在线支付并确认', $now, $rfqNo, $supplierId]);
            $this->pdo->prepare('INSERT INTO sc_demand_deposit_payment (deposit_id,rfq_no,supplier_id,payment_no,amount,status,note,created_at,paid_at,updated_at) VALUES (?,?,?,?,?,\'paid\',?,?,?,?)')
                ->execute([(int) $deposit['deposit_id'], $rfqNo, $supplierId, $paymentNo, (float) $deposit['amount'], '在线支付', $now, $now, $now]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        $this->postLedger($rfqNo, $supplierId, (float) $deposit['amount'], 'pay');
        return ['paid' => true, 'duplicate' => false, 'deposit' => $this->deposit($rfqNo, $supplierId), 'payment' => $this->payment($rfqNo, $supplierId)];
    }

    /** @return array<string,mixed> */
    public function refund(string $rfqNo, int $supplierId, int $actorId): array
    {
        $deposit = $this->deposit($rfqNo, $supplierId);
        if ($deposit === null) { throw new RuntimeException('保证金记录不存在'); }
        if ((string) $deposit['status'] !== 'confirmed') { throw new RuntimeException('只有已确认保证金可以退款'); }
        $payment = $this->payment($rfqNo, $supplierId);
        if ($payment === null || (string) $payment['status'] !== 'paid') { throw new RuntimeException('未找到可退款的支付单'); }
        $intent = new PaymentIntentService(new PdoPaymentIntentRepository($this->pdo));
        $intent->transition((string) $payment['payment_no'], 'refund', ['refund_amount' => (float) $payment['amount'], 'reason' => '需求关闭退还保证金', 'actor' => 'user:' . $actorId]);
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE sc_demand_deposit SET status=\'refunded\',note=?,updated_at=? WHERE rfq_no=? AND supplier_id=?')
                ->execute(['保证金已退款', $now, $rfqNo, $supplierId]);
            $this->pdo->prepare('UPDATE sc_demand_deposit_payment SET status=\'refunded\',refunded_amount=?,refunded_at=?,updated_at=? WHERE rfq_no=? AND supplier_id=?')
                ->execute([(float) $payment['amount'], $now, $now, $rfqNo, $supplierId]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        $this->postLedger($rfqNo, $supplierId, (float) $payment['amount'], 'refund');
        return ['refunded' => true, 'deposit' => $this->deposit($rfqNo, $supplierId), 'payment' => $this->payment($rfqNo, $supplierId)];
    }

    private function postLedger(string $rfqNo, int $supplierId, float $amount, string $kind): void
    {
        if ($amount <= 0) { return; }
        $lines = $kind === 'refund'
            ? [['account_id' => 4, 'debit' => $amount, 'credit' => 0], ['account_id' => 1, 'debit' => 0, 'credit' => $amount]]
            : [['account_id' => 1, 'debit' => $amount, 'credit' => 0], ['account_id' => 4, 'debit' => 0, 'credit' => $amount]];
        try {
            (new PdoLedgerRepository($this->pdo))->post('demand-deposit-' . $kind . ':' . $rfqNo . ':' . $supplierId, 'demand_deposit', $rfqNo, $lines);
        } catch (Throwable) {
            // 台账不可用时不影响支付主链；对账任务会暴露缺口。
        }
    }

    /** @return array<string,mixed>|null */
    public function deposit(string $rfqNo, int $supplierId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_deposit WHERE rfq_no=? AND supplier_id=? LIMIT 1');
        $stmt->execute([$rfqNo, $supplierId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { return null; }
        return [
            'deposit_id' => (int) $row['id'], 'rfq_no' => (string) $row['rfq_no'], 'supplier_id' => (int) $row['supplier_id'],
            'amount' => (float) $row['amount'], 'status' => (string) $row['status'], 'note' => (string) $row['note'],
            'created_at' => (string) $row['created_at'],
        ];
    }

    /** @return array<string,mixed>|null */
    public function payment(string $rfqNo, int $supplierId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_deposit_payment WHERE rfq_no=? AND supplier_id=? LIMIT 1');
        $stmt->execute([$rfqNo, $supplierId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }
}

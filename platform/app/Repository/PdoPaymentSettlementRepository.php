<?php
declare(strict_types=1);

/** Payment and settlement persistence with idempotency and transactional settlement lines. */
final class PdoPaymentSettlementRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function createPayment(int $orderId, string $channel, float $amount, string $idempotencyKey, string $currency = 'CNY', string $paymentNo = ''): array
    {
        $allowed = ['wechat', 'alipay', 'unionpay', 'bank', 'offline'];
        if ($orderId < 1 || !in_array($channel, $allowed, true) || $amount <= 0 || $idempotencyKey === '') { throw new InvalidArgumentException('支付参数非法'); }
        $stmt = $this->pdo->prepare('SELECT * FROM payment WHERE idempotency_key=?');
        $stmt->execute([$idempotencyKey]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($existing)) { return $existing + ['duplicate' => true]; }
        $no = $paymentNo !== '' ? $paymentNo : 'PAY-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $stmt = $this->pdo->prepare("INSERT INTO payment (payment_no,order_id,channel,amount,currency,status,idempotency_key) VALUES (?,?,?,?,?,'created',?)");
        $stmt->execute([$no, $orderId, $channel, $amount, strtoupper(substr($currency, 0, 3)), $idempotencyKey]);
        return ['id' => (int) $this->pdo->lastInsertId(), 'payment_no' => $no, 'order_id' => $orderId, 'amount' => $amount, 'status' => 'created', 'duplicate' => false];
    }

    public function markSucceeded(string $paymentNo, string $externalId): void
    {
        if ($paymentNo === '' || $externalId === '') { throw new InvalidArgumentException('支付回执参数非法'); }
        $stmt = $this->pdo->prepare("UPDATE payment SET status='succeeded',external_id=?,paid_at=CURRENT_TIMESTAMP WHERE payment_no=? AND status IN ('created','processing')");
        $stmt->execute([$externalId, $paymentNo]);
        if ($stmt->rowCount() === 0) {
            $check = $this->pdo->prepare('SELECT status FROM payment WHERE payment_no=?');
            $check->execute([$paymentNo]);
            if ($check->fetchColumn() === false) { throw new RuntimeException('支付单不存在'); }
        }
    }

    public function refundPayment(string $paymentNo, float $refundAmount, string $idempotencyKey = ''): array
    {
        if ($refundAmount <= 0) { throw new InvalidArgumentException('退款金额非法'); }
        $stmt = $this->pdo->prepare('SELECT amount,refunded_amount,status FROM payment WHERE payment_no=?');
        $stmt->execute([$paymentNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { throw new RuntimeException('支付单不存在'); }
        if (!in_array((string) $row['status'], ['succeeded', 'partial_refunded'], true)) { throw new RuntimeException('支付未成功不可退'); }
        $already = (float) ($row['refunded_amount'] ?? 0);
        $total = (float) $row['amount'];
        $remaining = round($total - $already, 4);
        if ($refundAmount > $remaining) { throw new RuntimeException('退款超过可退余额'); }
        $newRefunded = round($already + $refundAmount, 4);
        $status = $total - $newRefunded <= 0.0001 ? 'refunded' : 'partial_refunded';
        $up = $this->pdo->prepare('UPDATE payment SET refunded_amount=?,status=?,version=version+1 WHERE payment_no=?');
        $up->execute([$newRefunded, $status, $paymentNo]);
        return ['payment_no' => $paymentNo, 'refunded' => $refundAmount, 'status' => $status, 'remaining' => round($total - $newRefunded, 4), 'original_amount' => $total, 'idempotency_key' => $idempotencyKey];
    }

    /** @param array<int,array{order_id:int,gross_amount:float,commission?:float,service_fee?:float,refund_amount?:float}> $lines */
    public function createSettlement(int $sellerOrgId, string $periodStart, string $periodEnd, array $lines, string $settlementNo = ''): array
    {
        if ($sellerOrgId < 1 || $periodStart === '' || $periodEnd === '' || $lines === []) { throw new InvalidArgumentException('结算参数非法'); }
        $gross = 0.0; $commission = 0.0; $service = 0.0; $refund = 0.0;
        foreach ($lines as $l) {
            if ((int) ($l['order_id'] ?? 0) < 1 || (float) ($l['gross_amount'] ?? 0) < 0) { throw new InvalidArgumentException('结算行非法'); }
            $gross += (float) $l['gross_amount']; $commission += (float) ($l['commission'] ?? 0); $service += (float) ($l['service_fee'] ?? 0); $refund += (float) ($l['refund_amount'] ?? 0);
        }
        $net = round($gross - $commission - $service - $refund, 4);
        $no = $settlementNo !== '' ? $settlementNo : 'ST-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("INSERT INTO settlement (settlement_no,seller_org_id,period_start,period_end,status,gross_amount,commission,service_fee,refund_amount,net_amount) VALUES (?,?,?,?,'pending',?,?,?,?,?)");
            $stmt->execute([$no, $sellerOrgId, $periodStart, $periodEnd, $gross, $commission, $service, $refund, $net]);
            $id = (int) $this->pdo->lastInsertId();
            $ins = $this->pdo->prepare('INSERT INTO settlement_line (settlement_id,order_id,gross_amount,commission,service_fee,refund_amount,net_amount) VALUES (?,?,?,?,?,?,?)');
            foreach ($lines as $l) {
                $lineNet = (float) $l['gross_amount'] - (float) ($l['commission'] ?? 0) - (float) ($l['service_fee'] ?? 0) - (float) ($l['refund_amount'] ?? 0);
                $ins->execute([$id, (int) $l['order_id'], (float) $l['gross_amount'], (float) ($l['commission'] ?? 0), (float) ($l['service_fee'] ?? 0), (float) ($l['refund_amount'] ?? 0), round($lineNet, 4)]);
            }
            $this->pdo->commit();
            return ['id' => $id, 'settlement_no' => $no, 'gross' => round($gross, 4), 'net' => round($net, 4), 'status' => 'pending'];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function updateSettlementStatus(string $settlementNo, string $status): void
    {
        $allowed = [
            'pending' => ['frozen', 'approved', 'cancelled'],
            'frozen' => ['approved', 'cancelled'],
            'approved' => ['paid', 'cancelled'],
            'paid' => ['reconciled'],
            'reconciled' => [],
            'cancelled' => [],
        ];
        if (!isset($allowed[$status])) { throw new InvalidArgumentException('结算状态非法'); }
        $cur = $this->pdo->prepare('SELECT status FROM settlement WHERE settlement_no=?');
        $cur->execute([$settlementNo]);
        $from = $cur->fetchColumn();
        if ($from === false) { throw new RuntimeException('结算单不存在'); }
        if (!in_array($status, $allowed[(string) $from] ?? [], true)) { throw new RuntimeException('非法结算状态流转'); }
        $stmt = $this->pdo->prepare('UPDATE settlement SET status=? WHERE settlement_no=?');
        $stmt->execute([$status, $settlementNo]);
    }
}

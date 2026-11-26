<?php
declare(strict_types=1);

/** Refund request/approval/execution with maker-checker, idempotency and amount caps. */
final class PaymentRefundService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function request(string $paymentNo, float $amount, string $reason, string $idempotencyKey, int $operatorId): array
    {
        if ($paymentNo === '' || $amount <= 0 || trim($reason) === '' || $idempotencyKey === '' || $operatorId < 1) { throw new InvalidArgumentException('退款申请参数非法'); }
        $stmt = $this->pdo->prepare('SELECT id,order_id,amount,refunded_amount,status FROM payment WHERE payment_no=?');
        $stmt->execute([$paymentNo]);
        $p = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($p)) { throw new RuntimeException('支付单不存在'); }
        if (!in_array((string) $p['status'], ['succeeded', 'partial_refunded'], true)) { throw new RuntimeException('支付未成功不可退'); }
        $remaining = round((float) $p['amount'] - (float) ($p['refunded_amount'] ?? 0), 4);
        if ($amount > $remaining) { throw new RuntimeException('退款超过可退余额'); }
        $dup = $this->pdo->prepare('SELECT * FROM refund WHERE payment_id=? AND idempotency_key=?');
        $dup->execute([(int) $p['id'], $idempotencyKey]);
        $existing = $dup->fetch(PDO::FETCH_ASSOC);
        if (is_array($existing)) { return $existing + ['duplicate' => true]; }
        $refundNo = 'RF-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $this->pdo->prepare("INSERT INTO refund (refund_no,payment_id,order_id,amount,reason,status,idempotency_key,operator_id,refund_type) VALUES (?,?,?,?,?,'pending_approval',?,?,'original')")->execute([$refundNo, (int) $p['id'], (int) $p['order_id'], $amount, $reason, $idempotencyKey, $operatorId]);
        return ['id' => (int) $this->pdo->lastInsertId(), 'refund_no' => $refundNo, 'amount' => $amount, 'status' => 'pending_approval', 'duplicate' => false];
    }

    public function approve(string $refundNo, int $approverId): array
    {
        if ($refundNo === '' || $approverId < 1) { throw new InvalidArgumentException('审批参数非法'); }
        $stmt = $this->pdo->prepare('SELECT id,operator_id,status,amount FROM refund WHERE refund_no=?');
        $stmt->execute([$refundNo]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r)) { throw new RuntimeException('退款单不存在'); }
        if ((string) $r['status'] !== 'pending_approval') { throw new RuntimeException('退款单不在待审批状态'); }
        if ((int) $r['operator_id'] === $approverId) { throw new RuntimeException('申请人不能自审'); }
        $this->pdo->prepare("UPDATE refund SET status='approved',approver_id=?,approved_at=CURRENT_TIMESTAMP WHERE refund_no=?")->execute([$approverId, $refundNo]);
        return ['refund_no' => $refundNo, 'status' => 'approved', 'amount' => (float) $r['amount']];
    }

    public function execute(string $refundNo, ?int $ledgerDebitAccount = null, ?int $ledgerCreditAccount = null): array
    {
        if ($refundNo === '') { throw new InvalidArgumentException('退款单号非法'); }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM refund WHERE refund_no=? AND status=\'approved\'');
            $stmt->execute([$refundNo]);
            $r = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($r)) { throw new RuntimeException('退款单不存在或未审批'); }
            $lock = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $p = $this->pdo->prepare("SELECT amount,refunded_amount,status FROM payment WHERE id=?{$lock}");
            $p->execute([(int) $r['payment_id']]);
            $payment = $p->fetch(PDO::FETCH_ASSOC);
            if (!is_array($payment)) { throw new RuntimeException('支付单不存在'); }
            $remaining = round((float) $payment['amount'] - (float) ($payment['refunded_amount'] ?? 0), 4);
            if ((float) $r['amount'] > $remaining) { throw new RuntimeException('退款超过可退余额'); }
            $newRefunded = round((float) ($payment['refunded_amount'] ?? 0) + (float) $r['amount'], 4);
            $status = abs((float) $payment['amount'] - $newRefunded) < 0.0001 ? 'refunded' : 'partial_refunded';
            $this->pdo->prepare('UPDATE payment SET refunded_amount=?,status=?,version=version+1 WHERE id=?')->execute([$newRefunded, $status, (int) $r['payment_id']]);
            $this->pdo->prepare("UPDATE refund SET status='succeeded',refunded_at=CURRENT_TIMESTAMP WHERE id=?")->execute([(int) $r['id']]);
            $this->pdo->prepare('UPDATE sales_order SET refund_amount=COALESCE(refund_amount,0)+? WHERE id=?')->execute([(float) $r['amount'], (int) $r['order_id']]);
            $rows = $this->pdo->prepare("SELECT id,amount FROM payment_split WHERE payment_id=? AND account_type='seller' AND status='succeeded' ORDER BY id");
            $rows->execute([(int) $r['payment_id']]);
            $left = (float) $r['amount'];
            foreach ($rows->fetchAll(PDO::FETCH_ASSOC) ?: [] as $split) {
                if ($left <= 0) { break; }
                $take = min($left, (float) $split['amount']);
                $this->pdo->prepare('UPDATE payment_split SET reversed_amount=reversed_amount+? WHERE id=?')->execute([$take, (int) $split['id']]);
                $left -= $take;
            }
            if ($ledgerDebitAccount !== null && $ledgerCreditAccount !== null) {
                (new PdoLedgerRepository($this->pdo))->post('refund:' . $refundNo, 'refund', $refundNo, [['account_id' => $ledgerDebitAccount, 'debit' => (float) $r['amount']], ['account_id' => $ledgerCreditAccount, 'credit' => (float) $r['amount']]]);
            }
            $this->pdo->commit();
            return ['refund_no' => $refundNo, 'status' => $status, 'amount' => (float) $r['amount'], 'remaining' => round((float) $payment['amount'] - $newRefunded, 4)];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }
}

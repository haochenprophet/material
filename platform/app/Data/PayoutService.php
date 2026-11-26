<?php
declare(strict_types=1);

/** Payout request/approval/payment with maker-checker and idempotency. */
final class PayoutService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function request(string $settlementNo, float $amount, string $idempotencyKey, int $operatorId): array
    {
        if ($settlementNo === '' || $amount <= 0 || $idempotencyKey === '' || $operatorId < 1) { throw new InvalidArgumentException('放款参数非法'); }
        $stmt = $this->pdo->prepare('SELECT id,net_amount,status FROM settlement WHERE settlement_no=?');
        $stmt->execute([$settlementNo]);
        $s = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($s)) { throw new RuntimeException('结算单不存在'); }
        if ((string) $s['status'] !== 'approved') { throw new RuntimeException('结算单未审批不可放款'); }
        if ($amount > (float) $s['net_amount'] + 0.0001) { throw new RuntimeException('放款超过结算净额'); }
        $dup = $this->pdo->prepare('SELECT * FROM payout WHERE idempotency_key=?');
        $dup->execute([$idempotencyKey]);
        $existing = $dup->fetch(PDO::FETCH_ASSOC);
        if (is_array($existing)) { return $existing + ['duplicate' => true]; }
        $no = 'PO-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $this->pdo->prepare("INSERT INTO payout (payout_no,settlement_id,amount,channel,status,idempotency_key,operator_id) VALUES (?,?,?,'bank','pending',?,?)")->execute([$no, (int) $s['id'], $amount, $idempotencyKey, $operatorId]);
        return ['id' => (int) $this->pdo->lastInsertId(), 'payout_no' => $no, 'amount' => $amount, 'status' => 'pending', 'duplicate' => false];
    }

    public function approve(string $payoutNo, int $approverId): void
    {
        $stmt = $this->pdo->prepare('SELECT id,operator_id,status FROM payout WHERE payout_no=?');
        $stmt->execute([$payoutNo]);
        $p = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($p)) { throw new RuntimeException('放款单不存在'); }
        if ((string) $p['status'] !== 'pending') { throw new RuntimeException('放款单不在待审批状态'); }
        if ((int) ($p['operator_id'] ?? 0) === $approverId) { throw new RuntimeException('申请人不能自审'); }
        $this->pdo->prepare("UPDATE payout SET status='approved',approved_by=?,approved_at=CURRENT_TIMESTAMP WHERE payout_no=?")->execute([$approverId, $payoutNo]);
    }

    public function markPaid(string $payoutNo, string $externalId): void
    {
        if ($externalId === '') { throw new InvalidArgumentException('银行回执号非法'); }
        $stmt = $this->pdo->prepare("UPDATE payout SET status='paid',external_id=?,paid_at=CURRENT_TIMESTAMP WHERE payout_no=? AND status IN ('approved','processing')");
        $stmt->execute([$externalId, $payoutNo]);
        if ($stmt->rowCount() === 0) { throw new RuntimeException('放款单状态不可支付'); }
    }
}

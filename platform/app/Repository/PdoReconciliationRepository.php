<?php
declare(strict_types=1);

/** Reconciliation item persistence and resolution. */
final class PdoReconciliationRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function add(string $batchNo, string $channel, string $bizDate, string $diffType, float $expected, float $actual, ?string $externalId = null, ?string $paymentNo = null, ?string $ticketNo = null): int
    {
        $types = ['long', 'short', 'status_mismatch', 'duplicate', 'orphan', 'fee_mismatch'];
        if ($batchNo === '' || $channel === '' || $bizDate === '' || !in_array($diffType, $types, true)) { throw new InvalidArgumentException('对账参数非法'); }
        $diff = round($actual - $expected, 4);
        $stmt = $this->pdo->prepare("INSERT INTO reconciliation_item (batch_no,channel,biz_date,external_id,payment_no,diff_type,expected_amount,actual_amount,diff,ticket_no,status) VALUES (?,?,?,?,?,?,?,?,?,?,'open')");
        $stmt->execute([$batchNo, $channel, $bizDate, $externalId, $paymentNo, $diffType, $expected, $actual, $diff, $ticketNo]);
        return (int) $this->pdo->lastInsertId();
    }

    public function open(): array
    {
        return $this->pdo->query("SELECT * FROM reconciliation_item WHERE status='open' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function resolve(int $id, string $status = 'resolved', ?string $ticketNo = null): void
    {
        if (!in_array($status, ['resolved', 'ignored'], true)) { throw new InvalidArgumentException('对账状态非法'); }
        $stmt = $this->pdo->prepare('UPDATE reconciliation_item SET status=?,ticket_no=COALESCE(?,ticket_no),resolved_at=CURRENT_TIMESTAMP WHERE id=?');
        $stmt->execute([$status, $ticketNo, $id]);
        if ($stmt->rowCount() === 0) { throw new RuntimeException('差异项不存在'); }
    }
}

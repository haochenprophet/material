<?php
declare(strict_types=1);

/** 质检/履约/仓储服务收入：独立账单，不混入商品订单金额。 */
final class PdoServiceChargeRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(string $orderNo, string $type, float $amount, float $cost, string $note = '', ?int $actorId = null, ?string $sourceRef = null): int
    {
        $chargeNo = 'SC-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $sourceRef = $sourceRef !== null && trim($sourceRef) !== '' ? trim($sourceRef) : ($orderNo !== '' ? 'order' : 'manual');
        $stmt = $this->pdo->prepare("INSERT INTO sc_service_charge (charge_no,order_no,charge_type,amount,cost,status,source_ref,note,created_by) VALUES (?,?,?,?,?,'billed',?,?,?)");
        $stmt->execute([$chargeNo, $orderNo !== '' ? $orderNo : null, $type, $amount, $cost, $sourceRef, $note, $actorId]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string,mixed>|null */
    public function findBySourceRef(string $sourceRef): ?array
    {
        if (trim($sourceRef) === '') { return null; }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_service_charge WHERE source_ref=? LIMIT 1');
        $stmt->execute([trim($sourceRef)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function list(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        return $this->pdo->query('SELECT * FROM sc_service_charge ORDER BY id DESC LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array{count:int,amount:float,cost:float,margin:float} */
    public function summary(): array
    {
        $r = $this->pdo->query("SELECT COUNT(*) AS c, COALESCE(SUM(amount),0) AS amount, COALESCE(SUM(cost),0) AS cost FROM sc_service_charge WHERE status='billed'")->fetch(PDO::FETCH_ASSOC) ?: [];
        $amount = round((float) ($r['amount'] ?? 0), 2);
        $cost = round((float) ($r['cost'] ?? 0), 2);
        return ['count' => (int) ($r['c'] ?? 0), 'amount' => $amount, 'cost' => $cost, 'margin' => round($amount - $cost, 2)];
    }
}

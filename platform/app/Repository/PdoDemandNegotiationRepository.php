<?php
declare(strict_types=1);

/** 需求报价多轮议价记录：买家还价、供应商接受/拒绝/反报价。 */
final class PdoDemandNegotiationRepository
{
    public const TABLE = 'sc_demand_negotiation';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function counter(string $rfqNo, string $quoteNo, int $supplierId, int $actorId, float $amount, string $message): array
    {
        if ($amount <= 0 || !is_finite($amount)) { throw new InvalidArgumentException('还价金额必须大于 0'); }
        $round = $this->nextRound($rfqNo, $supplierId);
        $now = date('Y-m-d H:i:s');
        $this->pdo->prepare('INSERT INTO ' . self::TABLE . ' (rfq_no,quote_no,supplier_id,round_no,actor_id,actor_role,action,amount,message,status,created_at) VALUES (?,?,?,?,?,?,?,?,?,\'open\',?)')
            ->execute([$rfqNo, $quoteNo, $supplierId, $round, $actorId, 'buyer', 'counter', round($amount, 2), mb_substr(trim($message), 0, 500), $now]);
        return $this->find((int) $this->pdo->lastInsertId()) ?? [];
    }

    /** @return array<string,mixed> */
    public function respond(string $rfqNo, string $quoteNo, int $supplierId, int $actorId, string $action, float $amount, string $message): array
    {
        if (!in_array($action, ['accept', 'decline', 'counter'], true)) { throw new InvalidArgumentException('议价动作非法'); }
        $open = $this->openCounter($rfqNo, $supplierId);
        if ($open === null) { throw new RuntimeException('没有待响应的买家还价'); }
        $round = $this->nextRound($rfqNo, $supplierId);
        $now = date('Y-m-d H:i:s');
        $status = $action === 'accept' ? 'accepted' : ($action === 'decline' ? 'declined' : 'open');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE ' . self::TABLE . ' SET status=? WHERE id=?')
                ->execute([$action === 'accept' ? 'accepted' : ($action === 'decline' ? 'declined' : 'countered'), (int) $open['id']]);
            $this->pdo->prepare('INSERT INTO ' . self::TABLE . ' (rfq_no,quote_no,supplier_id,round_no,actor_id,actor_role,action,amount,message,status,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$rfqNo, $quoteNo, $supplierId, $round, $actorId, 'supplier', $action, max(0, round($amount, 2)), mb_substr(trim($message), 0, 500), $status, $now]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return $this->find((int) $this->pdo->lastInsertId()) ?? [];
    }

    /** @return array<string,mixed>|null */
    public function openCounter(string $rfqNo, int $supplierId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE rfq_no=? AND supplier_id=? AND action=\'counter\' AND status=\'open\' ORDER BY id DESC LIMIT 1');
        $stmt->execute([$rfqNo, $supplierId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->cast($row) : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function listFor(string $rfqNo, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE rfq_no=? ORDER BY id DESC LIMIT ' . $limit);
        $stmt->execute([$rfqNo]);
        return array_map([$this, 'cast'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    private function nextRound(string $rfqNo, int $supplierId): int
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(MAX(round_no),0) FROM ' . self::TABLE . ' WHERE rfq_no=? AND supplier_id=?');
        $stmt->execute([$rfqNo, $supplierId]);
        return (int) $stmt->fetchColumn() + 1;
    }

    /** @return array<string,mixed>|null */
    private function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE id=?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->cast($row) : null;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function cast(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0), 'rfq_no' => (string) ($row['rfq_no'] ?? ''),
            'quote_no' => (string) ($row['quote_no'] ?? ''), 'supplier_id' => (int) ($row['supplier_id'] ?? 0),
            'round_no' => (int) ($row['round_no'] ?? 0), 'actor_id' => (int) ($row['actor_id'] ?? 0),
            'actor_role' => (string) ($row['actor_role'] ?? ''), 'action' => (string) ($row['action'] ?? ''),
            'amount' => (float) ($row['amount'] ?? 0), 'message' => (string) ($row['message'] ?? ''),
            'status' => (string) ($row['status'] ?? ''), 'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }
}

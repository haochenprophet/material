<?php
declare(strict_types=1);

/** 需求 ↔ 财务桥：每个需求的预算/合同/订单/保证金汇总，供账单与财务页面读取。 */
final class PdoDemandFinanceRepository
{
    public const TABLE = 'sc_demand_finance';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    public function upsert(array $row): array
    {
        $now = date('Y-m-d H:i:s');
        $existing = $this->find((string) $row['rfq_no']);
        if ($existing === null) {
            $this->pdo->prepare('INSERT INTO ' . self::TABLE . ' (rfq_no,buyer_id,demand_amount,package_amount,contract_no,contract_amount,order_count,order_amount,deposit_amount,deposit_confirmed,deposit_refunded,status,last_synced_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([(string) $row['rfq_no'], (int) $row['buyer_id'], (float) $row['demand_amount'], (float) $row['package_amount'], (string) $row['contract_no'], (float) $row['contract_amount'], (int) $row['order_count'], (float) $row['order_amount'], (float) $row['deposit_amount'], (float) $row['deposit_confirmed'], (float) $row['deposit_refunded'], (string) $row['status'], $now, $now, $now]);
        } else {
            $this->pdo->prepare('UPDATE ' . self::TABLE . ' SET buyer_id=?,demand_amount=?,package_amount=?,contract_no=?,contract_amount=?,order_count=?,order_amount=?,deposit_amount=?,deposit_confirmed=?,deposit_refunded=?,status=?,last_synced_at=?,updated_at=? WHERE rfq_no=?')
                ->execute([(int) $row['buyer_id'], (float) $row['demand_amount'], (float) $row['package_amount'], (string) $row['contract_no'], (float) $row['contract_amount'], (int) $row['order_count'], (float) $row['order_amount'], (float) $row['deposit_amount'], (float) $row['deposit_confirmed'], (float) $row['deposit_refunded'], (string) $row['status'], $now, $now, (string) $row['rfq_no']]);
        }
        return $this->find((string) $row['rfq_no']) ?? [];
    }

    /** @return array<string,mixed>|null */
    public function find(string $rfqNo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE rfq_no=? LIMIT 1');
        $stmt->execute([$rfqNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->cast($row) : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function listByBuyer(int $buyerId, int $limit = 100): array
    {
        if ($buyerId < 1) { return []; }
        $limit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE buyer_id=? ORDER BY id DESC LIMIT ' . $limit);
        $stmt->execute([$buyerId]);
        return array_map([$this, 'cast'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return array<string,float|int> */
    public function summaryByBuyer(int $buyerId): array
    {
        $out = ['count' => 0, 'demand_amount' => 0.0, 'package_amount' => 0.0, 'contract_amount' => 0.0, 'order_amount' => 0.0, 'deposit_amount' => 0.0, 'deposit_confirmed' => 0.0, 'deposit_refunded' => 0.0];
        if ($buyerId < 1) { return $out; }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) AS count, COALESCE(SUM(demand_amount),0) AS demand_amount, COALESCE(SUM(package_amount),0) AS package_amount, COALESCE(SUM(contract_amount),0) AS contract_amount, COALESCE(SUM(order_amount),0) AS order_amount, COALESCE(SUM(deposit_amount),0) AS deposit_amount, COALESCE(SUM(deposit_confirmed),0) AS deposit_confirmed, COALESCE(SUM(deposit_refunded),0) AS deposit_refunded FROM ' . self::TABLE . ' WHERE buyer_id=?');
        $stmt->execute([$buyerId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        foreach ($out as $key => $_) { $out[$key] = $key === 'count' ? (int) ($row[$key] ?? 0) : round((float) ($row[$key] ?? 0), 2); }
        return $out;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function cast(array $row): array
    {
        return [
            'rfq_no' => (string) ($row['rfq_no'] ?? ''), 'buyer_id' => (int) ($row['buyer_id'] ?? 0),
            'demand_amount' => (float) ($row['demand_amount'] ?? 0), 'package_amount' => (float) ($row['package_amount'] ?? 0),
            'contract_no' => (string) ($row['contract_no'] ?? ''), 'contract_amount' => (float) ($row['contract_amount'] ?? 0),
            'order_count' => (int) ($row['order_count'] ?? 0), 'order_amount' => (float) ($row['order_amount'] ?? 0),
            'deposit_amount' => (float) ($row['deposit_amount'] ?? 0), 'deposit_confirmed' => (float) ($row['deposit_confirmed'] ?? 0),
            'deposit_refunded' => (float) ($row['deposit_refunded'] ?? 0), 'status' => (string) ($row['status'] ?? 'draft'),
            'last_synced_at' => (string) ($row['last_synced_at'] ?? ''),
        ];
    }
}

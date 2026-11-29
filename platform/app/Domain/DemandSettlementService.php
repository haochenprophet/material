<?php
declare(strict_types=1);

/** 需求供应商结算/放款：已支付账单 → 生成结算 → 复核 → 放款。 */
final class DemandSettlementService
{
    private const COMMISSION_RATE = 0.05;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function createFromBill(string $billNo, array $viewer): array
    {
        if (!in_array((string) ($viewer['role'] ?? ''), ['admin', 'finance'], true)) { throw new RuntimeException('只有财务/管理员可以创建结算'); }
        $billing = (new DemandBillingService($this->pdo))->find($billNo);
        if ($billing === null) { throw new RuntimeException('账单不存在'); }
        if ((string) $billing['status'] !== 'paid') { throw new RuntimeException('只有已支付账单可以结算'); }
        $existing = $this->findByBill($billNo);
        if ($existing !== null) { return $existing; }
        $gross = (float) $billing['amount'];
        $commission = round($gross * self::COMMISSION_RATE, 2);
        $net = round($gross - $commission, 2);
        $no = 'STL-DEMAND-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', $billNo . microtime(true)), 0, 8));
        $now = date('Y-m-d H:i:s');
        $this->pdo->prepare('INSERT INTO sc_demand_settlement (settlement_no,bill_no,rfq_no,seller_name,gross_amount,commission,net_amount,status,period,created_at,updated_at) VALUES (?,?,?,?,?,?,?,\'draft\',?,?,?)')
            ->execute([$no, $billNo, (string) $billing['rfq_no'], (string) $billing['seller_name'], $gross, $commission, $net, date('Y-m'), $now, $now]);
        return $this->findByBill($billNo) ?? [];
    }

    /** @return array<string,mixed> */
    public function approve(int $id, array $viewer): array
    {
        if (!in_array((string) ($viewer['role'] ?? ''), ['admin', 'finance'], true)) { throw new RuntimeException('只有财务/管理员可以复核结算'); }
        $row = $this->find($id);
        if ($row === null) { throw new RuntimeException('结算单不存在'); }
        if ((string) $row['status'] !== 'draft') { throw new RuntimeException('只有草稿结算可以复核'); }
        $this->pdo->prepare("UPDATE sc_demand_settlement SET status='approved',approved_at=?,updated_at=? WHERE id=?")->execute([date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $id]);
        return $this->find($id) ?? [];
    }

    /** @return array<string,mixed> */
    public function pay(int $id, array $viewer): array
    {
        if (!in_array((string) ($viewer['role'] ?? ''), ['admin', 'finance'], true)) { throw new RuntimeException('只有财务/管理员可以放款'); }
        $row = $this->find($id);
        if ($row === null) { throw new RuntimeException('结算单不存在'); }
        if ((string) $row['status'] !== 'approved') { throw new RuntimeException('只有已复核结算可以放款'); }
        $this->pdo->prepare("UPDATE sc_demand_settlement SET status='paid',paid_at=?,updated_at=? WHERE id=?")->execute([date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $id]);
        $paid = $this->find($id) ?? [];
        $this->postPayoutEntry($paid);
        (new DemandArApService($this->pdo))->markPayableSettled((string) ($paid['bill_no'] ?? ''));
        try {
            $bankRef = 'STL-' . (string) ($paid['settlement_no'] ?? $id);
            $this->pdo->prepare("INSERT INTO sc_demand_bank_statement (bank_ref,bank_name,direction,amount,currency,occurred_at,status,matched_payment_no,matched_bill_no,note,created_at,updated_at) VALUES (?,?, 'out', ?, 'CNY', ?, 'unmatched', '', ?, ?, ?, ?)")
                ->execute([$bankRef, '平台结算放款', (float) ($paid['net_amount'] ?? 0), date('Y-m-d'), (string) ($paid['bill_no'] ?? ''), '结算放款 ' . (string) ($paid['settlement_no'] ?? ''), date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
        } catch (Throwable) { /* 银行流水失败不阻断放款 */ }
        return $paid;
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        try { $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_settlement WHERE id=? LIMIT 1'); $stmt->execute([$id]); $row = $stmt->fetch(PDO::FETCH_ASSOC); return is_array($row) ? $row : null; } catch (Throwable) { return null; }
    }

    /** @return array<string,mixed>|null */
    public function findByBill(string $billNo): ?array
    {
        try { $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_settlement WHERE bill_no=? LIMIT 1'); $stmt->execute([$billNo]); $row = $stmt->fetch(PDO::FETCH_ASSOC); return is_array($row) ? $row : null; } catch (Throwable) { return null; }
    }

    /** @return array<int,array<string,mixed>> */
    public function list(int $limit = 50): array
    {
        try { return $this->pdo->query('SELECT * FROM sc_demand_settlement ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable) { return []; }
    }

    /** 放款凭证：借应付-卖家，贷支付机构备付金，贷佣金收入。 @param array<string,mixed> $settlement */
    private function postPayoutEntry(array $settlement): void
    {
        $gross = round((float) ($settlement['gross_amount'] ?? 0), 2);
        $net = round((float) ($settlement['net_amount'] ?? 0), 2);
        $commission = round((float) ($settlement['commission'] ?? 0), 2);
        if ($gross <= 0) { return; }
        $accounts = [];
        try {
            $stmt = $this->pdo->prepare('SELECT id,code FROM ledger_account WHERE code IN (\'2202\',\'1001\',\'6002\')');
            $stmt->execute();
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) { $accounts[(string) $row['code']] = (int) $row['id']; }
        } catch (Throwable) { return; }
        if (!isset($accounts['2202'], $accounts['1001'], $accounts['6002'])) { return; }
        $lines = [
            ['account_id' => $accounts['2202'], 'debit' => $gross, 'credit' => 0],
            ['account_id' => $accounts['1001'], 'debit' => 0, 'credit' => $net],
            ['account_id' => $accounts['6002'], 'debit' => 0, 'credit' => $commission],
        ];
        try { (new PdoLedgerRepository($this->pdo))->post('demand-settlement-pay:' . (string) ($settlement['settlement_no'] ?? ''), 'demand_settlement', (string) ($settlement['settlement_no'] ?? ''), $lines); } catch (Throwable) { /* 总账不可用不阻断放款 */ }
    }
}

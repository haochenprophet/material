<?php
declare(strict_types=1);

/** 需求应收/应付子账：账单生成 AR/AP，支持收款、退款/红冲、付款与账龄状态。 */
final class DemandArApService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function canManage(array $viewer): bool
    {
        return in_array((string) ($viewer['role'] ?? ''), ['admin', 'finance'], true);
    }

    /** @return array<int,array<string,mixed>> */
    public function syncBuyer(int $buyerId): array
    {
        if ($buyerId < 1) { return []; }
        $bills = (new DemandBillingService($this->pdo))->listByBuyer($buyerId, 200);
        foreach ($bills as $bill) { $this->syncBill($bill); }
        return $this->listByBuyer($buyerId);
    }

    public function syncBill(array $bill): void
    {
        $billNo = (string) ($bill['bill_no'] ?? '');
        if ($billNo === '') { return; }
        $now = date('Y-m-d H:i:s');
        $due = $bill['due_date'] ?? date('Y-m-d', time() + 86400 * 30);
        $existing = $this->receivable($billNo);
        if ($existing === null) {
            $this->pdo->prepare('INSERT INTO sc_demand_receivable (bill_no,rfq_no,buyer_id,order_no,amount,received_amount,status,due_date,created_at,updated_at) VALUES (?,?,?,?,?,0,\'open\',?,?,?)')
                ->execute([$billNo, (string) $bill['rfq_no'], (int) ($bill['buyer_id'] ?? 0), (string) ($bill['order_no'] ?? ''), (float) ($bill['amount'] ?? 0), $due, $now, $now]);
        }
        $payable = $this->payable($billNo);
        if ($payable === null) {
            $this->pdo->prepare('INSERT INTO sc_demand_payable (bill_no,rfq_no,seller_code,seller_name,order_no,amount,paid_amount,status,due_date,created_at,updated_at) VALUES (?,?,?,?,?,?,0,\'open\',?,?,?)')
                ->execute([$billNo, (string) $bill['rfq_no'], '', (string) ($bill['seller_name'] ?? ''), (string) ($bill['order_no'] ?? ''), (float) ($bill['amount'] ?? 0), $due, $now, $now]);
        }
    }

    public function recordReceipt(string $billNo, float $amount, array $viewer, string $note = ''): array
    {
        if (!$this->canManage($viewer)) { throw new RuntimeException('只有平台财务可以登记收款'); }
        if (!is_finite($amount) || $amount <= 0) { throw new InvalidArgumentException('收款金额必须大于 0'); }
        $ar = $this->receivable($billNo);
        if ($ar === null) { throw new RuntimeException('应收账单不存在'); }
        $outstanding = (float) $ar['amount'] - (float) $ar['received_amount'];
        if ($amount > $outstanding + 0.0001) { throw new InvalidArgumentException('收款金额不能超过未收金额'); }
        $newReceived = round((float) $ar['received_amount'] + $amount, 2);
        $status = $newReceived >= (float) $ar['amount'] - 0.01 ? 'settled' : 'partial';
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE sc_demand_receivable SET received_amount=?,status=?,last_receipt_at=?,updated_at=? WHERE bill_no=?')
                ->execute([$newReceived, $status, $now, $now, $billNo]);
            $this->pdo->prepare('INSERT INTO sc_demand_finance_txn (side,bill_no,txn_type,amount,note,actor_id,created_at) VALUES (\'receivable\',?,\'receipt\',?,?,?,?)')
                ->execute([$billNo, $amount, mb_substr($note, 0, 500), (int) ($viewer['id'] ?? 0), $now]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return $this->receivable($billNo) ?? [];
    }

    public function recordReceivableAdjustment(string $billNo, float $amount, string $type, array $viewer, string $note = ''): array
    {
        if (!$this->canManage($viewer)) { throw new RuntimeException('只有平台财务可以冲账'); }
        if (!in_array($type, ['refund', 'red'], true)) { throw new InvalidArgumentException('冲账类型非法'); }
        if (!is_finite($amount) || $amount <= 0) { throw new InvalidArgumentException('冲账金额必须大于 0'); }
        $ar = $this->receivable($billNo);
        if ($ar === null) { throw new RuntimeException('应收账单不存在'); }
        if ($amount > (float) $ar['received_amount'] + 0.0001) { throw new InvalidArgumentException('冲账金额不能超过已收金额'); }
        $newReceived = round(max(0, (float) $ar['received_amount'] - $amount), 2);
        $status = $newReceived <= 0.0 ? 'open' : ($newReceived >= (float) $ar['amount'] - 0.01 ? 'settled' : 'partial');
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE sc_demand_receivable SET received_amount=?,status=?,updated_at=? WHERE bill_no=?')->execute([$newReceived, $status, $now, $billNo]);
            $this->pdo->prepare('INSERT INTO sc_demand_finance_txn (side,bill_no,txn_type,amount,note,actor_id,created_at) VALUES (\'receivable\',?,?,?,?,?,?)')
                ->execute([$billNo, $type, $amount, mb_substr($note, 0, 500), (int) ($viewer['id'] ?? 0), $now]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return $this->receivable($billNo) ?? [];
    }

    public function payPayable(string $billNo, float $amount, array $viewer, string $note = ''): array
    {
        if (!$this->canManage($viewer)) { throw new RuntimeException('只有平台财务可以登记付款'); }
        if (!is_finite($amount) || $amount <= 0) { throw new InvalidArgumentException('付款金额必须大于 0'); }
        $ap = $this->payable($billNo);
        if ($ap === null) { throw new RuntimeException('应付账单不存在'); }
        $outstanding = (float) $ap['amount'] - (float) $ap['paid_amount'];
        if ($amount > $outstanding + 0.0001) { throw new InvalidArgumentException('付款金额不能超过未付金额'); }
        $newPaid = round((float) $ap['paid_amount'] + $amount, 2);
        $status = $newPaid >= (float) $ap['amount'] - 0.01 ? 'settled' : 'partial';
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE sc_demand_payable SET paid_amount=?,status=?,last_payment_at=?,updated_at=? WHERE bill_no=?')
                ->execute([$newPaid, $status, $now, $now, $billNo]);
            $this->pdo->prepare('INSERT INTO sc_demand_finance_txn (side,bill_no,txn_type,amount,note,actor_id,created_at) VALUES (\'payable\',?,\'payment\',?,?,?,?)')
                ->execute([$billNo, $amount, mb_substr($note, 0, 500), (int) ($viewer['id'] ?? 0), $now]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return $this->payable($billNo) ?? [];
    }

    /** @return array<int,array<string,mixed>> */
    public function listByBuyer(int $buyerId, int $limit = 100): array
    {
        if ($buyerId < 1) { return []; }
        $limit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_receivable WHERE buyer_id=? ORDER BY id DESC LIMIT ' . $limit);
        $stmt->execute([$buyerId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $row['payable'] = $this->payable((string) $row['bill_no']);
            $row['status'] = $this->overdueStatus((string) $row['status'], $row['due_date'] ?? null, (float) $row['amount'], (float) $row['received_amount']);
        }
        unset($row);
        return $rows;
    }

    /** @return array<string,float|int> */
    public function summary(int $buyerId): array
    {
        $out = ['receivable' => 0.0, 'received' => 0.0, 'outstanding' => 0.0, 'payable' => 0.0, 'paid' => 0.0, 'open_bills' => 0];
        if ($buyerId < 1) { return $out; }
        try {
            $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(amount),0) AS a, COALESCE(SUM(received_amount),0) AS r, SUM(CASE WHEN status<>'settled' THEN 1 ELSE 0 END) AS o FROM sc_demand_receivable WHERE buyer_id=?");
            $stmt->execute([$buyerId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $out['receivable'] = round((float) ($row['a'] ?? 0), 2);
            $out['received'] = round((float) ($row['r'] ?? 0), 2);
            $out['outstanding'] = round(max(0, $out['receivable'] - $out['received']), 2);
            $out['open_bills'] = (int) ($row['o'] ?? 0);
            $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(amount),0) AS a, COALESCE(SUM(paid_amount),0) AS p FROM sc_demand_payable WHERE bill_no IN (SELECT bill_no FROM sc_demand_receivable WHERE buyer_id=?)');
            $stmt->execute([$buyerId]);
            $p = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $out['payable'] = round((float) ($p['a'] ?? 0), 2);
            $out['paid'] = round((float) ($p['p'] ?? 0), 2);
        } catch (Throwable) {}
        return $out;
    }

    /** @return array<string,mixed>|null */
    private function receivable(string $billNo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_receivable WHERE bill_no=? LIMIT 1');
        $stmt->execute([$billNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    private function payable(string $billNo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_payable WHERE bill_no=? LIMIT 1');
        $stmt->execute([$billNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function overdueStatus(string $status, ?string $dueDate, float $amount, float $received): string
    {
        if (in_array($status, ['settled', 'void'], true)) { return $status; }
        if ($dueDate !== null && $dueDate !== '' && $dueDate < date('Y-m-d') && $amount > $received) { return 'overdue'; }
        return $status;
    }
}

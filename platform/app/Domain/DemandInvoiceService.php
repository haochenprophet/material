<?php
declare(strict_types=1);

/** 需求发票生命周期：蓝票登记、作废、红冲，以及账单部分退款分摊。 */
final class DemandInvoiceService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    private function canManage(array $viewer): bool
    {
        return in_array((string) ($viewer['role'] ?? ''), ['admin', 'finance'], true);
    }

    /** @return array<string,mixed> */
    public function issue(string $billNo, string $invoiceNo, string $title, string $taxNo, array $viewer): array
    {
        if (!$this->canManage($viewer)) { throw new RuntimeException('只有平台财务可以登记发票'); }
        $invoiceNo = strtoupper(trim($invoiceNo));
        if (preg_match('/^[A-Z0-9-]{4,40}$/', $invoiceNo) !== 1) { throw new InvalidArgumentException('发票号格式非法'); }
        $billing = (new DemandBillingService($this->pdo))->find($billNo);
        if ($billing === null) { throw new RuntimeException('账单不存在'); }
        $existing = $this->find($invoiceNo);
        if ($existing !== null) { return $existing; }
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO sc_demand_invoice (invoice_no,bill_no,rfq_no,invoice_type,original_invoice_no,amount,tax_amount,title,tax_no,status,reason,issued_by,issued_at,created_at) VALUES (?,?,?,\'blue\',\'\',?,?,?,?,\'issued\',\'\',?,?,?)')
                ->execute([$invoiceNo, $billNo, (string) $billing['rfq_no'], (float) $billing['amount'], (float) $billing['tax_amount'], mb_substr($title, 0, 200), mb_substr($taxNo, 0, 40), (int) ($viewer['id'] ?? 0), $now, $now]);
            $this->pdo->prepare("UPDATE sc_demand_billing SET invoice_no=?,invoice_title=?,invoice_tax_no=?,status=CASE WHEN status='draft' THEN 'issued' ELSE status END,issued_at=COALESCE(issued_at,?),updated_at=? WHERE bill_no=?")
                ->execute([$invoiceNo, mb_substr($title, 0, 200), mb_substr($taxNo, 0, 40), $now, $now, $billNo]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return $this->find($invoiceNo) ?? [];
    }

    /** @return array<string,mixed> */
    public function void(string $invoiceNo, string $reason, array $viewer): array
    {
        if (!$this->canManage($viewer)) { throw new RuntimeException('只有平台财务可以作废发票'); }
        $invoice = $this->find($invoiceNo);
        if ($invoice === null) { throw new RuntimeException('发票不存在'); }
        if ((string) $invoice['status'] !== 'issued') { throw new RuntimeException('只有已开具发票可以作废'); }
        $now = date('Y-m-d H:i:s');
        $this->pdo->prepare("UPDATE sc_demand_invoice SET status='void',reason=?,created_at=created_at WHERE invoice_no=?")->execute([mb_substr($reason, 0, 500), $invoiceNo]);
        if ((string) $invoice['invoice_type'] === 'blue') {
            $this->pdo->prepare('UPDATE sc_demand_billing SET invoice_no=\'\',updated_at=? WHERE bill_no=? AND invoice_no=?')->execute([$now, (string) $invoice['bill_no'], $invoiceNo]);
        }
        return $this->find($invoiceNo) ?? [];
    }

    /** @return array<string,mixed> */
    public function red(string $invoiceNo, string $reason, array $viewer): array
    {
        if (!$this->canManage($viewer)) { throw new RuntimeException('只有平台财务可以红冲发票'); }
        $invoice = $this->find($invoiceNo);
        if ($invoice === null) { throw new RuntimeException('发票不存在'); }
        if ((string) $invoice['status'] !== 'issued' || (string) $invoice['invoice_type'] !== 'blue') { throw new RuntimeException('只有已开具蓝票可以红冲'); }
        $redNo = 'RED-' . $invoiceNo . '-' . strtoupper(substr(hash('sha256', $invoiceNo . ':' . $reason), 0, 4));
        $existing = $this->find($redNo);
        if ($existing !== null) { return $existing; }
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO sc_demand_invoice (invoice_no,bill_no,rfq_no,invoice_type,original_invoice_no,amount,tax_amount,title,tax_no,status,reason,issued_by,issued_at,created_at) VALUES (?,?,?,\'red\',?,?,?,?,?,\'issued\',?,?,?,?)')
                ->execute([$redNo, (string) $invoice['bill_no'], (string) $invoice['rfq_no'], $invoiceNo, -abs((float) $invoice['amount']), -abs((float) $invoice['tax_amount']), (string) $invoice['title'], (string) $invoice['tax_no'], mb_substr($reason, 0, 500), (int) ($viewer['id'] ?? 0), $now, $now]);
            $this->pdo->prepare("UPDATE sc_demand_invoice SET status='red',reason=? WHERE invoice_no=?")->execute([mb_substr($reason, 0, 500), $invoiceNo]);
            $this->pdo->prepare("UPDATE sc_demand_billing SET invoice_no=?,updated_at=? WHERE bill_no=?")->execute([$redNo, $now, (string) $invoice['bill_no']]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return $this->find($redNo) ?? [];
    }

    /** @return array<string,mixed> */
    public function refund(string $billNo, float $amount, string $reason, array $viewer): array
    {
        if (!$this->canManage($viewer)) { throw new RuntimeException('只有平台财务可以登记退款'); }
        if (!is_finite($amount) || $amount <= 0) { throw new InvalidArgumentException('退款金额必须大于 0'); }
        $billing = (new DemandBillingService($this->pdo))->find($billNo);
        if ($billing === null) { throw new RuntimeException('账单不存在'); }
        if ($amount > (float) $billing['paid_amount'] + 0.0001) { throw new InvalidArgumentException('退款金额不能超过已支付金额'); }
        $now = date('Y-m-d H:i:s');
        $newPaid = round(max(0, (float) $billing['paid_amount'] - $amount), 2);
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO sc_demand_billing_refund (bill_no,rfq_no,amount,reason,actor_id,created_at) VALUES (?,?,?,?,?,?)')
                ->execute([$billNo, (string) $billing['rfq_no'], $amount, mb_substr($reason, 0, 500), (int) ($viewer['id'] ?? 0), $now]);
            $status = $newPaid >= (float) $billing['amount'] - 0.01 ? 'paid' : ((string) $billing['status'] === 'paid' ? 'issued' : (string) $billing['status']);
            $this->pdo->prepare('UPDATE sc_demand_billing SET paid_amount=?,status=?,updated_at=? WHERE bill_no=?')->execute([$newPaid, $status, $now, $billNo]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return ['bill_no' => $billNo, 'refund_amount' => $amount, 'paid_amount' => $newPaid, 'status' => $status];
    }

    /** @return array<string,mixed>|null */
    public function find(string $invoiceNo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_invoice WHERE invoice_no=? LIMIT 1');
        $stmt->execute([$invoiceNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function listByBuyer(int $buyerId, int $limit = 100): array
    {
        if ($buyerId < 1) { return []; }
        $limit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare('SELECT i.* FROM sc_demand_invoice i JOIN sc_demand_billing b ON b.bill_no=i.bill_no WHERE b.buyer_id=? ORDER BY i.id DESC LIMIT ' . $limit);
        $stmt->execute([$buyerId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

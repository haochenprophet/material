<?php
declare(strict_types=1);

/** 需求账单/发票闭环：订单生成账单，开票登记，支付回写，形成需求-合同-订单-账单-发票-支付链路。 */
final class DemandBillingService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function canManage(array $viewer): bool
    {
        return in_array((string) ($viewer['role'] ?? ''), ['admin', 'finance'], true);
    }

    public function syncFromDemand(string $rfqNo): array
    {
        $finance = (new PdoDemandFinanceRepository($this->pdo))->find($rfqNo);
        if ($finance === null) { return []; }
        $orders = [];
        try {
            $stmt = $this->pdo->prepare("SELECT order_no,seller_code,seller_name,title,amount,currency,contract_no FROM sc_trade_order WHERE source_no=? AND status<>'cancelled'");
            $stmt->execute([$rfqNo]);
            $orders = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {}
        $bills = [];
        foreach ($orders as $order) {
            $orderNo = (string) ($order['order_no'] ?? '');
            if ($orderNo === '') { continue; }
            $existing = $this->findByOrder($orderNo);
            if ($existing === null) {
                $billNo = 'BILL-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', $rfqNo . ':' . $orderNo), 0, 8));
                $amount = (float) ($order['amount'] ?? 0);
                $now = date('Y-m-d H:i:s');
                $this->pdo->prepare('INSERT INTO sc_demand_billing (bill_no,rfq_no,contract_no,order_no,buyer_id,seller_code,seller_name,amount,currency,tax_rate,tax_amount,status,due_date,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,0.13,?,\'draft\',?,?,?)')
                    ->execute([$billNo, $rfqNo, (string) ($order['contract_no'] ?? ''), $orderNo, (int) ($finance['buyer_id'] ?? 0), (string) ($order['seller_code'] ?? ''), (string) ($order['seller_name'] ?? ''), $amount, (string) ($order['currency'] ?? 'CNY'), round($amount / 1.13 * 0.13, 2), date('Y-m-d', time() + 86400 * 30), $now, $now]);
                $existing = $this->findByOrder($orderNo);
            }
            if ($existing !== null) { $bills[] = $existing; }
        }
        return $bills;
    }

    /** @return array<string,mixed>|null */
    public function findByOrder(string $orderNo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_billing WHERE order_no=? LIMIT 1');
        $stmt->execute([$orderNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->cast($row) : null;
    }

    /** @return array<string,mixed>|null */
    public function find(string $billNo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_billing WHERE bill_no=? LIMIT 1');
        $stmt->execute([$billNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->cast($row) : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function listByBuyer(int $buyerId, int $limit = 100): array
    {
        if ($buyerId < 1) { return []; }
        $limit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_billing WHERE buyer_id=? ORDER BY id DESC LIMIT ' . $limit);
        $stmt->execute([$buyerId]);
        return array_map([$this, 'cast'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return array<string,float|int> */
    public function summary(int $buyerId): array
    {
        $out = ['count' => 0, 'amount' => 0.0, 'paid' => 0.0, 'outstanding' => 0.0, 'issued' => 0];
        if ($buyerId < 1) { return $out; }
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) AS c, COALESCE(SUM(amount),0) AS a, COALESCE(SUM(paid_amount),0) AS p, SUM(CASE WHEN status='issued' THEN 1 ELSE 0 END) AS i FROM sc_demand_billing WHERE buyer_id=?");
            $stmt->execute([$buyerId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $out = ['count' => (int) ($row['c'] ?? 0), 'amount' => round((float) ($row['a'] ?? 0), 2), 'paid' => round((float) ($row['p'] ?? 0), 2), 'outstanding' => round(max(0, (float) ($row['a'] ?? 0) - (float) ($row['p'] ?? 0)), 2), 'issued' => (int) ($row['i'] ?? 0)];
        } catch (Throwable) {}
        return $out;
    }

    public function issue(string $billNo, array $viewer): void
    {
        if (!$this->canManage($viewer)) { throw new RuntimeException('只有平台财务可以开票'); }
        $bill = $this->find($billNo);
        if ($bill === null) { throw new RuntimeException('账单不存在'); }
        if ((string) $bill['status'] !== 'draft') { throw new RuntimeException('只有草稿账单可以开票'); }
        $this->pdo->prepare("UPDATE sc_demand_billing SET status='issued',issued_at=?,updated_at=? WHERE bill_no=? AND status='draft'")->execute([date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $billNo]);
    }

    public function registerInvoice(string $billNo, string $invoiceNo, string $title, string $taxNo, array $viewer): void
    {
        if (!$this->canManage($viewer)) { throw new RuntimeException('只有平台财务可以登记发票'); }
        $bill = $this->find($billNo);
        if ($bill === null) { throw new RuntimeException('账单不存在'); }
        if (preg_match('/^[A-Za-z0-9-]{4,40}$/', $invoiceNo) !== 1) { throw new InvalidArgumentException('发票号格式非法'); }
        if ((string) $bill['status'] === 'paid') { throw new RuntimeException('已支付账单不可改票'); }
        $this->pdo->prepare("UPDATE sc_demand_billing SET invoice_no=?,invoice_title=?,invoice_tax_no=?,status=CASE WHEN status='draft' THEN 'issued' ELSE status END,issued_at=COALESCE(issued_at,?),updated_at=? WHERE bill_no=?")
            ->execute([$invoiceNo, mb_substr($title, 0, 200), mb_substr($taxNo, 0, 40), date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $billNo]);
    }

    /** 根据订单支付同步账单支付状态。 */
    public function syncPayments(string $billNo, array $viewer): void
    {
        if (!$this->canManage($viewer)) { throw new RuntimeException('只有平台财务可以同步支付'); }
        $bill = $this->find($billNo);
        if ($bill === null) { throw new RuntimeException('账单不存在'); }
        $paid = 0.0;
        try {
            $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(amount-refunded_amount),0) FROM sc_trade_payment WHERE order_no=? AND status IN ('captured','refunded')");
            $stmt->execute([(string) $bill['order_no']]);
            $paid = round((float) $stmt->fetchColumn(), 2);
        } catch (Throwable) {}
        $status = $paid >= (float) $bill['amount'] - 0.01 ? 'paid' : ((string) $bill['status'] === 'draft' ? 'draft' : 'issued');
        $this->pdo->prepare('UPDATE sc_demand_billing SET paid_amount=?,status=?,paid_at=?,updated_at=? WHERE bill_no=?')
            ->execute([$paid, $status, $status === 'paid' ? date('Y-m-d H:i:s') : null, date('Y-m-d H:i:s'), $billNo]);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function cast(array $row): array
    {
        return [
            'bill_no' => (string) ($row['bill_no'] ?? ''), 'rfq_no' => (string) ($row['rfq_no'] ?? ''),
            'contract_no' => (string) ($row['contract_no'] ?? ''), 'order_no' => (string) ($row['order_no'] ?? ''),
            'buyer_id' => (int) ($row['buyer_id'] ?? 0), 'seller_name' => (string) ($row['seller_name'] ?? ''),
            'amount' => (float) ($row['amount'] ?? 0), 'currency' => (string) ($row['currency'] ?? 'CNY'),
            'tax_amount' => (float) ($row['tax_amount'] ?? 0), 'status' => (string) ($row['status'] ?? 'draft'),
            'invoice_no' => (string) ($row['invoice_no'] ?? ''), 'invoice_title' => (string) ($row['invoice_title'] ?? ''),
            'paid_amount' => (float) ($row['paid_amount'] ?? 0), 'due_date' => $row['due_date'] ?? null,
            'issued_at' => $row['issued_at'] ?? null, 'paid_at' => $row['paid_at'] ?? null,
        ];
    }
}

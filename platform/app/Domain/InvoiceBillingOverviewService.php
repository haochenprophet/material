<?php
declare(strict_types=1);

/** 需求账单/发票联动概览：把蓝票、红票、作废、待开票账单和已支付网关放到一屏。 */
final class InvoiceBillingOverviewService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function overview(): array
    {
        $out = ['invoices' => [], 'pending_bills' => [], 'summary' => ['count' => 0, 'amount' => 0.0, 'tax' => 0.0, 'blue' => 0, 'red' => 0, 'void' => 0, 'pending_count' => 0, 'pending_amount' => 0.0, 'gateway_paid' => 0], 'source' => 'database'];
        try {
            $rows = $this->pdo->query('SELECT i.*,b.rfq_no,b.order_no FROM sc_demand_invoice i LEFT JOIN sc_demand_billing b ON b.bill_no=i.bill_no ORDER BY i.id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $out['invoices'] = $rows;
            foreach ($rows as $row) {
                $out['summary']['count']++;
                $out['summary']['amount'] += (float) ($row['amount'] ?? 0);
                $out['summary']['tax'] += (float) ($row['tax_amount'] ?? 0);
                $type = (string) ($row['invoice_type'] ?? '');
                $status = (string) ($row['status'] ?? '');
                if ($type === 'red') { $out['summary']['red']++; }
                elseif ($status === 'void') { $out['summary']['void']++; }
                else { $out['summary']['blue']++; }
            }
            $bills = $this->pdo->query("SELECT bill_no,rfq_no,order_no,amount,paid_amount,status,invoice_no,due_date FROM sc_demand_billing WHERE status IN ('draft','issued') OR invoice_no='' ORDER BY id DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $out['pending_bills'] = $bills;
            foreach ($bills as $bill) { $out['summary']['pending_count']++; $out['summary']['pending_amount'] += (float) ($bill['amount'] ?? 0); }
            $out['summary']['gateway_paid'] = (int) $this->pdo->query("SELECT COUNT(*) FROM sc_payment_gateway_order WHERE status='paid'")->fetchColumn();
            $out['summary']['amount'] = round((float) $out['summary']['amount'], 2);
            $out['summary']['tax'] = round((float) $out['summary']['tax'], 2);
            $out['summary']['pending_amount'] = round((float) $out['summary']['pending_amount'], 2);
        } catch (Throwable) {
            $out['source'] = 'error';
        }
        return $out;
    }
}

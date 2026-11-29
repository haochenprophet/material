<?php
declare(strict_types=1);

/** 自动开票：只有抬头/税号齐备的已支付账单才自动开票，避免合规风险。 */
final class DemandInvoiceAutomationService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function scan(bool $execute = true): array
    {
        $ready = []; $blocked = []; $issued = [];
        try {
            $rows = $this->pdo->query("SELECT bill_no,rfq_no,amount,buyer_id,invoice_title,invoice_tax_no FROM sc_demand_billing WHERE status='paid' AND invoice_no='' ORDER BY id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { $rows = []; }
        foreach ($rows as $row) {
            $title = trim((string) ($row['invoice_title'] ?? ''));
            $taxNo = trim((string) ($row['invoice_tax_no'] ?? ''));
            if ($title === '' || $taxNo === '') { $blocked[] = ['bill_no' => $row['bill_no'], 'reason' => '缺少发票抬头/税号']; continue; }
            $ready[] = $row;
            if (!$execute) { continue; }
            try {
                $invoiceNo = 'INV-AUTO-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', (string) $row['bill_no'] . ':' . microtime(true)), 0, 8));
                $invoice = (new DemandInvoiceService($this->pdo))->issue((string) $row['bill_no'], $invoiceNo, $title, $taxNo, ['id' => 0, 'role' => 'finance', 'name' => '自动开票']);
                $issued[] = ['bill_no' => $row['bill_no'], 'invoice_no' => $invoice['invoice_no'] ?? $invoiceNo];
            } catch (Throwable $e) {
                $blocked[] = ['bill_no' => $row['bill_no'], 'reason' => $e->getMessage()];
            }
        }
        return ['execute' => $execute, 'ready' => count($ready), 'blocked' => count($blocked), 'issued' => $issued, 'blocked_items' => $blocked];
    }

    /** @return array<int,array<string,mixed>> */
    public function pending(): array
    {
        try {
            return $this->pdo->query("SELECT bill_no,rfq_no,amount,buyer_id,invoice_title,invoice_tax_no FROM sc_demand_billing WHERE status='paid' AND invoice_no='' ORDER BY id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { return []; }
    }

    public function saveProfile(string $billNo, string $title, string $taxNo, array $viewer): void
    {
        if (!in_array((string) ($viewer['role'] ?? ''), ['admin', 'finance'], true)) { throw new RuntimeException('只有财务/管理员可以维护开票资料'); }
        $title = trim($title); $taxNo = trim($taxNo);
        if ($title === '' && $taxNo === '') { throw new InvalidArgumentException('至少填写发票抬头或税号'); }
        $this->pdo->prepare('UPDATE sc_demand_billing SET invoice_title=?,invoice_tax_no=?,updated_at=? WHERE bill_no=?')
            ->execute([mb_substr($title, 0, 200), mb_substr($taxNo, 0, 40), date('Y-m-d H:i:s'), $billNo]);
    }
}

<?php
declare(strict_types=1);

/** 发票开出：从已支付/已完成订单生成 blue output invoice；幂等、只读税额计算。 */
final class InvoiceIssueService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function issue(string $orderNo, string $title, string $taxNo, float $taxRate = 13.0, string $direction = 'output'): array
    {
        $orderNo = strtoupper(trim($orderNo));
        if ($orderNo === '' || $title === '' || $taxNo === '') { throw new InvalidArgumentException('订单、抬头、税号不能为空'); }
        if (!in_array($direction, ['output', 'input'], true)) { throw new InvalidArgumentException('发票方向非法'); }
        if ($taxRate < 0 || $taxRate > 100) { throw new InvalidArgumentException('税率非法'); }
        $stmt = $this->pdo->prepare('SELECT id,total,currency,status FROM sales_order WHERE order_no=? LIMIT 1');
        $stmt->execute([$orderNo]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($order)) { throw new RuntimeException('订单不存在'); }
        if (!in_array((string) $order['status'], ['paid', 'completed'], true)) { throw new RuntimeException('只有已支付/已完成订单可开票'); }
        $repo = new PdoInvoiceRepository($this->pdo);
        $existing = $repo->findByOrder((int) $order['id']);
        if ($existing !== null) {
            return ['invoice_no' => (string) $existing['invoice_no'], 'amount' => (float) $existing['amount'], 'tax_amount' => (float) $existing['tax_amount'], 'duplicate' => true];
        }
        $gross = (float) $order['total'];
        $taxAmount = round($gross * $taxRate / (100 + $taxRate), 4);
        $settlementId = null;
        try {
            $stmt = $this->pdo->prepare('SELECT settlement_id FROM settlement_line WHERE order_id=? ORDER BY id DESC LIMIT 1');
            $stmt->execute([(int) $order['id']]);
            $sid = $stmt->fetchColumn();
            if ($sid !== false) { $settlementId = (int) $sid; }
        } catch (Throwable) { }
        $invoiceNo = 'INV-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $id = $repo->create([
            'invoice_no' => $invoiceNo, 'order_id' => (int) $order['id'], 'settlement_id' => $settlementId,
            'type' => 'vat', 'direction' => $direction, 'kind' => 'blue', 'title' => $title, 'tax_no' => $taxNo,
            'amount' => $gross, 'tax_rate' => $taxRate, 'tax_amount' => $taxAmount, 'currency' => (string) ($order['currency'] ?? 'CNY'),
            'status' => 'issued', 'issued_at' => date('Y-m-d H:i:s'),
        ]);
        return ['id' => $id, 'invoice_no' => $invoiceNo, 'amount' => $gross, 'tax_amount' => $taxAmount, 'duplicate' => false];
    }
}

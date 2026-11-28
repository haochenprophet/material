<?php
declare(strict_types=1);

/**
 * 订单支付/结算动作：只调用已有 OrderLifecycleService，不直接改资金字段。
 * 支付为沙箱回执语义；结算按订单已支付状态生成 settlement。
 */
final class OrderSettlementActionService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function payOrder(string $orderNo, string $externalId = ''): array
    {
        $orderNo = trim($orderNo);
        if ($orderNo === '') { throw new InvalidArgumentException('订单号非法'); }
        $stmt = $this->pdo->prepare("SELECT p.payment_no FROM payment p JOIN sales_order o ON o.id=p.order_id WHERE o.order_no=? AND p.status IN ('created','processing') ORDER BY p.id ASC LIMIT 1");
        $stmt->execute([$orderNo]);
        $paymentNo = $stmt->fetchColumn();
        if ($paymentNo === false || (string) $paymentNo === '') { throw new RuntimeException('没有可支付的支付单'); }
        $externalId = trim($externalId);
        if ($externalId === '') { $externalId = 'SANDBOX-' . strtoupper(bin2hex(random_bytes(6))); }
        return (new OrderLifecycleService($this->pdo))->pay((string) $paymentNo, $externalId);
    }

    public function settleOrder(string $orderNo): array
    {
        $orderNo = trim($orderNo);
        if ($orderNo === '') { throw new InvalidArgumentException('订单号非法'); }
        $periodStart = date('Y-m-01');
        $periodEnd = date('Y-m-t');
        return (new CommissionSettlementService($this->pdo))->settle($orderNo, $periodStart, $periodEnd);
    }

    public function cancelOrder(string $orderNo): void
    {
        $orderNo = trim($orderNo);
        if ($orderNo === '') { throw new InvalidArgumentException('订单号非法'); }
        $orderStmt = $this->pdo->prepare('SELECT id FROM sales_order WHERE order_no=? LIMIT 1');
        $orderStmt->execute([$orderNo]);
        $orderId = (int) $orderStmt->fetchColumn();
        (new OrderLifecycleService($this->pdo))->cancel($orderNo);
        if ($orderId < 1) { return; }
        $lines = $this->pdo->prepare('SELECT listing_id,qty FROM sales_order_line WHERE order_id=? AND listing_id IS NOT NULL');
        $lines->execute([$orderId]);
        $upd = $this->pdo->prepare('UPDATE listing SET quantity=quantity+? WHERE id=? AND deleted_at IS NULL');
        foreach ($lines->fetchAll(PDO::FETCH_ASSOC) ?: [] as $line) {
            $upd->execute([(float) $line['qty'], (int) $line['listing_id']]);
        }
    }
}

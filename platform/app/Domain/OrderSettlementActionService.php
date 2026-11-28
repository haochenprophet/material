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
        $result = (new OrderLifecycleService($this->pdo))->pay((string) $paymentNo, $externalId);
        $this->consumeReservations($orderNo);
        try {
            $scId = (new ServiceChargeService(new PdoServiceChargeRepository($this->pdo)))->fulfillmentForOrder($orderNo);
            if ($scId !== null) { AppLog::info('service_charge.auto', ['order_no' => $orderNo, 'service_charge_id' => $scId, 'type' => 'fulfillment']); }
        } catch (Throwable $e) {
            // 支付已成功，服务费失败不应回滚资金；但必须留痕便于补单。
            AppLog::warning(__FILE__, $e);
        }
        return $result;
    }

    private function consumeReservations(string $orderNo): void
    {
        try {
            $order = $this->pdo->prepare('SELECT id FROM sales_order WHERE order_no=? LIMIT 1');
            $order->execute([$orderNo]);
            $orderId = (int) $order->fetchColumn();
            if ($orderId < 1) { return; }
            $rows = $this->pdo->prepare("SELECT material_id,warehouse_id,qty FROM stock_reservation WHERE ref_type='order' AND ref_id=? AND status='active'");
            $rows->execute([$orderNo]);
            foreach ($rows->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $this->pdo->prepare('UPDATE stock_balance SET on_hand=CASE WHEN on_hand>=? THEN on_hand-? ELSE 0 END, reserved=CASE WHEN reserved>=? THEN reserved-? ELSE 0 END WHERE material_id=? AND warehouse_id=? AND lot_id=0')
                    ->execute([(float) $r['qty'], (float) $r['qty'], (float) $r['qty'], (float) $r['qty'], (int) $r['material_id'], (int) $r['warehouse_id']]);
            }
            $this->pdo->prepare("UPDATE stock_reservation SET status='consumed' WHERE ref_type='order' AND ref_id=? AND status='active'")->execute([$orderNo]);
        } catch (Throwable $e) {
            // 支付已完成，库存核销失败需留痕，由对账/补偿任务处理。
            AppLog::warning(__FILE__, $e);
        }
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

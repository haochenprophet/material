<?php
declare(strict_types=1);

/**
 * 统一交易闭环查询服务：兼容 M05 sc_trade_order 与商城 sales_order。
 * 只读聚合，不修改业务表；缺失表/字段时逐项降级为 0。
 */
final class TradeJourneyService
{
    public function __construct(private readonly ?PDO $pdo = null)
    {
    }

    /** @return array<string,mixed>|null */
    public function find(string $orderNo): ?array
    {
        $orderNo = strtoupper(trim($orderNo));
        if ($orderNo === '' || $this->pdo === null) { return null; }
        $order = $this->findTradeOrder($orderNo);
        $source = 'trade_order';
        if ($order === null) {
            $order = $this->findSalesOrder($orderNo);
            $source = 'sales_order';
        }
        if ($order === null) { return null; }
        $commerceId = (int) ($order['commerce_id'] ?? 0);
        if ($commerceId < 1) {
            $commerceId = $this->commerceOrderId($orderNo);
        }
        $shipments = $this->shipmentEvents($commerceId);
        $provenance = $this->materialProvenance($commerceId);
        $afterSales = $this->afterSales($orderNo);
        $status = (string) ($order['status'] ?? '');
        $hasTrace = $provenance > 0;
        $hasAfterSales = $afterSales > 0;
        $journey = TradeClosedLoopService::stages($status, $shipments, $hasTrace, $hasAfterSales);
        return [
            'order' => $order,
            'source' => $source,
            'shipment_events' => $shipments,
            'material_provenance' => $provenance,
            'after_sales' => $afterSales,
            'stages' => $journey,
            'next' => TradeClosedLoopService::nextAction($status),
        ];
    }

    /** @return array<string,mixed> */
    public function overview(): array
    {
        $out = [
            'trade_orders' => 0, 'commerce_orders' => 0, 'pending' => 0, 'shipped' => 0,
            'completed' => 0, 'cancelled' => 0, 'shipments' => 0, 'delivered' => 0,
            'inspections' => 0, 'provenance' => 0, 'after_sales' => 0, 'source' => 'database',
        ];
        if ($this->pdo === null) { $out['source'] = 'empty'; return $out; }
        $out['trade_orders'] = $this->count('SELECT COUNT(*) FROM sc_trade_order');
        $out['commerce_orders'] = $this->count('SELECT COUNT(*) FROM sales_order');
        $out['pending'] = $this->count("SELECT COUNT(*) FROM sc_trade_order WHERE status IN ('pending_confirm','confirmed')");
        $out['shipped'] = $this->count("SELECT COUNT(*) FROM sc_trade_order WHERE status='shipped'");
        $out['completed'] = $this->count("SELECT COUNT(*) FROM sc_trade_order WHERE status='completed'") + $this->count("SELECT COUNT(*) FROM sales_order WHERE status IN ('completed','received')");
        $out['cancelled'] = $this->count("SELECT COUNT(*) FROM sc_trade_order WHERE status='cancelled'");
        $out['shipments'] = $this->count('SELECT COUNT(*) FROM shipment');
        $out['delivered'] = $this->count("SELECT COUNT(*) FROM shipment WHERE status='delivered'");
        $out['inspections'] = $this->count('SELECT COUNT(*) FROM sc_inspection');
        $out['provenance'] = $this->count('SELECT COUNT(*) FROM material_provenance');
        $out['after_sales'] = $this->count("SELECT COUNT(*) FROM sc_after_sales_case WHERE status NOT IN ('closed','cancelled')");
        return $out;
    }

    /** @return array<string,mixed>|null */
    private function findTradeOrder(string $orderNo): ?array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT order_no,title,status,amount,currency,buyer_id,seller_name,created_at,paid_at,shipped_at,completed_at FROM sc_trade_order WHERE order_no=? LIMIT 1');
            $stmt->execute([$orderNo]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) { return null; }
            $row['commerce_id'] = $this->commerceOrderId($orderNo);
            $row['amount_display'] = number_format((float) ($row['amount'] ?? 0), 2);
            return $row;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string,mixed>|null */
    private function findSalesOrder(string $orderNo): ?array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT id,order_no,status,total,currency,buyer_user_id,seller_org_id,created_at,paid_at,completed_at FROM sales_order WHERE order_no=? LIMIT 1');
            $stmt->execute([$orderNo]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) { return null; }
            $row['title'] = '交易订单 ' . $orderNo;
            $row['commerce_id'] = (int) ($row['id'] ?? 0);
            $row['amount'] = $row['total'] ?? 0;
            $row['amount_display'] = number_format((float) ($row['amount'] ?? 0), 2);
            return $row;
        } catch (Throwable) {
            return null;
        }
    }

    private function commerceOrderId(string $orderNo): int
    {
        try {
            $stmt = $this->pdo->prepare('SELECT id FROM sales_order WHERE order_no=? LIMIT 1');
            $stmt->execute([$orderNo]);
            return (int) ($stmt->fetchColumn() ?: 0);
        } catch (Throwable) {
            return 0;
        }
    }

    /** @return array<int,array<string,mixed>> */
    private function shipmentEvents(int $orderId): array
    {
        if ($orderId < 1) { return []; }
        try {
            $stmt = $this->pdo->prepare('SELECT e.status,e.source,e.note,e.occurred_at FROM shipment_event e JOIN shipment s ON s.id=e.shipment_id WHERE s.order_id=? ORDER BY e.id ASC');
            $stmt->execute([$orderId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    private function materialProvenance(int $orderId): int
    {
        if ($orderId < 1) { return 0; }
        try {
            $stmt = $this->pdo->prepare('SELECT COUNT(DISTINCT p.id) FROM sales_order_line l JOIN material_provenance p ON p.material_id=l.material_id WHERE l.order_id=?');
            $stmt->execute([$orderId]);
            return (int) ($stmt->fetchColumn() ?: 0);
        } catch (Throwable) {
            return 0;
        }
    }

    private function afterSales(string $orderNo): int
    {
        try {
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM sc_after_sales_case WHERE order_no=?');
            $stmt->execute([$orderNo]);
            return (int) ($stmt->fetchColumn() ?: 0);
        } catch (Throwable) {
            return 0;
        }
    }

    private function count(string $sql): int
    {
        try {
            return (int) ($this->pdo?->query($sql)?->fetchColumn() ?: 0);
        } catch (Throwable) {
            return 0;
        }
    }
}

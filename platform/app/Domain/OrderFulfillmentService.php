<?php
declare(strict_types=1);

/** 订单发货/收货：写 shipment，推进 sales_order 状态；不删除。 */
final class OrderFulfillmentService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{shipment_no:string,duplicate:bool} */
    public function ship(string $orderNo, string $carrier, string $trackingNo): array
    {
        $orderNo = trim($orderNo);
        if ($orderNo === '' || $carrier === '' || $trackingNo === '') { throw new InvalidArgumentException('订单/承运商/运单号不能为空'); }
        $stmt = $this->pdo->prepare('SELECT id,status FROM sales_order WHERE order_no=? LIMIT 1');
        $stmt->execute([$orderNo]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($order)) { throw new RuntimeException('订单不存在'); }
        $existing = $this->pdo->prepare('SELECT shipment_no FROM shipment WHERE order_id=? AND status IN (\'shipped\',\'in_transit\') ORDER BY id DESC LIMIT 1');
        $existing->execute([(int) $order['id']]);
        $no = $existing->fetchColumn();
        if ($no !== false) { return ['shipment_no' => (string) $no, 'duplicate' => true]; }
        if ((string) $order['status'] !== 'paid') { throw new RuntimeException('只有已支付订单可发货'); }
        $shipmentNo = 'SHP-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $uuid = sprintf('%s-%s-%s-%s-%s', bin2hex(random_bytes(4)), bin2hex(random_bytes(2)), bin2hex(random_bytes(2)), bin2hex(random_bytes(2)), bin2hex(random_bytes(6)));
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("INSERT INTO shipment (shipment_no,order_id,type,carrier,tracking_no,status,shipped_at,uuid) VALUES (?,?,'outbound',?,?,'shipped',CURRENT_TIMESTAMP,?)")
                ->execute([$shipmentNo, (int) $order['id'], $carrier, $trackingNo, $uuid]);
            $this->pdo->prepare("UPDATE sales_order SET status='shipped' WHERE id=? AND status='paid'")->execute([(int) $order['id']]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return ['shipment_no' => $shipmentNo, 'duplicate' => false];
    }

    public function receive(string $orderNo): void
    {
        $orderNo = trim($orderNo);
        if ($orderNo === '') { throw new InvalidArgumentException('订单号非法'); }
        $stmt = $this->pdo->prepare('SELECT id,status FROM sales_order WHERE order_no=? LIMIT 1');
        $stmt->execute([$orderNo]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($order)) { throw new RuntimeException('订单不存在'); }
        if ((string) $order['status'] !== 'shipped') { throw new RuntimeException('只有已发货订单可确认收货'); }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE shipment SET status='delivered',delivered_at=CURRENT_TIMESTAMP WHERE order_id=? AND status IN ('shipped','in_transit')")->execute([(int) $order['id']]);
            $this->pdo->prepare("UPDATE sales_order SET status='received' WHERE id=? AND status='shipped'")->execute([(int) $order['id']]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }
}

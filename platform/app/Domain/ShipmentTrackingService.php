<?php
declare(strict_types=1);

/** 物流轨迹：append-only shipment_event，推进 shipment/order 状态。 */
final class ShipmentTrackingService
{
    public const STATUSES = ['picked_up', 'in_transit', 'out_for_delivery', 'delivered', 'exception', 'returned'];
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{event_id:int,status:string} */
    public function append(string $orderNo, string $status, string $note = '', string $source = 'manual'): array
    {
        $orderNo = trim($orderNo);
        $status = strtolower(trim($status));
        if ($orderNo === '' || !in_array($status, self::STATUSES, true)) { throw new InvalidArgumentException('订单/轨迹状态非法'); }
        $stmt = $this->pdo->prepare("SELECT s.id,s.status FROM shipment s JOIN sales_order o ON o.id=s.order_id WHERE o.order_no=? AND s.status NOT IN ('delivered','returned') ORDER BY s.id DESC LIMIT 1");
        $stmt->execute([$orderNo]);
        $shipment = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($shipment)) { throw new RuntimeException('没有可更新的发货单'); }
        $uuid = sprintf('%s-%s-%s-%s-%s', bin2hex(random_bytes(4)), bin2hex(random_bytes(2)), bin2hex(random_bytes(2)), bin2hex(random_bytes(2)), bin2hex(random_bytes(6)));
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("INSERT INTO shipment_event (shipment_id,status,source,note,occurred_at,payload_json,uuid) VALUES (?,?,?,?,CURRENT_TIMESTAMP,NULL,?)")
                ->execute([(int) $shipment['id'], $status, mb_substr($source, 0, 16), mb_substr($note, 0, 255), $uuid]);
            $eventId = (int) $this->pdo->lastInsertId();
            $shipStatus = $status === 'delivered' ? 'delivered' : ($status === 'returned' ? 'returned' : ($status === 'picked_up' ? 'picked_up' : ($status === 'exception' ? 'exception' : 'in_transit')));
            $this->pdo->prepare('UPDATE shipment SET status=?, delivered_at=CASE WHEN ?=\'delivered\' THEN CURRENT_TIMESTAMP ELSE delivered_at END WHERE id=?')
                ->execute([$shipStatus, $status, (int) $shipment['id']]);
            if ($status === 'delivered') {
                $this->pdo->prepare("UPDATE sales_order SET status='received' WHERE id=(SELECT order_id FROM shipment WHERE id=?) AND status='shipped'")
                    ->execute([(int) $shipment['id']]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return ['event_id' => $eventId, 'status' => $status];
    }

    /** @return array<int,array<string,mixed>> */
    public function events(string $orderNo): array
    {
        $stmt = $this->pdo->prepare('SELECT e.id,e.status,e.source,e.note,e.occurred_at FROM shipment_event e JOIN shipment s ON s.id=e.shipment_id JOIN sales_order o ON o.id=s.order_id WHERE o.order_no=? ORDER BY e.id ASC');
        $stmt->execute([trim($orderNo)]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

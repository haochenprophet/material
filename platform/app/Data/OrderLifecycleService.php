<?php
declare(strict_types=1);

/** End-to-end order lifecycle: stock reservation, order, payment, settlement in one PDO contract. */
final class OrderLifecycleService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<int,array{material_id:int,qty:float,unit_price:float,tax_rate?:float}> $items */
    public function placeOrder(int $buyerOrgId, ?int $buyerUserId, int $sellerOrgId, int $warehouseId, array $items, string $channel, string $idempotencyKey): array
    {
        if ($buyerOrgId < 1 || $sellerOrgId < 1 || $warehouseId < 1 || $items === [] || $channel === '' || $idempotencyKey === '') { throw new InvalidArgumentException('下单参数非法'); }
        $this->pdo->beginTransaction();
        try {
            $existing = $this->pdo->prepare('SELECT payment_no,order_id FROM payment WHERE idempotency_key=?');
            $existing->execute([$idempotencyKey]);
            $dup = $existing->fetch(PDO::FETCH_ASSOC);
            if (is_array($dup)) { $this->pdo->rollBack(); return ['duplicate' => true, 'payment_no' => (string) $dup['payment_no'], 'order_id' => (int) $dup['order_id']]; }
            $subtotal = 0.0; $tax = 0.0;
            foreach ($items as $it) {
                $qty = (float) ($it['qty'] ?? 0); $price = (float) ($it['unit_price'] ?? 0); $rate = (float) ($it['tax_rate'] ?? 13);
                if ((int) ($it['material_id'] ?? 0) < 1 || $qty <= 0 || $price < 0 || $rate < 0) { throw new InvalidArgumentException('订单行非法'); }
                $subtotal += $qty * $price; $tax += $qty * $price * $rate / 100;
            }
            $total = round($subtotal + $tax, 4);
            $uuid = bin2hex(random_bytes(16));
            $orderNo = 'SO-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            $stmt = $this->pdo->prepare("INSERT INTO sales_order (uuid,order_no,buyer_org_id,buyer_user_id,seller_org_id,status,currency,subtotal,tax,shipping,discount,total) VALUES (?,?,?,?,?,'pending_payment','CNY',?,?,0,0,?)");
            $stmt->execute([$uuid, $orderNo, $buyerOrgId, $buyerUserId, $sellerOrgId, $subtotal, $tax, $total]);
            $orderId = (int) $this->pdo->lastInsertId();
            $line = $this->pdo->prepare("INSERT INTO sales_order_line (order_id,line_no,material_id,qty,unit_price,tax_rate,amount,status) VALUES (?,?,?,?,?,?,?,'pending')");
            foreach (array_values($items) as $i => $it) {
                $line->execute([$orderId, $i + 1, (int) $it['material_id'], (float) $it['qty'], (float) $it['unit_price'], (float) ($it['tax_rate'] ?? 13), (float) $it['qty'] * (float) $it['unit_price']]);
            }
            $reservationIds = [];
            foreach ($items as $i => $it) {
                $materialId = (int) $it['material_id']; $qty = (float) $it['qty'];
                $lock = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
                $bal = $this->pdo->prepare("SELECT on_hand,reserved FROM stock_balance WHERE material_id=? AND warehouse_id=? AND lot_id=0{$lock}");
                $bal->execute([$materialId, $warehouseId]);
                $b = $bal->fetch(PDO::FETCH_ASSOC);
                if (!is_array($b) || ($qty > ((float) $b['on_hand'] - (float) $b['reserved']))) { throw new RuntimeException('可用库存不足'); }
                $this->pdo->prepare('UPDATE stock_balance SET reserved=reserved+? WHERE material_id=? AND warehouse_id=? AND lot_id=0')->execute([$qty, $materialId, $warehouseId]);
                $res = $this->pdo->prepare("INSERT INTO stock_reservation (material_id,warehouse_id,lot_id,qty,ref_type,ref_id,line_no,status,expires_at) VALUES (?,?,0,?,'order',?,?,'active',?)");
                $res->execute([$materialId, $warehouseId, $qty, $orderNo, $i + 1, date('Y-m-d H:i:s', time() + 86400)]);
                $reservationIds[] = (int) $this->pdo->lastInsertId();
            }
            $paymentNo = 'PAY-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            $this->pdo->prepare("INSERT INTO payment (payment_no,order_id,channel,amount,currency,status,idempotency_key) VALUES (?,?,?,?,'CNY','created',?)")->execute([$paymentNo, $orderId, $channel, $total, $idempotencyKey]);
            $this->pdo->commit();
            return ['order_no' => $orderNo, 'order_id' => $orderId, 'payment_no' => $paymentNo, 'total' => $total, 'reservations' => $reservationIds, 'duplicate' => false];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function pay(string $paymentNo, string $externalId): array
    {
        if ($paymentNo === '' || $externalId === '') { throw new InvalidArgumentException('支付回执非法'); }
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $stmt = $this->pdo->prepare("SELECT order_id,amount,currency,status FROM payment WHERE payment_no=?{$lock}");
            $stmt->execute([$paymentNo]);
            $p = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($p)) { throw new RuntimeException('支付单不存在'); }
            $order = $this->pdo->prepare('SELECT total,currency,status FROM sales_order WHERE id=?');
            $order->execute([(int) $p['order_id']]);
            $o = $order->fetch(PDO::FETCH_ASSOC);
            if (!is_array($o)) { throw new RuntimeException('订单不存在'); }
            if (abs((float) $o['total'] - (float) $p['amount']) > 0.0001) { throw new RuntimeException('支付金额与订单不一致'); }
            if ((string) $o['currency'] !== (string) $p['currency']) { throw new RuntimeException('支付币种与订单不一致'); }
            if (!in_array((string) $o['status'], ['pending_payment', 'paid'], true)) { throw new RuntimeException('订单状态不可收款'); }
            if ((string) $p['status'] === 'succeeded') { $this->pdo->commit(); return ['payment_no' => $paymentNo, 'status' => 'succeeded', 'duplicate' => true]; }
            $this->pdo->prepare("UPDATE payment SET status='succeeded',external_id=?,paid_at=CURRENT_TIMESTAMP WHERE payment_no=?")->execute([$externalId, $paymentNo]);
            $up = $this->pdo->prepare("UPDATE sales_order SET status='paid',paid_amount=?,paid_at=CURRENT_TIMESTAMP WHERE id=? AND status='pending_payment'");
            $up->execute([(float) $p['amount'], (int) $p['order_id']]);
            if ($up->rowCount() === 0 && (string) $o['status'] !== 'paid') { throw new RuntimeException('订单状态已变化'); }
            $this->pdo->commit();
            return ['payment_no' => $paymentNo, 'status' => 'succeeded', 'duplicate' => false];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function settle(string $orderNo, string $periodStart, string $periodEnd): array
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT id,seller_org_id,total,status FROM sales_order WHERE order_no=?");
            $stmt->execute([$orderNo]);
            $o = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($o)) { throw new RuntimeException('订单不存在'); }
            $existing = $this->pdo->prepare('SELECT s.settlement_no,s.gross_amount,s.commission,s.service_fee,s.net_amount FROM settlement_line sl JOIN settlement s ON s.id=sl.settlement_id WHERE sl.order_id=? ORDER BY sl.id DESC LIMIT 1');
            $existing->execute([(int) $o['id']]);
            $dup = $existing->fetch(PDO::FETCH_ASSOC);
            if (is_array($dup)) {
                $this->pdo->commit();
                return [
                    'settlement_no' => (string) $dup['settlement_no'],
                    'gross' => (float) $dup['gross_amount'],
                    'commission' => (float) $dup['commission'],
                    'service_fee' => (float) $dup['service_fee'],
                    'net' => (float) $dup['net_amount'],
                    'duplicate' => true,
                ];
            }
            if ((string) $o['status'] !== 'paid') { throw new RuntimeException('只有已支付订单可结算'); }
            $gross = (float) $o['total']; $commission = round($gross * 0.05, 4); $service = round($gross * 0.01, 4); $net = round($gross - $commission - $service, 4);
            $settleNo = 'ST-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            $this->pdo->prepare("INSERT INTO settlement (settlement_no,seller_org_id,period_start,period_end,status,gross_amount,commission,service_fee,refund_amount,net_amount) VALUES (?,?,?,?,'pending',?,?,?,0,?)")->execute([$settleNo, (int) $o['seller_org_id'], $periodStart, $periodEnd, $gross, $commission, $service, $net]);
            $sid = (int) $this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO settlement_line (settlement_id,order_id,gross_amount,commission,service_fee,refund_amount,net_amount) VALUES (?,?,?,?,?,0,?)')->execute([$sid, (int) $o['id'], $gross, $commission, $service, $net]);
            $this->pdo->prepare("UPDATE sales_order SET status='completed',completed_at=CURRENT_TIMESTAMP WHERE id=?")->execute([(int) $o['id']]);
            $this->pdo->commit();
            return ['settlement_no' => $settleNo, 'gross' => $gross, 'commission' => $commission, 'service_fee' => $service, 'net' => $net];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function cancel(string $orderNo): void
    {
        if ($orderNo === '') { throw new InvalidArgumentException('订单号非法'); }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT id,status FROM sales_order WHERE order_no=?");
            $stmt->execute([$orderNo]);
            $o = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($o)) { throw new RuntimeException('订单不存在'); }
            if (!in_array((string) $o['status'], ['pending_payment'], true)) { throw new RuntimeException('仅待支付订单可取消'); }
            $rows = $this->pdo->prepare("SELECT id,material_id,warehouse_id,lot_id,qty FROM stock_reservation WHERE ref_type='order' AND ref_id=? AND status='active'");
            $rows->execute([$orderNo]);
            foreach ($rows->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $this->pdo->prepare('UPDATE stock_balance SET reserved=reserved-? WHERE material_id=? AND warehouse_id=? AND lot_id=?')->execute([(float) $r['qty'], (int) $r['material_id'], (int) $r['warehouse_id'], (int) $r['lot_id']]);
                $this->pdo->prepare("UPDATE stock_reservation SET status='released' WHERE id=?")->execute([(int) $r['id']]);
            }
            $this->pdo->prepare("UPDATE payment SET status='failed' WHERE order_id=? AND status IN ('created','processing')")->execute([(int) $o['id']]);
            $this->pdo->prepare("UPDATE sales_order SET status='cancelled' WHERE id=?")->execute([(int) $o['id']]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }
}

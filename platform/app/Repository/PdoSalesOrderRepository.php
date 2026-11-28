<?php
declare(strict_types=1);

/** Transactional sales order persistence on MySQL sales_order/sales_order_line. */
final class PdoSalesOrderRepository
{
    private ?bool $stockBalanceAvailable = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    private function hasStockBalance(): bool
    {
        if ($this->stockBalanceAvailable !== null) {
            return $this->stockBalanceAvailable;
        }
        try {
            $this->pdo->query('SELECT 1 FROM stock_balance LIMIT 1');
            return $this->stockBalanceAvailable = true;
        } catch (Throwable) {
            return $this->stockBalanceAvailable = false;
        }
    }

    /**
     * @param array<int,array{material_id:int,qty:float,unit_price:float,tax_rate?:float,listing_id?:int}> $items
     */
    public function create(int $buyerOrgId, ?int $buyerUserId, int $sellerOrgId, array $items, string $currency = 'CNY', float $shipping = 0.0, float $discount = 0.0, ?string $remark = null, string $orderNo = '', bool $reserveListing = false): array
    {
        if ($buyerOrgId < 1 || $sellerOrgId < 1) { throw new InvalidArgumentException('买卖组织非法'); }
        if ($items === []) { throw new InvalidArgumentException('订单行不能为空'); }
        $subtotal = 0.0; $tax = 0.0;
        foreach ($items as $i => $it) {
            $qty = (float) ($it['qty'] ?? 0); $price = (float) ($it['unit_price'] ?? 0); $rate = (float) ($it['tax_rate'] ?? 13);
            if (!isset($it['material_id']) || (int) $it['material_id'] < 1 || $qty <= 0 || $price < 0 || $rate < 0) { throw new InvalidArgumentException('订单行非法'); }
            $amount = $qty * $price; $subtotal += $amount; $tax += $amount * $rate / 100;
        }
        if ($shipping < 0 || $discount < 0 || $discount > $subtotal) { throw new InvalidArgumentException('运费/优惠非法'); }
        $total = max(0.0, $subtotal + $tax + $shipping - $discount);
        $orderNo = $orderNo !== '' ? $orderNo : 'SO-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $uuid = sprintf('%s-%s-%s-%s-%s', bin2hex(random_bytes(4)), bin2hex(random_bytes(2)), bin2hex(random_bytes(2)), bin2hex(random_bytes(2)), bin2hex(random_bytes(6)));
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("INSERT INTO sales_order (uuid,order_no,buyer_org_id,buyer_user_id,seller_org_id,status,currency,subtotal,tax,shipping,discount,total,remark) VALUES (?,?,?,?,?,'pending_payment',?,?,?,?,?,?,?)");
            $stmt->execute([$uuid, $orderNo, $buyerOrgId, $buyerUserId, $sellerOrgId, strtoupper(substr($currency, 0, 3)), $subtotal, $tax, $shipping, $discount, $total, $remark]);
            $orderId = (int) $this->pdo->lastInsertId();
            $line = $this->pdo->prepare("INSERT INTO sales_order_line (order_id,line_no,material_id,listing_id,qty,unit_price,tax_rate,amount,status) VALUES (?,?,?,?,?,?,?,?,'pending')");
            foreach (array_values($items) as $i => $it) {
                $amount = (float) $it['qty'] * (float) $it['unit_price'];
                $line->execute([$orderId, $i + 1, (int) $it['material_id'], $it['listing_id'] ?? null, $it['qty'], $it['unit_price'], $it['tax_rate'] ?? 13, $amount]);
            }
            if ($reserveListing) {
                foreach (array_values($items) as $i => $it) {
                    $listingId = (int) ($it['listing_id'] ?? 0);
                    if ($listingId < 1) { continue; }
                    $qty = (float) $it['qty'];
                    $wh = $this->pdo->prepare('SELECT warehouse_id,quantity FROM listing WHERE id=? AND deleted_at IS NULL LIMIT 1');
                    $wh->execute([$listingId]);
                    $listingRow = $wh->fetch(PDO::FETCH_ASSOC);
                    if (!is_array($listingRow)) { throw new RuntimeException('listing 不存在：#' . $listingId); }
                    $warehouseId = (int) ($listingRow['warehouse_id'] ?? 0);
                    $listingQty = (float) ($listingRow['quantity'] ?? 0);
                    $upd = $this->pdo->prepare('UPDATE listing SET quantity=quantity-? WHERE id=? AND quantity>=? AND deleted_at IS NULL');
                    $upd->execute([$qty, $listingId, $qty]);
                    if ($upd->rowCount() !== 1) { throw new RuntimeException('库存不足，无法预占 listing #' . $listingId); }
                    $this->pdo->prepare("INSERT INTO stock_reservation (material_id,warehouse_id,lot_id,qty,ref_type,ref_id,line_no,status,expires_at) VALUES (?,?,0,?,'order',?,?,'active',?)")
                        ->execute([(int) $it['material_id'], $warehouseId, $qty, $orderNo, $i + 1, date('Y-m-d H:i:s', time() + 86400)]);
                    if ($this->hasStockBalance()) {
                        $bal = $this->pdo->prepare('UPDATE stock_balance SET reserved=reserved+? WHERE material_id=? AND warehouse_id=? AND lot_id=0');
                        $bal->execute([$qty, (int) $it['material_id'], $warehouseId]);
                        if ($bal->rowCount() === 0) {
                            try {
                                $this->pdo->prepare('INSERT INTO stock_balance (material_id,warehouse_id,lot_id,on_hand,reserved) VALUES (?,?,0,?,?)')
                                    ->execute([(int) $it['material_id'], $warehouseId, $listingQty, $qty]);
                            } catch (Throwable $e) {
                                // 并发首次插入冲突：改为累加，失败则回滚订单。
                                $this->pdo->prepare('UPDATE stock_balance SET reserved=reserved+? WHERE material_id=? AND warehouse_id=? AND lot_id=0')
                                    ->execute([$qty, (int) $it['material_id'], $warehouseId]);
                            }
                        }
                    }
                }
            }
            $this->pdo->commit();
            return ['id' => $orderId, 'order_no' => $orderNo, 'total' => round($total, 4), 'status' => 'pending_payment'];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            if ($e instanceof PDOException && (string) $e->getCode() === '23000') {
                throw new RuntimeException('订单号已存在', 0, $e);
            }
            throw $e;
        }
    }

    public function find(string $orderNo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sales_order WHERE order_no=?');
        $stmt->execute([$orderNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { return null; }
        $lines = $this->pdo->prepare('SELECT line_no,material_id,qty,unit_price,tax_rate,amount,status FROM sales_order_line WHERE order_id=? ORDER BY line_no');
        $lines->execute([(int) $row['id']]);
        $row['lines'] = $lines->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return $row;
    }

    public function updateStatus(string $orderNo, string $status): void
    {
        $allowed = ['pending_payment', 'paid', 'allocating', 'shipped', 'received', 'completed', 'cancelled', 'after_sales'];
        if (!in_array($status, $allowed, true)) { throw new InvalidArgumentException('订单状态非法'); }
        $stmt = $this->pdo->prepare('UPDATE sales_order SET status=? WHERE order_no=?');
        $stmt->execute([$status, $orderNo]);
        if ($stmt->rowCount() === 0) {
            // MySQL 对“状态未变化”的 UPDATE 返回 0；与“订单不存在”区分开。
            if ($this->find($orderNo) === null) {
                throw new RuntimeException('订单不存在');
            }
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function listForBuyer(int $userId, ?int $buyerOrgId = null, int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        if ($userId < 1 && ($buyerOrgId === null || $buyerOrgId < 1)) { return []; }
        $sql = 'SELECT id,order_no,status,currency,total,paid_amount,created_at FROM sales_order WHERE buyer_user_id=?';
        $args = [$userId];
        if ($buyerOrgId !== null && $buyerOrgId > 0) {
            $sql = 'SELECT id,order_no,status,currency,total,paid_amount,created_at FROM sales_order WHERE (buyer_user_id=? OR buyer_org_id=?)';
            $args[] = $buyerOrgId;
        }
        $sql .= ' ORDER BY id DESC LIMIT ' . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function listForSeller(int $sellerOrgId, int $limit = 20): array
    {
        if ($sellerOrgId < 1) { return []; }
        $limit = max(1, min(100, $limit));
        $stmt = $this->pdo->prepare('SELECT id,order_no,status,currency,total,paid_amount,created_at FROM sales_order WHERE seller_org_id=? ORDER BY id DESC LIMIT ' . $limit);
        $stmt->execute([$sellerOrgId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function listPaymentsForBuyer(int $userId, ?int $buyerOrgId = null, int $limit = 20): array
    {
        if ($userId < 1 && ($buyerOrgId === null || $buyerOrgId < 1)) { return []; }
        $limit = max(1, min(100, $limit));
        $sql = 'SELECT p.payment_no,p.order_id,o.order_no,p.channel,p.amount,p.currency,p.status,p.created_at FROM payment p JOIN sales_order o ON o.id=p.order_id WHERE o.buyer_user_id=?';
        $args = [$userId];
        if ($buyerOrgId !== null && $buyerOrgId > 0) {
            $sql = 'SELECT p.payment_no,p.order_id,o.order_no,p.channel,p.amount,p.currency,p.status,p.created_at FROM payment p JOIN sales_order o ON o.id=p.order_id WHERE (o.buyer_user_id=? OR o.buyer_org_id=?)';
            $args[] = $buyerOrgId;
        }
        $sql .= ' ORDER BY p.id DESC LIMIT ' . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

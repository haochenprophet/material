<?php
declare(strict_types=1);

/**
 * RFQ 授标 → 订单：按中标行找到可售 listing/店铺，按卖家分组生成 sales_order。
 * 幂等键为 rfq_no + seller_org 派生的稳定订单号；重复授标不重复下单。
 */
final class RfqOrderService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function convert(string $rfqNo, array $award, int $buyerUserId): array
    {
        $rfqNo = strtoupper(trim($rfqNo));
        if ($rfqNo === '' || $buyerUserId < 1) { throw new InvalidArgumentException('RFQ/买家非法'); }
        if (($award['awarded'] ?? false) !== true) { return []; }
        $buyerOrg = $this->buyerOrg($buyerUserId);
        if ($buyerOrg === null) { throw new RuntimeException('买家未绑定采购组织'); }
        $lineStmt = $this->pdo->prepare('SELECT line_no,material_part,material_name,quantity,unit FROM sc_rfq_line WHERE rfq_no=? ORDER BY line_no');
        $lineStmt->execute([$rfqNo]);
        $rfqLines = [];
        foreach ($lineStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $l) { $rfqLines[(int) $l['line_no']] = $l; }
        $quoteStmt = $this->pdo->prepare('SELECT supplier_code,tax_rate,currency FROM sc_rfq_quote WHERE rfq_no=? AND status IN (\'submitted\',\'accepted\')');
        $quoteStmt->execute([$rfqNo]);
        $quoteTax = [];
        foreach ($quoteStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $q) { $quoteTax[strtoupper((string) $q['supplier_code'])] = max(0.0, (float) $q['tax_rate']); }
        $groups = [];
        foreach ((array) ($award['line_awards'] ?? []) as $lineAward) {
            if (!is_array($lineAward)) { continue; }
            $lineNo = (int) ($lineAward['line_no'] ?? 0);
            $rfqLine = $rfqLines[$lineNo] ?? null;
            if ($rfqLine === null) { continue; }
            $qty = (float) ($rfqLine['quantity'] ?? 0);
            $unitPrice = (float) ($lineAward['unit_price'] ?? 0);
            if ($qty <= 0 || $unitPrice <= 0) { continue; }
            $part = trim((string) ($rfqLine['material_part'] ?? ''));
            $mat = $this->pdo->prepare('SELECT id FROM material WHERE part_number=? AND deleted_at IS NULL LIMIT 1');
            $mat->execute([$part]);
            $materialId = (int) $mat->fetchColumn();
            if ($materialId < 1) { throw new RuntimeException('RFQ 行物料不存在：' . $part); }
            $lst = $this->pdo->prepare("SELECT l.id,l.warehouse_id,s.org_id AS seller_org_id FROM listing l JOIN store s ON s.id=l.store_id WHERE l.material_id=? AND l.status='listed' AND l.deleted_at IS NULL AND l.quantity>=? ORDER BY l.price ASC,l.id DESC LIMIT 1");
            $lst->execute([$materialId, $qty]);
            $listing = $lst->fetch(PDO::FETCH_ASSOC);
            $supplier = strtoupper((string) ($lineAward['supplier_code'] ?? ''));
            $supplierOrg = null;
            try {
                $supplierStmt = $this->pdo->prepare('SELECT org_id FROM sc_supplier WHERE code=? AND org_id IS NOT NULL LIMIT 1');
                $supplierStmt->execute([$supplier]);
                $so = $supplierStmt->fetchColumn();
                if ($so !== false && (int) $so > 0) { $supplierOrg = (int) $so; }
            } catch (Throwable) { $supplierOrg = null; }
            if ($supplierOrg !== null) {
                $preferred = $this->pdo->prepare("SELECT l.id,l.warehouse_id,s.org_id AS seller_org_id FROM listing l JOIN store s ON s.id=l.store_id WHERE l.material_id=? AND s.org_id=? AND l.status='listed' AND l.deleted_at IS NULL AND l.quantity>=? ORDER BY l.price ASC,l.id DESC LIMIT 1");
                $preferred->execute([$materialId, $supplierOrg, $qty]);
                $preferredRow = $preferred->fetch(PDO::FETCH_ASSOC);
                if (is_array($preferredRow)) { $listing = $preferredRow; }
            }
            if (!is_array($listing)) { throw new RuntimeException('没有可售 listing 覆盖中标数量：' . $part); }
            $sellerOrg = (int) ($listing['seller_org_id'] ?? 0);
            if ($sellerOrg < 1) { throw new RuntimeException('中标行卖家组织缺失'); }
            $groups[$sellerOrg][] = [
                'material_id' => $materialId,
                'listing_id' => (int) $listing['id'],
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'tax_rate' => $quoteTax[$supplier] ?? 13.0,
            ];
        }
        if ($groups === []) { return []; }
        $orders = [];
        foreach ($groups as $sellerOrg => $items) {
            $orderNo = 'SO-' . date('Ymd') . '-R' . strtoupper(substr(hash('sha256', $rfqNo . '|' . $sellerOrg), 0, 7));
            $existing = $this->pdo->prepare('SELECT id,order_no,total FROM sales_order WHERE order_no=? LIMIT 1');
            $existing->execute([$orderNo]);
            $ex = $existing->fetch(PDO::FETCH_ASSOC);
            if (is_array($ex)) {
                $orders[] = ['order_no' => (string) $ex['order_no'], 'order_id' => (int) $ex['id'], 'total' => (float) $ex['total'], 'seller_org_id' => $sellerOrg, 'duplicate' => true];
                continue;
            }
            $created = (new PdoSalesOrderRepository($this->pdo))->create($buyerOrg, $buyerUserId, $sellerOrg, $items, 'CNY', 0.0, 0.0, 'RFQ 授标 ' . $rfqNo . ' → seller org #' . $sellerOrg, $orderNo, true);
            $paymentNo = 'PAY-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            $this->pdo->prepare("INSERT INTO payment (payment_no,order_id,channel,amount,currency,status,idempotency_key) VALUES (?,?,?,?,'CNY','created',?)")
                ->execute([$paymentNo, (int) $created['id'], 'sandbox', (float) $created['total'], 'rfq:' . $rfqNo . ':' . $sellerOrg]);
            $orders[] = ['order_no' => (string) $created['order_no'], 'order_id' => (int) $created['id'], 'total' => (float) $created['total'], 'seller_org_id' => $sellerOrg, 'duplicate' => false];
        }
        return $orders;
    }

    private function buyerOrg(int $userId): ?int
    {
        try {
            $stmt = $this->pdo->prepare("SELECT org_id FROM org_member WHERE user_id=? AND status='active' LIMIT 1");
            $stmt->execute([$userId]);
            $org = $stmt->fetchColumn();
            if ($org !== false && (int) $org > 0) { return (int) $org; }
            $stmt = $this->pdo->prepare("SELECT e.org_id FROM sc_enterprise_member m JOIN sc_enterprise e ON e.id=m.enterprise_id WHERE m.user_id=? AND m.status='active' AND e.org_id IS NOT NULL LIMIT 1");
            $stmt->execute([$userId]);
            $org = $stmt->fetchColumn();
            return $org !== false && (int) $org > 0 ? (int) $org : null;
        } catch (Throwable) { return null; }
    }
}

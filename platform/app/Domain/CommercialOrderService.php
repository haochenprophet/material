<?php
declare(strict_types=1);

/**
 * 商品 → 订单的最小商业闭环：按 listing 创建 sales_order + payment(created)。
 * 不依赖 stock_balance，不伪造支付成功；支付/结算由后续真实动作推进。
 */
final class CommercialOrderService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{order_no:string,order_id:int,payment_no:string,total:float,duplicate:bool} */
    public function placeFromListing(int $listingId, float $qty, int $userId, string $channel = 'sandbox', string $idempotencyKey = ''): array
    {
        if ($listingId < 1 || $qty <= 0 || $userId < 1) { throw new InvalidArgumentException('商品/数量/用户非法'); }
        $channel = strtolower(trim($channel));
        if (!in_array($channel, ['sandbox', 'wechat', 'alipay'], true)) { throw new InvalidArgumentException('支付渠道非法'); }
        $idempotencyKey = trim($idempotencyKey);
        if ($idempotencyKey === '') { $idempotencyKey = 'listing:' . $listingId . ':user:' . $userId . ':' . bin2hex(random_bytes(6)); }
        if (preg_match('/^[A-Za-z0-9._:-]{4,120}$/', $idempotencyKey) !== 1) { throw new InvalidArgumentException('幂等键非法'); }
        $stmt = $this->pdo->prepare("SELECT l.id,l.material_id,l.title,l.price,l.quantity,l.status,s.org_id AS seller_org_id FROM listing l JOIN store s ON s.id=l.store_id JOIN material m ON m.id=l.material_id WHERE l.id=? AND l.deleted_at IS NULL AND l.status='listed' LIMIT 1");
        $stmt->execute([$listingId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { throw new RuntimeException('商品不存在或未上架'); }
        if ((float) ($row['quantity'] ?? 0) < $qty) { throw new RuntimeException('库存不足'); }
        $buyerOrg = $this->buyerOrg($userId);
        if ($buyerOrg === null) { throw new RuntimeException('当前账号未绑定采购组织，请先完成企业/组织认证'); }
        $sellerOrg = (int) ($row['seller_org_id'] ?? 0);
        if ($sellerOrg < 1) { throw new RuntimeException('商品卖家组织缺失'); }
        $existing = $this->pdo->prepare('SELECT p.payment_no, p.order_id, o.order_no, o.total FROM payment p LEFT JOIN sales_order o ON o.id=p.order_id WHERE p.idempotency_key=? LIMIT 1');
        $existing->execute([$idempotencyKey]);
        $dup = $existing->fetch(PDO::FETCH_ASSOC);
        if (is_array($dup)) {
            return ['order_no' => (string) ($dup['order_no'] ?? ''), 'order_id' => (int) ($dup['order_id'] ?? 0), 'payment_no' => (string) $dup['payment_no'], 'total' => (float) ($dup['total'] ?? 0), 'duplicate' => true];
        }
        $created = (new PdoSalesOrderRepository($this->pdo))->create(
            $buyerOrg,
            $userId,
            $sellerOrg,
            [['material_id' => (int) $row['material_id'], 'listing_id' => (int) $row['id'], 'qty' => $qty, 'unit_price' => (float) $row['price'], 'tax_rate' => 13]],
            'CNY',
            0.0,
            0.0,
            '来源 listing #' . (int) $row['id'] . ' · ' . (string) ($row['title'] ?? ''),
            '',
            true
        );
        $paymentNo = 'PAY-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $this->pdo->prepare("INSERT INTO payment (payment_no,order_id,channel,amount,currency,status,idempotency_key) VALUES (?,?,?,?,'CNY','created',?)")
            ->execute([$paymentNo, (int) $created['id'], $channel, (float) $created['total'], $idempotencyKey]);
        return ['order_no' => (string) $created['order_no'], 'order_id' => (int) $created['id'], 'payment_no' => $paymentNo, 'total' => (float) $created['total'], 'duplicate' => false];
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

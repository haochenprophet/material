<?php
declare(strict_types=1);

/**
 * 结算：按 commission_rule 解析佣金，生成 settlement + settlement_line。
 * 幂等：同一订单已有 settlement_line 时直接返回，不重复结算。
 */
final class CommissionSettlementService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function settle(string $orderNo, ?string $periodStart = null, ?string $periodEnd = null): array
    {
        $orderNo = trim($orderNo);
        if ($orderNo === '') { throw new InvalidArgumentException('订单号非法'); }
        $stmt = $this->pdo->prepare('SELECT id,seller_org_id,total,status FROM sales_order WHERE order_no=? LIMIT 1');
        $stmt->execute([$orderNo]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($order)) { throw new RuntimeException('订单不存在'); }
        $existing = $this->pdo->prepare('SELECT s.settlement_no,s.net_amount,s.gross_amount,s.commission,s.service_fee FROM settlement_line sl JOIN settlement s ON s.id=sl.settlement_id WHERE sl.order_id=? ORDER BY sl.id DESC LIMIT 1');
        $existing->execute([(int) $order['id']]);
        $dup = $existing->fetch(PDO::FETCH_ASSOC);
        if (is_array($dup)) {
            return [
                'settlement_no' => (string) $dup['settlement_no'],
                'gross' => (float) $dup['gross_amount'],
                'commission' => (float) $dup['commission'],
                'service_fee' => (float) $dup['service_fee'],
                'net' => (float) $dup['net_amount'],
                'duplicate' => true,
            ];
        }
        if (!in_array((string) $order['status'], ['paid', 'shipped', 'received'], true)) { throw new RuntimeException('只有已支付/已发货/已收货订单可结算'); }
        $gross = (float) $order['total'];
        $categoryId = null;
        try {
            $stmt = $this->pdo->prepare('SELECT l.category_id FROM sales_order_line sol JOIN listing l ON l.id=sol.listing_id WHERE sol.order_id=? AND l.category_id IS NOT NULL LIMIT 1');
            $stmt->execute([(int) $order['id']]);
            $cid = $stmt->fetchColumn();
            if ($cid !== false) { $categoryId = (int) $cid; }
        } catch (Throwable) { }
        $rule = (new PdoCommissionRuleRepository($this->pdo))->resolve($categoryId, 'company', date('Y-m-d'));
        $calc = (new CommissionCalculator())->calculate($gross, (float) $rule['rate'], (float) ($rule['min_fee'] ?? 0), isset($rule['max_fee']) && $rule['max_fee'] !== null ? (float) $rule['max_fee'] : null);
        $serviceFee = round($gross * 0.01, 4);
        $net = round($gross - (float) $calc['commission'] - $serviceFee, 4);
        $settleNo = 'ST-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $periodStart = $periodStart ?: date('Y-m-01');
        $periodEnd = $periodEnd ?: date('Y-m-t');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("INSERT INTO settlement (settlement_no,seller_org_id,period_start,period_end,status,gross_amount,commission,service_fee,refund_amount,net_amount) VALUES (?,?,?,?,'pending',?,?,?,0,?)")
                ->execute([$settleNo, (int) $order['seller_org_id'], $periodStart, $periodEnd, $gross, (float) $calc['commission'], $serviceFee, $net]);
            $sid = (int) $this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO settlement_line (settlement_id,order_id,gross_amount,commission,service_fee,refund_amount,net_amount) VALUES (?,?,?,?,?,0,?)')
                ->execute([$sid, (int) $order['id'], $gross, (float) $calc['commission'], $serviceFee, $net]);
            $this->pdo->prepare("UPDATE sales_order SET status='completed',completed_at=CURRENT_TIMESTAMP WHERE id=? AND status IN ('paid','shipped','received')")->execute([(int) $order['id']]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return ['settlement_no' => $settleNo, 'gross' => $gross, 'commission' => (float) $calc['commission'], 'service_fee' => $serviceFee, 'net' => $net, 'rate' => (float) $rule['rate'], 'rule_key' => (string) ($rule['rule_key'] ?? ''), 'duplicate' => false];
    }
}

<?php
declare(strict_types=1);

/** Cumulative order/financial summaries for buyer and seller dashboards. */
final class PdoFinanceRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,float|int> */
    public function buyerSummary(?int $userId, int $orgId = 0): array
    {
        if (($userId === null || $userId <= 0) && $orgId <= 0) {
            return $this->emptyBuyer();
        }
        if ($userId !== null && $userId > 0) {
            $where = 'buyer_user_id=?'; $arg = $userId;
        } else {
            $where = 'buyer_org_id=?'; $arg = $orgId;
        }
        $filter = "{$where} AND status<>'cancelled'";
        $stmt = $this->pdo->prepare("SELECT COUNT(*) AS orders, COALESCE(SUM(total),0) AS total, COALESCE(SUM(paid_amount),0) AS paid, COALESCE(SUM(refund_amount),0) AS refunds,
            COALESCE(SUM(CASE WHEN status IN ('completed','received') THEN 1 ELSE 0 END),0) AS completed,
            COALESCE(SUM(CASE WHEN status='pending_payment' THEN 1 ELSE 0 END),0) AS pending_orders,
            COALESCE(SUM(CASE WHEN status IN ('pending_payment','after_sales') THEN CASE WHEN total-paid_amount-refund_amount>0 THEN total-paid_amount-refund_amount ELSE 0 END ELSE 0 END),0) AS outstanding,
            (SELECT COALESCE(SUM(l.qty),0) FROM sales_order_line l JOIN sales_order lo ON lo.id=l.order_id WHERE lo.{$filter}) AS items
            FROM sales_order WHERE {$filter}");
        $stmt->execute([$arg, $arg]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $items = (float) ($row['items'] ?? 0);
        return [
            'orders' => (int) ($row['orders'] ?? 0),
            'order_total' => (float) ($row['total'] ?? 0),
            'paid' => (float) ($row['paid'] ?? 0),
            'refunds' => (float) ($row['refunds'] ?? 0),
            'outstanding' => max(0, (float) ($row['outstanding'] ?? 0)),
            'completed' => (int) ($row['completed'] ?? 0),
            'pending_orders' => (int) ($row['pending_orders'] ?? 0),
            'items' => $items,
            'avg_order' => ((int) ($row['orders'] ?? 0)) > 0 ? (float) ($row['total'] ?? 0) / (int) $row['orders'] : 0.0,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function recentBuyerOrders(?int $userId, int $orgId = 0, int $limit = 10): array
    {
        if (($userId === null || $userId <= 0) && $orgId <= 0) { return []; }
        $where = ($userId !== null && $userId > 0) ? 'buyer_user_id=?' : 'buyer_org_id=?';
        $arg = ($userId !== null && $userId > 0) ? $userId : $orgId;
        $stmt = $this->pdo->prepare("SELECT order_no,status,total,paid_amount,refund_amount,created_at FROM sales_order WHERE {$where} ORDER BY id DESC LIMIT " . max(1, min(50, $limit)));
        $stmt->execute([$arg]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,float|int> */
    public function sellerSummary(int $sellerOrgId): array
    {
        if ($sellerOrgId <= 0) { return $this->emptySeller(); }
        $stmt = $this->pdo->prepare("SELECT COUNT(*) AS orders, COALESCE(SUM(total),0) AS gross, COALESCE(SUM(paid_amount),0) AS paid, COALESCE(SUM(refund_amount),0) AS refunds,
            COALESCE(SUM(CASE WHEN status IN ('completed','received') THEN 1 ELSE 0 END),0) AS completed,
            COALESCE(SUM(CASE WHEN status='pending_payment' THEN 1 ELSE 0 END),0) AS pending_orders
            FROM sales_order WHERE seller_org_id=? AND status<>'cancelled'");
        $stmt->execute([$sellerOrgId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $settle = ['gross' => 0.0, 'commission' => 0.0, 'service' => 0.0, 'refund' => 0.0, 'net' => 0.0, 'paid' => 0.0, 'pending' => 0.0];
        try {
            $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(gross_amount),0) AS gross, COALESCE(SUM(commission),0) AS commission, COALESCE(SUM(service_fee),0) AS service, COALESCE(SUM(refund_amount),0) AS refund, COALESCE(SUM(net_amount),0) AS net, COALESCE(SUM(CASE WHEN status='paid' THEN net_amount ELSE 0 END),0) AS paid, COALESCE(SUM(CASE WHEN status IN ('pending','frozen','approved') THEN net_amount ELSE 0 END),0) AS pending FROM settlement WHERE seller_org_id=?");
            $stmt->execute([$sellerOrgId]);
            $settle = $stmt->fetch(PDO::FETCH_ASSOC) ?: $settle;
        } catch (Throwable) {
            // settlement 表缺失时保持零值，不影响订单统计。
        }
        return [
            'orders' => (int) ($row['orders'] ?? 0),
            'gross' => (float) ($row['gross'] ?? 0),
            'paid' => (float) ($row['paid'] ?? 0),
            'refunds' => (float) ($row['refunds'] ?? 0),
            'completed' => (int) ($row['completed'] ?? 0),
            'pending_orders' => (int) ($row['pending_orders'] ?? 0),
            'settle_gross' => (float) $settle['gross'],
            'commission' => (float) $settle['commission'],
            'service_fee' => (float) $settle['service'],
            'settle_refund' => (float) $settle['refund'],
            'net' => (float) $settle['net'],
            'settled_paid' => (float) $settle['paid'],
            'settle_pending' => (float) $settle['pending'],
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function recentSettlements(int $sellerOrgId, int $limit = 10): array
    {
        if ($sellerOrgId <= 0) { return []; }
        try {
            $stmt = $this->pdo->prepare('SELECT settlement_no,status,gross_amount,commission,service_fee,refund_amount,net_amount,period_start,period_end FROM settlement WHERE seller_org_id=? ORDER BY id DESC LIMIT ' . max(1, min(50, $limit)));
            $stmt->execute([$sellerOrgId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    public function resolveSellerOrg(int $userId): ?int
    {
        if ($userId <= 0) { return null; }
        try {
            $stmt = $this->pdo->prepare('SELECT e.org_id FROM sc_enterprise_member m JOIN sc_enterprise e ON e.id=m.enterprise_id WHERE m.user_id=? AND m.status=\'active\' AND e.org_id IS NOT NULL LIMIT 1');
            $stmt->execute([$userId]);
            $org = $stmt->fetchColumn();
            return $org !== false ? (int) $org : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function emptyBuyer(): array
    {
        return ['orders' => 0, 'order_total' => 0.0, 'paid' => 0.0, 'refunds' => 0.0, 'outstanding' => 0.0, 'completed' => 0, 'pending_orders' => 0, 'items' => 0.0, 'avg_order' => 0.0];
    }

    private function emptySeller(): array
    {
        return ['orders' => 0, 'gross' => 0.0, 'paid' => 0.0, 'refunds' => 0.0, 'completed' => 0, 'pending_orders' => 0, 'settle_gross' => 0.0, 'commission' => 0.0, 'service_fee' => 0.0, 'settle_refund' => 0.0, 'net' => 0.0, 'settled_paid' => 0.0, 'settle_pending' => 0.0];
    }
}

<?php
declare(strict_types=1);

/** Cumulative order/financial summaries for buyer and seller dashboards. */
final class PdoFinanceRepository
{
    private ?bool $settlementAvailable = null;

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
        $settle = ['gross' => 0.0, 'commission' => 0.0, 'service' => 0.0, 'refund' => 0.0, 'net' => 0.0, 'paid' => 0.0, 'pending' => 0.0];
        if ($this->settlementAvailable()) {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) AS orders, COALESCE(SUM(o.total),0) AS gross, COALESCE(SUM(o.paid_amount),0) AS paid, COALESCE(SUM(o.refund_amount),0) AS refunds,
                COALESCE(SUM(CASE WHEN o.status IN ('completed','received') THEN 1 ELSE 0 END),0) AS completed,
                COALESCE(SUM(CASE WHEN o.status='pending_payment' THEN 1 ELSE 0 END),0) AS pending_orders,
                COALESCE(MAX(s.gross),0) AS settle_gross,
                COALESCE(MAX(s.commission),0) AS settle_commission,
                COALESCE(MAX(s.service),0) AS settle_service,
                COALESCE(MAX(s.refund),0) AS settle_refund,
                COALESCE(MAX(s.net),0) AS settle_net,
                COALESCE(MAX(s.paid),0) AS settle_paid,
                COALESCE(MAX(s.pending),0) AS settle_pending
                FROM sales_order o
                LEFT JOIN (SELECT seller_org_id,
                    SUM(gross_amount) AS gross, SUM(commission) AS commission, SUM(service_fee) AS service,
                    SUM(refund_amount) AS refund, SUM(net_amount) AS net,
                    SUM(CASE WHEN status='paid' THEN net_amount ELSE 0 END) AS paid,
                    SUM(CASE WHEN status IN ('pending','frozen','approved') THEN net_amount ELSE 0 END) AS pending
                    FROM settlement WHERE seller_org_id=? GROUP BY seller_org_id) s ON s.seller_org_id=o.seller_org_id
                WHERE o.seller_org_id=? AND o.status<>'cancelled'");
            $stmt->execute([$sellerOrgId, $sellerOrgId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            if ((int) ($row['orders'] ?? 0) === 0) {
                // 订单已归档但仍有结算：LEFT JOIN 无驱动行，单独取结算汇总，避免 KPI 归零。
                $settle = $this->settlementTotals($sellerOrgId);
            } else {
                $settle = [
                    'gross' => (float) ($row['settle_gross'] ?? 0),
                    'commission' => (float) ($row['settle_commission'] ?? 0),
                    'service' => (float) ($row['settle_service'] ?? 0),
                    'refund' => (float) ($row['settle_refund'] ?? 0),
                    'net' => (float) ($row['settle_net'] ?? 0),
                    'paid' => (float) ($row['settle_paid'] ?? 0),
                    'pending' => (float) ($row['settle_pending'] ?? 0),
                ];
            }
        } else {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) AS orders, COALESCE(SUM(total),0) AS gross, COALESCE(SUM(paid_amount),0) AS paid, COALESCE(SUM(refund_amount),0) AS refunds,
                COALESCE(SUM(CASE WHEN status IN ('completed','received') THEN 1 ELSE 0 END),0) AS completed,
                COALESCE(SUM(CASE WHEN status='pending_payment' THEN 1 ELSE 0 END),0) AS pending_orders
                FROM sales_order WHERE seller_org_id=? AND status<>'cancelled'");
            $stmt->execute([$sellerOrgId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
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

    private function settlementTotals(int $sellerOrgId): array
    {
        $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(gross_amount),0) AS gross, COALESCE(SUM(commission),0) AS commission, COALESCE(SUM(service_fee),0) AS service, COALESCE(SUM(refund_amount),0) AS refund, COALESCE(SUM(net_amount),0) AS net, COALESCE(SUM(CASE WHEN status='paid' THEN net_amount ELSE 0 END),0) AS paid, COALESCE(SUM(CASE WHEN status IN ('pending','frozen','approved') THEN net_amount ELSE 0 END),0) AS pending FROM settlement WHERE seller_org_id=?");
        $stmt->execute([$sellerOrgId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: ['gross' => 0.0, 'commission' => 0.0, 'service' => 0.0, 'refund' => 0.0, 'net' => 0.0, 'paid' => 0.0, 'pending' => 0.0];
    }

    private function settlementAvailable(): bool
    {
        if ($this->settlementAvailable !== null) {
            return $this->settlementAvailable;
        }
        try {
            $this->pdo->query('SELECT 1 FROM settlement LIMIT 1');
            $this->settlementAvailable = true;
        } catch (Throwable) {
            $this->settlementAvailable = false;
        }
        return $this->settlementAvailable;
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

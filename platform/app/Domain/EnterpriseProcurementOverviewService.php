<?php
declare(strict_types=1);

/** 企业采购实时概览：年度需求金额、待办、最近需求，避免企业页停留在演示数据。 */
final class EnterpriseProcurementOverviewService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed>|null */
    public function overview(int $buyerId): ?array
    {
        if ($buyerId < 1) { return null; }
        try {
            $year = date('Y');
            $demand = $this->fetch("SELECT COUNT(*) c,COALESCE(SUM(estimated_total),0) amount FROM sc_demand_profile WHERE buyer_id=? AND created_at>=?", [$buyerId, $year . '-01-01 00:00:00']);
            $pending = $this->fetch("SELECT COUNT(*) c FROM sc_demand_profile WHERE buyer_id=? AND review_status IN ('pending','needs_changes')", [$buyerId]);
            $quotes = $this->fetch("SELECT COUNT(*) c FROM sc_rfq_quote q JOIN sc_rfq r ON r.rfq_no=q.rfq_no JOIN sc_demand_profile p ON p.rfq_no=r.rfq_no WHERE p.buyer_id=? AND q.status='submitted'", [$buyerId]);
            $payments = $this->fetch("SELECT COUNT(*) c FROM sc_trade_payment WHERE buyer_id=? AND status IN ('created','authorized')", [$buyerId]);
            $orders = $this->fetch("SELECT COUNT(*) c FROM sc_trade_order WHERE buyer_id=? AND status IN ('pending_confirm','confirmed','shipped')", [$buyerId]);
            $recent = [];
            $stmt = $this->pdo->prepare('SELECT p.rfq_no,r.title,p.category_key,p.estimated_total,p.review_status,r.status,r.created_at FROM sc_demand_profile p JOIN sc_rfq r ON r.rfq_no=p.rfq_no WHERE p.buyer_id=? ORDER BY p.id DESC LIMIT 6');
            $stmt->execute([$buyerId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) { $recent[] = $row; }
            return [
                'year' => $year,
                'year_amount' => round((float) ($demand['amount'] ?? 0), 2),
                'demand_count' => (int) ($demand['c'] ?? 0),
                'pending_demands' => (int) ($pending['c'] ?? 0),
                'pending_quotes' => (int) ($quotes['c'] ?? 0),
                'pending_payments' => (int) ($payments['c'] ?? 0),
                'active_orders' => (int) ($orders['c'] ?? 0),
                'recent' => $recent,
                'next' => (int) ($pending['c'] ?? 0) > 0
                    ? ['label' => '完善 ' . (int) $pending['c'] . ' 条企业需求', 'href' => '/demands?tab=mine']
                    : ((int) ($quotes['c'] ?? 0) > 0 ? ['label' => '处理 ' . (int) $quotes['c'] . ' 条报价', 'href' => '/demands?tab=mine'] : ['label' => '发布企业采购需求', 'href' => '/demands?tab=publish']),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string,mixed> */
    private function fetch(string $sql, array $params): array
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }
}

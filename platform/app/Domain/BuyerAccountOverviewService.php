<?php
declare(strict_types=1);

/** 买家中心真实待办概览：优先展示当前客户的数据，失败时返回 null 让页面降级。 */
final class BuyerAccountOverviewService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed>|null */
    public function overview(int $buyerId): ?array
    {
        if ($buyerId < 1) { return null; }
        try {
            $pendingDemands = $this->count("SELECT COUNT(*) FROM sc_demand_profile WHERE buyer_id=? AND review_status IN ('pending','needs_changes')", [$buyerId]);
            $pendingQuotes = $this->count("SELECT COUNT(*) FROM sc_rfq_quote q JOIN sc_rfq r ON r.rfq_no=q.rfq_no JOIN sc_demand_profile p ON p.rfq_no=r.rfq_no WHERE p.buyer_id=? AND q.status='submitted'", [$buyerId]);
            $activeOrders = $this->count("SELECT COUNT(*) FROM sc_trade_order WHERE buyer_id=? AND status IN ('pending_confirm','confirmed','shipped')", [$buyerId]);
            $pendingPayments = $this->count("SELECT COUNT(*) FROM sc_trade_payment WHERE buyer_id=? AND status IN ('created','authorized')", [$buyerId]);
            $latest = $this->latestDemand($buyerId);
            return [
                'pending_demands' => $pendingDemands, 'pending_quotes' => $pendingQuotes,
                'active_orders' => $activeOrders, 'pending_payments' => $pendingPayments,
                'latest_demand' => $latest,
                'next' => $pendingPayments > 0
                    ? ['label' => '去支付 ' . $pendingPayments . ' 笔', 'href' => '/demands/finance']
                    : ($pendingQuotes > 0 ? ['label' => '处理 ' . $pendingQuotes . ' 条报价', 'href' => '/demands?tab=mine']
                    : ($pendingDemands > 0 ? ['label' => '完善 ' . $pendingDemands . ' 条需求', 'href' => '/demands?tab=mine']
                    : ['label' => '发布采购需求', 'href' => '/demands?tab=publish'])),
                'source' => 'database',
            ];
        } catch (Throwable) {
            return null;
        }
    }

    private function count(string $sql, array $params): int
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    /** @return array<string,mixed>|null */
    private function latestDemand(int $buyerId): ?array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT p.rfq_no,r.title,p.review_status,r.status FROM sc_demand_profile p JOIN sc_rfq r ON r.rfq_no=p.rfq_no WHERE p.buyer_id=? ORDER BY p.id DESC LIMIT 1');
            $stmt->execute([$buyerId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable) {
            return null;
        }
    }
}

<?php
declare(strict_types=1);

/** 平台需求经营驾驶舱：需求、报价、承接、合同、订单、金额与转化。 */
final class DemandDashboardService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    public function dashboard(array $filters = []): array
    {
        [$where, $args] = $this->filterSql($filters);
        $summary = ['demand_count' => 0, 'approved' => 0, 'pending' => 0, 'open' => 0, 'closed' => 0, 'estimated_total' => 0.0, 'package_total' => 0.0, 'quote_count' => 0, 'claim_count' => 0, 'contract_count' => 0, 'contract_amount' => 0.0, 'order_count' => 0, 'order_amount' => 0.0, 'conversion_rate' => 0.0];
        try {
            $stmt = $this->pdo->prepare('SELECT COUNT(*) AS demand_count, SUM(CASE WHEN p.review_status=\'approved\' THEN 1 ELSE 0 END) AS approved, SUM(CASE WHEN p.review_status=\'pending\' THEN 1 ELSE 0 END) AS pending, SUM(CASE WHEN r.status=\'open\' THEN 1 ELSE 0 END) AS open_count, SUM(CASE WHEN r.status=\'closed\' THEN 1 ELSE 0 END) AS closed_count, COALESCE(SUM(p.estimated_total),0) AS estimated_total, COALESCE(SUM(p.package_price),0) AS package_total FROM sc_demand_profile p JOIN sc_rfq r ON r.rfq_no=p.rfq_no WHERE ' . $where);
            $stmt->execute($args);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $summary['demand_count'] = (int) ($row['demand_count'] ?? 0);
            $summary['approved'] = (int) ($row['approved'] ?? 0);
            $summary['pending'] = (int) ($row['pending'] ?? 0);
            $summary['open'] = (int) ($row['open_count'] ?? 0);
            $summary['closed'] = (int) ($row['closed_count'] ?? 0);
            $summary['estimated_total'] = round((float) ($row['estimated_total'] ?? 0), 2);
            $summary['package_total'] = round((float) ($row['package_total'] ?? 0), 2);
        } catch (Throwable) { /* 表未就绪返回空指标 */ }
        foreach (['quote_count' => 'sc_rfq_quote', 'claim_count' => 'sc_demand_claim', 'contract_count' => 'sc_trade_contract', 'order_count' => 'sc_trade_order'] as $key => $table) {
            try {
                $scope = $table === 'sc_trade_contract' || $table === 'sc_trade_order' ? 'source_no' : 'rfq_no';
                $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $scope . ' IN (SELECT p.rfq_no FROM sc_demand_profile p JOIN sc_rfq r ON r.rfq_no=p.rfq_no WHERE ' . $where . ')');
                $stmt->execute($args);
                $summary[$key] = (int) $stmt->fetchColumn();
            } catch (Throwable) { $summary[$key] = 0; }
        }
        try {
            $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM sc_trade_contract WHERE source_no IN (SELECT p.rfq_no FROM sc_demand_profile p JOIN sc_rfq r ON r.rfq_no=p.rfq_no WHERE " . $where . ") AND status<>'cancelled'");
            $stmt->execute($args);
            $summary['contract_amount'] = round((float) ($stmt->fetchColumn() ?: 0), 2);
        } catch (Throwable) {}
        try {
            $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM sc_trade_order WHERE source_no IN (SELECT p.rfq_no FROM sc_demand_profile p JOIN sc_rfq r ON r.rfq_no=p.rfq_no WHERE " . $where . ") AND status<>'cancelled'");
            $stmt->execute($args);
            $summary['order_amount'] = round((float) ($stmt->fetchColumn() ?: 0), 2);
        } catch (Throwable) {}
        $summary['conversion_rate'] = $summary['approved'] > 0 ? round($summary['contract_count'] / $summary['approved'] * 100, 2) : 0.0;

        $categories = [];
        try {
            $stmt = $this->pdo->prepare('SELECT p.category_key, COUNT(*) AS demand_count, COALESCE(SUM(p.estimated_total),0) AS estimated_total, SUM(CASE WHEN p.review_status=\'approved\' THEN 1 ELSE 0 END) AS approved FROM sc_demand_profile p JOIN sc_rfq r ON r.rfq_no=p.rfq_no WHERE ' . $where . ' GROUP BY p.category_key ORDER BY estimated_total DESC LIMIT 20');
            $stmt->execute($args);
            $categories = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {}
        $recent = [];
        try {
            $stmt = $this->pdo->prepare('SELECT p.rfq_no,r.title,p.buyer_name,p.review_status,r.status,p.estimated_total,p.package_price,r.deadline,p.created_at FROM sc_demand_profile p JOIN sc_rfq r ON r.rfq_no=p.rfq_no WHERE ' . $where . ' ORDER BY p.id DESC LIMIT 12');
            $stmt->execute($args);
            $recent = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {}
        return ['summary' => $summary, 'categories' => $categories, 'recent' => $recent, 'filters' => $filters, 'source' => 'database'];
    }

    /** @param array<string,mixed> $filters @return array<int,array<string,mixed>> */
    public function exportRows(array $filters = []): array
    {
        [$where, $args] = $this->filterSql($filters);
        $stmt = $this->pdo->prepare('SELECT p.rfq_no,r.title,p.buyer_name,p.category_key,p.review_status,r.status,p.estimated_total,p.package_price,r.deadline,p.created_at FROM sc_demand_profile p JOIN sc_rfq r ON r.rfq_no=p.rfq_no WHERE ' . $where . ' ORDER BY p.id DESC LIMIT 5000');
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param array<string,mixed> $filters @return array{0:string,1:array<int,mixed>} */
    private function filterSql(array $filters): array
    {
        $where = '1=1'; $args = [];
        $from = trim((string) ($filters['from'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1) { $where .= ' AND p.created_at>=?'; $args[] = $from . ' 00:00:00'; }
        $to = trim((string) ($filters['to'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1) { $where .= ' AND p.created_at<=?'; $args[] = $to . ' 23:59:59'; }
        $category = trim((string) ($filters['category'] ?? ''));
        if ($category !== '') { $where .= ' AND p.category_key=?'; $args[] = $category; }
        $status = trim((string) ($filters['status'] ?? ''));
        if (in_array($status, ['pending', 'approved', 'rejected', 'needs_changes'], true)) { $where .= ' AND p.review_status=?'; $args[] = $status; }
        return [$where, $args];
    }

    /** @return array<string,mixed> */
    public static function emptyData(): array
    {
        return ['summary' => ['demand_count' => 0, 'approved' => 0, 'pending' => 0, 'open' => 0, 'closed' => 0, 'estimated_total' => 0, 'package_total' => 0, 'quote_count' => 0, 'claim_count' => 0, 'contract_count' => 0, 'contract_amount' => 0, 'order_count' => 0, 'order_amount' => 0, 'conversion_rate' => 0], 'categories' => [], 'recent' => [], 'source' => 'empty'];
    }
}

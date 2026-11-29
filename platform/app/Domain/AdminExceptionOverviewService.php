<?php
declare(strict_types=1);

/** 运营异常总览：把审核、自动化失败、银行差异、逾期应收、对账差异集中到一屏。 */
final class AdminExceptionOverviewService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function overview(): array
    {
        $out = ['pending_demands' => 0, 'pending_listings' => 0, 'failed_automation' => 0, 'bank_exceptions' => 0, 'overdue_ar' => 0, 'overdue_amount' => 0.0, 'match_mismatch' => 0, 'notification_failed' => 0, 'kyc_pending' => 0, 'qualification_expired' => 0, 'quality_failures' => 0, 'orders' => []];
        try {
            $out['pending_demands'] = $this->count("SELECT COUNT(*) FROM sc_demand_profile WHERE review_status='pending'");
            $out['pending_listings'] = $this->count("SELECT COUNT(*) FROM listing WHERE status='pending'");
            $out['failed_automation'] = $this->count("SELECT COUNT(*) FROM sc_demand_automation_run WHERE status='failed'");
            $out['bank_exceptions'] = $this->count("SELECT COUNT(*) FROM sc_demand_bank_exception WHERE status<>'resolved'");
            $row = $this->fetch("SELECT COUNT(*) c,COALESCE(SUM(amount-received_amount),0) amount FROM sc_demand_receivable WHERE due_date<CURDATE() AND amount>received_amount");
            if ($row === []) { $row = $this->fetch("SELECT COUNT(*) c,COALESCE(SUM(amount-received_amount),0) amount FROM sc_demand_receivable WHERE due_date<date('now') AND amount>received_amount"); }
            $out['overdue_ar'] = (int) ($row['c'] ?? 0);
            $out['overdue_amount'] = round((float) ($row['amount'] ?? 0), 2);
            $out['match_mismatch'] = $this->count("SELECT COUNT(*) FROM sc_demand_finance_match WHERE status='mismatch'");
            $out['notification_failed'] = $this->count("SELECT COUNT(*) FROM sc_notification_outbox WHERE status='failed'");
            $out['kyc_pending'] = $this->count("SELECT COUNT(*) FROM seller_kyc WHERE status='pending'");
            try {
                $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM sc_supplier_qualification WHERE valid_until IS NOT NULL AND valid_until< ?');
                $stmt->execute([date('Y-m-d')]);
                $out['qualification_expired'] = (int) $stmt->fetchColumn();
            } catch (Throwable) {}
            try {
                $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM sc_inspection WHERE result IN ('fail','concession') AND created_at>=?");
                $stmt->execute([date('Y-m-d H:i:s', time() - 86400)]);
                $out['quality_failures'] = (int) $stmt->fetchColumn();
            } catch (Throwable) {}
            try {
                $stmt = $this->pdo->query('SELECT order_no,total,status,created_at FROM sales_order ORDER BY id DESC LIMIT 8');
                $out['orders'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable) {}
        } catch (Throwable) {}
        return $out;
    }

    private function count(string $sql): int
    {
        try { return (int) $this->pdo->query($sql)->fetchColumn(); } catch (Throwable) { return 0; }
    }

    /** @return array<string,mixed> */
    private function fetch(string $sql): array
    {
        try { return $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC) ?: []; } catch (Throwable) { return []; }
    }
}

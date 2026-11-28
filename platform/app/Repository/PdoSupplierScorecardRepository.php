<?php
declare(strict_types=1);

/** 供应商质量统计：只读 sc_inspection.supplier_id 聚合。 */
final class PdoSupplierScorecardRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{total:int,pass:int,fail:int,concession:int,rate:?float} */
    public function qualityStats(int $supplierId): array
    {
        if ($supplierId < 1) { return ['total' => 0, 'pass' => 0, 'fail' => 0, 'concession' => 0, 'rate' => null]; }
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) AS total, SUM(CASE WHEN result IN ('pass','passed','ok','qualified') THEN 1 ELSE 0 END) AS pass, SUM(CASE WHEN result IN ('fail','failed','reject','rejected') THEN 1 ELSE 0 END) AS fail, SUM(CASE WHEN result IN ('concession','conditional') THEN 1 ELSE 0 END) AS concession FROM sc_inspection WHERE supplier_id=?");
            $stmt->execute([$supplierId]);
            $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $total = (int) ($r['total'] ?? 0);
            return ['total' => $total, 'pass' => (int) ($r['pass'] ?? 0), 'fail' => (int) ($r['fail'] ?? 0), 'concession' => (int) ($r['concession'] ?? 0), 'rate' => $total > 0 ? round((int) ($r['pass'] ?? 0) / $total * 100, 2) : null];
        } catch (Throwable) { return ['total' => 0, 'pass' => 0, 'fail' => 0, 'concession' => 0, 'rate' => null]; }
    }

    /** @return array{total:int,on_time:int,late:int,rate:?float} */
    public function deliveryStats(int $supplierId): array
    {
        if ($supplierId < 1) { return ['total' => 0, 'on_time' => 0, 'late' => 0, 'rate' => null]; }
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) AS total, SUM(CASE WHEN last_event_at IS NOT NULL AND due_at IS NOT NULL AND last_event_at<=due_at THEN 1 ELSE 0 END) AS on_time FROM sc_followup_case WHERE supplier_id=?");
            $stmt->execute([$supplierId]);
            $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $total = (int) ($r['total'] ?? 0);
            $onTime = (int) ($r['on_time'] ?? 0);
            return ['total' => $total, 'on_time' => $onTime, 'late' => max(0, $total - $onTime), 'rate' => $total > 0 ? round($onTime / $total * 100, 2) : null];
        } catch (Throwable) { return ['total' => 0, 'on_time' => 0, 'late' => 0, 'rate' => null]; }
    }
}

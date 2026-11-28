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

    /** @return array{total:int,samples:int,rate:?float} */
    public function priceStats(string $supplierCode): array
    {
        $supplierCode = strtoupper(trim($supplierCode));
        if ($supplierCode === '') { return ['total' => 0, 'samples' => 0, 'rate' => null]; }
        try {
            $stmt = $this->pdo->prepare('SELECT q.lines_json,l.line_no,l.target_price FROM sc_rfq_quote q JOIN sc_rfq_line l ON l.rfq_no=q.rfq_no WHERE q.supplier_code=? AND q.status IN (\'submitted\',\'accepted\')');
            $stmt->execute([$supplierCode]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $total = count($rows);
            $sum = 0.0;
            $samples = 0;
            foreach ($rows as $row) {
                $target = (float) ($row['target_price'] ?? 0);
                if ($target <= 0) { continue; }
                $lines = json_decode((string) ($row['lines_json'] ?? '[]'), true);
                if (!is_array($lines)) { continue; }
                $quote = 0.0;
                foreach ($lines as $line) {
                    if (!is_array($line)) { continue; }
                    if ((int) ($line['line_no'] ?? 0) !== (int) ($row['line_no'] ?? 0)) { continue; }
                    $quote = (float) ($line['unit_price'] ?? $line['price'] ?? 0);
                    break;
                }
                if ($quote <= 0) { continue; }
                $sum += min(100.0, $target / $quote * 100.0);
                $samples++;
            }
            return ['total' => $total, 'samples' => $samples, 'rate' => $samples > 0 ? round($sum / $samples, 2) : null];
        } catch (Throwable) { return ['total' => 0, 'samples' => 0, 'rate' => null]; }
    }

    /** @return array{total:int,on_time:int,late:int,rate:?float} */    public function deliveryStats(int $supplierId): array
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

<?php
declare(strict_types=1);

/** 质检只读数据：sc_inspection + 批次 + 项目；表缺失时返回空。 */
final class QualityPageData
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed>|null */
    public function inspection(int $id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) { return null; }
        try {
            $stmt = $this->pdo->prepare('SELECT i.*, l.material_part, l.material_name, l.lot_no, l.quantity AS lot_quantity, l.status AS lot_status, p.name AS project_name, sp.name AS supplier_name FROM sc_inspection i LEFT JOIN sc_inventory_lot l ON l.id=i.lot_id LEFT JOIN project p ON p.id=i.project_id LEFT JOIN sc_supplier sp ON sp.id=i.supplier_id WHERE i.id=? LIMIT 1');
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable) { return null; }
    }

    /** @return array{total:int,pass:int,fail:int,concession:int,rate:?float,defects:array<int,array<string,mixed>>,lots:array<int,array<string,mixed>>,by_supplier:array<int,array<string,mixed>>} */
    public function summary(int $limit = 500): array
    {
        $limit = max(1, min(2000, $limit));
        $out = ['total' => 0, 'pass' => 0, 'fail' => 0, 'concession' => 0, 'rate' => null, 'defects' => [], 'lots' => []];
        try {
            $rows = $this->pdo->query('SELECT result, COUNT(*) AS c FROM sc_inspection GROUP BY result LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $r) {
                $key = strtolower((string) ($r['result'] ?? ''));
                $count = (int) ($r['c'] ?? 0);
                $out['total'] += $count;
                if (in_array($key, ['pass', 'passed', 'ok', 'qualified'], true)) { $out['pass'] += $count; }
                elseif (in_array($key, ['concession', 'conditional'], true)) { $out['concession'] += $count; }
                elseif (in_array($key, ['fail', 'failed', 'reject', 'rejected'], true)) { $out['fail'] += $count; }
            }
            $out['rate'] = $out['total'] > 0 ? round($out['pass'] / $out['total'] * 100, 2) : null;
        } catch (Throwable) { }
        try {
            $out['defects'] = $this->pdo->query("SELECT COALESCE(defect_code,'未分类') AS defect_code, COUNT(*) AS c FROM sc_inspection WHERE result IN ('fail','failed','reject','rejected') GROUP BY COALESCE(defect_code,'未分类') ORDER BY c DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { }
        try {
            $out['lots'] = $this->pdo->query('SELECT status, COUNT(*) AS c FROM sc_inventory_lot GROUP BY status ORDER BY c DESC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { }
        try {
            $out['by_supplier'] = $this->pdo->query("SELECT COALESCE(sp.name,'未关联供应商') AS supplier, COUNT(*) AS total, SUM(CASE WHEN i.result IN ('pass','passed','ok','qualified') THEN 1 ELSE 0 END) AS pass, SUM(CASE WHEN i.result IN ('fail','failed','reject','rejected') THEN 1 ELSE 0 END) AS fail FROM sc_inspection i LEFT JOIN sc_supplier sp ON sp.id=i.supplier_id GROUP BY i.supplier_id, sp.name ORDER BY total DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { $out['by_supplier'] = []; }
        return $out;
    }
}

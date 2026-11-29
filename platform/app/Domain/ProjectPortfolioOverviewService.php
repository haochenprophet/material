<?php
declare(strict_types=1);

/** 项目组合概览：项目阶段、未满足需求、库存短缺和待处理事件。 */
final class ProjectPortfolioOverviewService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function overview(): array
    {
        $out = ['projects' => [], 'active' => 0, 'open_demands' => 0, 'shortage_lines' => 0, 'pending_events' => 0, 'source' => 'database'];
        try {
            $repo = new PdoSupplyChainRepository($this->pdo);
            foreach ($repo->projects() as $project) {
                $id = (int) ($project['id'] ?? 0);
                $demands = $repo->demands($id);
                $inventory = [];
                try {
                    $stmt = $this->pdo->prepare('SELECT material_part,SUM(quantity-reserved) available FROM sc_inventory_lot WHERE project_id=? GROUP BY material_part');
                    $stmt->execute([$id]);
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) { $inventory[(string) $row['material_part']] = (float) $row['available']; }
                } catch (Throwable) {}
                $open = 0; $shortage = 0;
                foreach ($demands as $demand) {
                    $status = (string) ($demand['status'] ?? '');
                    if (in_array($status, ['covered', 'closed'], true)) { continue; }
                    $open++;
                    $part = (string) ($demand['material_part'] ?? '');
                    $available = (float) ($inventory[$part] ?? 0);
                    if ($available < (float) ($demand['quantity'] ?? 0)) { $shortage++; }
                }
                $pending = 0;
                try {
                    $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM sc_project_event WHERE project_id=? AND status='pending'");
                    $stmt->execute([$id]);
                    $pending = (int) $stmt->fetchColumn();
                } catch (Throwable) {}
                $project['open_demands'] = $open;
                $project['shortage_lines'] = $shortage;
                $project['pending_events'] = $pending;
                $out['projects'][] = $project;
                if ((string) ($project['status'] ?? '') === 'active') { $out['active']++; }
                $out['open_demands'] += $open;
                $out['shortage_lines'] += $shortage;
                $out['pending_events'] += $pending;
            }
        } catch (Throwable) {
            $out['source'] = 'error';
        }
        return $out;
    }
}

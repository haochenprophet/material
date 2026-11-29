<?php
declare(strict_types=1);

/** 供应链控制台概览：项目、需求缺口、库存价值、质检异常、生产工单。 */
final class SupplyChainOverviewService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function overview(): array
    {
        $out = ['projects' => [], 'active_projects' => 0, 'open_demands' => 0, 'shortage_lines' => 0, 'inventory_value' => 0.0, 'available_qty' => 0.0, 'quality_fail' => 0, 'production_open' => 0, 'source' => 'database'];
        try {
            $projects = (new ProjectPortfolioOverviewService($this->pdo))->overview();
            $out['projects'] = $projects['projects'] ?? [];
            $out['active_projects'] = (int) ($projects['active'] ?? 0);
            $out['open_demands'] = (int) ($projects['open_demands'] ?? 0);
            $out['shortage_lines'] = (int) ($projects['shortage_lines'] ?? 0);
            $row = $this->pdo->query('SELECT COALESCE(SUM(quantity*unit_cost),0) value,COALESCE(SUM(quantity-reserved),0) available FROM sc_inventory_lot')->fetch(PDO::FETCH_ASSOC) ?: [];
            $out['inventory_value'] = round((float) ($row['value'] ?? 0), 2);
            $out['available_qty'] = round((float) ($row['available'] ?? 0), 2);
            $out['quality_fail'] = (int) $this->pdo->query("SELECT COUNT(*) FROM sc_inspection WHERE result='fail'")->fetchColumn();
            $out['production_open'] = (int) $this->pdo->query("SELECT COUNT(*) FROM sc_production_order WHERE status NOT IN ('done','cancelled')")->fetchColumn();
        } catch (Throwable) {
            $out['source'] = 'error';
        }
        return $out;
    }
}

<?php
declare(strict_types=1);

/** Loads inventory data and persists forecasts/policies. */
final class PdoInventoryForecastRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function stock(string $part, string $warehouse = 'DEFAULT'): float
    {
        $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(quantity-reserved),0) FROM sc_inventory_lot WHERE material_part=? AND warehouse=? AND status='available'");
        $stmt->execute([$part, $warehouse]);
        return (float) $stmt->fetchColumn();
    }

    public function unitCost(string $part, string $warehouse = 'DEFAULT'): float
    {
        $stmt = $this->pdo->prepare("SELECT COALESCE(AVG(NULLIF(unit_cost,0)),0) FROM sc_inventory_lot WHERE material_part=? AND warehouse=?");
        $stmt->execute([$part, $warehouse]);
        return (float) $stmt->fetchColumn();
    }

    public function referencePrice(string $part): float
    {
        $stmt = $this->pdo->prepare('SELECT reference_price FROM sc_material WHERE part_no=?');
        $stmt->execute([$part]);
        return (float) ($stmt->fetchColumn() ?: 0);
    }

    /** @return array<int,float> */
    public function usageHistory(string $part, int $days = 30): array
    {
        $days = max(7, min(365, $days));
        $since = date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));
        $stmt = $this->pdo->prepare("SELECT DATE(t.created_at) d, SUM(t.quantity) q FROM sc_inventory_txn t JOIN sc_inventory_lot l ON l.id=t.lot_id WHERE l.material_part=? AND t.txn_type='issue' AND t.created_at>=? GROUP BY DATE(t.created_at) ORDER BY d");
        $stmt->execute([$part, $since]);
        $byDate = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) { $byDate[(string) $r['d']] = (float) $r['q']; }
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) { $d = date('Y-m-d', strtotime('-' . $i . ' days')); $out[] = $byDate[$d] ?? 0.0; }
        return $out;
    }

    public function generate(string $part, string $warehouse = 'DEFAULT', array $horizons = [7, 30, 90, 180, 365], int $leadDays = 30, int $safetyDays = 14): array
    {
        $usage = $this->usageHistory($part, 30);
        $price = $this->referencePrice($part);
        $cost = $this->unitCost($part, $warehouse);
        $prices = array_fill(0, 30, $price);
        $costs = array_fill(0, 30, $cost);
        $engine = new InventoryForecastEngine();
        $result = $engine->forecast($usage, $prices, $costs, $this->stock($part, $warehouse), $leadDays, $safetyDays, $horizons);
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        foreach ($result['horizons'] as $h) {
            $recommendation = $h['recommendation'] . ' / 建议采购 ' . $h['order_qty'];
            $values = [$part, $warehouse, (int) $h['horizon_days'], $h['qty_forecast'], $h['price_forecast'], $h['cost_forecast'], $result['confidence'], 'linear_trend', $recommendation];
            if ($driver === 'mysql') {
                $stmt = $this->pdo->prepare("INSERT INTO sc_inventory_forecast (material_part,warehouse,horizon_days,qty_forecast,price_forecast,cost_forecast,confidence,method,recommendation,generated_at) VALUES (?,?,?,?,?,?,?,?,?,CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE qty_forecast=VALUES(qty_forecast),price_forecast=VALUES(price_forecast),cost_forecast=VALUES(cost_forecast),confidence=VALUES(confidence),recommendation=VALUES(recommendation),generated_at=CURRENT_TIMESTAMP");
                $stmt->execute($values);
                continue;
            }
            $existing = $this->pdo->prepare('SELECT id FROM sc_inventory_forecast WHERE material_part=? AND warehouse=? AND horizon_days=? LIMIT 1');
            $existing->execute([$part, $warehouse, (int) $h['horizon_days']]);
            $id = $existing->fetchColumn();
            if ($id !== false) {
                $this->pdo->prepare('UPDATE sc_inventory_forecast SET qty_forecast=?,price_forecast=?,cost_forecast=?,confidence=?,method=?,recommendation=?,generated_at=CURRENT_TIMESTAMP WHERE id=?')
                    ->execute([$h['qty_forecast'], $h['price_forecast'], $h['cost_forecast'], $result['confidence'], 'linear_trend', $recommendation, (int) $id]);
                continue;
            }
            try {
                $this->pdo->prepare("INSERT INTO sc_inventory_forecast (material_part,warehouse,horizon_days,qty_forecast,price_forecast,cost_forecast,confidence,method,recommendation,generated_at) VALUES (?,?,?,?,?,?,?,?,?,CURRENT_TIMESTAMP)")->execute($values);
            } catch (PDOException $e) {
                $this->pdo->prepare('UPDATE sc_inventory_forecast SET qty_forecast=?,price_forecast=?,cost_forecast=?,confidence=?,method=?,recommendation=?,generated_at=CURRENT_TIMESTAMP WHERE material_part=? AND warehouse=? AND horizon_days=?')
                    ->execute([$h['qty_forecast'], $h['price_forecast'], $h['cost_forecast'], $result['confidence'], 'linear_trend', $recommendation, $part, $warehouse, (int) $h['horizon_days']]);
            }
        }
        return $result;
    }

    /** @return array<int,array<string,mixed>> */
    public function latest(string $part, string $warehouse = 'DEFAULT'): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_inventory_forecast WHERE material_part=? AND warehouse=? ORDER BY horizon_days');
        $stmt->execute([$part, $warehouse]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function savePolicy(string $part, string $warehouse, int $leadDays, int $safetyDays, float $serviceLevel = 95.0): void
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'mysql') {
            $stmt = $this->pdo->prepare('INSERT INTO sc_inventory_policy (material_part,warehouse,lead_days,safety_days,service_level) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE lead_days=VALUES(lead_days),safety_days=VALUES(safety_days),service_level=VALUES(service_level)');
            $stmt->execute([$part, $warehouse, $leadDays, $safetyDays, $serviceLevel]);
            return;
        }
        $existing = $this->pdo->prepare('SELECT id FROM sc_inventory_policy WHERE material_part=? AND warehouse=? LIMIT 1');
        $existing->execute([$part, $warehouse]);
        $id = $existing->fetchColumn();
        if ($id !== false) {
            $this->pdo->prepare('UPDATE sc_inventory_policy SET lead_days=?,safety_days=?,service_level=? WHERE id=?')
                ->execute([$leadDays, $safetyDays, $serviceLevel, (int) $id]);
            return;
        }
        try {
            $this->pdo->prepare('INSERT INTO sc_inventory_policy (material_part,warehouse,lead_days,safety_days,service_level) VALUES (?,?,?,?,?)')
                ->execute([$part, $warehouse, $leadDays, $safetyDays, $serviceLevel]);
        } catch (PDOException $e) {
            // 并发唯一键冲突：转为更新。
            $this->pdo->prepare('UPDATE sc_inventory_policy SET lead_days=?,safety_days=?,service_level=? WHERE material_part=? AND warehouse=?')
                ->execute([$leadDays, $safetyDays, $serviceLevel, $part, $warehouse]);
        }
    }

    public function policy(string $part, string $warehouse = 'DEFAULT'): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_inventory_policy WHERE material_part=? AND warehouse=? LIMIT 1');
        $stmt->execute([$part, $warehouse]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? $r : null;
    }

    public function materials(): array
    {
        return $this->pdo->query('SELECT part_no,name,unit,reference_price FROM sc_material WHERE status=\'published\' ORDER BY part_no LIMIT 100')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

<?php
declare(strict_types=1);

/**
 * Supply-chain core repository: project/NPI timeline, demand, lots, txns, IQC, production issue.
 * PDO-only and SQLite/MySQL compatible for the first vertical slice.
 */
final class PdoSupplyChainRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string,mixed> $data */
    public function createProject(array $data): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO sc_project (code,name,project_type,stage,status,owner,customer,target_cost,start_date,target_date) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            (string) $data['code'], (string) $data['name'], (string) ($data['project_type'] ?? 'npi'),
            (string) ($data['stage'] ?? 'concept'), (string) ($data['status'] ?? 'active'),
            (string) ($data['owner'] ?? 'system'), (string) ($data['customer'] ?? ''),
            (float) ($data['target_cost'] ?? 0), $data['start_date'] ?? null, $data['target_date'] ?? null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function addEvent(int $projectId, string $type, string $title, ?string $actor = null, string $status = 'done', ?string $refType = null, ?string $refId = null): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO sc_project_event (project_id,event_type,title,actor,status,ref_type,ref_id) VALUES (?,?,?,?,?,?,?)');
        $stmt->execute([$projectId, $type, $title, $actor, $status, $refType, $refId]);
        return (int) $this->pdo->lastInsertId();
    }

    public function addDemand(int $projectId, string $part, string $name, float $qty, ?string $needDate = null, string $source = 'project'): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO sc_demand (project_id,material_part,material_name,quantity,need_date,source,status) VALUES (?,?,?,?,?,?,\'open\')');
        $stmt->execute([$projectId, $part, $name, $qty, $needDate, $source]);
        $id = (int) $this->pdo->lastInsertId();
        $this->addEvent($projectId, 'demand', '新增需求 ' . $part, 'buyer', 'done', 'sc_demand', (string) $id);
        return $id;
    }

    /** @return array<string,mixed>|null */
    public function findLot(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_inventory_lot WHERE id=?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    public function findLotByKey(string $part, string $warehouse, string $lotNo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_inventory_lot WHERE material_part=? AND warehouse=? AND lot_no=?');
        $stmt->execute([$part, $warehouse, $lotNo]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function txnExists(string $key): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM sc_inventory_txn WHERE idempotency_key=?');
        $stmt->execute([$key]);
        return (bool) $stmt->fetchColumn();
    }

    public function receive(int $projectId, string $part, string $name, string $warehouse, string $lotNo, float $qty, float $unitCost, string $idem, ?string $ref = null): int
    {
        if ($qty <= 0) { throw new InvalidArgumentException('收货数量必须大于 0'); }
        $this->pdo->beginTransaction();
        try {
            if ($this->txnExists($idem)) {
                throw new RuntimeException('重复的收货事务：' . $idem);
            }
            $lot = $this->findLotByKey($part, $warehouse, $lotNo);
            if ($lot === null) {
                $stmt = $this->pdo->prepare('INSERT INTO sc_inventory_lot (project_id,material_part,material_name,warehouse,lot_no,quantity,reserved,unit_cost,status) VALUES (?,?,?,?,?,?,0,?,\'available\')');
                $stmt->execute([$projectId, $part, $name, $warehouse, $lotNo, $qty, $unitCost]);
                $lotId = (int) $this->pdo->lastInsertId();
            } else {
                $lotId = (int) $lot['id'];
                $oldQty = (float) $lot['quantity'];
                $oldCost = (float) $lot['unit_cost'];
                $newCost = $oldQty + $qty > 0 ? (($oldQty * $oldCost) + ($qty * $unitCost)) / ($oldQty + $qty) : $unitCost;
                $stmt = $this->pdo->prepare('UPDATE sc_inventory_lot SET quantity=quantity+?, unit_cost=? WHERE id=?');
                $stmt->execute([$qty, $newCost, $lotId]);
            }
            $stmt = $this->pdo->prepare('INSERT INTO sc_inventory_txn (lot_id,project_id,txn_type,quantity,ref_type,ref_id,idempotency_key,note) VALUES (?,?,\'receive\',?,?,?,?,?)');
            $stmt->execute([$lotId, $projectId, $qty, 'receipt', $ref, $idem, '收货入库']);
            $this->addEvent($projectId, 'inventory_receive', '收货 ' . $part . ' × ' . $qty, 'warehouse', 'done', 'sc_inventory_lot', (string) $lotId);
            $this->pdo->commit();
            return $lotId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function reserve(int $lotId, float $qty, string $idem, ?int $projectId = null): void
    {
        if ($qty <= 0) { throw new InvalidArgumentException('预留数量必须大于 0'); }
        if ($this->txnExists($idem)) { throw new RuntimeException('重复的预留事务：' . $idem); }
        $this->pdo->beginTransaction();
        try {
            $lot = $this->findLot($lotId);
            if ($lot === null || (string) $lot['status'] !== 'available') { throw new RuntimeException('库存批次不可用'); }
            if (((float) $lot['quantity'] - (float) $lot['reserved']) < $qty) { throw new RuntimeException('库存不足，无法预留'); }
            $stmt = $this->pdo->prepare('UPDATE sc_inventory_lot SET reserved=reserved+? WHERE id=?');
            $stmt->execute([$qty, $lotId]);
            if ($stmt->rowCount() !== 1) { throw new RuntimeException('库存更新失败，无法预留'); }
            $stmt = $this->pdo->prepare('INSERT INTO sc_inventory_txn (lot_id,project_id,txn_type,quantity,ref_type,idempotency_key,note) VALUES (?,?,\'reserve\',?,?,?,?)');
            $stmt->execute([$lotId, $projectId, $qty, 'reservation', $idem, '预留库存']);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function issueToProduction(int $productionOrderId, int $lotId, float $qty, string $idem, ?string $operator = null): int
    {
        if ($qty <= 0) { throw new InvalidArgumentException('领料数量必须大于 0'); }
        if ($this->txnExists($idem)) { throw new RuntimeException('重复的领料事务：' . $idem); }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('UPDATE sc_inventory_lot SET quantity=quantity-?, reserved=reserved-? WHERE id=? AND quantity>=? AND reserved>=?');
            $stmt->execute([$qty, $qty, $lotId, $qty, $qty]);
            if ($stmt->rowCount() !== 1) { throw new RuntimeException('预留库存不足，无法领料'); }
            $stmt = $this->pdo->prepare('INSERT INTO sc_material_issue (production_order_id,lot_id,issue_type,quantity,idempotency_key,operator) VALUES (?,?,\'issue\',?,?,?)');
            $stmt->execute([$productionOrderId, $lotId, $qty, $idem, $operator]);
            $issueId = (int) $this->pdo->lastInsertId();
            $stmt = $this->pdo->prepare('INSERT INTO sc_inventory_txn (lot_id,project_id,txn_type,quantity,ref_type,ref_id,idempotency_key,note) VALUES (?,?,\'issue\',?,?,?,?,?)');
            $projectId = (int) ($this->pdo->query('SELECT project_id FROM sc_production_order WHERE id=' . (int) $productionOrderId)->fetchColumn() ?: 0);
            $stmt->execute([$lotId, $projectId ?: null, $qty, 'production', (string) $productionOrderId, 'txn-' . $idem, '生产领料']);
            $this->pdo->commit();
            return $issueId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function returnFromProduction(int $issueId, float $qty, string $idem, ?string $operator = null): void
    {
        if ($qty <= 0) { throw new InvalidArgumentException('退料数量必须大于 0'); }
        $this->pdo->beginTransaction();
        try {
            if ($this->txnExists($idem)) { throw new RuntimeException('重复的退料事务：' . $idem); }
            $stmt = $this->pdo->prepare('SELECT production_order_id,lot_id FROM sc_material_issue WHERE id=?');
            $stmt->execute([$issueId]);
            $issue = $stmt->fetch();
            if (!is_array($issue)) { throw new RuntimeException('领料记录不存在'); }
            $poId = (int) $issue['production_order_id'];
            $lotId = (int) $issue['lot_id'];
            $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(CASE WHEN issue_type='issue' THEN quantity ELSE -quantity END),0) FROM sc_material_issue WHERE production_order_id=? AND lot_id=?");
            $stmt->execute([$poId, $lotId]);
            $netIssued = (float) $stmt->fetchColumn();
            if ($qty > $netIssued) { throw new RuntimeException('退料数量超过净领料数量'); }
            $stmt = $this->pdo->prepare('UPDATE sc_inventory_lot SET quantity=quantity+? WHERE id=?');
            $stmt->execute([$qty, $lotId]);
            $stmt = $this->pdo->prepare('INSERT INTO sc_material_issue (production_order_id,lot_id,issue_type,quantity,idempotency_key,operator) VALUES (?,?,\'return\',?,?,?)');
            $stmt->execute([$poId, $lotId, $qty, $idem, $operator]);
            $stmt = $this->pdo->prepare('INSERT INTO sc_inventory_txn (lot_id,txn_type,quantity,ref_type,ref_id,idempotency_key,note) VALUES (?,\'return\',?,?,?,?,?)');
            $stmt->execute([$lotId, $qty, 'production', (string) $poId, 'txn-' . $idem, '生产退料']);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function createProductionOrder(int $projectId, string $code, string $part, float $qty, ?string $start = null, ?string $end = null): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO sc_production_order (project_id,code,material_part,quantity,status,planned_start,planned_end) VALUES (?,?,?,?,\'released\',?,?)');
        $stmt->execute([$projectId, $code, $part, $qty, $start, $end]);
        $id = (int) $this->pdo->lastInsertId();
        $this->addEvent($projectId, 'production', '生产订单 ' . $code, 'planner', 'done', 'sc_production_order', (string) $id);
        return $id;
    }

    public function inspect(int $lotId, int $projectId, string $type, float $qty, string $result, string $inspector, ?string $defect = null, ?string $notes = null): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO sc_inspection (lot_id,project_id,inspection_type,quantity,result,inspector,defect_code,notes) VALUES (?,?,?,?,?,?,?,?)');
        $stmt->execute([$lotId, $projectId, $type, $qty, $result, $inspector, $defect, $notes]);
        $id = (int) $this->pdo->lastInsertId();
        $lotStatus = $result === 'pass' ? 'available' : ($result === 'concession' ? 'quarantine' : 'blocked');
        $stmt = $this->pdo->prepare('UPDATE sc_inventory_lot SET status=? WHERE id=?');
        $stmt->execute([$lotStatus, $lotId]);
        $this->addEvent($projectId, 'inspection', $type . ' ' . $result, $inspector, 'done', 'sc_inspection', (string) $id);
        return $id;
    }

    /** @return array<int, array<string,mixed>> */
    public function projects(): array
    {
        return $this->pdo->query('SELECT * FROM sc_project ORDER BY id DESC')->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findProject(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_project WHERE id=?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string,mixed>> */
    public function demands(int $projectId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand WHERE project_id=? ORDER BY id DESC');
        $stmt->execute([$projectId]);
        return $stmt->fetchAll() ?: [];
    }

    public function createQuote(int $projectId, string $code, string $supplier, ?string $validUntil = null, int $leadDays = 0, ?string $notes = null): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO sc_quote (code,project_id,supplier_name,status,currency,lead_days,valid_until,total_amount,notes) VALUES (?,?,?,\'draft\',\'CNY\',?,?,0,?)');
        $stmt->execute([$code, $projectId, $supplier, $leadDays, $validUntil, $notes]);
        $id = (int) $this->pdo->lastInsertId();
        $this->addEvent($projectId, 'quote', '创建报价 ' . $code . ' / ' . $supplier, 'buyer', 'done', 'sc_quote', (string) $id);
        return $id;
    }

    public function addQuoteLine(int $quoteId, ?int $demandId, string $part, float $qty, float $unitPrice, int $leadDays = 0, float $moq = 1, ?string $note = null): int
    {
        if ($qty <= 0 || $unitPrice < 0) { throw new InvalidArgumentException('报价数量/单价非法'); }
        $stmt = $this->pdo->prepare('INSERT INTO sc_quote_line (quote_id,demand_id,material_part,quantity,unit_price,lead_days,moq,note) VALUES (?,?,?,?,?,?,?,?)');
        $stmt->execute([$quoteId, $demandId, $part, $qty, $unitPrice, $leadDays, max(0, $moq), $note]);
        $id = (int) $this->pdo->lastInsertId();
        $stmt = $this->pdo->prepare('UPDATE sc_quote SET total_amount=(SELECT COALESCE(SUM(quantity*unit_price),0) FROM sc_quote_line WHERE quote_id=?) WHERE id=?');
        $stmt->execute([$quoteId, $quoteId]);
        return $id;
    }

    /** @return array<int, array<string,mixed>> */
    public function quotes(int $projectId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_quote WHERE project_id=? ORDER BY id DESC');
        $stmt->execute([$projectId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int, array<string,mixed>> */
    public function quoteLines(int $quoteId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_quote_line WHERE quote_id=? ORDER BY id ASC');
        $stmt->execute([$quoteId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int, array<string,mixed>> demand vs available lots */
    public function demandMatches(int $projectId): array
    {
        $stmt = $this->pdo->prepare("SELECT d.id,d.material_part,d.material_name,d.quantity demand_qty,COALESCE(SUM(CASE WHEN l.status='available' THEN l.quantity-l.reserved ELSE 0 END),0) available
            FROM sc_demand d LEFT JOIN sc_inventory_lot l ON l.material_part=d.material_part
            WHERE d.project_id=? GROUP BY d.id,d.material_part,d.material_name,d.quantity ORDER BY d.id DESC");
        $stmt->execute([$projectId]);
        $out = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $demand = (float) $row['demand_qty'];
            $available = (float) $row['available'];
            $row['gap'] = max(0, $demand - $available);
            $row['status'] = $available >= $demand ? 'covered' : ($available > 0 ? 'partial' : 'shortage');
            $out[] = $row;
        }
        return $out;
    }

    public function addAlternative(int $projectId, string $primary, string $alternative, string $name = '', string $reason = ''): int
    {
        $primary = trim($primary);
        $alternative = trim($alternative);
        if ($primary === '' || $alternative === '' || $primary === $alternative) { throw new InvalidArgumentException('替代料号非法'); }
        $stmt = $this->pdo->prepare('SELECT id FROM sc_alternative WHERE project_id=? AND primary_part=? AND alternative_part=?');
        $stmt->execute([$projectId, $primary, $alternative]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) { return (int) $existing; }
        $stmt = $this->pdo->prepare('INSERT INTO sc_alternative (project_id,primary_part,alternative_part,alternative_name,reason,status) VALUES (?,?,?,?,?,\'proposed\')');
        $stmt->execute([$projectId, $primary, $alternative, $name, $reason]);
        $id = (int) $this->pdo->lastInsertId();
        $this->addEvent($projectId, 'alternative', '替代料 ' . $primary . ' → ' . $alternative, 'engineer', 'done', 'sc_alternative', (string) $id);
        return $id;
    }

    public function approveAlternative(int $id, string $status, string $validator): void
    {
        if (!in_array($status, ['validating', 'approved', 'rejected'], true)) { throw new InvalidArgumentException('替代料状态非法'); }
        $stmt = $this->pdo->prepare('UPDATE sc_alternative SET status=?, validated_by=?, validated_at=CURRENT_TIMESTAMP WHERE id=?');
        $stmt->execute([$status, $validator, $id]);
    }

    /** @return array<int, array<string,mixed>> */
    public function alternatives(int $projectId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_alternative WHERE project_id=? ORDER BY id DESC');
        $stmt->execute([$projectId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array{opened:int,covered:int} */
    public function refreshShortages(int $projectId): array
    {
        $opened = 0; $covered = 0;
        foreach ($this->demandMatches($projectId) as $m) {
            $demandId = (int) $m['id'];
            $gap = (float) $m['gap'];
            $stmt = $this->pdo->prepare('SELECT id FROM sc_shortage WHERE project_id=? AND demand_id=?');
            $stmt->execute([$projectId, $demandId]);
            $existing = $stmt->fetchColumn();
            if ($gap > 0) {
                if ($existing === false) {
                    $stmt = $this->pdo->prepare('INSERT INTO sc_shortage (project_id,demand_id,material_part,gap_qty,status,source) VALUES (?,?,?,?,\'open\',\'mrp\')');
                    $stmt->execute([$projectId, $demandId, $m['material_part'], $gap]);
                } else {
                    $stmt = $this->pdo->prepare('UPDATE sc_shortage SET gap_qty=?, status=\'open\' WHERE id=?');
                    $stmt->execute([$gap, (int) $existing]);
                }
                $opened++;
            } elseif ($existing !== false) {
                $stmt = $this->pdo->prepare('UPDATE sc_shortage SET gap_qty=0, status=\'covered\' WHERE id=?');
                $stmt->execute([(int) $existing]);
                $covered++;
            }
        }
        $this->addEvent($projectId, 'shortage_refresh', '刷新缺口：open ' . $opened . ' / covered ' . $covered, 'planner', 'done');
        return ['opened' => $opened, 'covered' => $covered];
    }

    /** @return array<int, array<string,mixed>> */
    public function shortages(int $projectId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_shortage WHERE project_id=? ORDER BY status ASC, id DESC');
        $stmt->execute([$projectId]);
        return $stmt->fetchAll() ?: [];
    }

    public function saveForecast(int $projectId, string $part, string $period, float $qty, float $confidence = 60, string $source = 'manual', ?string $notes = null): int
    {
        if (!preg_match('/^\d{4}-\d{2}$/', $period)) { throw new InvalidArgumentException('预测周期必须为 YYYY-MM'); }
        if ($qty <= 0) { throw new InvalidArgumentException('预测数量必须大于 0'); }
        if ($confidence < 0 || $confidence > 100) { throw new InvalidArgumentException('置信度必须在 0–100'); }
        $stmt = $this->pdo->prepare('SELECT id FROM sc_forecast WHERE project_id=? AND material_part=? AND period=?');
        $stmt->execute([$projectId, $part, $period]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) {
            $stmt = $this->pdo->prepare('UPDATE sc_forecast SET quantity=?, confidence=?, source=?, notes=?, status=\'draft\' WHERE id=?');
            $stmt->execute([$qty, $confidence, $source, $notes, (int) $existing]);
            return (int) $existing;
        }
        $stmt = $this->pdo->prepare('INSERT INTO sc_forecast (project_id,material_part,period,quantity,confidence,source,notes,status) VALUES (?,?,?,?,?,?,?,\'draft\')');
        $stmt->execute([$projectId, $part, $period, $qty, $confidence, $source, $notes]);
        $id = (int) $this->pdo->lastInsertId();
        $this->addEvent($projectId, 'forecast', '预测 ' . $part . ' / ' . $period . ' × ' . $qty, 'planner', 'done', 'sc_forecast', (string) $id);
        return $id;
    }

    /** @return array<int, array<string,mixed>> */
    public function forecasts(int $projectId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_forecast WHERE project_id=? ORDER BY period ASC, id DESC');
        $stmt->execute([$projectId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array{allocations:int,quantity:float} */
    public function autoAllocate(int $projectId): array
    {
        $this->pdo->beginTransaction();
        try {
            $count = 0; $total = 0.0;
            foreach ($this->demandMatches($projectId) as $match) {
                $demandId = (int) $match['id'];
                $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(quantity),0) FROM sc_allocation WHERE demand_id=? AND status='reserved'");
                $stmt->execute([$demandId]);
                $remaining = (float) $match['demand_qty'] - (float) $stmt->fetchColumn();
                if ($remaining <= 0) { continue; }
                $stmt = $this->pdo->prepare("SELECT id,quantity,reserved FROM sc_inventory_lot WHERE material_part=? AND status='available' AND quantity>reserved ORDER BY id ASC");
                $stmt->execute([(string) $match['material_part']]);
                foreach ($stmt->fetchAll() ?: [] as $lot) {
                    if ($remaining <= 0) { break; }
                    $lotId = (int) $lot['id'];
                    $available = (float) $lot['quantity'] - (float) $lot['reserved'];
                    if ($available <= 0) { continue; }
                    $qty = min($remaining, $available);
                    $idem = 'ALLOC-' . $demandId . '-' . $lotId;
                    if ($this->txnExists($idem)) { continue; }
                    $up = $this->pdo->prepare('UPDATE sc_inventory_lot SET reserved=reserved+? WHERE id=?');
                    $up->execute([$qty, $lotId]);
                    $ins = $this->pdo->prepare('INSERT INTO sc_allocation (project_id,demand_id,lot_id,quantity,status,idempotency_key) VALUES (?,?,?,?,\'reserved\',?)');
                    $ins->execute([$projectId, $demandId, $lotId, $qty, $idem]);
                    $txn = $this->pdo->prepare('INSERT INTO sc_inventory_txn (lot_id,project_id,txn_type,quantity,ref_type,ref_id,idempotency_key,note) VALUES (?,?,\'reserve\',?,?,?,?,?)');
                    $txn->execute([$lotId, $projectId, $qty, 'allocation', (string) $demandId, 'txn-' . $idem, '需求分配预留']);
                    $remaining -= $qty; $count++; $total += $qty;
                }
            }
            if ($count > 0) { $this->addEvent($projectId, 'allocation', '自动分配 ' . $count . ' 条 / ' . $total, 'planner', 'done'); }
            $this->pdo->commit();
            return ['allocations' => $count, 'quantity' => $total];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    /** @return array<int, array<string,mixed>> */
    public function allocations(int $projectId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_allocation WHERE project_id=? ORDER BY id DESC');
        $stmt->execute([$projectId]);
        return $stmt->fetchAll() ?: [];
    }

    public function saveContract(int $projectId, string $contractNo, string $supplier, float $amount, ?string $start = null, ?string $end = null, ?string $terms = null): int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM sc_contract WHERE contract_no=?');
        $stmt->execute([$contractNo]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) {
            $stmt = $this->pdo->prepare('UPDATE sc_contract SET supplier_name=?, amount=?, start_date=?, end_date=?, terms=? WHERE id=?');
            $stmt->execute([$supplier, $amount, $start, $end, $terms, (int) $existing]);
            return (int) $existing;
        }
        $stmt = $this->pdo->prepare('INSERT INTO sc_contract (project_id,contract_no,supplier_name,amount,start_date,end_date,terms,status) VALUES (?,?,?,?,?,?,?,\'draft\')');
        $stmt->execute([$projectId, $contractNo, $supplier, $amount, $start, $end, $terms]);
        $id = (int) $this->pdo->lastInsertId();
        $this->addEvent($projectId, 'contract', '合同 ' . $contractNo . ' / ' . $supplier, 'buyer', 'done', 'sc_contract', (string) $id);
        return $id;
    }

    /** @return array<int, array<string,mixed>> */
    public function contracts(int $projectId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_contract WHERE project_id=? ORDER BY id DESC');
        $stmt->execute([$projectId]);
        return $stmt->fetchAll() ?: [];
    }

    public function createBom(int $projectId, string $code, string $version = 'A', ?string $note = null): int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM sc_bom WHERE project_id=? AND code=? AND version=?');
        $stmt->execute([$projectId, $code, $version]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) { return (int) $existing; }
        $stmt = $this->pdo->prepare('INSERT INTO sc_bom (project_id,code,version,status,note) VALUES (?,?,?,\'draft\',?)');
        $stmt->execute([$projectId, $code, $version, $note]);
        $id = (int) $this->pdo->lastInsertId();
        $this->addEvent($projectId, 'bom', 'BOM ' . $code . ' v' . $version, 'engineer', 'done', 'sc_bom', (string) $id);
        return $id;
    }

    public function addBomLine(int $bomId, string $component, string $name, float $qtyPer, string $unit = 'pcs', float $scrap = 0, ?string $note = null): int
    {
        if ($qtyPer <= 0) { throw new InvalidArgumentException('BOM 用量必须大于 0'); }
        $stmt = $this->pdo->prepare('INSERT INTO sc_bom_line (bom_id,component_part,component_name,quantity_per,unit,scrap_rate,note) VALUES (?,?,?,?,?,?,?)');
        $stmt->execute([$bomId, $component, $name, $qtyPer, $unit, max(0, $scrap), $note]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int, array<string,mixed>> */
    public function boms(int $projectId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_bom WHERE project_id=? ORDER BY id DESC');
        $stmt->execute([$projectId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int, array<string,mixed>> */
    public function bomLines(int $bomId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_bom_line WHERE bom_id=? ORDER BY id ASC');
        $stmt->execute([$bomId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int, array<string,mixed>> */
    public function timeline(int $projectId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_project_event WHERE project_id=? ORDER BY event_at ASC, id ASC');
        $stmt->execute([$projectId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int,array<string,mixed>> 最近库存流水（可选项目过滤）。 */
    public function recentTransactions(?int $projectId = null, int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        $sql = 'SELECT t.id,t.txn_type,t.quantity,t.ref_type,t.ref_id,t.note,t.created_at,l.material_part,l.material_name,l.warehouse,l.lot_no FROM sc_inventory_txn t LEFT JOIN sc_inventory_lot l ON l.id=t.lot_id';
        $args = [];
        if ($projectId !== null && $projectId > 0) { $sql .= ' WHERE t.project_id=?'; $args[] = $projectId; }
        $sql .= ' ORDER BY t.id DESC LIMIT ' . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,float|int> */
    public function projectSummary(int $projectId): array
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) demand_count, COALESCE(SUM(quantity),0) demand_qty FROM sc_demand WHERE project_id=?');
        $stmt->execute([$projectId]);
        $demand = $stmt->fetch() ?: ['demand_count' => 0, 'demand_qty' => 0];
        $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(quantity),0) stock_qty, COALESCE(SUM(reserved),0) reserved_qty, COALESCE(SUM(quantity*unit_cost),0) stock_value FROM sc_inventory_lot WHERE project_id=?');
        $stmt->execute([$projectId]);
        $stock = $stmt->fetch() ?: ['stock_qty' => 0, 'reserved_qty' => 0, 'stock_value' => 0];
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM sc_inspection WHERE project_id=? AND result=\'fail\'');
        $stmt->execute([$projectId]);
        return [
            'demand_count' => (int) $demand['demand_count'],
            'demand_qty' => (float) $demand['demand_qty'],
            'stock_qty' => (float) $stock['stock_qty'],
            'reserved_qty' => (float) $stock['reserved_qty'],
            'stock_value' => (float) $stock['stock_value'],
            'failed_inspections' => (int) $stmt->fetchColumn(),
        ];
    }
}

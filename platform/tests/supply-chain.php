<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0; $fail = 0;
function sc_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL; }
}

echo '格物致知 supply chain core tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_project (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE NOT NULL, name TEXT NOT NULL, project_type TEXT NOT NULL, stage TEXT NOT NULL, status TEXT NOT NULL, owner TEXT NOT NULL, customer TEXT, target_cost REAL DEFAULT 0, start_date TEXT, target_date TEXT, metadata TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_project_event (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL, event_type TEXT NOT NULL, title TEXT NOT NULL, event_at TEXT DEFAULT CURRENT_TIMESTAMP, actor TEXT, status TEXT DEFAULT \'done\', ref_type TEXT, ref_id TEXT, payload TEXT, created_at TEXT)');
$pdo->exec('CREATE TABLE sc_demand (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL, material_part TEXT NOT NULL, material_name TEXT, quantity REAL NOT NULL, need_date TEXT, source TEXT DEFAULT \'project\', status TEXT DEFAULT \'open\', note TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_inventory_lot (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER, material_part TEXT NOT NULL, material_name TEXT, warehouse TEXT NOT NULL, lot_no TEXT NOT NULL, quantity REAL DEFAULT 0, reserved REAL DEFAULT 0, unit_cost REAL DEFAULT 0, status TEXT DEFAULT \'available\', created_at TEXT, updated_at TEXT, UNIQUE(material_part, warehouse, lot_no))');
$pdo->exec('CREATE TABLE sc_inventory_txn (id INTEGER PRIMARY KEY AUTOINCREMENT, lot_id INTEGER NOT NULL, project_id INTEGER, txn_type TEXT NOT NULL, quantity REAL NOT NULL, ref_type TEXT, ref_id TEXT, idempotency_key TEXT UNIQUE NOT NULL, note TEXT, created_at TEXT)');
$pdo->exec('CREATE TABLE sc_inspection (id INTEGER PRIMARY KEY AUTOINCREMENT, lot_id INTEGER NOT NULL, project_id INTEGER, inspection_type TEXT NOT NULL, quantity REAL NOT NULL, result TEXT NOT NULL, inspector TEXT, defect_code TEXT, notes TEXT, created_at TEXT)');
$pdo->exec('CREATE TABLE sc_production_order (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL, code TEXT UNIQUE NOT NULL, material_part TEXT NOT NULL, quantity REAL NOT NULL, status TEXT DEFAULT \'released\', planned_start TEXT, planned_end TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_material_issue (id INTEGER PRIMARY KEY AUTOINCREMENT, production_order_id INTEGER NOT NULL, lot_id INTEGER NOT NULL, issue_type TEXT NOT NULL, quantity REAL NOT NULL, idempotency_key TEXT UNIQUE NOT NULL, operator TEXT, created_at TEXT)');
$pdo->exec('CREATE TABLE sc_quote (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE NOT NULL, project_id INTEGER NOT NULL, supplier_name TEXT NOT NULL, supplier_code TEXT, status TEXT DEFAULT \'draft\', currency TEXT DEFAULT \'CNY\', lead_days INTEGER DEFAULT 0, valid_until TEXT, total_amount REAL DEFAULT 0, notes TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_quote_line (id INTEGER PRIMARY KEY AUTOINCREMENT, quote_id INTEGER NOT NULL, demand_id INTEGER, material_part TEXT NOT NULL, quantity REAL NOT NULL, unit_price REAL NOT NULL, lead_days INTEGER DEFAULT 0, moq REAL DEFAULT 1, note TEXT, created_at TEXT)');
$pdo->exec('CREATE TABLE sc_alternative (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL, primary_part TEXT NOT NULL, alternative_part TEXT NOT NULL, alternative_name TEXT, reason TEXT, status TEXT DEFAULT \'proposed\', validated_by TEXT, validated_at TEXT, created_at TEXT, updated_at TEXT, UNIQUE(project_id, primary_part, alternative_part))');
$pdo->exec('CREATE TABLE sc_shortage (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL, demand_id INTEGER NOT NULL, material_part TEXT NOT NULL, gap_qty REAL DEFAULT 0, status TEXT DEFAULT \'open\', source TEXT DEFAULT \'mrp\', created_at TEXT, updated_at TEXT, UNIQUE(project_id, demand_id))');
$pdo->exec('CREATE TABLE sc_forecast (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL, material_part TEXT NOT NULL, period TEXT NOT NULL, quantity REAL NOT NULL, confidence REAL DEFAULT 60, source TEXT DEFAULT \'manual\', status TEXT DEFAULT \'draft\', notes TEXT, created_at TEXT, updated_at TEXT, UNIQUE(project_id, material_part, period))');
$pdo->exec('CREATE TABLE sc_allocation (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL, demand_id INTEGER NOT NULL, lot_id INTEGER NOT NULL, quantity REAL NOT NULL, status TEXT DEFAULT \'reserved\', idempotency_key TEXT UNIQUE NOT NULL, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_contract (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL, contract_no TEXT UNIQUE NOT NULL, supplier_name TEXT NOT NULL, amount REAL DEFAULT 0, currency TEXT DEFAULT \'CNY\', status TEXT DEFAULT \'draft\', start_date TEXT, end_date TEXT, terms TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_bom (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL, code TEXT NOT NULL, version TEXT DEFAULT \'A\', status TEXT DEFAULT \'draft\', note TEXT, created_at TEXT, updated_at TEXT, UNIQUE(project_id, code, version))');
$pdo->exec('CREATE TABLE sc_bom_line (id INTEGER PRIMARY KEY AUTOINCREMENT, bom_id INTEGER NOT NULL, component_part TEXT NOT NULL, component_name TEXT, quantity_per REAL DEFAULT 1, unit TEXT DEFAULT \'pcs\', scrap_rate REAL DEFAULT 0, note TEXT, created_at TEXT)');

$repo = new PdoSupplyChainRepository($pdo);
$service = new SupplyChainService($repo);
$projectId = $service->openProject('NPI-2026-001', '智能网关 NPI', 'npi', 'pm01', 'DemoCustomer');
sc_check('创建项目', $projectId > 0);
sc_check('项目时间线', count($repo->timeline($projectId)) === 1);

$service->addDemand($projectId, 'TE-170364-1', '4Pin 连接器', 100, '2026-12-10');
$service->addDemand($projectId, 'STM32F103C8T6', 'MCU LQFP48', 50, '2026-12-20');
$quoteId = $service->createQuote($projectId, '华强北供应商', [
    ['material_part' => 'TE-170364-1', 'quantity' => 100, 'unit_price' => 2.2, 'lead_days' => 5],
    ['material_part' => 'STM32F103C8T6', 'quantity' => 50, 'unit_price' => 0.5, 'lead_days' => 7],
], '2026-12-31', 5);
$quotes = $repo->quotes($projectId);
$qLines = $repo->quoteLines($quoteId);
sc_check('报价创建', $quoteId > 0 && count($quotes) === 1);
sc_check('报价行', count($qLines) === 2);
sc_check('报价合计', abs((float) $quotes[0]['total_amount'] - 245.0) < 0.001);
sc_check('报价时间线', count($repo->timeline($projectId)) >= 2);

$altId = $service->proposeAlternative($projectId, 'TE-170364-1', 'TE-170364-2', '替代连接器', 'pin-to-pin');
sc_check('替代料创建', $altId > 0 && count($repo->alternatives($projectId)) === 1);
$service->validateAlternative($altId, 'approved', 'engineer');
$alt = $repo->alternatives($projectId)[0];
sc_check('替代料审批', (string) $alt['status'] === 'approved');
sc_check('替代料时间线', count($repo->timeline($projectId)) >= 3);
$sameId = $service->proposeAlternative($projectId, 'TE-170364-1', 'TE-170364-2');
sc_check('替代料幂等', $sameId === $altId);
$forecastId = $service->forecast($projectId, 'TE-170364-1', '2026-12', 120, 80);
$sameForecast = $service->forecast($projectId, 'TE-170364-1', '2026-12', 150, 85);
$forecasts = $repo->forecasts($projectId);
sc_check('预测创建', $forecastId > 0 && count($forecasts) === 1);
sc_check('预测同周期更新', $sameForecast === $forecastId && abs((float) $forecasts[0]['quantity'] - 150.0) < 0.001);
sc_check('预测置信度', abs((float) $forecasts[0]['confidence'] - 85.0) < 0.001);
$lotId = $service->receiveAndInspect($projectId, 'TE-170364-1', '4Pin 连接器', 'WH-A', 'LOT-001', 100, 2.5, 'RCV-001', 'pass', 'IQC-01');
$matches = $repo->demandMatches($projectId);
$teMatch = array_values(array_filter($matches, static fn (array $m): bool => (string) $m['material_part'] === 'TE-170364-1'))[0] ?? [];
sc_check('供需匹配行', count($matches) === 2);
sc_check('可用库存匹配', abs((float) ($teMatch['available'] ?? 0) - 100.0) < 0.001 && ($teMatch['status'] ?? '') === 'covered');
sc_check('无缺口', abs((float) ($teMatch['gap'] ?? 1)) < 0.001);
$refresh = $repo->refreshShortages($projectId);
sc_check('缺口生成', $refresh['opened'] === 1 && count($repo->shortages($projectId)) === 1);
$service->receiveAndInspect($projectId, 'STM32F103C8T6', 'MCU LQFP48', 'WH-A', 'LOT-STM-001', 50, 18.5, 'RCV-STM-001', 'pass', 'IQC-01');
$repo->refreshShortages($projectId);
$shortages = $repo->shortages($projectId);
sc_check('缺口覆盖', count($shortages) === 1 && (string) $shortages[0]['status'] === 'covered');
$s = $repo->projectSummary($projectId);
sc_check('需求数量', $s['demand_qty'] === 150.0);
sc_check('收货库存', $s['stock_qty'] === 150.0);
sc_check('库存金额', abs($s['stock_value'] - 1175.0) < 0.001);
sc_check('IQC 记录', count($repo->timeline($projectId)) >= 4);

$service->reserve($lotId, 30, 'RSV-001', $projectId);
$lot = $repo->findLot($lotId);
sc_check('预留数量', abs((float) $lot['reserved'] - 30.0) < 0.001);
sc_check('可用数量', abs(((float) $lot['quantity'] - (float) $lot['reserved']) - 70.0) < 0.001);

$poId = $service->createProduction($projectId, 'WO-001', 'TE-170364-1', 20);
$issueId = $service->issue($poId, $lotId, 20, 'ISS-001', 'operator');
$lot = $repo->findLot($lotId);
sc_check('领料扣减', abs((float) $lot['quantity'] - 80.0) < 0.001);
sc_check('领料释放预留', abs((float) $lot['reserved'] - 10.0) < 0.001);
sc_check('生产领料记录', $issueId > 0);

$service->returnMaterial($issueId, 5, 'RET-001', 'operator');
$lot = $repo->findLot($lotId);
sc_check('退料回库', abs((float) $lot['quantity'] - 85.0) < 0.001);
$overReturn = false;
try { $service->returnMaterial($issueId, 100, 'RET-OVER', 'operator'); } catch (RuntimeException) { $overReturn = true; }
sc_check('退料超限拒绝', $overReturn);

$thrown = false;
try { $service->receiveAndInspect($projectId, 'TE-170364-1', '4Pin 连接器', 'WH-A', 'LOT-001', 1, 2.5, 'RCV-001'); } catch (RuntimeException) { $thrown = true; }
sc_check('收货幂等拒绝', $thrown);

$ins = $repo->inspect($lotId, $projectId, 'FQC', 5, 'fail', 'QC-02', 'SOLDER', '虚焊');
sc_check('不良检验', $ins > 0);
$lot = $repo->findLot($lotId);
sc_check('FQC 不良隔离', (string) $lot['status'] === 'blocked');
$blockedReserve = false;
try { $service->reserve($lotId, 1, 'RSV-BLOCKED'); } catch (RuntimeException) { $blockedReserve = true; }
sc_check('隔离批次不可预留', $blockedReserve);
$s = $repo->projectSummary($projectId);
sc_check('不良计数', $s['failed_inspections'] === 1);
sc_check('需求/库存守恒', $s['demand_qty'] === 150.0 && $s['stock_qty'] === 135.0 && abs($s['stock_value'] - 1137.5) < 0.001);

$extraDemand = $service->addDemand($projectId, 'NEW-10', '分配测试料', 10, '2027-01-10');
$extraLot = $service->receiveAndInspect($projectId, 'NEW-10', '分配测试料', 'WH-A', 'LOT-NEW', 20, 1.0, 'RCV-NEW', 'pass', 'IQC-01');
$alloc = $service->autoAllocate($projectId);
$allocations = $repo->allocations($projectId);
$newAlloc = array_values(array_filter($allocations, static fn (array $a): bool => (int) $a['demand_id'] === $extraDemand))[0] ?? null;
sc_check('自动分配条数', $alloc['allocations'] >= 1 && count($allocations) >= 1);
sc_check('分配数量', is_array($newAlloc) && abs((float) $newAlloc['quantity'] - 10.0) < 0.001);
$extra = $repo->findLot($extraLot);
sc_check('分配释放可用量', abs(((float) $extra['quantity'] - (float) $extra['reserved']) - 10.0) < 0.001);
$before = count($repo->allocations($projectId));
$service->autoAllocate($projectId);
sc_check('分配幂等', count($repo->allocations($projectId)) === $before);

$contractId = $service->contract($projectId, 'C-2026-001', '华强北供应商', 1000, '2026-12-01', '2027-12-31', '年度框架');
$contracts = $repo->contracts($projectId);
sc_check('合同创建', $contractId > 0 && count($contracts) === 1);
$sameContract = $service->contract($projectId, 'C-2026-001', '华强北供应商', 1200);
$contracts = $repo->contracts($projectId);
sc_check('合同幂等更新', $sameContract === $contractId && count($contracts) === 1 && abs((float) $contracts[0]['amount'] - 1200.0) < 0.001);

$bomId = $service->bom($projectId, 'BOM-GW-01', 'A');
$bomLine = $service->bomLine($bomId, 'TE-170364-1', '4Pin 连接器', 2);
$sameBom = $service->bom($projectId, 'BOM-GW-01', 'A');
sc_check('BOM 创建', $bomId > 0 && $sameBom === $bomId && count($repo->boms($projectId)) === 1);
sc_check('BOM 组件行', $bomLine > 0 && count($repo->bomLines($bomId)) === 1 && abs((float) $repo->bomLines($bomId)[0]['quantity_per'] - 2.0) < 0.001);
sc_check('BOM 版本时间线', count($repo->timeline($projectId)) >= 5);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

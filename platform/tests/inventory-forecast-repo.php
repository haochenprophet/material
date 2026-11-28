<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0;
$fail = 0;
function ifr_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL . ($detail !== '' ? '  ' . $detail . PHP_EOL : ''); }
}
echo 'Inventory forecast repository tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_inventory_lot (id INTEGER PRIMARY KEY, material_part TEXT, warehouse TEXT, quantity REAL, reserved REAL, unit_cost REAL, status TEXT)');
$pdo->exec('CREATE TABLE sc_inventory_txn (id INTEGER PRIMARY KEY AUTOINCREMENT, lot_id INTEGER, txn_type TEXT, quantity REAL, created_at TEXT)');
$pdo->exec('CREATE TABLE sc_inventory_policy (id INTEGER PRIMARY KEY AUTOINCREMENT, material_part TEXT, warehouse TEXT, lead_days INTEGER, safety_days INTEGER, service_level REAL, UNIQUE(material_part,warehouse))');
$pdo->exec('CREATE TABLE sc_inventory_forecast (id INTEGER PRIMARY KEY AUTOINCREMENT, material_part TEXT, warehouse TEXT, horizon_days INTEGER, qty_forecast REAL, price_forecast REAL, cost_forecast REAL, confidence REAL, method TEXT, recommendation TEXT, generated_at TEXT, UNIQUE(material_part,warehouse,horizon_days))');
$pdo->exec('CREATE TABLE sc_material (part_no TEXT PRIMARY KEY, name TEXT, unit TEXT, reference_price REAL, status TEXT)');
$pdo->exec("INSERT INTO sc_inventory_lot VALUES (1,'P-1','DEFAULT',10,2,5.5,'available')");
$pdo->exec("INSERT INTO sc_material (part_no,name,unit,reference_price,status) VALUES ('P-1','测试物料','pcs',10,'published')");
$today = date('Y-m-d H:i:s');
$yesterday = date('Y-m-d H:i:s', strtotime('-1 day'));
$pdo->prepare('INSERT INTO sc_inventory_txn (lot_id,txn_type,quantity,created_at) VALUES (?,?,?,?)')->execute([1, 'issue', 3, $today]);
$pdo->prepare('INSERT INTO sc_inventory_txn (lot_id,txn_type,quantity,created_at) VALUES (?,?,?,?)')->execute([1, 'issue', 4, $yesterday]);
$pdo->prepare('INSERT INTO sc_inventory_txn (lot_id,txn_type,quantity,created_at) VALUES (?,?,?,?)')->execute([1, 'receipt', 100, $today]);
$repo = new PdoInventoryForecastRepository($pdo);
$history = $repo->usageHistory('P-1', 7);
ifr_check('近 7 天使用量长度', count($history) === 7);
ifr_check('今日领用汇总', (float) end($history) === 3.0);
ifr_check('昨日领用汇总', (float) $history[5] === 4.0);
ifr_check('receipt 不计入领用', array_sum($history) === 7.0);
ifr_check('可用库存', $repo->stock('P-1') === 8.0);
ifr_check('平均成本', $repo->unitCost('P-1') === 5.5);
$repo->savePolicy('P-1', 'DEFAULT', 7, 3, 95.0);
$policy = $repo->policy('P-1');
ifr_check('策略跨驱动写入', $policy !== null && (int) $policy['lead_days'] === 7 && (float) $policy['service_level'] === 95.0);
$repo->savePolicy('P-1', 'DEFAULT', 9, 4, 98.0);
ifr_check('策略幂等更新', (int) $pdo->query('SELECT COUNT(*) FROM sc_inventory_policy')->fetchColumn() === 1 && (int) $repo->policy('P-1')['lead_days'] === 9);
$repo->generate('P-1', 'DEFAULT', [7], 30, 14);
ifr_check('预测跨驱动落库', count($repo->latest('P-1')) === 1);
$repo->generate('P-1', 'DEFAULT', [7], 30, 14);
ifr_check('预测幂等更新', (int) $pdo->query('SELECT COUNT(*) FROM sc_inventory_forecast')->fetchColumn() === 1);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

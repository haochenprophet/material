<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pdo = Database::pdo();
$pdo->exec('USE mats_platform_next2');
$pass = 0; $fail = 0;
function db_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL; }
}

echo '格物致知 DB optimization live tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$objects = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='mats_platform_next2'")->fetchColumn();
db_check('对象数 >=214', $objects >= 214, (string) $objects);

$requiredIndexes = ['idx_sc_lot_available','idx_sc_txn_lot_time','idx_sc_event_timeline','idx_sc_demand_material_status','idx_sc_shortage_open','idx_sc_alloc_project_status','idx_sc_quote_project_date','idx_order_buyer_user_status','idx_payment_order_time','idx_txn_lot_type_time','idx_material_lifecycle_category','idx_listing_category_status_time'];
foreach ($requiredIndexes as $idx) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema='mats_platform_next2' AND index_name=?");
    $stmt->execute([$idx]);
    db_check('索引 ' . $idx, (int) $stmt->fetchColumn() > 0);
}

foreach (['v_sc_inventory_available','v_sc_open_shortages'] as $view) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.views WHERE table_schema='mats_platform_next2' AND table_name=?");
    $stmt->execute([$view]);
    db_check('视图 ' . $view, (int) $stmt->fetchColumn() === 1);
}
$event = $pdo->query("SELECT status FROM information_schema.events WHERE event_schema='mats_platform_next2' AND event_name='ev_sc_inventory_summary_refresh'")->fetchColumn();
db_check('库存汇总事件 ENABLED', $event === 'ENABLED', (string) $event);
db_check('汇总表存在', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='mats_platform_next2' AND table_name='sc_inventory_summary'")->fetchColumn() === 1);

$slow = (float) $pdo->query("SELECT @@GLOBAL.long_query_time")->fetchColumn();
db_check('慢查询阈值 <=1s', $slow <= 1.0, (string) $slow);
$over = (int) $pdo->query('SELECT COUNT(*) FROM sc_inventory_lot WHERE reserved > quantity')->fetchColumn();
db_check('库存 reserved <= quantity', $over === 0, (string) $over);
$negative = (int) $pdo->query('SELECT COUNT(*) FROM sc_inventory_lot WHERE quantity < 0 OR reserved < 0')->fetchColumn();
db_check('库存非负', $negative === 0, (string) $negative);
$orphan = (int) $pdo->query('SELECT COUNT(*) FROM sc_inventory_txn t LEFT JOIN sc_inventory_lot l ON l.id=t.lot_id WHERE l.id IS NULL')->fetchColumn();
db_check('库存流水无孤儿', $orphan === 0, (string) $orphan);
$viewRows = (int) $pdo->query('SELECT COUNT(*) FROM v_sc_inventory_available')->fetchColumn();
db_check('可用库存视图可查询', is_int($viewRows));
$shortRows = (int) $pdo->query('SELECT COUNT(*) FROM v_sc_open_shortages')->fetchColumn();
db_check('开放缺口视图可查询', is_int($shortRows));

$explain = $pdo->query("EXPLAIN SELECT id FROM sc_shortage WHERE status='open' AND project_id=1 ORDER BY id DESC LIMIT 100")->fetch(PDO::FETCH_ASSOC);
db_check('缺口查询使用索引', !empty($explain['key']), (string) ($explain['key'] ?? ''));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

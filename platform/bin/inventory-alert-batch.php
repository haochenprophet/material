<?php
declare(strict_types=1);

/**
 * 库存预警批次任务（只读计划）：无库时安全跳过。
 *   php platform/bin/inventory-alert-batch.php [--json]
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv, true);
$rows = [];
$skipped = false;
if (!Database::configured()) {
    $skipped = true;
} else {
    try {
        $st = Database::pdo()->query('SELECT material_id, warehouse_id, on_hand, reserved FROM stock_balance LIMIT 5000');
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $i => $r) {
            $rows[$i]['safety_stock'] = 10.0;
            $rows[$i]['reorder_point'] = 20.0;
        }
    } catch (Throwable $e) {
        fwrite(STDERR, '读取库存失败：' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
}
$plan = InventoryAlertBatch::plan($rows);
$out = ['skipped' => $skipped, 'stats' => $plan['stats'], 'batch' => $plan['batch'], 'items' => $plan['items']];
if ($json) {
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit(0);
}
echo $skipped ? 'SKIP: 未配置数据库（仅输出规则）' . PHP_EOL : '库存预警批次' . PHP_EOL;
foreach (InventoryAlertBatch::rules() as $r) {
    echo '  - ' . $r . PHP_EOL;
}
if (!$skipped) {
    echo 'critical=' . $plan['stats']['critical'] . ' warn=' . $plan['stats']['warn'] . ' ok=' . $plan['stats']['ok'] . PHP_EOL;
    foreach (array_slice($plan['items'], 0, 10) as $it) {
        echo '  [' . $it['level'] . '] material=' . $it['material_id'] . ' available=' . $it['available'] . ' suggest=' . $it['suggest_qty'] . PHP_EOL;
    }
}
exit(0);

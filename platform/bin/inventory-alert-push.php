<?php
declare(strict_types=1);

/**
 * 库存预警推送任务（只读计划 + 入通知 outbox）：
 *   php platform/bin/inventory-alert-push.php [--json]
 * 无 DB 时跳过；只入 outbox，不直接发送外部消息、不改库存。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv, true);
if (!Database::configured()) {
    $out = ['skipped' => true, 'rules' => InventoryAlertNotifier::rules()];
    if ($json) {
        echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    } else {
        echo 'SKIP: 未配置数据库（仅输出规则）' . PHP_EOL;
        foreach (InventoryAlertNotifier::rules() as $r) { echo '  - ' . $r . PHP_EOL; }
    }
    exit(0);
}
$pdo = Database::pdo();
$rows = [];
try {
    $rows = $pdo->query('SELECT material_id, warehouse_id, on_hand, reserved FROM stock_balance LIMIT 5000')->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    fwrite(STDERR, '读取库存失败：' . $e->getMessage() . PHP_EOL);
    exit(1);
}
$policy = new InventoryAlertPolicy();
$plan = InventoryAlertBatch::plan($policy->apply($rows));
$queue = new NotificationQueue($pdo);
$notifier = new InventoryAlertNotifier($queue);
$pushed = $notifier->push($plan);
$out = ['skipped' => false, 'plan_stats' => $plan['stats'], 'push' => $pushed];
if ($json) {
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit(0);
}
echo '库存预警：critical=' . $plan['stats']['critical'] . ' warn=' . $plan['stats']['warn'] . ' ok=' . $plan['stats']['ok'] . PHP_EOL;
echo '入队：queued=' . $pushed['queued'] . ' deduped=' . $pushed['deduped'] . ' skipped=' . $pushed['skipped'] . PHP_EOL;
exit(0);

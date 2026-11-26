<?php
declare(strict_types=1);

/**
 * 规模指标导出（只读）：队列进度 + 分片规划 + 容量估算 + 最近账本，供监控/看板消费。
 * 用法：php platform/bin/scale-metrics.php [--json]
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$csv = STORAGE_PATH . '/scale-plan-10000.csv';
$plan = ['total' => 0, 'done' => 0, 'pending' => 0, 'blocked' => 0, 'waves' => 0];
if (is_file($csv)) {
    $fp = fopen($csv, 'rb');
    fgetcsv($fp, 0, ',', '"', '');
    while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
        if ($r === [null] || count($r) < 13) { continue; }
        $plan['total']++;
        $status = (string) ($r[12] ?? 'PENDING');
        if ($status === 'DONE') { $plan['done']++; }
        elseif ($status === 'BLOCKED') { $plan['blocked']++; }
        else { $plan['pending']++; }
        $plan['waves'] = max($plan['waves'], (int) ($r[1] ?? 0));
    }
    fclose($fp);
}

$shards = (new ScaleShardMap())->describe(['enterprise' => 400_000, 'material' => 10_000_000, 'listing' => 30_000_000, 'order' => 50_000_000]);
$capacity = MaterialCapacityPlanner::targetDataset();
$capacitySummary = [];
foreach ($capacity as $k => $v) {
    $capacitySummary[$k] = ['rows' => $v['rows'], 'mode' => $v['mode'], 'total_gb_3replicas' => $v['total_gb'], 'partitions' => $v['partitions'], 'shards' => $v['shards']];
}

$ledger = [];
$ledgerFile = STORAGE_PATH . '/scale-plan-ledger.csv';
if (is_file($ledgerFile)) {
    $lf = fopen($ledgerFile, 'rb');
    fgetcsv($lf, 0, ',', '"', '');
    $all = [];
    while (($r = fgetcsv($lf, 0, ',', '"', '')) !== false) {
        if ($r === [null]) { continue; }
        $all[] = $r;
    }
    fclose($lf);
    $ledger = ['entries' => count($all), 'last' => array_slice($all, -3)];
}

$metrics = [
    'generated_at' => date('c'),
    'plan' => $plan + ['progress_pct' => $plan['total'] > 0 ? round($plan['done'] * 100 / $plan['total'], 2) : 0.0],
    'shards' => $shards,
    'capacity' => $capacitySummary,
    'ledger' => $ledger,
    'slo_default' => SloBudgetCalculator::assess(0.999, 30, 0.0005),
];

$shardRows = [];
foreach ($shards as $entity => $d) {
    $shardRows[$entity . '0'] = (int) ($d['rows_per_shard_at_scale'] ?? 0);
}
$diskPct = (float) (getenv('DSH_DISK_USED_PCT') ?: 0);
$alerts = CapacityAlertRules::evaluate([
    'shard_rows' => $shardRows,
    'disk_used_pct' => $diskPct,
    'plan_blocked' => $plan['blocked'],
    'plan_total' => $plan['total'],
]);
$metrics['alerts'] = $alerts;
$metrics['alerts_healthy'] = CapacityAlertRules::isHealthy($alerts);

if (in_array('--json', $argv, true)) {
    echo json_encode($metrics, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
}

echo 'scale metrics · ' . $metrics['generated_at'] . PHP_EOL;
echo 'plan: total=' . $plan['total'] . ' done=' . $plan['done'] . ' pending=' . $plan['pending']
    . ' progress=' . $metrics['plan']['progress_pct'] . '%' . PHP_EOL;
foreach ($shards as $entity => $d) {
    echo 'shard: ' . $entity . ' n=' . $d['shards'] . ' key=' . $d['key'] . ' rows/shard=' . number_format($d['rows_per_shard_at_scale']) . PHP_EOL;
}
foreach ($capacitySummary as $name => $c) {
    echo 'capacity: ' . $name . ' rows=' . number_format($c['rows']) . ' mode=' . $c['mode'] . ' 3replicas=' . $c['total_gb_3replicas'] . 'GB' . PHP_EOL;
}
echo 'SLO(99.9%/30d, 0.05% fail): ' . $metrics['slo_default']['status'] . ' burn=' . $metrics['slo_default']['burn_rate'] . PHP_EOL;
echo 'alerts: ' . ($alerts === [] ? 'none' : count($alerts)) . ($metrics['alerts_healthy'] ? ' (healthy)' : ' (NOT healthy)') . PHP_EOL;
foreach ($alerts as $a) {
    echo '  [' . $a['level'] . '] ' . $a['message'] . PHP_EOL;
}
exit(0);

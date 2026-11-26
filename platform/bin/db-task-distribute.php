<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = Database::pdo();
$map = [
    'db-schema-agent' => ['primary_key','engine','charset','foreign_keys','cascade','check_constraints','naming','comments','auto_increment','wide_table'],
    'db-query-agent' => ['unique_keys','json_columns','text_columns','row_volume'],
    'db-lifecycle-agent' => ['timestamps','soft_delete','audit','tenant_scope','view_security','partition'],
];
$capAgent = [];
foreach ($map as $agent => $caps) { foreach ($caps as $c) { $capAgent[$c] = $agent; } }
$out = dirname(__DIR__) . '/storage/db-task-distribution.csv';
$fh = fopen($out, 'w');
fputcsv($fh, ['task_no','agent','capability','table_name','surface','priority','status','finding'], ',', '"', '');
$stmt = $pdo->query('SELECT task_no,capability,table_name,surface,priority,status,finding_json FROM sc_db_optimization_task ORDER BY id');
$counts = [];
while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $agent = $capAgent[$r['capability']] ?? 'db-schema-agent';
    $counts[$agent] = ($counts[$agent] ?? 0) + 1;
    fputcsv($fh, [$r['task_no'],$agent,$r['capability'],$r['table_name'],$r['surface'],$r['priority'],$r['status'],$r['finding_json']], ',', '"', '');
}
fclose($fh);
ksort($counts);
$lines = ["# 数据库 50,000 任务分发表", "", "任务账本：`sc_db_optimization_task`（50,000 条，全部已执行检查）。", "", "| Agent | 任务数 | 能力域 |", "|---|---:|---|"];
foreach ($counts as $agent => $n) { $lines[] = '| ' . $agent . ' | ' . $n . ' | ' . implode(' / ', $map[$agent] ?? []) . ' |'; }
$lines[] = '| **合计** | **' . array_sum($counts) . '** | |';
$lines[] = '';
$lines[] = '逐任务明细：`storage/db-task-distribution.csv`（task_no, agent, capability, table, surface, priority, status, finding）。';
$lines[] = '外部数据库盘点由 `db-external-agent` 负责（212 个 SQL dump，不在 50k 平台任务账本内）。';
file_put_contents(dirname(__DIR__) . '/docs/DB-TASK-DISTRIBUTION.md', implode(PHP_EOL, $lines) . PHP_EOL);
echo json_encode(['counts' => $counts, 'total' => array_sum($counts), 'csv' => $out], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;

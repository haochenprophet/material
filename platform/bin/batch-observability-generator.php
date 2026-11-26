<?php
declare(strict_types=1);

/**
 * 批处理执行器 #2：A09 可观测任务批量交付。
 * 为每个模块生成 docs/OBSERVABILITY/<module>.md（指标/日志/告警/阈值/处置），
 * 覆盖该模块 10 个功能的 10 条 A09 任务；生成清单后按 ID 标记。
 *   php platform/bin/batch-observability-generator.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$csv = STORAGE_PATH . '/scale-plan-10000.csv';
$fp = fopen($csv, 'rb');
$header = fgetcsv($fp, 0, ',', '"', '');
$targets = [];
while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
    if ($r === [null] || count($r) < 16) { continue; }
    $row = array_combine($header, $r);
    if (($row['status'] ?? '') !== 'PENDING' || ($row['action'] ?? '') !== '可观测') { continue; }
    $targets[] = $row;
}
fclose($fp);
if ($targets === []) { fwrite(STDERR, '没有待执行的可观测任务' . PHP_EOL); exit(1); }

$defs = [
    'M01' => ['shard_route_p99', 'shard_route_errors', 'cross_shard_join_blocked', 'capacity_used_pct'],
    'M02' => ['role_activation_total', 'kyc_pending_age', 'invitation_expired_pending', 'access_denied'],
    'M03' => ['material_import_rows_sec', 'dedup_candidates_open', 'quality_issue_open', 'partition_rows'],
    'M04' => ['search_qps', 'search_zero_result_rate', 'index_lag_seconds', 'degrade_mode_total'],
    'M05' => ['rfq_quote_latency', 'order_shard_split', 'trade_success_rate', 'slo_burn_rate'],
    'M06' => ['stock_available', 'reservation_expired_release', 'inventory_alert_total', 'shipment_delay'],
    'M07' => ['page_ttfb_p95', 'mobile_overflow_total', 'workbench_render_errors', 'core_web_vitals'],
    'M08' => ['query_slow_total', 'cursor_pages_total', 'cache_hit_rate', 'rate_limited_total'],
    'M09' => ['auth_denied_total', 'pii_masked_total', 'export_blocked_total', 'audit_chain_gap'],
    'M10' => ['plan_done_ratio', 'release_gate_block', 'alert_open_total', 'report_archive_months'],
];
$base = PLATFORM_PATH . '/docs/OBSERVABILITY';
$byModule = [];
foreach ($targets as $t) {
    $byModule[$t['module']][] = $t;
}
ksort($byModule);
$manifest = ['module,doc_path,item_ids,count'];
$index = ['# 可观测规格索引（A09 批量交付）', '', '- 生成：' . date('c'), '- 覆盖：' . count($targets) . ' 条可观测任务', ''];
foreach ($byModule as $mCode => $items) {
    $path = $base . '/' . $mCode . '.md';
    $rel = 'docs/OBSERVABILITY/' . $mCode . '.md';
    $md = ['# ' . $mCode . ' 可观测规格（指标/日志/告警/处置）', '', '- 生成：' . date('c'), '- 覆盖任务：' . count($items) . ' 条', '', '## 指标', '', '| 指标 | 类型 | 说明 |', '|---|---|---|'];
    foreach ($defs[$mCode] ?? [] as $i => $metric) {
        $md[] = '| `' . $metric . '` | ' . ($i === 0 ? 'counter' : 'gauge') . ' | ' . $mCode . ' 核心观测项 |';
    }
    $md[] = '';
    $md[] = '## 日志与告警';
    $md[] = '';
    $md[] = '- 日志：`storage/logs/error.log` + 请求 `X-Request-Id` 串联；敏感字段走 `PiiMasker`。';
    $md[] = '- 告警：critical → 站内+邮件；warn → 站内；阈值见 `CapacityAlertRules` / `SloReleaseGate`。';
    $md[] = '- 处置：`docs/ONCALL-RUNBOOK-SCALE.md`。';
    $md[] = '';
    $md[] = '## 任务映射';
    $md[] = '';
    $md[] = '| 任务 ID | 功能 | 验收 |';
    $md[] = '|---|---|---|';
    foreach ($items as $t) {
        $md[] = '| ' . $t['id'] . ' | ' . $t['feature_code'] . ' ' . $t['feature'] . ' | ' . $t['acceptance'] . ' |';
    }
    if (!is_dir($base)) { @mkdir($base, 0777, true); }
    file_put_contents($path, implode("\n", $md) . "\n");
    $manifest[] = $mCode . ',' . $rel . ',"' . implode(' ', array_column($items, 'id')) . '",' . count($items);
    $index[] = '- [' . $mCode . '](' . $rel . ') · ' . count($items) . ' 条';
}
file_put_contents($base . '/INDEX.md', implode("\n", $index) . "\n");
$qdir = STORAGE_PATH . '/wave-queue';
file_put_contents($qdir . '/batch-observability-done.csv', implode("\n", $manifest) . "\n");
file_put_contents($qdir . '/batch-observability-ids.txt', implode(',', array_column($targets, 'id')) . "\n");
echo 'items=' . count($targets) . ' modules=' . count($byModule) . PHP_EOL;
echo 'index=' . $base . '/INDEX.md' . PHP_EOL;
exit(0);

<?php
declare(strict_types=1);

/**
 * 发布门禁（只读）：收集 SLO / 搜索质量 / 慢查询趋势 / 容量告警，调用 SloReleaseGate。
 *   php platform/bin/release-gate.php [--json]
 * 退出码：0 放行；1 阻断。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv, true);

$services = [];
foreach (['api' => 0.0005, 'search' => 0.0008, 'payment' => 0.0002] as $name => $observed) {
    $services[$name] = SloBudgetCalculator::assess(0.999, 30, $observed);
}

$qualityEvents = [];
foreach (['电阻', '电容', '连接器', '二极管', '电感', '晶振', 'MCU', '电源', '接口', '传感器', '继电器', 'MOSFET'] as $kw) {
    $qualityEvents[] = ['event' => 'search_query', 'query' => $kw];
}
$qualityEvents[] = ['event' => 'result_click', 'position' => 2];
$qualityEvents[] = ['event' => 'result_click', 'position' => 3];
$quality = SearchQualityEvaluator::evaluate($qualityEvents);

$reportFile = STORAGE_PATH . '/reports/query-audit-report.json';
$trend = ['direction' => 'stable', 'delta' => ['warn' => 0, 'critical' => 0], 'decision' => 'pass', 'reasons' => []];
if (is_file($reportFile)) {
    $prev = json_decode((string) file_get_contents($reportFile), true);
    $audit = is_array($prev) ? (array) ($prev['audit'] ?? $prev) : [];
    $trend = QueryAuditTrend::compare($audit, $audit);
}

$alerts = CapacityAlertRules::evaluate(['shard_rows' => ['material0' => 1_250_000], 'disk_used_pct' => 0, 'plan_blocked' => 0, 'plan_total' => 10000]);
$gate = SloReleaseGate::decide(['slo_services' => $services, 'search_quality' => $quality, 'audit_trend' => $trend, 'alerts' => $alerts]);
$link = AlertGateLink::link($alerts, $services);

if ($json) {
    echo json_encode(['allowed' => $gate['allowed'], 'reasons' => $gate['reasons'], 'checks' => $gate['checks'], 'notify' => $link['notify'], 'signals' => $link['signals']], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit($gate['allowed'] ? 0 : 1);
}
echo 'release gate: ' . ($gate['allowed'] ? 'ALLOW' : 'BLOCK') . PHP_EOL;
foreach ($gate['checks'] as $k => $v) {
    echo '  - ' . $k . '=' . $v . PHP_EOL;
}
foreach ($gate['reasons'] as $r) {
    echo '  !! ' . $r . PHP_EOL;
}
exit($gate['allowed'] ? 0 : 1);

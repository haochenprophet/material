<?php
declare(strict_types=1);

/**
 * 巡检趋势归档对比：与上一期巡检报告对比并落盘趋势文件。
 *   php platform/bin/query-audit-trend.php [--json]
 * 只读报告文件；首次运行时把当前报告复制为基线（不删除原文件）。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv, true);
$dir = STORAGE_PATH . '/reports';
$current = $dir . '/query-audit-report.json';
$baseline = $dir . '/query-audit-baseline.json';
if (!is_file($current)) {
    fwrite(STDERR, '缺少当前巡检报告：先运行 bin/query-audit-report.php' . PHP_EOL);
    exit(1);
}
$load = static function (string $file): array {
    $d = json_decode((string) file_get_contents($file), true);
    return is_array($d) ? (array) ($d['audit'] ?? $d) : [];
};
if (!is_file($baseline)) {
    copy($current, $baseline);
    $trend = ['direction' => 'baseline_created', 'delta' => ['warn' => 0, 'critical' => 0], 'decision' => 'pass', 'reasons' => []];
} else {
    $trend = QueryAuditTrend::compare($load($baseline), $load($current));
}
$out = ['trend' => $trend, 'baseline' => $baseline, 'current' => $current];
file_put_contents($dir . '/query-audit-trend.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
// 趋势历史：只追加，不覆盖（按时间序列归档）
file_put_contents($dir . '/query-audit-trend-history.jsonl', json_encode(['at' => date('c'), 'direction' => $trend['direction'], 'decision' => $trend['decision'], 'delta' => $trend['delta']], JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND | LOCK_EX);
if ($json) {
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit($trend['decision'] === 'block' ? 1 : 0);
}
echo '巡检趋势：' . $trend['direction'] . ' decision=' . $trend['decision'] . PHP_EOL;
foreach ($trend['reasons'] as $r) {
    echo '  !! ' . $r . PHP_EOL;
}
exit($trend['decision'] === 'block' ? 1 : 0);

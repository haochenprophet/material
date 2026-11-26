<?php
declare(strict_types=1);

/**
 * 巡检趋势周报（只读）：读取 query-audit-trend-history.jsonl，输出最近 7 天汇总与门禁结论。
 *   php platform/bin/query-audit-weekly.php [--json]
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv, true);
$file = STORAGE_PATH . '/reports/query-audit-trend-history.jsonl';
$entries = [];
if (is_file($file)) {
    $since = time() - 7 * 86400;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $d = json_decode($line, true);
        if (is_array($d) && strtotime((string) ($d['at'] ?? '')) >= $since) {
            $entries[] = $d;
        }
    }
}
$counts = ['pass' => 0, 'warn' => 0, 'block' => 0] + ['baseline_created' => 0];
$directions = ['improved' => 0, 'stable' => 0, 'worse' => 0, 'baseline_created' => 0];
foreach ($entries as $e) {
    $dec = (string) ($e['decision'] ?? 'pass');
    $dir = (string) ($e['direction'] ?? 'stable');
    $counts[$dec] = ($counts[$dec] ?? 0) + 1;
    $directions[$dir] = ($directions[$dir] ?? 0) + 1;
}
$blocked = ($counts['block'] ?? 0) > 0;
$summary = [
    'window_days' => 7,
    'entries' => count($entries),
    'decisions' => $counts,
    'directions' => $directions,
    'decision' => $blocked ? 'block' : (($counts['warn'] ?? 0) > 0 ? 'warn' : 'pass'),
];
$dir = STORAGE_PATH . '/reports';
if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
file_put_contents($dir . '/query-audit-weekly.json', json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
$md = '# 慢查询巡检周报' . "\n\n" . '- 生成：' . date('c') . "\n" . '- 窗口：近 7 天，共 ' . count($entries) . ' 次巡检' . "\n"
    . '- 结论：**' . $summary['decision'] . '**' . "\n\n" . '| 决策 | 次数 |' . "\n" . '|---|---:|'
    . "\n" . '| pass | ' . ($counts['pass'] ?? 0) . ' |' . "\n" . '| warn | ' . ($counts['warn'] ?? 0) . ' |' . "\n" . '| block | ' . ($counts['block'] ?? 0) . ' |' . "\n";
file_put_contents($dir . '/query-audit-weekly.md', $md);

if ($json) {
    echo json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit($blocked ? 1 : 0);
}
echo '巡检周报：entries=' . count($entries) . ' decision=' . $summary['decision'] . PHP_EOL;
echo '输出：storage/reports/query-audit-weekly.md' . PHP_EOL;
exit($blocked ? 1 : 0);

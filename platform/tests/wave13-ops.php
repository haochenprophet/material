<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 13：staging 接入导入 CLI / 巡检趋势历史归档 验收（只读/演练，不连库）。
 */
$pass = 0;
$fail = 0;
function w13_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo 'Wave13 CLI/趋势归档 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$stagingDir = STORAGE_PATH . '/staging';
if (!is_dir($stagingDir)) { @mkdir($stagingDir, 0777, true); }
$csv = $stagingDir . '/w13-demo.csv';
file_put_contents($csv, "part_number,name,package\nA-1,物料1,0603\nA-2,物料2,0805\n");

$out = [];
$code = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/material-import-run.php') . ' --staging=' . escapeshellarg($csv) . ' 2>&1', $out, $code);
$text = implode("\n", $out);
w13_check('导入 CLI 读取 staging 源', $code === 0 && str_contains($text, 'STAGING 源') && str_contains($text, '读取 2 行'));
w13_check('导入 CLI 默认 dry-run 安全', (str_contains($text, 'SKIP-DB') || (str_contains($text, 'DRY-RUN import') && str_contains($text, 'guard_ok=yes'))));

$out2 = [];
$code2 = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/query-audit-report.php') . ' --json 2>&1', $o1, $c1);
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/query-audit-trend.php') . ' --json 2>&1', $out2, $code2);
w13_check('趋势任务可运行', $code2 === 0 && is_file(STORAGE_PATH . '/reports/query-audit-trend.json'));
$history = STORAGE_PATH . '/reports/query-audit-trend-history.jsonl';
w13_check('趋势历史已追加', is_file($history) && substr_count((string) file_get_contents($history), "\n") >= 1);
$line = json_decode((string) (file($history, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [''])[0], true);
w13_check('历史记录含方向与决策', is_array($line) && isset($line['direction'], $line['decision']));

@unlink($csv);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

<?php
declare(strict_types=1);

/**
 * 运行全部功能冒烟测试（tests/scale-features/*.php），汇总 PASS/FAIL。
 *   php platform/bin/run-feature-tests.php [--json]
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv, true);
$files = glob(PLATFORM_PATH . '/tests/scale-features/*_*.php') ?: [];
$ran = 0;
$failed = 0;
$outputs = [];
foreach ($files as $f) {
    $out = [];
    $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($f) . ' 2>&1', $out, $code);
    $ran++;
    if ($code !== 0) {
        $failed++;
        $outputs[basename($f)] = implode("\n", array_slice($out, -3));
    }
}
$result = ['ran' => $ran, 'failed' => $failed, 'passed' => $ran - $failed];
if ($json) {
    echo json_encode($result + ['failures' => $outputs], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
} else {
    echo 'feature tests: ran=' . $ran . ' passed=' . $ran - $failed . ' failed=' . $failed . PHP_EOL;
    foreach ($outputs as $name => $detail) {
        echo '  FAIL ' . $name . ' :: ' . str_replace("\n", ' | ', $detail) . PHP_EOL;
    }
}
exit($failed === 0 && $ran > 0 ? 0 : 1);

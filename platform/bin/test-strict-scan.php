<?php
declare(strict_types=1);
/**
 * 测试严格退出扫描（只读工具）：对指定测试子进程设置 DSH_CLI_STRICT_EXIT=1，
 * 暴露被全局异常处理器掩盖的“异常但 exit 0”旧测试。
 * 用法：php bin/test-strict-scan.php tests/a.php tests/b.php [--json]
 * 默认不扫描全量，避免误跑重/外部依赖测试。
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$json = in_array('--json', $argv ?? [], true);
$files = array_values(array_filter(array_slice($argv ?? [], 1), static fn (string $arg): bool => $arg !== '--json'));
if ($files === []) {
    echo 'usage: php bin/test-strict-scan.php <test.php> [...] [--json]' . PHP_EOL;
    exit(2);
}
$results = [];
$failed = 0;
foreach ($files as $file) {
    $path = str_starts_with($file, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:/', $file) ? $file : PLATFORM_PATH . '/' . ltrim($file, '/');
    if (!is_file($path)) {
        $results[] = ['test' => $file, 'ok' => false, 'exit' => null, 'detail' => 'file_not_found'];
        $failed++;
        continue;
    }
    $cmd = 'set DSH_CLI_STRICT_EXIT=1&& ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($path) . ' 2>&1';
    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    $text = implode("\n", $out);
    $skipped = str_contains($text, 'SKIP') && preg_match('/FAIL\s+[1-9]/', $text) !== 1;
    $passMarker = str_contains($text, '结果：PASS')
        || preg_match('/通过\s*\/\s*0\s*失败/', $text) === 1
        || preg_match('/PASS\s+\d+\s*\/\s*FAIL\s+0/', $text) === 1;
    $ok = $code === 0 && ($passMarker || $skipped) && preg_match('/FAIL\s+[1-9]/', $text) !== 1;
    if (!$ok) { $failed++; }
    $results[] = ['test' => $file, 'ok' => $ok, 'skipped' => $skipped, 'exit' => $code, 'detail' => mb_substr(trim($text), -200)];
}
if ($json) {
    echo json_encode(['ok' => $failed === 0, 'total' => count($results), 'failed' => $failed, 'results' => $results], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    foreach ($results as $result) {
        echo ($result['ok'] ? 'PASS ' : 'FAIL ') . $result['test'] . ' exit=' . ($result['exit'] ?? '-') . PHP_EOL;
    }
    echo 'total=' . count($results) . ' failed=' . $failed . PHP_EOL;
}
exit($failed === 0 ? 0 : 1);

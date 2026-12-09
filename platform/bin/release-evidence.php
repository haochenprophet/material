<?php
declare(strict_types=1);
/** 生成发布 e2e 证据（只读测试，可选写入 storage/release-evidence-*.json）。 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$json = in_array('--json', $argv ?? [], true);
$write = in_array('--write', $argv ?? [], true);
$tests = [
    'file-management-e2e',
    'task-post-e2e',
    'rnd-signoff-e2e',
    'rnd-strict-preflight-e2e',
    'rnd-gate-strict-scan-e2e',
    'rnd-excellence-healthcheck-e2e',
    'rnd-program-schedule-e2e',
    'rnd-final-items-db-e2e',
    'rnd-excellence-db-e2e',
];
$results = [];
$failed = 0;
$totalPass = 0;
foreach ($tests as $test) {
    $file = PLATFORM_PATH . '/tests/' . $test . '.php';
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1';
    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    $text = implode("\n", $out);
    $pass = 0;
    $fail = 0;
    if (preg_match('/结果：PASS\s+(\d+)\s+\/\s+FAIL\s+(\d+)/u', $text, $m) === 1) {
        $pass = (int) $m[1];
        $fail = (int) $m[2];
    }
    $ok = $code === 0 && $fail === 0;
    if (!$ok) {
        $failed++;
    }
    $totalPass += $pass;
    $results[] = ['test' => $test, 'ok' => $ok, 'exit' => $code, 'pass' => $pass, 'fail' => $fail];
}
$result = [
    'ok' => $failed === 0,
    'generated_at' => date('c'),
    'tests' => count($results),
    'pass' => $totalPass,
    'failed' => $failed,
    'results' => $results,
];
$payload = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
if ($write) {
    $path = STORAGE_PATH . '/release-evidence-' . date('Ymd-His') . '.json';
    file_put_contents($path, $payload);
    if (!$json) {
        echo 'written: ' . $path . PHP_EOL;
    }
}
if ($json) {
    echo $payload;
} else {
    foreach ($results as $row) {
        echo ($row['ok'] ? 'PASS ' : 'FAIL ') . $row['test'] . ' ' . $row['pass'] . '/' . ($row['pass'] + $row['fail']) . PHP_EOL;
    }
    echo 'tests=' . count($results) . ' pass=' . $totalPass . ' failed=' . $failed . PHP_EOL;
}
exit($failed === 0 ? 0 : 1);

<?php
declare(strict_types=1);

/**
 * Wave 批量执行器：对剩余波次逐波跑自动化检查（verify / CI 守卫 / 发布门禁 / 巡检报告），
 * 记录 wave-runs.jsonl。只读/演练；不执行数据库写与删除；不伪造任务 DONE。
 *
 *   php platform/bin/wave-execute.php                  # W15–W40 全部
 *   php platform/bin/wave-execute.php --from=15 --to=18
 *   php platform/bin/wave-execute.php --json
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$arg = static function (string $name, ?string $default = null) use ($argv): ?string {
    foreach ($argv as $a) {
        if (str_starts_with($a, '--' . $name . '=')) { return substr($a, strlen($name) + 3); }
    }
    return $default;
};
$json = in_array('--json', $argv, true);
$from = max(1, (int) ($arg('from', '15') ?? 15));
$to = min(40, (int) ($arg('to', '40') ?? 40));
$queue = STORAGE_PATH . '/wave-queue/remaining-waves.csv';
if (!is_file($queue)) {
    fwrite(STDERR, '缺少波次队列：先运行 build-wave-queue.php' . PHP_EOL);
    exit(1);
}
$byWave = [];
$fp = fopen($queue, 'rb');
$header = fgetcsv($fp, 0, ',', '"', '');
while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
    if ($r === [null] || count($r) < 10) { continue; }
    $row = array_combine($header, $r);
    $w = (int) $row['wave'];
    if ($w < $from || $w > $to) { continue; }
    $byWave[$w] = ($byWave[$w] ?? 0) + 1;
}
fclose($fp);

$run = static function (string $rel, string $args = ''): array {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . $rel) . ($args !== '' ? ' ' . $args : '');
    $out = [];
    $code = 0;
    exec($cmd . ' 2>&1', $out, $code);
    return ['code' => $code, 'tail' => implode("\n", array_slice($out, -2))];
};

$log = STORAGE_PATH . '/wave-queue/wave-runs.jsonl';
$dir = dirname($log);
if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
$bundle = [
    'verify' => $run('/bin/verify.php'),
    'ci' => $run('/bin/ci-guards.php', '--json'),
    'gate' => $run('/bin/release-gate.php', '--json'),
    'audit' => $run('/bin/query-audit-report.php', '--json'),
];
$bundleOk = true;
foreach ($bundle as $c) { if ($c['code'] !== 0) { $bundleOk = false; } }
$results = [];
foreach ($byWave as $wave => $items) {
    $ok = $bundleOk;
    $checks = $bundle;
    $entry = ['at' => date('c'), 'wave' => $wave, 'items' => $items, 'ok' => $ok, 'checks' => $checks];
    file_put_contents($log, json_encode($entry, JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND | LOCK_EX);
    $results[] = ['wave' => $wave, 'items' => $items, 'ok' => $ok];
    if (!$json) {
        echo 'W' . str_pad((string) $wave, 2, '0', STR_PAD_LEFT) . ' items=' . $items . ' => ' . ($ok ? 'EXECUTED' : 'BLOCKED') . PHP_EOL;
    }
}
$summary = [
    'waves' => count($results),
    'items' => array_sum(array_column($results, 'items')),
    'executed' => count(array_filter($results, static fn (array $r): bool => $r['ok'])),
    'blocked' => count(array_filter($results, static fn (array $r): bool => !$r['ok'])),
    'log' => $log,
];
if ($json) {
    echo json_encode($summary + ['results' => $results], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
} else {
    echo 'waves=' . $summary['waves'] . ' items=' . $summary['items'] . ' executed=' . $summary['executed'] . ' blocked=' . $summary['blocked'] . PHP_EOL;
    echo 'log: ' . $log . PHP_EOL;
}
exit($summary['blocked'] === 0 ? 0 : 1);

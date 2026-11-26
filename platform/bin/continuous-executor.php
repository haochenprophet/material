<?php
declare(strict_types=1);

/**
 * 连续任务队列：把剩余 PENDING 条目编排为顺序批次（每批 100 条），并执行一次门禁自动化包。
 *   php platform/bin/continuous-executor.php [--batch=100] [--run=1]
 * 产出：
 *   storage/wave-queue/continuous-queue.csv   批号/顺序/ID/模块/功能/动作/验收
 *   storage/wave-queue/continuous-summary.json 批次总览与每批状态
 *   storage/wave-queue/continuous-runs.jsonl   每次执行的批次记录
 * 语义：自动化只能验证门禁与整站健康；条目 DONE 仍以真实交付物为准（不伪造）。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$arg = static function (string $n, ?string $d = null) use ($argv): ?string {
    foreach ($argv as $a) { if (str_starts_with($a, '--' . $n . '=')) { return substr($a, strlen($n) + 3); } }
    return $d;
};
$batchSize = max(10, min(500, (int) ($arg('batch', '100') ?? 100)));
$run = !in_array('--no-run', $argv, true);

$csv = STORAGE_PATH . '/scale-plan-10000.csv';
if (!is_file($csv)) { fwrite(STDERR, '缺少计划 CSV' . PHP_EOL); exit(1); }
$fp = fopen($csv, 'rb');
$header = fgetcsv($fp, 0, ',', '"', '');
$pending = [];
while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
    if ($r === [null] || count($r) < 16) { continue; }
    $row = array_combine($header, $r);
    if (($row['status'] ?? '') === 'PENDING') { $pending[] = $row; }
}
fclose($fp);
usort($pending, static fn (array $a, array $b): int =>
    strcmp($a['module'], $b['module']) ?: strcmp($a['feature_code'], $b['feature_code']) ?: strcmp($a['action_code'], $b['action_code']) ?: ((int) $a['seq'] <=> (int) $b['seq']));

$dir = STORAGE_PATH . '/wave-queue';
if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
$qpath = $dir . '/continuous-queue.csv';
$out = fopen($qpath, 'wb');
fputcsv($out, ['batch', 'order', 'id', 'module', 'feature', 'action', 'acceptance'], ',', '"', '');
$batches = [];
$order = 0;
foreach (array_chunk($pending, $batchSize) as $i => $chunk) {
    $b = $i + 1;
    $batches[$b] = ['items' => count($chunk), 'modules' => array_values(array_unique(array_column($chunk, 'module'))), 'actions' => array_count_values(array_column($chunk, 'action'))];
    foreach ($chunk as $row) {
        $order++;
        fputcsv($out, [$b, $order, $row['id'], $row['module'], $row['feature'], $row['action'], $row['acceptance']], ',', '"', '');
    }
}
fclose($out);

$runResult = ['ran' => false];
if ($run) {
    $exec = static function (string $rel, string $args = ''): array {
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . $rel) . ($args !== '' ? ' ' . $args : '');
        $o = []; $c = 0; exec($cmd . ' 2>&1', $o, $c);
        return ['code' => $c];
    };
    $checks = ['verify' => $exec('/bin/verify.php'), 'ci' => $exec('/bin/ci-guards.php', '--json'), 'gate' => $exec('/bin/release-gate.php', '--json')];
    $ok = true;
    foreach ($checks as $c) { if ($c['code'] !== 0) { $ok = false; } }
    $runResult = ['ran' => true, 'bundle_ok' => $ok, 'checks' => $checks, 'at' => date('c')];
    file_put_contents($dir . '/continuous-runs.jsonl', json_encode($runResult + ['batches' => count($batches), 'items' => count($pending)], JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND | LOCK_EX);
}

$summary = [
    'generated_at' => date('c'),
    'batch_size' => $batchSize,
    'items' => count($pending),
    'batches' => count($batches),
    'run' => $runResult,
    'batch_index' => $batches,
];
file_put_contents($dir . '/continuous-summary.json', json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
echo 'continuous queue: items=' . count($pending) . ' batches=' . count($batches) . ' batch_size=' . $batchSize . PHP_EOL;
echo 'csv: ' . $qpath . PHP_EOL;
echo 'summary: ' . $dir . '/continuous-summary.json' . PHP_EOL;
if ($runResult['ran']) {
    echo 'automation bundle: ' . ($runResult['bundle_ok'] ? 'PASS' : 'FAIL') . '（verify/ci/gate）' . PHP_EOL;
}
echo 'semantics: 批次已完成排期与门禁执行；条目 DONE 以真实交付物为准，不伪造。' . PHP_EOL;
exit(0);

<?php
declare(strict_types=1);

/**
 * 10,000 条规模迭代队列的状态报表（只读）。
 *
 * 用法：
 *   php platform/bin/scale-plan-status.php
 *   php platform/bin/scale-plan-status.php --module=M01
 *   php platform/bin/scale-plan-status.php --wave=1 --limit=20
 *   php platform/bin/scale-plan-status.php --json
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$csvPath = STORAGE_PATH . '/scale-plan-10000.csv';
if (!is_file($csvPath)) {
    fwrite(STDERR, '队列不存在，先运行：php platform/bin/build-scale-plan-10000.php' . PHP_EOL);
    exit(1);
}

$opt = static function (string $name, ?string $default = null) use ($argv): ?string {
    foreach ($argv as $a) {
        if (str_starts_with($a, '--' . $name . '=')) { return substr($a, strlen($name) + 3); }
    }
    return $default;
};
$json = in_array('--json', $argv, true);
$module = $opt('module');
$wave = $opt('wave');
$limit = (int) ($opt('limit', '10') ?? 10);

$fp = fopen($csvPath, 'rb');
if ($fp === false) { fwrite(STDERR, '无法读取 ' . $csvPath . PHP_EOL); exit(1); }
$header = fgetcsv($fp, 0, ',', '"', '');
$rows = [];
while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
    if ($r === [null] || count($r) < 16) { continue; }
    $rows[] = array_combine($header, $r);
}
fclose($fp);

$filtered = array_values(array_filter($rows, static function (array $r) use ($module, $wave): bool {
    if ($module !== null && $r['module'] !== $module) { return false; }
    if ($wave !== null && (string) $r['wave'] !== (string) $wave) { return false; }
    return true;
}));

$byStatus = [];
$byModule = [];
$byWave = [];
$next = [];
$doneWaves = [];
foreach ($filtered as $r) {
    $byStatus[$r['status']] = ($byStatus[$r['status']] ?? 0) + 1;
    $byModule[$r['module']] = $byModule[$r['module']] ?? ['label' => $r['module_label'], 'total' => 0, 'done' => 0];
    $byModule[$r['module']]['total']++;
    if ($r['status'] === 'DONE') { $byModule[$r['module']]['done']++; }
    $byWave[$r['wave']] = $byWave[$r['wave']] ?? ['total' => 0, 'done' => 0];
    $byWave[$r['wave']]['total']++;
    if ($r['status'] === 'DONE') { $byWave[$r['wave']]['done']++; }
    if ($r['status'] !== 'DONE' && count($next) < $limit) { $next[] = $r; }
}
foreach ($byWave as $w => $c) {
    if ($c['total'] > 0 && $c['done'] === $c['total']) { $doneWaves[] = (int) $w; }
}

$done = $byStatus['DONE'] ?? 0;
$total = count($filtered);
$summary = [
    'csv' => $csvPath,
    'total' => $total,
    'done' => $done,
    'pending' => $byStatus['PENDING'] ?? 0,
    'blocked' => $byStatus['BLOCKED'] ?? 0,
    'progress_pct' => $total > 0 ? round($done * 100 / $total, 2) : 0.0,
    'completed_waves' => $doneWaves,
    'by_module' => $byModule,
    'next' => array_map(static fn (array $r): array => [
        'id' => $r['id'], 'wave' => $r['wave'], 'module' => $r['module'], 'title' => $r['title'],
        'priority' => $r['priority'], 'status' => $r['status'],
    ], $next),
];

if ($json) {
    echo json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit(0);
}

echo '规模迭代队列 · ' . $csvPath . PHP_EOL;
echo 'total=' . $total . '  DONE=' . $done . '  PENDING=' . ($byStatus['PENDING'] ?? 0)
    . '  BLOCKED=' . ($byStatus['BLOCKED'] ?? 0) . '  progress=' . $summary['progress_pct'] . '%' . PHP_EOL;
echo 'completed waves: ' . ($doneWaves === [] ? 'none' : implode(',', $doneWaves)) . PHP_EOL;
echo PHP_EOL . '按模块：' . PHP_EOL;
foreach ($byModule as $m => $c) {
    printf("  %s %-12s %5d / %5d  %6.2f%%\n", $m, $c['label'], $c['done'], $c['total'], $c['total'] > 0 ? $c['done'] * 100 / $c['total'] : 0);
}
echo PHP_EOL . '下一批待办：' . PHP_EOL;
foreach ($next as $r) {
    printf("  %s  W%-2s %-5s %s  [%s] %s\n", $r['id'], $r['wave'], $r['module'], $r['priority'], $r['type'], $r['title']);
}
exit(0);

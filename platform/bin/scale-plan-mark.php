<?php
declare(strict_types=1);

/**
 * 10,000 条规模迭代队列的状态标记（仅改计划文件，不碰数据库）。
 *
 * 用法：
 *   php platform/bin/scale-plan-mark.php --ids=SCALE-00001,SCALE-00002 --status=DONE --note="全局ID落地"
 *   php platform/bin/scale-plan-mark.php --wave=1 --module=M01 --status=DONE
 *   php platform/bin/scale-plan-mark.php --ids=SCALE-00003 --status=BLOCKED --note="等待DBA建库"
 *
 * 允许状态：PENDING / DONE / BLOCKED / SKIPPED。
 * 同步更新 storage/scale-plan-10000.csv 与 docs/SCALE-TASK-QUEUE-10000.md 的状态列，
 * 并在 storage/scale-plan-ledger.csv 追加一行审计记录（幂等：同状态不重复写）。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$CSV = STORAGE_PATH . '/scale-plan-10000.csv';
$MD = PLATFORM_PATH . '/docs/SCALE-TASK-QUEUE-10000.md';
$LEDGER = STORAGE_PATH . '/scale-plan-ledger.csv';
$ALLOWED = ['PENDING', 'DONE', 'BLOCKED', 'SKIPPED'];

$arg = static function (string $name, ?string $default = null) use ($argv): ?string {
    foreach ($argv as $a) {
        if (str_starts_with($a, '--' . $name . '=')) { return substr($a, strlen($name) + 3); }
    }
    return $default;
};
$idsRaw = $arg('ids', '');
$idsFile = $arg('ids-file', '');
if ($idsFile !== '' && is_file($idsFile)) { $idsRaw = trim((string) file_get_contents($idsFile)); }
$wave = $arg('wave');
$module = $arg('module');
$status = strtoupper((string) $arg('status', 'DONE'));
$note = (string) $arg('note', '');

if (!in_array($status, $ALLOWED, true)) {
    fwrite(STDERR, '非法状态：' . $status . '（允许 ' . implode('/', $ALLOWED) . '）' . PHP_EOL);
    exit(1);
}
if (!is_file($CSV)) {
    fwrite(STDERR, '队列不存在，先运行 build-scale-plan-10000.php' . PHP_EOL);
    exit(1);
}

$target = [];
foreach (array_filter(array_map('trim', preg_split('/[\s,]+/', $idsRaw) ?: [])) as $id) {
    if (!preg_match('/^SCALE-\d{5}$/', $id)) {
        fwrite(STDERR, '非法任务 ID：' . $id . PHP_EOL);
        exit(1);
    }
    $target[$id] = true;
}

$fp = fopen($CSV, 'rb');
if ($fp === false) { fwrite(STDERR, '无法读取队列' . PHP_EOL); exit(1); }
$header = fgetcsv($fp, 0, ',', '"', '');
$rows = [];
while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
    if ($r === [null] || count($r) < 16) { continue; }
    $rows[] = array_combine($header, $r);
}
fclose($fp);

$changed = [];
foreach ($rows as $i => $r) {
    $hit = isset($target[$r['id']]);
    if (!$hit && $wave !== null && (string) $r['wave'] === (string) $wave) { $hit = true; }
    if (!$hit && $module !== null && $r['module'] === $module && $wave === null && $target === []) { $hit = true; }
    if (!$hit) { continue; }
    if ($r['status'] === $status) { continue; }
    $changed[] = ['id' => $r['id'], 'from' => $r['status'], 'to' => $status];
    $rows[$i]['status'] = $status;
}

if ($changed === []) {
    echo '无变化（' . ($target === [] ? '按条件' : count($target) . ' 个 ID') . ' 已是 ' . $status . '）' . PHP_EOL;
    exit(0);
}
if ($target !== []) {
    // 允许"已是目标状态"的 ID 不出现在 changed 中，所以只校验完全找不到的 ID
    $known = array_fill_keys(array_column($rows, 'id'), true);
    foreach (array_keys($target) as $id) {
        if (!isset($known[$id])) { fwrite(STDERR, '队列中不存在：' . $id . PHP_EOL); exit(1); }
    }
}

// 写回 CSV
$tmp = $CSV . '.tmp';
$out = fopen($tmp, 'wb');
fputcsv($out, $header, ',', '"', '');
foreach ($rows as $r) { fputcsv($out, array_values($r), ',', '"', ''); }
fclose($out);
rename($tmp, $CSV);

// 写回 MD 状态列（第 9 列）
if (is_file($MD)) {
    $md = (string) file_get_contents($MD);
    $statusById = [];
    foreach ($rows as $r) { $statusById[$r['id']] = $r['status']; }
    $md = preg_replace_callback(
        '/^(\| SCALE-\d{5} \|)([^\n]*)$/m',
        static function (array $m) use ($statusById): string {
            $line = $m[0];
            $id = substr($m[1], 2, 11);
            if (!isset($statusById[$id])) { return $line; }
            $cells = explode(' | ', $line);
            if (count($cells) < 12) { return $line; }
            $cells[8] = $statusById[$id];
            return implode(' | ', $cells);
        },
        $md
    );
    file_put_contents($MD, $md);
}

// 审计账本
$newLedger = !is_file($LEDGER);
$lf = fopen($LEDGER, 'ab');
if ($newLedger) { fputcsv($lf, ['at', 'id', 'from', 'to', 'note', 'operator'], ',', '"', ''); }
foreach ($changed as $c) {
    fputcsv($lf, [date('c'), $c['id'], $c['from'], $c['to'], $note, (string) (getenv('USERNAME') ?: getenv('USER') ?: 'local')], ',', '"', '');
}
fclose($lf);

echo 'updated=' . count($changed) . '  status=' . $status . PHP_EOL;
foreach (array_slice($changed, 0, 20) as $c) { echo '  ' . $c['id'] . '  ' . $c['from'] . ' → ' . $c['to'] . PHP_EOL; }
if (count($changed) > 20) { echo '  ... 另有 ' . (count($changed) - 20) . ' 条' . PHP_EOL; }
exit(0);

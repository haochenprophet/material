<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$path = PLATFORM_PATH . '/docs/DB-OPTIMIZATION-KNOWLEDGE-QUEUE-50000.md';
$text = (string) file_get_contents($path);
preg_match_all('/^\|\s*(DBX-\d{5})\s*\|[^|]*\|[^|]*\|[^|]*\|\s*(AUDIT|INDEX_DDL|CONTROLLED|INFRA|APP_CODE)\s*\|[^|]*\|[^|]*\|\s*(DONE|PENDING|BLOCKED)\s*\|/m', $text, $m, PREG_SET_ORDER);
$total = count($m);
$done = 0; $pending = 0; $blocked = 0; $modes = [];
$next = 'none';
foreach ($m as $row) {
    $id = $row[1]; $mode = $row[2]; $status = $row[3];
    $modes[$mode] ??= ['total' => 0, 'done' => 0, 'blocked' => 0, 'pending' => 0];
    $modes[$mode]['total']++;
    if ($status === 'DONE') { $done++; $modes[$mode]['done']++; }
    elseif ($status === 'BLOCKED') { $blocked++; $modes[$mode]['blocked']++; }
    else { $pending++; $modes[$mode]['pending']++; if ($next === 'none') { $next = $id; } }
}
echo 'knowledge queue total: ' . $total . PHP_EOL;
echo "DONE: {$done}  BLOCKED: {$blocked}  PENDING: {$pending}" . PHP_EOL;
echo 'next: ' . $next . PHP_EOL;
foreach ($modes as $mode => $c) {
    echo $mode . ': total=' . $c['total'] . ' done=' . $c['done'] . ' blocked=' . $c['blocked'] . ' pending=' . $c['pending'] . PHP_EOL;
}

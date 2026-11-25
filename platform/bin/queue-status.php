<?php
declare(strict_types=1);

/**
 * 连续自动化队列状态：解析 CONTINUATION-QUEUE.md，输出下一 PENDING。
 * 用法：php platform/bin/queue-status.php [--json]
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$file = dirname(__DIR__) . '/docs/CONTINUATION-QUEUE.md';
$text = is_file($file) ? (string) file_get_contents($file) : '';
$tasks = [];
if (preg_match_all('/^\|\s*(AUTO-\d{3})\s*\|([^|]*)\|([^|]*)\|\s*(DONE|PENDING|HUMAN|ACCEPTED|SKIP)\s*\|/m', $text, $m, PREG_SET_ORDER)) {
    foreach ($m as $r) {
        $tasks[] = ['id' => trim($r[1]), 'area' => trim($r[2]), 'task' => trim($r[3]), 'status' => trim($r[4])];
    }
}
$counts = ['DONE' => 0, 'PENDING' => 0, 'HUMAN' => 0, 'ACCEPTED' => 0, 'SKIP' => 0];
$next = null;
$human = [];
foreach ($tasks as $t) {
    $counts[$t['status']]++;
    if ($t['status'] === 'PENDING' && $next === null) { $next = $t; }
    if ($t['status'] === 'HUMAN') { $human[] = $t; }
}
$out = ['total' => count($tasks), 'counts' => $counts, 'next' => $next, 'human' => $human];
if (in_array('--json', $argv, true)) {
    echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit(0);
}
echo 'total: ' . count($tasks) . PHP_EOL;
echo 'DONE: ' . $counts['DONE'] . '  PENDING: ' . $counts['PENDING'] . '  ACCEPTED: ' . $counts['ACCEPTED'] . '  SKIP: ' . $counts['SKIP'] . '  HUMAN: ' . $counts['HUMAN'] . PHP_EOL;
echo 'next: ' . ($next === null ? 'none (no PENDING)' : $next['id'] . ' · ' . $next['task']) . PHP_EOL;
if ($human !== []) {
    echo 'human:' . PHP_EOL;
    foreach ($human as $h) { echo ' - ' . $h['id'] . ' ' . $h['task'] . PHP_EOL; }
}
exit(0);

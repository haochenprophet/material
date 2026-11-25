<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$path = PLATFORM_PATH . '/docs/UI-5000-QUEUE.md';
$text = is_file($path) ? (string) file_get_contents($path) : '';
$counts = ['DONE' => 0, 'PENDING' => 0];
$rows = 0;
if (preg_match_all('/^\|\s*UI-\d{4}\s*\|[^|]*\|[^|]*\|\s*(DONE|PENDING)\s*\|/m', $text, $m)) {
    foreach ($m[1] as $s) { $counts[$s]++; $rows++; }
}
$next = null;
if (preg_match('/^\|\s*(UI-\d{4})\s*\|([^|]*)\|([^|]*)\|\s*PENDING\s*\|/m', $text, $m)) {
    $next = $m[1] . ' · ' . trim($m[2]) . ' · ' . trim($m[3]);
}
echo 'UI queue total: ' . $rows . PHP_EOL;
echo 'DONE: ' . $counts['DONE'] . '  PENDING: ' . $counts['PENDING'] . PHP_EOL;
echo 'next: ' . ($next ?? 'none') . PHP_EOL;

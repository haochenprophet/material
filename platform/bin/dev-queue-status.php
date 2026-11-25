<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$path = PLATFORM_PATH . '/docs/DEV-TASK-QUEUE-20000.md';
$text = is_file($path) ? (string) file_get_contents($path) : '';
$rows = 0; $done = 0;
if (preg_match_all('/^\|\s*DEV-\d{5}\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|\s*(DONE|PENDING)\s*\|/m', $text, $m)) {
    $rows = count($m[1]);
    $done = count(array_filter($m[1], static fn (string $s): bool => $s === 'DONE'));
}
$next = null;
if (preg_match('/^\|\s*(DEV-\d{5})\s*\|([^|]*)\|([^|]*)\|([^|]*)\|([^|]*)\|[^|]*\|\s*PENDING\s*\|/m', $text, $m)) {
    $next = $m[1] . ' · ' . trim($m[3]) . ' · ' . trim($m[5]);
}
echo 'DEV queue total: ' . $rows . PHP_EOL;
echo 'DONE: ' . $done . '  PENDING: ' . ($rows - $done) . PHP_EOL;
echo 'next: ' . ($next ?? 'none') . PHP_EOL;

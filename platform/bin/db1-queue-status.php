<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$path = PLATFORM_PATH . '/docs/DB-OPTIMIZATION-QUEUE-10000.md';
$text = (string) file_get_contents($path);
preg_match_all('/^\|\s*DB1-\d{5}\s*\|[^|]*\|[^|]*\|[^|]*\|\s*(AUDIT|PLAN)\s*\|[^|]*\|[^|]*\|\s*(DONE|PENDING|BLOCKED|SKIPPED)\s*\|/m', $text, $m);
$done = 0; $pending = 0; $blocked = 0; $skipped = 0;
foreach ($m[2] ?? [] as $s) { if ($s === 'DONE') { $done++; } elseif ($s === 'BLOCKED') { $blocked++; } elseif ($s === 'SKIPPED') { $skipped++; } else { $pending++; } }
$next = 'none';
if (preg_match('/^\|\s*(DB1-\d{5})\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|\s*PENDING\s*\|/m', $text, $mm)) { $next = $mm[1]; }
echo 'DB 10k queue total: ' . ($done + $blocked + $skipped + $pending) . PHP_EOL;
echo "DONE: {$done}  BLOCKED: {$blocked}  SKIPPED: {$skipped}  PENDING: {$pending}" . PHP_EOL;
echo "next: {$next}" . PHP_EOL;

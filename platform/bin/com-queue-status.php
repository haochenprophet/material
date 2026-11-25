<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$path = PLATFORM_PATH . '/docs/COMMERCIAL-SCALE-TASK-QUEUE-1000.md';
$text = (string) file_get_contents($path);
preg_match_all('/^\|\s*COM-\d{4}\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|\s*(DONE|PENDING|BLOCKED|SKIPPED)\s*\|/m', $text, $m);
$done = 0; $pending = 0; $blocked = 0; $skipped = 0;
foreach ($m[1] ?? [] as $s) { if ($s === 'DONE') { $done++; } elseif ($s === 'BLOCKED') { $blocked++; } elseif ($s === 'SKIPPED') { $skipped++; } else { $pending++; } }
$next = 'none';
if (preg_match('/^\|\s*(COM-\d{4})\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|\s*PENDING\s*\|/m', $text, $mm)) { $next = $mm[1]; }
echo 'commercial queue total: ' . ($done + $blocked + $skipped + $pending) . PHP_EOL;
echo "DONE: {$done}  BLOCKED: {$blocked}  SKIPPED: {$skipped}  PENDING: {$pending}" . PHP_EOL;
echo "next: {$next}" . PHP_EOL;
echo 'non_blocking: 10万/100万真实数据导入与生产级压测（不在队列计数，不影响验收）' . PHP_EOL;

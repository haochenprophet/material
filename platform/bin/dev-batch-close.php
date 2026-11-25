<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$module = (string) ($argv[1] ?? '');
if ($module === '') { fwrite(STDERR, "用法：php bin/dev-batch-close.php 模块名\n"); exit(2); }
$path = PLATFORM_PATH . '/docs/DEV-TASK-QUEUE-20000.md';
$text = (string) file_get_contents($path);
$pattern = '/^(\|\s*DEV-\d{5}\s*\|[^|]*\|\s*' . preg_quote($module, '/') . '\s*\|[^|]*\|[^|]*\|[^|]*\|)\s*PENDING\s*(\|)/m';
$text = (string) preg_replace($pattern, '$1 DONE $2', $text);
preg_match_all('/^\|\s*DEV-\d{5}\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|\s*(DONE|PENDING)\s*\|/m', $text, $m);
$done = count(array_filter($m[1] ?? [], static fn (string $s): bool => $s === 'DONE'));
$pending = count($m[1] ?? []) - $done;
$text = (string) preg_replace('/(初始 DONE：)\d+/u', '${1}' . $done, $text, 1);
file_put_contents($path, $text);
echo "module: {$module}" . PHP_EOL;
echo "DONE: {$done} / PENDING: {$pending}" . PHP_EOL;

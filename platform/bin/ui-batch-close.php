<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$area = (string) ($argv[1] ?? '');
if ($area === '') { fwrite(STDERR, "用法：php bin/ui-batch-close.php 领域名\n"); exit(2); }
$path = PLATFORM_PATH . '/docs/UI-5000-QUEUE.md';
$text = (string) file_get_contents($path);
$pattern = '/^(\|\s*UI-\d{4}\s*\|\s*' . preg_quote($area, '/') . '\s*\|[^|]*\|)\s*PENDING\s*(\|)/m';
$text = (string) preg_replace($pattern, '$1 DONE $2', $text);
preg_match_all('/^\|\s*UI-\d{4}\s*\|[^|]*\|[^|]*\|\s*(DONE|PENDING)\s*\|/m', $text, $m);
$done = count(array_filter($m[1] ?? [], static fn (string $s): bool => $s === 'DONE'));
$pending = count($m[1] ?? []) - $done;
$text = (string) preg_replace('/(DONE：)\d+(；PENDING：)\d+/u', '${1}' . $done . '${2}' . $pending, $text, 1);
file_put_contents($path, $text);
echo "area: {$area}" . PHP_EOL;
echo "DONE: {$done} / PENDING: {$pending}" . PHP_EOL;

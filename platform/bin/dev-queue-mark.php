<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$ids = array_slice($argv, 1);
if ($ids === []) { fwrite(STDERR, "用法：php bin/dev-queue-mark.php DEV-00001 [DEV-00002 ...]\n"); exit(2); }
$path = PLATFORM_PATH . '/docs/DEV-TASK-QUEUE-20000.md';
$text = (string) file_get_contents($path);
$changed = 0;
foreach ($ids as $id) {
    if (preg_match('/^DEV-\d{5}$/', $id) !== 1) { fwrite(STDERR, "非法 ID：{$id}\n"); exit(2); }
    $pattern = '/^(\|\s*' . preg_quote($id, '/') . '\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|)\s*PENDING\s*(\|)/m';
    $next = preg_replace($pattern, '$1 DONE $2', $text, 1, $count);
    if ($count > 0) { $text = $next; $changed++; }
}
preg_match_all('/^\|\s*DEV-\d{5}\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|\s*(DONE|PENDING)\s*\|/m', $text, $m);
$done = count(array_filter($m[1] ?? [], static fn (string $s): bool => $s === 'DONE'));
$pending = count($m[1] ?? []) - $done;
$text = (string) preg_replace('/(DONE：)\d+(；PENDING：)\d+/u', '${1}' . $done . '${2}' . $pending, $text, 1);
file_put_contents($path, $text);
echo "marked: {$changed} / DONE: {$done} / PENDING: {$pending}" . PHP_EOL;

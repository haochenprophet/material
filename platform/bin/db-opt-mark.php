<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$ids = array_slice($argv, 1);
if ($ids === []) { fwrite(STDERR, "用法：php bin/db-opt-mark.php DBO-00001 ...\n"); exit(2); }
$path = PLATFORM_PATH . '/docs/DB-OPTIMIZATION-TASK-QUEUE-50000.md';
$text = (string) file_get_contents($path);
$marked = 0;
foreach ($ids as $id) {
    if (!preg_match('/^DBO-\d{5}$/', $id)) { continue; }
    $pattern = '/^(\|\s*' . preg_quote($id, '/') . '\s*\|[^|]*\|[^|]*\|[^|]*\|)\s*PENDING\s*(\|)/m';
    $new = (string) preg_replace($pattern, '$1 DONE $2', $text);
    if ($new !== $text) { $marked++; $text = $new; }
}
file_put_contents($path, $text);
preg_match_all('/^\|\s*DBO-\d{5}\s*\|[^|]*\|[^|]*\|[^|]*\|\s*(DONE|PENDING)\s*\|/m', $text, $m);
$done = count(array_filter($m[1] ?? [], static fn (string $s): bool => $s === 'DONE'));
$text = (string) preg_replace('/(状态初始：DONE )\d+(\s*\/\s*PENDING\s*)[\d,]+/u', '${1}' . $done . '${2}' . number_format(50000 - $done), $text, 1);
file_put_contents($path, $text);
echo "marked: {$marked} / DONE: {$done}" . PHP_EOL;

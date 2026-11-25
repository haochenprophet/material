<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$ids = array_slice($argv, 1);
if ($ids === []) { fwrite(STDERR, "用法：php bin/dbx-queue-mark.php DBX-00001 ...\n"); exit(2); }
$path = PLATFORM_PATH . '/docs/DB-OPTIMIZATION-KNOWLEDGE-QUEUE-50000.md';
$text = (string) file_get_contents($path);
$marked = 0;
foreach ($ids as $id) {
    if (!preg_match('/^DBX-\d{5}$/', $id)) { continue; }
    $pattern = '/^(\|\s*' . preg_quote($id, '/') . '\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|)\s*PENDING\s*(\|)/m';
    $new = (string) preg_replace($pattern, '$1 DONE $2', $text);
    if ($new !== $text) { $marked++; $text = $new; }
}
file_put_contents($path, $text);
preg_match_all('/^\|\s*DBX-\d{5}\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|\s*(DONE|PENDING|BLOCKED)\s*\|/m', $text, $m);
$done = count(array_filter($m[1] ?? [], static fn (string $s): bool => $s === 'DONE'));
echo "marked={$marked} done={$done} pending=" . (50000 - $done) . PHP_EOL;

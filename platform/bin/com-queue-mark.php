<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$ids = array_slice($argv, 1);
if ($ids === []) { fwrite(STDERR, "用法：php platform/bin/com-queue-mark.php COM-0101 ...\n"); exit(2); }
$path = PLATFORM_PATH . '/docs/COMMERCIAL-SCALE-TASK-QUEUE-1000.md';
$text = (string) file_get_contents($path);
$marked = 0;
foreach ($ids as $id) {
    if (!preg_match('/^COM-\d{4}$/', $id)) { continue; }
    $pattern = '/^(\|\s*' . preg_quote($id, '/') . '\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|)\s*PENDING\s*(\|)/m';
    $new = (string) preg_replace($pattern, '$1 DONE $2', $text);
    if ($new !== $text) { $marked++; $text = $new; }
}
preg_match_all('/^\|\s*COM-\d{4}\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|\s*(DONE|PENDING|BLOCKED|SKIPPED)\s*\|/m', $text, $m);
$done = count(array_filter($m[1] ?? [], static fn (string $s): bool => $s === 'DONE'));
$pending = count(array_filter($m[1] ?? [], static fn (string $s): bool => $s === 'PENDING'));
$text = (string) preg_replace('/^> 状态初始：.*$/mu', '> 状态初始：DONE ' . $done . ' / PENDING ' . $pending . '。', $text, 1);
file_put_contents($path, $text);
echo "marked={$marked} done={$done} pending={$pending}" . PHP_EOL;

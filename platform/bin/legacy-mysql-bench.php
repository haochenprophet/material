<?php
declare(strict_types=1);

/**
 * 25k legacy_part MySQL 查询压测（只读）。
 * 用法：DB_USER=... DB_PASS=... php platform/bin/legacy-mysql-bench.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
if (!Database::configured()) { fwrite(STDERR, "DB 未配置\n"); exit(2); }
$repo = new PdoLegacyPartRepository(Database::pdo());
$count = $repo->count('resistor');
$times = [];
for ($i = 0; $i < 80; $i++) {
    $t = microtime(true);
    $repo->search('resistor', '', 'THERMISTOR', 50, 0);
    $times[] = (microtime(true) - $t) * 1000;
}
sort($times);
$p50 = $times[39] ?? 0;
$p95 = $times[(int) floor(count($times) * 0.95) - 1] ?? end($times);
printf("legacy resistor rows=%d queries=80 p50=%.2fms p95=%.2fms\n", $count, $p50, $p95);
echo 'budget p95<300ms: ' . ($p95 < 300 ? 'PASS' : 'FAIL') . PHP_EOL;
exit($p95 < 300 ? 0 : 1);

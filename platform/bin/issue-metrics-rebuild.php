<?php
declare(strict_types=1);
/** 问题日指标预聚合；默认重建 30 天。 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$days = 30;
foreach ($argv ?? [] as $arg) { if (preg_match('/^--days=(\d+)$/', (string) $arg, $m) === 1) { $days = (int) $m[1]; } }
if (!Database::configured()) { echo "SKIP-DB\n"; exit(0); }
$repo = new PdoIssueRepository(Database::pdo());
$count = $repo->rebuildDailyMetrics($days);
echo 'metrics_rows=' . $count . ' days=' . $days . PHP_EOL;
exit(0);

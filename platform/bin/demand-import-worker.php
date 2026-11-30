<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
if (!Database::configured()) { fwrite(STDERR, "数据库未配置\n"); exit(2); }
$limit = 10;
foreach ($argv as $arg) { if (preg_match('/^--limit=(\d+)$/', $arg, $m) === 1) { $limit = (int) $m[1]; } }
$pdo = Database::pdo();
$service = new DemandImportJobService($pdo, new DemandCenterService(new PdoDemandCenterRepository($pdo)));
$recovered = $service->recoverStale(15);
$done = $service->process($limit);
echo 'demand import worker recovered=' . $recovered . ' done=' . $done . ' limit=' . $limit . PHP_EOL;

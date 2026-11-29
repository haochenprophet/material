<?php
declare(strict_types=1);
/**
 * 匹配权重 A/B 自动调优：样本达标后按承接/报价/授标表现切换。
 * 默认 dry-run；--execute 才写 config。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
if (!Database::configured()) { fwrite(STDERR, "数据库未配置\n"); exit(2); }
$execute = in_array('--execute', $argv, true);
$category = null;
foreach ($argv as $arg) { if (str_starts_with($arg, '--category=')) { $category = substr($arg, strlen('--category=')); } }
$service = new DemandMatchingExperimentService(Database::pdo());
$stats = $service->stats($category);
echo 'active: ' . $service->activeVariant($category) . PHP_EOL;
echo 'category: ' . ($category ?? 'all') . PHP_EOL;
echo 'stats: ' . json_encode($stats, JSON_UNESCAPED_UNICODE) . PHP_EOL;
if (!$execute) { echo "DRY-RUN：加 --execute 执行自动切换\n"; exit(0); }
$result = $service->autoTune(20, 20.0, $category);
echo 'tune: ' . json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL;
exit(0);

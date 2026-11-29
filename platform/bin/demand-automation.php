<?php
declare(strict_types=1);
/**
 * 需求自动化：逾期信用冻结 + 银行流水对账 + 支付核销。
 *   php platform/bin/demand-automation.php --buyer=7
 *   php platform/bin/demand-automation.php --buyer=7 --execute
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
if (!Database::configured()) { fwrite(STDERR, "数据库未配置\n"); exit(2); }
$buyerId = 0;
foreach ($argv as $arg) { if (str_starts_with($arg, '--buyer=')) { $buyerId = (int) substr($arg, strlen('--buyer=')); } }
$execute = in_array('--execute', $argv, true);
$result = (new DemandAutomationRunner(Database::pdo()))->run($execute, $buyerId);
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit(0);

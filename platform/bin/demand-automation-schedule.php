<?php
declare(strict_types=1);
/**
 * 自动化调度入口：由 cron / 任务计划调用。
 *   php platform/bin/demand-automation-schedule.php --buyer=7
 *   php platform/bin/demand-automation-schedule.php --buyer=7 --execute --actor=1
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
if (!Database::configured()) { fwrite(STDERR, "数据库未配置\n"); exit(2); }
$buyerId = 0; $trigger = 'cli'; $actorId = 0;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--buyer=')) { $buyerId = (int) substr($arg, strlen('--buyer=')); }
    if (str_starts_with($arg, '--trigger=')) { $trigger = substr($arg, strlen('--trigger=')); }
    if (str_starts_with($arg, '--actor=')) { $actorId = (int) substr($arg, strlen('--actor=')); }
}
$execute = in_array('--execute', $argv, true);
$result = (new DemandAutomationScheduler(Database::pdo()))->run($trigger, $execute, $buyerId > 0 ? $buyerId : null, max(0, $actorId));
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit(($result['status'] ?? '') === 'failed' ? 1 : 0);

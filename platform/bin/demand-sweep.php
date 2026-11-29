<?php
declare(strict_types=1);
/**
 * 需求到期巡检：提醒即将截止需求，关闭已过截止日需求。
 * 默认 dry-run；--execute 才写库（仅状态更新，不删除）。
 *
 *   php platform/bin/demand-sweep.php
 *   php platform/bin/demand-sweep.php --execute
 *   php platform/bin/demand-sweep.php --days=3 --today=2026-11-29
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
if (!Database::configured()) {
    fwrite(STDERR, "数据库未配置，终止巡检\n");
    exit(2);
}
$arg = static function (string $name, ?string $default = null) use ($argv): ?string {
    foreach ($argv as $item) {
        if (str_starts_with($item, '--' . $name . '=')) { return substr($item, strlen($name) + 3); }
    }
    return $default;
};
$execute = in_array('--execute', $argv, true);
$days = (int) ($arg('days', '3') ?? 3);
$today = (string) ($arg('today', date('Y-m-d')) ?? date('Y-m-d'));
$repo = new PdoDemandCenterRepository(Database::pdo());
$reminders = $repo->dueReminders($days, $today);
echo 'demand-sweep · ' . $today . ' · ' . ($execute ? 'EXECUTE' : 'DRY-RUN') . PHP_EOL;
echo 'reminders: ' . count($reminders) . PHP_EOL;
foreach ($reminders as $row) {
    echo '  ' . $row['deadline'] . ' · ' . $row['days_left'] . ' 天 · ' . $row['rfq_no'] . ' · ' . $row['title'] . PHP_EOL;
}
if (!$execute) {
    echo 'DRY-RUN：加 --execute 执行到期关闭' . PHP_EOL;
    exit(0);
}
$closed = (new DemandCenterService(new PdoDemandCenterRepository(Database::pdo())))->expireDueDemands($today);
echo 'expired: ' . count($closed) . PHP_EOL;
foreach ($closed as $rfqNo) { echo '  closed ' . $rfqNo . PHP_EOL; }
exit(0);

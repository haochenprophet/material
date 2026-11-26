<?php
declare(strict_types=1);

/**
 * 通知回执/发送 worker 定时任务（默认 dry-run）：
 *   php platform/bin/notification-worker.php            # dry-run：只统计
 *   php platform/bin/notification-worker.php --send     # 需 ALLOW_NOTIFICATION_SEND=1
 * 无 DB_USER 时安全跳过。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$send = in_array('--send', $argv, true);
if ($send && getenv('ALLOW_NOTIFICATION_SEND') !== '1') {
    fwrite(STDERR, "拒绝发送：需要 ALLOW_NOTIFICATION_SEND=1 且人工确认\n");
    exit(2);
}
if (!Database::configured()) {
    echo "SKIP: 未配置数据库" . PHP_EOL;
    foreach (NotificationWorker::rules() as $r) { echo '  - ' . $r . PHP_EOL; }
    exit(0);
}
try {
    $queue = new NotificationQueue(Database::pdo());
    $stats = $queue->stats();
} catch (Throwable $e) {
    echo 'SKIP-DB: 通知 outbox 尚未建表（066 未执行）' . PHP_EOL;
    exit(0);
}
echo 'outbox pending=' . $stats['pending'] . ' sent=' . $stats['sent'] . ' failed=' . $stats['failed'] . PHP_EOL;
if ($send) {
    $gateway = new MailGateway();
    $worker = new NotificationWorker($queue, $gateway->send(...));
    $r = $worker->run(50, 20);
    echo 'worker: processed=' . $r['processed'] . ' sent=' . $r['sent'] . ' failed=' . $r['failed'] . PHP_EOL;
} else {
    echo 'DRY-RUN: 未发送（加 --send 并设置 ALLOW_NOTIFICATION_SEND=1）' . PHP_EOL;
}
exit(0);

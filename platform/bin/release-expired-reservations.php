<?php
declare(strict_types=1);

/**
 * 预占释放定时任务（默认 dry-run）：
 *   php platform/bin/release-expired-reservations.php            # 只读：输出计划
 *   php platform/bin/release-expired-reservations.php --execute  # 需 ALLOW_RESERVATION_RELEASE=1
 * 无 DB_USER 时安全跳过（退出码 0），不连接数据库。
 * 只把预占置 expired/released，不删除行。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$execute = in_array('--execute', $argv, true);
if ($execute && getenv('ALLOW_RESERVATION_RELEASE') !== '1') {
    fwrite(STDERR, "拒绝执行：需要 ALLOW_RESERVATION_RELEASE=1 且人工确认\n");
    exit(2);
}
if (!Database::configured()) {
    echo "SKIP: 未配置数据库（dry-run 仅打印规则）" . PHP_EOL;
    foreach (ReservationReleaseRunner::rules() as $r) {
        echo '  - ' . $r . PHP_EOL;
    }
    exit(0);
}

$pdo = Database::pdo();
$rows = [];
try {
    $rows = $pdo->query("SELECT id, expires_at, qty FROM stock_reservation WHERE status = 'active' AND expires_at <= NOW() LIMIT 5000")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    fwrite(STDERR, '读取预占失败：' . $e->getMessage() . PHP_EOL);
    exit(1);
}
$runner = new ReservationReleaseRunner(static function (int $id) use ($pdo): bool {
    $st = $pdo->prepare("UPDATE stock_reservation SET status = 'expired' WHERE id = ? AND status = 'active'");
    $st->execute([$id]);
    return $st->rowCount() > 0;
});
$result = $runner->run($rows, !$execute);
echo ($execute ? 'EXECUTE' : 'DRY-RUN') . ' 过期预占释放' . PHP_EOL;
echo 'planned=' . $result['planned'] . ' released=' . $result['released'] . ' failed=' . $result['failed'] . ' batches=' . $result['batches'] . PHP_EOL;
exit($result['failed'] > 0 ? 1 : 0);

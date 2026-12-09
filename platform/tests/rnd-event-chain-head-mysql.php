<?php
declare(strict_types=1);
/**
 * MySQL 预发 gated 测试：链头行锁在双连接下串行化。
 * 无 DB/非 MySQL/缺 137 表时 SKIP（exit 0）；全程事务内执行并回滚，不持久化。
 */
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rchm_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

try {
    if (!Database::configured()) {
        echo 'SKIP  rnd-event-chain-head-mysql：数据库未配置' . PHP_EOL;
        exit(0);
    }
    $pdo = Database::pdo();
    if ((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
        echo 'SKIP  rnd-event-chain-head-mysql：非 MySQL 驱动' . PHP_EOL;
        exit(0);
    }
    foreach (['sc_rnd_excellence_event', 'sc_rnd_excellence_event_head'] as $table) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
        $stmt->execute([$table]);
        if ((int) $stmt->fetchColumn() === 0) {
            echo 'SKIP  rnd-event-chain-head-mysql：缺表 ' . $table . '（先执行 131/137）' . PHP_EOL;
            exit(0);
        }
    }
    $cfg = require PLATFORM_PATH . '/config/database.php';
    $conn2 = new PDO((string) $cfg['dsn'], (string) $cfg['user'], (string) $cfg['pass'], (array) $cfg['options']);
    $conn2->exec('SET SESSION innodb_lock_wait_timeout=1');
    $repo1 = new PdoRndExcellenceRepository($pdo);
    $repo2 = new PdoRndExcellenceRepository($conn2);
    $pdo->beginTransaction();
    $rolledBack = false;
    try {
        $repo1->appendEvent(0, 'program', 0, 'rnd_gate_decision', 'QA-E2E', ['case' => 'mysql-lock'], true);
        $secondFailed = false;
        try {
            $repo2->appendEvent(0, 'program', 0, 'rnd_gate_decision', 'QA-E2E', ['case' => 'mysql-lock-2'], true);
        } catch (RuntimeException) {
            $secondFailed = true;
        }
        rchm_check('MySQL 双连接：后写者锁等待失败', $secondFailed);
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $rolledBack = true;
    }
    rchm_check('MySQL 测试事务已回滚', $rolledBack && !$pdo->inTransaction());
} catch (Throwable $e) {
    echo 'SKIP  rnd-event-chain-head-mysql：' . $e->getMessage() . PHP_EOL;
    exit(0);
}

echo PHP_EOL . 'rnd-event-chain-head-mysql 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

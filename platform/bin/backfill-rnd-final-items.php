<?php
declare(strict_types=1);
/**
 * 为存量研发程序回填 ODM Final Design Item 清单（幂等，仅 INSERT，不删除）。
 *
 * 用法：php platform/bin/backfill-rnd-final-items.php
 * 前置：已应用 database/127、128、129 迁移；未配置数据库时安全退出。
 */
require dirname(__DIR__) . '/app/bootstrap.php';

if (!Database::configured()) {
    fwrite(STDERR, "数据库未配置（DB_DSN/DB_USER/DB_PASS），已跳过回填。\n");
    exit(2);
}
try {
    $repo = new PdoRndProgramRepository(Database::pdo());
    $result = $repo->backfillFinalItems();
    echo sprintf(
        "Final Item 回填完成：程序 %d 个，新增清单 %d 条，已存在跳过 %d 个。\n",
        (int) $result['programs'],
        (int) $result['items'],
        (int) $result['skipped']
    );
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '回填失败（未写入任何数据，事务已回滚）：' . $e->getMessage() . "\n");
    exit(1);
}

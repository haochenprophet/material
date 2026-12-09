<?php
declare(strict_types=1);
/**
 * 134 职能矩阵/概念/财务表升级（幂等，仅 CREATE TABLE/INDEX；不删除/不改数据）。
 *
 * 用法：php platform/bin/rnd-function-matrix-upgrade.php
 * 退出码：0=已确保（或无需）；1=失败；2=未配置数据库。
 */
require dirname(__DIR__) . '/app/bootstrap.php';

if (!Database::configured()) {
    fwrite(STDERR, "数据库未配置（DB_DSN/DB_USER/DB_PASS），已跳过。\n");
    exit(2);
}

try {
    $pdo = Database::pdo();
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $pdo->exec("CREATE TABLE IF NOT EXISTS sc_rnd_function_item (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL, function_key TEXT NOT NULL, title TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'planned', critical INTEGER NOT NULL DEFAULT 0, deliverable TEXT NOT NULL DEFAULT '', owner TEXT NOT NULL DEFAULT '', evidence TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_rnd_function_item_program ON sc_rnd_function_item (program_id, function_key, status)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_rnd_function_item_status ON sc_rnd_function_item (status, updated_at, id)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS sc_rnd_concept_feature (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL, name TEXT NOT NULL, function_key TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'defined', critical INTEGER NOT NULL DEFAULT 0, evidence TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_rnd_concept_feature_program ON sc_rnd_concept_feature (program_id, status, id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_rnd_concept_feature_function ON sc_rnd_concept_feature (function_key, status)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS sc_rnd_finance_snapshot (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL, budget REAL NOT NULL DEFAULT 0, committed REAL NOT NULL DEFAULT 0, spent REAL NOT NULL DEFAULT 0, forecast REAL NOT NULL DEFAULT 0, unit_cost REAL NOT NULL DEFAULT 0, price REAL NOT NULL DEFAULT 0, volume INTEGER NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '', captured_by TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_rnd_finance_snapshot_program ON sc_rnd_finance_snapshot (program_id, created_at, id)');
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS sc_rnd_function_item (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, program_id BIGINT UNSIGNED NOT NULL, function_key VARCHAR(32) NOT NULL, title VARCHAR(200) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'planned', critical TINYINT(1) NOT NULL DEFAULT 0, deliverable VARCHAR(120) NOT NULL DEFAULT '', owner VARCHAR(80) NOT NULL DEFAULT '', evidence TEXT NULL, created_at DATETIME(3) NOT NULL, updated_at DATETIME(3) NOT NULL, PRIMARY KEY (id), KEY idx_rnd_function_item_program (program_id, function_key, status), KEY idx_rnd_function_item_status (status, updated_at, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D function matrix work item'");
        $pdo->exec("CREATE TABLE IF NOT EXISTS sc_rnd_concept_feature (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, program_id BIGINT UNSIGNED NOT NULL, name VARCHAR(200) NOT NULL, function_key VARCHAR(32) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'defined', critical TINYINT(1) NOT NULL DEFAULT 0, evidence TEXT NULL, created_at DATETIME(3) NOT NULL, updated_at DATETIME(3) NOT NULL, PRIMARY KEY (id), KEY idx_rnd_concept_feature_program (program_id, status, id), KEY idx_rnd_concept_feature_function (function_key, status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='Final product concept feature'");
        $pdo->exec("CREATE TABLE IF NOT EXISTS sc_rnd_finance_snapshot (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, program_id BIGINT UNSIGNED NOT NULL, budget DECIMAL(18,2) NOT NULL DEFAULT 0, committed DECIMAL(18,2) NOT NULL DEFAULT 0, spent DECIMAL(18,2) NOT NULL DEFAULT 0, forecast DECIMAL(18,2) NOT NULL DEFAULT 0, unit_cost DECIMAL(18,2) NOT NULL DEFAULT 0, price DECIMAL(18,2) NOT NULL DEFAULT 0, volume INT UNSIGNED NOT NULL DEFAULT 0, note VARCHAR(500) NOT NULL DEFAULT '', captured_by VARCHAR(80) NOT NULL DEFAULT '', created_at DATETIME(3) NOT NULL, PRIMARY KEY (id), KEY idx_rnd_finance_snapshot_program (program_id, created_at, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D finance snapshot (append-only)'");
    }
    echo "已确保 134 职能矩阵/概念/财务表存在（仅新增，幂等）。\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '升级失败（未删除任何数据）：' . $e->getMessage() . "\n");
    exit(1);
}

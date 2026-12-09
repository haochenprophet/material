<?php
declare(strict_types=1);
/**
 * 产品卓越升级：为已执行旧版 131（无 dri_json）的库补列。
 *
 * 仅执行 ADD COLUMN（可重复运行；已存在则跳过），不删除/不修改既有数据。
 * 用法：php platform/bin/rnd-excellence-upgrade-dri.php
 */
require dirname(__DIR__) . '/app/bootstrap.php';

if (!Database::configured()) {
    fwrite(STDERR, "数据库未配置（DB_DSN/DB_USER/DB_PASS），已跳过。\n");
    exit(2);
}

try {
    $pdo = Database::pdo();
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $hasColumn = false;
    if ($driver === 'sqlite') {
        $stmt = $pdo->query('PRAGMA table_info(sc_rnd_excellence_assessment)');
        foreach (($stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC)) as $column) {
            if ((string) ($column['name'] ?? '') === 'dri_json') {
                $hasColumn = true;
                break;
            }
        }
    } else {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
        $stmt->execute(['sc_rnd_excellence_assessment', 'dri_json']);
        $hasColumn = (int) $stmt->fetchColumn() > 0;
    }
    if ($hasColumn) {
        echo "dri_json 列已存在。\n";
    } else {
        $pdo->exec('ALTER TABLE sc_rnd_excellence_assessment ADD COLUMN dri_json TEXT NULL');
        echo "已为 sc_rnd_excellence_assessment 增加 dri_json 列（可空，历史评估按空 DRI 处理）。\n";
    }
    // 迭代7：旧库补审计事件表（纯新增，幂等）。
    if ($driver === 'sqlite') {
        $pdo->exec("CREATE TABLE IF NOT EXISTS sc_rnd_excellence_event (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL DEFAULT 0, entity_type TEXT NOT NULL DEFAULT '', entity_id INTEGER NOT NULL DEFAULT 0, action TEXT NOT NULL DEFAULT '', actor TEXT NOT NULL DEFAULT '', payload_json TEXT NOT NULL, prev_hash TEXT NOT NULL DEFAULT '', row_hash TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_rnd_excellence_event_program ON sc_rnd_excellence_event (program_id, created_at, id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_rnd_excellence_event_action ON sc_rnd_excellence_event (action, created_at)');
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS sc_rnd_excellence_event (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, program_id BIGINT UNSIGNED NOT NULL DEFAULT 0, entity_type VARCHAR(16) NOT NULL DEFAULT '', entity_id BIGINT UNSIGNED NOT NULL DEFAULT 0, action VARCHAR(40) NOT NULL DEFAULT '', actor VARCHAR(80) NOT NULL DEFAULT '', payload_json TEXT NOT NULL, prev_hash CHAR(64) NOT NULL DEFAULT '', row_hash CHAR(64) NOT NULL DEFAULT '', created_at DATETIME(3) NOT NULL, PRIMARY KEY (id), KEY idx_rnd_excellence_event_program (program_id, created_at, id), KEY idx_rnd_excellence_event_action (action, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D excellence audit event'");
    }
    echo "已确保审计事件表 sc_rnd_excellence_event 存在。\n";
    // 迭代20：旧库为事件表补哈希链列（幂等 ADD COLUMN，仅新增、不改数据）。
    $eventColumns = [];
    if ($driver === 'sqlite') {
        $stmt = $pdo->query('PRAGMA table_info(sc_rnd_excellence_event)');
        foreach (($stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC)) as $column) {
            $eventColumns[] = (string) ($column['name'] ?? '');
        }
    } else {
        $stmt = $pdo->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=?');
        $stmt->execute(['sc_rnd_excellence_event']);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $column) {
            $eventColumns[] = (string) ($column['column_name'] ?? '');
        }
    }
    foreach (['prev_hash', 'row_hash'] as $hashColumn) {
        if (in_array($hashColumn, $eventColumns, true)) {
            echo "{$hashColumn} 列已存在。\n";
            continue;
        }
        $ddl = $driver === 'sqlite'
            ? "ALTER TABLE sc_rnd_excellence_event ADD COLUMN {$hashColumn} TEXT NOT NULL DEFAULT ''"
            : "ALTER TABLE sc_rnd_excellence_event ADD COLUMN {$hashColumn} CHAR(64) NOT NULL DEFAULT ''";
        $pdo->exec($ddl);
        echo "已为 sc_rnd_excellence_event 增加 {$hashColumn} 哈希链列。\n";
    }
    // 迭代11：旧库补笔电硬件门禁 payload 列（幂等 ADD COLUMN，仅新增、不改数据）。
    $assessmentColumns = [];
    if ($driver === 'sqlite') {
        $stmt = $pdo->query('PRAGMA table_info(sc_rnd_excellence_assessment)');
        foreach (($stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC)) as $column) {
            $assessmentColumns[] = (string) ($column['name'] ?? '');
        }
    } else {
        $stmt = $pdo->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=?');
        $stmt->execute(['sc_rnd_excellence_assessment']);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $column) {
            $assessmentColumns[] = (string) ($column['column_name'] ?? '');
        }
    }
    if (!in_array('hardware_json', $assessmentColumns, true)) {
        $pdo->exec("ALTER TABLE sc_rnd_excellence_assessment ADD COLUMN hardware_json TEXT NOT NULL DEFAULT ('')");
        echo "已为 sc_rnd_excellence_assessment 增加 hardware_json 列（笔电硬件门禁）。\n";
    } else {
        echo "hardware_json 列已存在。\n";
    }
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '升级失败（未修改数据）：' . $e->getMessage() . "\n");
    exit(1);
}

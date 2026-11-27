<?php
declare(strict_types=1);

/**
 * 数据库记录身份治理：uuid(BINARY(16)) + created_at/updated_at(DATETIME(3))。
 *
 * 模式：
 *   php bin/db-identity.php audit   [--database=mats_platform_next2]
 *   php bin/db-identity.php apply   [--database=mats_platform_next2] [--execute] [--table=xxx]
 *   php bin/db-identity.php patches
 *
 * 原则：
 * - 只做 additive：ADD COLUMN / ADD UNIQUE INDEX；绝不 DROP/DELETE/TRUNCATE/ALTER DROP；
 * - 幂等：每步先查 information_schema，已存在的跳过；
 * - apply 默认 dry-run，--execute 才执行；执行前打印将变更清单；
 * - uuid 生成：UUID_TO_BIN(UUID(),1)（MySQL 8.0.13+ 表达式默认，时间有序交换位）；
 * - 已存在 varchar uuid 的表不转换，仅补 BINARY uuid 并回填（保留原值）。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$arg = static function (string $n, ?string $d = null) use ($argv): ?string {
    foreach ($argv as $a) { if (str_starts_with($a, '--' . $n . '=')) { return substr($a, strlen($n) + 3); } }
    return $d;
};
$mode = (string) ($argv[1] ?? 'audit');
$database = (string) ($arg('database', 'mats_platform_next2') ?? 'mats_platform_next2');
$execute = in_array('--execute', $argv, true);
$onlyTable = $arg('table');
$storage = STORAGE_PATH;

function pdo(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) { return $pdo; }
    $user = getenv('DB_USER') ?: 'patent';
    $pass = getenv('DB_PASS') ?: 'patent';
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $pdo = new PDO("mysql:host={$host};port=3306;dbname=information_schema;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    return $pdo;
}
function q(string $identifier): string { return '`' . str_replace('`', '``', $identifier) . '`'; }

function tablesOf(string $db): array {
    $st = pdo()->prepare('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_TYPE=\'BASE TABLE\' ORDER BY TABLE_NAME');
    $st->execute([$db]);
    return $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
}
function columnsOf(string $db, string $table): array {
    $st = pdo()->prepare('SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? ORDER BY ORDINAL_POSITION');
    $st->execute([$db, $table]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) { $out[strtolower($r['COLUMN_NAME'])] = $r; }
    return $out;
}
function indexesOf(string $db, string $table): array {
    $st = pdo()->prepare('SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=? AND TABLE_NAME=?');
    $st->execute([$db, $table]);
    return $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
}
/** 指定列是否已有单列唯一索引 */
function hasUniqueOn(string $db, string $table, string $column): bool {
    $st = pdo()->prepare('SELECT INDEX_NAME, COLUMN_NAME, NON_UNIQUE, SEQ_IN_INDEX FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? ORDER BY INDEX_NAME, SEQ_IN_INDEX');
    $st->execute([$db, $table]);
    $byIndex = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) { $byIndex[$r['INDEX_NAME']][] = $r; }
    foreach ($byIndex as $cols) {
        if (count($cols) === 1 && (int) $cols[0]['NON_UNIQUE'] === 0 && strtolower($cols[0]['COLUMN_NAME']) === strtolower($column)) {
            return true;
        }
    }
    return false;
}

function audit(string $db): array {
    $rows = [];
    foreach (tablesOf($db) as $t) {
        $cols = columnsOf($db, $t);
        $uuidCols = array_values(array_filter(array_keys($cols), static fn (string $c): bool => (bool) preg_match('/uuid|guid/', $c)));
        $created = isset($cols['created_at']) ? $cols['created_at']['COLUMN_TYPE'] . ' default=' . var_export($cols['created_at']['COLUMN_DEFAULT'], true) : null;
        $updated = isset($cols['updated_at']) ? $cols['updated_at']['COLUMN_TYPE'] . ' extra=' . $cols['updated_at']['EXTRA'] : null;
        $pk = [];
        foreach ($cols as $c) { if ($c['COLUMN_KEY'] === 'PRI') { $pk[] = $c['COLUMN_NAME']; } }
        $uuidType = $uuidCols ? implode(',', array_map(static fn (string $c): string => $c . ':' . $cols[$c]['COLUMN_TYPE'], $uuidCols)) : '';
        $rows[] = [
            'table' => $t, 'pk' => implode(',', $pk), 'uuid_columns' => $uuidType,
            'has_uuid' => $uuidCols !== [], 'has_created' => isset($cols['created_at']), 'has_updated' => isset($cols['updated_at']),
            'created_at' => $created, 'updated_at' => $updated,
            'needs' => array_values(array_filter([
                $uuidCols === [] ? 'uuid' : null,
                !isset($cols['created_at']) ? 'created_at' : null,
                !isset($cols['updated_at']) ? 'updated_at' : null,
            ])),
        ];
    }
    return $rows;
}

function applyTable(string $db, string $table, bool $execute, array &$log): void {
    $database = $db;
    $cols = columnsOf($db, $table);
    $idx = indexesOf($db, $table);
    $steps = [];
    $hasUuidBin = false;
    $binaryUuidCol = null;
    foreach ($cols as $name => $c) {
        if (preg_match('/uuid|guid/i', $name) && stripos($c['COLUMN_TYPE'], 'binary(16)') !== false) {
            $hasUuidBin = true;
            $binaryUuidCol = $name;
            break;
        }
    }
    $uuidIndex = null;
    foreach ($idx as $i) { if (preg_match('/uuid/', $i)) { $uuidIndex = $i; } }

    if (!$hasUuidBin) {
        // 已有 varchar uuid：新增 uuid_bin 并回填；否则新增 uuid 并回填
        $binName = isset($cols['uuid']) ? 'uuid_bin' : 'uuid';
        $steps[] = 'ALTER TABLE ' . q($database) . '.' . q($table) . ' ADD COLUMN ' . q($binName) . ' BINARY(16) NULL';
        $steps[] = 'UPDATE ' . q($database) . '.' . q($table) . ' SET ' . q($binName) . ' = UUID_TO_BIN(UUID(),1) WHERE ' . q($binName) . ' IS NULL';
        $steps[] = isset($cols['uuid'])
            ? 'ALTER TABLE ' . q($database) . '.' . q($table) . ' MODIFY COLUMN ' . q($binName) . ' BINARY(16) NOT NULL DEFAULT (UUID_TO_BIN(UUID(),1))'
            : 'ALTER TABLE ' . q($database) . '.' . q($table) . ' MODIFY COLUMN `uuid` BINARY(16) NOT NULL DEFAULT (UUID_TO_BIN(UUID(),1))';
        $binaryUuidCol = $binName;
    }
    if ($binaryUuidCol !== null && !hasUniqueOn($db, $table, $binaryUuidCol)) {
        // 索引名避免与既有 uk_<table>_uuid（char(36) 业务 uuid）冲突
        $idxName = 'uk_' . substr($table, 0, 40) . '_' . substr($binaryUuidCol, 0, 12) . '_u';
        $steps[] = 'ALTER TABLE ' . q($database) . '.' . q($table) . ' ADD UNIQUE INDEX ' . q($idxName) . ' (' . q($binaryUuidCol) . ')';
    }
    foreach (['created_at', 'updated_at'] as $ts) {
        if (!isset($cols[$ts])) {
            $steps[] = $ts === 'created_at'
                ? 'ALTER TABLE ' . q($database) . '.' . q($table) . ' ADD COLUMN `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)'
                : 'ALTER TABLE ' . q($database) . '.' . q($table) . ' ADD COLUMN `updated_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3)';
        }
    }
    foreach ($steps as $sql) {
        if (preg_match('/\b(DROP|DELETE|TRUNCATE)\b/i', $sql)) {
            $log[] = ['table' => $table, 'sql' => $sql, 'status' => 'refused_destructive'];
            continue;
        }
        $log[] = ['table' => $table, 'sql' => $sql, 'status' => $execute ? 'executed' : 'planned'];
        if ($execute) {
            pdo()->exec($sql);
        }
    }
}

function patchFiles(): void {
    $dirs = [dirname(MATERIAL_PATH) . '/database', MATERIAL_PATH . '/database'];
    $outDir = MATERIAL_PATH . '/database/uuid-datetime-patches';
    if (!is_dir($outDir)) { @mkdir($outDir, 0777, true); }
    $index = [];
    foreach ($dirs as $dir) {
        foreach (glob($dir . '/*.sql') ?: [] as $f) {
            $base = basename($f, '.sql');
            $txt = (string) file_get_contents($f);
            preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`([^`]+)`\s*\(/is', $txt, $m);
            $tables = array_values(array_unique($m[1]));
            if ($tables === []) { continue; }
            $lines = ['-- 记录身份补丁（评审稿，未执行）：' . basename($f), '-- 生成：' . date('c'), '-- uuid: BINARY(16) 默认 UUID_TO_BIN(UUID(),1)；时间戳 DATETIME(3)。', '-- 仅 additive：ADD COLUMN / ADD UNIQUE INDEX；不含 DROP/DELETE。', ''];
            foreach ($tables as $t) {
                $lines[] = 'ALTER TABLE `' . $t . '` ADD COLUMN `uuid` BINARY(16) NOT NULL DEFAULT (UUID_TO_BIN(UUID(),1));';
                $lines[] = 'ALTER TABLE `' . $t . '` ADD UNIQUE INDEX `uk_' . substr(preg_replace('/[^a-z0-9_]/i', '_', $t), 0, 40) . '_uuid` (`uuid`);';
                $lines[] = 'ALTER TABLE `' . $t . '` ADD COLUMN `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3);';
                $lines[] = 'ALTER TABLE `' . $t . '` ADD COLUMN `updated_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3);';
                $lines[] = '';
            }
            file_put_contents($outDir . '/' . $base . '.identity.sql', implode("\n", $lines));
            $index[] = $base . ',' . count($tables);
        }
    }
    file_put_contents($outDir . '/INDEX.csv', "database_file,tables\n" . implode("\n", $index) . "\n");
    echo 'patch files: ' . count($index) . ' -> ' . $outDir . PHP_EOL;
}

if ($mode === 'audit') {
    $rows = audit($database);
    $needs = array_values(array_filter($rows, static fn (array $r): bool => $r['needs'] !== []));
    $jsonPath = $storage . '/db-identity/audit-' . $database . '.json';
    if (!is_dir(dirname($jsonPath))) { @mkdir(dirname($jsonPath), 0777, true); }
    file_put_contents($jsonPath, json_encode(['database' => $database, 'generated_at' => date('c'), 'tables' => $rows], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    $md = ['# ' . $database . ' 记录身份审计', '', '- 表数：' . count($rows) . '，待治理：' . count($needs), '', '| 表 | PK | 现有 uuid | created_at | updated_at | 需补 |', '|---|---|---|---|---|---|'];
    foreach ($rows as $r) {
        $md[] = '| ' . $r['table'] . ' | ' . $r['pk'] . ' | ' . $r['uuid_columns'] . ' | ' . ($r['has_created'] ? 'Y' : '-') . ' | ' . ($r['has_updated'] ? 'Y' : '-') . ' | ' . implode(',', $r['needs']) . ' |';
    }
    file_put_contents($storage . '/db-identity/audit-' . $database . '.md', implode("\n", $md) . "\n");
    echo 'audit db=' . $database . ' tables=' . count($rows) . ' needs=' . count($needs) . PHP_EOL;
    echo 'report: ' . $storage . '/db-identity/audit-' . $database . '.md' . PHP_EOL;
    exit(0);
}

if ($mode === 'apply') {
    $tables = tablesOf($database);
    if ($onlyTable !== null) { $tables = [$onlyTable]; }
    $log = [];
    foreach ($tables as $t) { applyTable($database, $t, $execute, $log); }
    $planned = count(array_filter($log, static fn (array $r): bool => $r['status'] === 'planned'));
    $executed = count(array_filter($log, static fn (array $r): bool => $r['status'] === 'executed'));
    $refused = count(array_filter($log, static fn (array $r): bool => $r['status'] === 'refused_destructive'));
    $outDir = $storage . '/db-identity';
    if (!is_dir($outDir)) { @mkdir($outDir, 0777, true); }
    $file = $outDir . '/apply-' . $database . '-' . date('YmdHis') . '.json';
    file_put_contents($file, json_encode(['database' => $database, 'execute' => $execute, 'steps' => $log], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    echo 'apply db=' . $database . ' mode=' . ($execute ? 'EXECUTE' : 'DRY-RUN') . ' planned=' . $planned . ' executed=' . $executed . ' refused=' . $refused . PHP_EOL;
    echo 'log: ' . $file . PHP_EOL;
    exit(0);
}

if ($mode === 'patches') {
    patchFiles();
    exit(0);
}

fwrite(STDERR, '未知模式：' . $mode . PHP_EOL);
exit(1);

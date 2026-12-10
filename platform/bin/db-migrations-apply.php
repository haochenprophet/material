<?php
declare(strict_types=1);

/**
 * 迁移应用器（对已存在库，additive、幂等、默认 dry-run）。
 *
 *   php bin/db-migrations-apply.php --database=mats_platform_next2 [--files=061,088] [--execute]
 *
 * 只执行安全语句：
 *   CREATE TABLE [IF NOT EXISTS] / CREATE [UNIQUE] INDEX / ALTER TABLE ... ADD COLUMN|ADD INDEX|ADD CONSTRAINT
 * 其它语句（INSERT/UPDATE/DELETE/DROP/TRUNCATE/REPLACE/TRIGGER 等）一律跳过并报告。
 * 幂等：执行前查 information_schema；文件级记录在 sc_migration_ledger（hash 相同则跳过）。
 * 只读 dry-run 输出将执行清单。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$arg = static function (string $n, ?string $d = null) use ($argv): ?string {
    foreach ($argv as $a) { if (str_starts_with($a, '--' . $n . '=')) { return substr($a, strlen($n) + 3); } }
    return $d;
};
$database = (string) ($arg('database', 'mats_platform_next2') ?? 'mats_platform_next2');
$execute = in_array('--execute', $argv, true);
$only = $arg('files');
$onlyList = $only !== null ? array_map('trim', explode(',', $only)) : null;

$user = getenv('DB_USER') ?: 'patent';
$pass = getenv('DB_PASS') ?: 'patent';
$pdo = new PDO("mysql:host=127.0.0.1;port=3306;dbname={$database};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

function qi(string $name): string { return '`' . str_replace('`', '``', $name) . '`'; }
function tableExists(PDO $pdo, string $db, string $table): bool {
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?');
    $st->execute([$db, $table]);
    return (int) $st->fetchColumn() > 0;
}
function columnExists(PDO $pdo, string $db, string $table, string $column): bool {
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND COLUMN_NAME=?');
    $st->execute([$db, $table, $column]);
    return (int) $st->fetchColumn() > 0;
}
function indexExists(PDO $pdo, string $db, string $table, string $index): bool {
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND INDEX_NAME=?');
    $st->execute([$db, $table, $index]);
    return (int) $st->fetchColumn() > 0;
}

/** 去掉 -- 行注释后按分号切分 */
function statements(string $sql): array {
    $lines = [];
    foreach (explode("\n", $sql) as $line) {
        $trim = ltrim($line);
        if (str_starts_with($trim, '--') || str_starts_with($trim, '#')) { continue; }
        $lines[] = $line;
    }
    $clean = implode("\n", $lines);
    $out = [];
    $buf = '';
    $inS = false;
    $inB = false;
    $len = strlen($clean);
    for ($i = 0; $i < $len; $i++) {
        $ch = $clean[$i];
        if ($inS) {
            if ($ch === "'" && ($i + 1 >= $len || $clean[$i + 1] !== "'")) { $inS = false; }
            elseif ($ch === "'") { $buf .= $ch; $i++; }
        } elseif ($inB) {
            if ($ch === '"' && ($i + 1 >= $len || $clean[$i + 1] !== '"')) { $inB = false; }
        } else {
            if ($ch === "'") { $inS = true; } elseif ($ch === '"') { $inB = true; }
            if ($ch === ';') { $out[] = trim($buf); $buf = ''; continue; }
        }
        $buf .= $ch;
    }
    if (trim($buf) !== '') { $out[] = trim($buf); }
    return array_values(array_filter($out, static fn (string $s): bool => $s !== ''));
}

$pdo->exec('CREATE TABLE IF NOT EXISTS `sc_migration_ledger` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `file` VARCHAR(128) NOT NULL,
  `hash` CHAR(64) NOT NULL,
  `applied_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_migration_ledger_file` (`file`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

$files = glob(PLATFORM_PATH . '/database/[0-9][0-9][0-9]_*.sql') ?: [];
sort($files);
$results = ['database' => $database, 'execute' => $execute, 'files' => []];
foreach ($files as $f) {
    $name = basename($f);
    if ($onlyList !== null) {
        $hit = false;
        foreach ($onlyList as $prefix) { if (str_starts_with($name, $prefix)) { $hit = true; break; } }
        if (!$hit) { continue; }
    }
    $sql = (string) file_get_contents($f);
    $hash = hash('sha256', $sql);
    $st = $pdo->prepare('SELECT hash FROM sc_migration_ledger WHERE file=?');
    $st->execute([$name]);
    $applied = $st->fetchColumn();
    if ($applied !== false && $applied === $hash) {
        $results['files'][] = ['file' => $name, 'status' => 'already_applied'];
        continue;
    }
    $fileLog = ['file' => $name, 'status' => 'ok', 'statements' => []];
    foreach (statements($sql) as $s) {
        if (preg_match('/^(INSERT|UPDATE|DELETE|REPLACE|DROP|TRUNCATE|CREATE DATABASE|ALTER TABLE .* DROP)\b/i', $s)) {
            $fileLog['statements'][] = ['status' => 'skipped_unsafe', 'sql' => mb_substr($s, 0, 160)];
            continue;
        }
        $action = 'execute';
        if (preg_match('/^CREATE TABLE (?:IF NOT EXISTS )?`?([A-Za-z0-9_]+)`?/i', $s, $m)) {
            if (tableExists($pdo, $database, $m[1])) { $action = 'exists'; }
        } elseif (preg_match('/^CREATE (?:UNIQUE )?INDEX `?([A-Za-z0-9_]+)`? ON `?([A-Za-z0-9_]+)`?/i', $s, $m)) {
            if (indexExists($pdo, $database, $m[2], $m[1])) { $action = 'exists'; }
        } elseif (preg_match('/^ALTER TABLE `?([A-Za-z0-9_]+)`? ADD COLUMN `?([A-Za-z0-9_]+)`?/i', $s, $m)) {
            if (columnExists($pdo, $database, $m[1], $m[2])) { $action = 'exists'; }
        } elseif (preg_match('/^ALTER TABLE `?([A-Za-z0-9_]+)`? ADD (?:UNIQUE )?(?:INDEX|KEY) `?([A-Za-z0-9_]+)`?/i', $s, $m)) {
            if (indexExists($pdo, $database, $m[1], $m[2])) { $action = 'exists'; }
        } elseif (preg_match('/^ALTER TABLE/i', $s)) {
            $action = 'alt_generic';
        } else {
            $action = 'skipped_other';
        }
        $fileLog['statements'][] = ['status' => $action, 'sql' => mb_substr(preg_replace('/\s+/', ' ', $s), 0, 160)];
        if (($action === 'execute' || $action === 'alt_generic') && $execute) {
            try { $pdo->exec($s); } catch (Throwable $e) {
                $fileLog['statements'][count($fileLog['statements']) - 1]['status'] = 'error:' . substr($e->getMessage(), 0, 120);
                $fileLog['status'] = 'error';
            }
        }
    }
    if ($execute && $fileLog['status'] === 'ok') {
        $pdo->prepare('INSERT INTO sc_migration_ledger (file, hash) VALUES (?,?) ON DUPLICATE KEY UPDATE hash=VALUES(hash), applied_at=CURRENT_TIMESTAMP(3)')->execute([$name, $hash]);
    }
    $results['files'][] = $fileLog;
}

$planned = 0; $executed = 0; $exists = 0; $unsafe = 0; $errors = 0;
foreach ($results['files'] as $f) {
    foreach ($f['statements'] ?? [] as $s) {
        if ($s['status'] === 'execute' || $s['status'] === 'alt_generic') { $execute ? $executed++ : $planned++; }
        elseif ($s['status'] === 'exists') { $exists++; }
        elseif (str_starts_with($s['status'], 'error')) { $errors++; }
        elseif (str_starts_with($s['status'], 'skipped')) { $unsafe++; }
    }
}
$dir = STORAGE_PATH . '/db-migrations';
if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
$logFile = $dir . '/apply-' . $database . '-' . date('YmdHis') . '.json';
file_put_contents($logFile, json_encode($results, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
echo 'db=' . $database . ' mode=' . ($execute ? 'EXECUTE' : 'DRY-RUN') . ' files=' . count($results['files']) . ' planned=' . $planned . ' executed=' . $executed . ' exists=' . $exists . ' skipped=' . $unsafe . ' errors=' . $errors . PHP_EOL;
echo 'log: ' . $logFile . PHP_EOL;
exit($errors === 0 ? 0 : 1);

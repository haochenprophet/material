<?php
declare(strict_types=1);

/**
 * PHP 代码 ↔ 数据库结构一致性检查（只读）。
 *
 *   php bin/db-php-consistency.php [--database=mats_platform_next2] [--json] [--include-tests]
 *
 * 扫描 platform 下 PHP 静态 SQL（SELECT/INSERT/UPDATE/DELETE/REPLACE），逐表/逐列与 information_schema 比对。
 * 分类：
 *   table_missing                    代码引用表，目标库无、迁移也未定义（代码/迁移缺口，错误）
 *   table_missing_pending_migration  迁移文件已定义但目标库未执行（环境漂移，错误）
 *   insert_column_missing / update_column_missing （列级错误）
 *   external_table_other_db          表在其他库存在（跨库引用，信息项）
 *   dev_fixture_table                dev-schema.sql 开发夹具（测试用，信息项）
 *   tool_managed_table               工具自建表（schema_migrations 等，信息项）
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$arg = static function (string $n, ?string $d = null) use ($argv): ?string {
    foreach ($argv as $a) { if (str_starts_with($a, '--' . $n . '=')) { return substr($a, strlen($n) + 3); } }
    return $d;
};
$database = (string) ($arg('database', 'mats_platform_next2') ?? 'mats_platform_next2');
$jsonOut = in_array('--json', $argv, true);
$includeTests = in_array('--include-tests', $argv, true);

$user = getenv('DB_USER') ?: 'patent';
$pass = getenv('DB_PASS') ?: 'patent';
$pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=information_schema;charset=utf8mb4', $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$SYSTEM_SCHEMAS = ['information_schema' => true, 'mysql' => true, 'performance_schema' => true, 'sys' => true];
$st = $pdo->prepare('SELECT TABLE_SCHEMA, TABLE_NAME FROM information_schema.TABLES WHERE TABLE_TYPE=\'BASE TABLE\'');
$st->execute();
$otherDb = [];
$tables = [];
$schema = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
    $db = strtolower($r['TABLE_SCHEMA']);
    $tb = strtolower($r['TABLE_NAME']);
    if ($db === strtolower($database)) { $tables[$tb] = true; }
    elseif (!isset($SYSTEM_SCHEMAS[$db])) { $otherDb[$tb][$db] = true; }
}
$st = $pdo->prepare('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=?');
$st->execute([$database]);
foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) { $schema[strtolower($r['TABLE_NAME'])][] = strtolower($r['COLUMN_NAME']); }
$tables = array_keys($tables);

$migrated = [];
foreach (glob(PLATFORM_PATH . '/database/*.sql') ?: [] as $f) {
    $name = basename($f);
    if ($name === 'dev-schema.sql') { continue; }
    preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`?([A-Za-z0-9_]+)`?/i', (string) file_get_contents($f), $m);
    foreach ($m[1] as $t) { $migrated[strtolower($t)][] = $name; }
}
$devFixtures = [];
foreach (glob(PLATFORM_PATH . '/database/dev-schema.sql') ?: [] as $f) {
    preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`?([A-Za-z0-9_]+)`?/i', (string) file_get_contents($f), $m);
    foreach ($m[1] as $t) { $devFixtures[strtolower($t)] = true; }
}
$toolTables = ['schema_migrations' => true, 'sc_migration_ledger' => true];
$keywords = array_flip(['set', 'values', 'status', 'title', 'select', 'from', 'where', 'into', 'update', 'delete',
    'current_timestamp', 'now', 'null', 'default', 'on', 'duplicate', 'key', 'as', 'and', 'or', 'not', 'skip', 'locked',
    'tables', 'statistics', 'columns', 'views', 'events', 'schemata', 'table_constraints', 'referential_constraints',
    'key_column_usage', 'global_status', 'processlist', 'partitions', 'routines', 'triggers', 'engine', 'variables',
    'information_schema', 'mysql', 'performance_schema', 'sys', 'sqlite_master', 'dual', 'limit', 'offset', 'order', 'group', 'having',
    'in', 'the', 'still', 'legacy', 'page', 'message', 'seller_kyc', 'issue', 'feedback', 'reported']);

$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PLATFORM_PATH, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (!$f->isFile() || strtolower($f->getExtension()) !== 'php') { continue; }
    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen(PLATFORM_PATH) + 1));
    foreach (['storage/', 'vendor/', 'node_modules/', 'tmp/'] as $skip) { if (str_starts_with($rel, $skip)) { continue 2; } }
    if (!$includeTests && str_starts_with($rel, 'tests/')) { continue; }
    if ($rel === 'bin/db-php-consistency.php') { continue; }
    $files[] = [$rel, $f->getPathname()];
}
sort($files);

// schema 可选 + 表名；groups: 1=schema, 2=table
$pq = '(?:([A-Za-z_][A-Za-z0-9_]*)\\.)?(?:`([^`]+)`|([A-Za-z_][A-Za-z0-9_]*))';
$aliasRe = '/\b(?:FROM|JOIN|INTO)\s+' . $pq . '(?:\s+(?:AS\s+)?([A-Za-z_][A-Za-z0-9_]*))?/i';
$issues = [];
$checked = 0; $dynamic = 0;

function splitSql(string $txt): array {
    preg_match_all('/\b(SELECT|INSERT|REPLACE|UPDATE|DELETE)\b.*?;/is', $txt, $m);
    return $m[0];
}
function addIssue(array &$issues, string $kind, string $file, string $sql, string $detail): void {
    $issues[] = ['kind' => $kind, 'file' => $file, 'sql' => mb_substr(preg_replace('/\s+/', ' ', trim($sql)), 0, 200), 'detail' => $detail];
}

foreach ($files as [$rel, $path]) {
    $txt = (string) file_get_contents($path);
    if (!preg_match('/\b(SELECT|INSERT|UPDATE|DELETE|REPLACE)\b/i', $txt)) { continue; }
    foreach (splitSql($txt) as $rawSql) {
        if (preg_match('/\$[A-Za-z_]/', $rawSql)) { $dynamic++; continue; }
        $checked++;
        $sql = preg_replace('/:[A-Za-z_][A-Za-z0-9_]*/', '?', $rawSql) ?? $rawSql;

        $targets = [];
        $tableOf = static function (array $m): string {
            $name = ($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? '');
            return strtolower(trim((string) $name));
        };
        if (preg_match('/^\s*(?:INSERT|REPLACE)\s+INTO\s+' . $pq . '/i', $sql, $mm)) {
            $sc = strtolower((string) ($mm[1] ?? ''));
            if ($sc === '' || !isset($SYSTEM_SCHEMAS[$sc])) { $targets[$tableOf($mm)] = 'insert'; }
        } elseif (preg_match('/^\s*UPDATE\s+' . $pq . '/i', $sql, $mm)) {
            $sc = strtolower((string) ($mm[1] ?? ''));
            if ($sc === '' || !isset($SYSTEM_SCHEMAS[$sc])) { $targets[$tableOf($mm)] = 'update'; }
        } elseif (preg_match('/^\s*DELETE\s+FROM\s+' . $pq . '/i', $sql, $mm)) {
            $sc = strtolower((string) ($mm[1] ?? ''));
            if ($sc === '' || !isset($SYSTEM_SCHEMAS[$sc])) { $targets[$tableOf($mm)] = 'delete'; }
        }
        preg_match_all($aliasRe, $sql, $am, PREG_SET_ORDER);
        foreach ($am as $a) {
            $sc = strtolower((string) ($a[1] ?? ''));
            if ($sc !== '' && isset($SYSTEM_SCHEMAS[$sc])) { continue; }
            $t = strtolower(($a[2] ?? '') !== '' ? $a[2] : $a[3]);
            if (!isset($keywords[$t])) { $targets[$t] = $targets[$t] ?? 'read'; }
        }
        if ($targets === []) { continue; }
        foreach ($targets as $table => $op) {
            if (isset($keywords[$table])) { continue; }
            if (!in_array($table, $tables, true)) {
                if (isset($devFixtures[$table])) { addIssue($issues, 'dev_fixture_table', $rel, $sql, $table); }
                elseif (isset($toolTables[$table])) { addIssue($issues, 'tool_managed_table', $rel, $sql, $table); }
                elseif (isset($migrated[$table])) { addIssue($issues, 'table_missing_pending_migration', $rel, $sql, $table . '（' . implode(',', array_slice($migrated[$table], 0, 2)) . '）'); }
                elseif (isset($otherDb[$table])) { addIssue($issues, 'external_table_other_db', $rel, $sql, $table . '（' . implode(',', array_slice(array_keys($otherDb[$table]), 0, 3)) . '）'); }
                else { addIssue($issues, 'table_missing', $rel, $sql, $table); }
                continue;
            }
            $cols = $schema[$table];
            if ($op === 'insert' && preg_match('/INSERT\s+INTO\s+' . $pq . '\s*\(([^)]*)\)/i', $sql, $cm)) {
                foreach (explode(',', $cm[4]) as $c) {
                    $c = strtolower(trim(str_replace('`', '', trim($c))));
                    if ($c !== '' && !str_contains($c, '(') && !in_array($c, $cols, true)) {
                        addIssue($issues, 'insert_column_missing', $rel, $sql, $table . '.' . $c);
                    }
                }
            }
            if ($op === 'update' && preg_match('/^UPDATE\s+' . $pq . '\s+SET\s+(.*?)(?:\s+WHERE\s|$)/is', $sql, $um)) {
                preg_match_all('/([A-Za-z_][A-Za-z0-9_]*)\s*=(?!=)/', $um[3], $sm);
                foreach ($sm[1] as $c) {
                    $lc = strtolower($c);
                    if (!isset($keywords[$lc]) && !in_array($lc, $cols, true)) { addIssue($issues, 'update_column_missing', $rel, $sql, $table . '.' . $c); }
                }
            }
        }
    }
}

$errorKinds = ['table_missing', 'table_missing_pending_migration', 'insert_column_missing', 'update_column_missing'];
$counts = [];
$errors = 0;
foreach ($issues as $i) {
    $counts[$i['kind']] = ($counts[$i['kind']] ?? 0) + 1;
    if (in_array($i['kind'], $errorKinds, true)) { $errors++; }
}
arsort($counts);
$report = ['database' => $database, 'generated_at' => date('c'), 'files_scanned' => count($files),
    'sql_checked' => $checked, 'sql_dynamic_skipped' => $dynamic, 'tables_in_db' => count($tables),
    'error_count' => $errors, 'issue_counts' => $counts, 'issues' => $issues];
$dir = STORAGE_PATH . '/db-consistency';
if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
file_put_contents($dir . '/php-vs-db-' . $database . '.json', json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
$md = ['# PHP 代码 ↔ 数据库结构一致性报告（' . $database . '）', '', '- 生成：' . date('c'),
    '- 扫描 PHP 文件：' . count($files) . '，静态 SQL：' . $checked . '（动态跳过 ' . $dynamic . '）',
    '- 库内表数：' . count($tables), '- **错误数：' . $errors . '**', '', '## 分类统计', ''];
foreach ($counts as $k => $v) { $md[] = '- ' . $k . ': ' . $v; }
$md[] = '';
foreach ($issues as $i) { $md[] = '### [' . $i['kind'] . '] `' . $i['detail'] . '`'; $md[] = '- 文件：`' . $i['file'] . '`'; $md[] = '- SQL：`' . $i['sql'] . '`'; $md[] = ''; }
file_put_contents($dir . '/php-vs-db-' . $database . '.md', implode("\n", $md) . "\n");

if ($jsonOut) { echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL; exit(0); }
echo 'files=' . count($files) . ' sql=' . $checked . ' dynamic=' . $dynamic . ' issues=' . count($issues) . ' errors=' . $errors . PHP_EOL;
foreach ($counts as $k => $v) { echo '  ' . $k . ': ' . $v . PHP_EOL; }
echo 'report: ' . $dir . '/php-vs-db-' . $database . '.md' . PHP_EOL;
exit(0);

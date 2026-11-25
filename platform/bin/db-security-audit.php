<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

echo '数据库账号安全审计（只读）' . PHP_EOL . PHP_EOL;
$pdo = Database::pdo();
$rows = $pdo->query('SELECT user,host,plugin FROM mysql.user ORDER BY user,host')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$risky = 0;
foreach ($rows as $u) {
    if (in_array($u['user'], ['mysql.sys','mysql.session','mysql.infoschema'], true)) { continue; }
    $grants = $pdo->query("SHOW GRANTS FOR '" . str_replace("'", "''", $u['user']) . "'@'" . str_replace("'", "''", $u['host']) . "'")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $all = implode("\n", $grants);
    $flags = [];
    if (str_contains($all, 'SUPER')) { $flags[] = 'SUPER'; }
    if (str_contains($all, 'WITH GRANT OPTION')) { $flags[] = 'GRANT OPTION'; }
    if (str_contains($all, 'DROP')) { $flags[] = 'DROP'; }
    if (str_contains($all, 'FILE')) { $flags[] = 'FILE'; }
    if ($flags !== []) {
        $risky++;
        echo 'RISK  ' . $u['user'] . '@' . $u['host'] . '  ' . implode(', ', $flags) . PHP_EOL;
    } else {
        echo 'OK    ' . $u['user'] . '@' . $u['host'] . PHP_EOL;
    }
}
echo PHP_EOL . 'risky_accounts=' . $risky . PHP_EOL;
echo '建议：生产应用账号仅 SELECT/INSERT/UPDATE/DELETE；迁移账号单独授权；删除远程高权限账号。' . PHP_EOL;
echo '参考：platform/database/029_db_security_grants.sql' . PHP_EOL;

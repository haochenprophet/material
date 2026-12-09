<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rmw_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$src = (string) file_get_contents(PLATFORM_PATH . '/bin/rnd-mysql-window-report.php');
rmw_check('窗口预检聚合脚本存在', $src !== '');
rmw_check('覆盖四类预检', str_contains($src, 'rnd-excellence-healthcheck.php')
    && str_contains($src, 'db-pending-report.php')
    && str_contains($src, 'rnd-migration-safety.php')
    && str_contains($src, 'rnd-unique-preflight.php'));
rmw_check('只读：无写库/文件写入', preg_match('/->(?:exec|query)\(|new PDO|file_put_contents/i', $src) !== 1);
rmw_check('输出 ready/JSON', str_contains($src, "'ready' =>") && str_contains($src, '--json'));
rmw_check('无 DB 时 ready 必为 false', str_contains($src, "'db_configured' => \$dbConfigured")
    && str_contains($src, '$ready = $dbConfigured'));

echo PHP_EOL . 'rnd-mysql-window-report 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

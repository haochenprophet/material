<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

/** 真实 MySQL 下 healthcheck 索引不误报；无 DB 时 SKIP。 */
$pass = 0;
$fail = 0;
function rhm_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
if (!Database::configured()) {
    echo 'SKIP: 数据库未配置' . PHP_EOL;
    exit(0);
}
$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/rnd-excellence-healthcheck.php') . ' --json 2>&1';
$out = [];
$code = 0;
exec($cmd, $out, $code);
$result = json_decode(implode("\n", $out), true);
rhm_check('healthcheck 可执行', $code === 0 && is_array($result) && ($result['ok'] ?? false) === true);
rhm_check('无失败项', is_array($result) && (int) ($result['fail'] ?? 1) === 0, (string) ($result['fail'] ?? '?'));
$warns = 0;
foreach ((array) ($result['checks'] ?? []) as $check) {
    if (str_starts_with((string) $check, 'WARN')) {
        $warns++;
    }
}
rhm_check('MySQL 索引无误报 WARN', $warns === 0, 'warn=' . $warns);

echo PHP_EOL . 'rnd-excellence-healthcheck-mysql 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rf3_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/rnd-f3-status.php') . ' --json 2>&1';
$out = [];
$code = 0;
exec($cmd, $out, $code);
$result = json_decode(implode("\n", $out), true);
rf3_check('F3 状态可运行', $code === 0 && is_array($result) && ($result['ok'] ?? false) === true);
rf3_check('输出策略矩阵', is_array($result) && ($result['policy']['admin'] ?? '') === 'all'
    && ($result['policy']['finance'] ?? '') === 'all' && ($result['policy']['npi'] ?? '') === 'none');
rf3_check('无 DB 时成员表未就绪且 fail-closed', is_array($result) && ($result['members_table_ready'] ?? true) === false
    && ($result['fail_closed'] ?? false) === true);
rf3_check('签字记录默认 pending 且不算已签', is_array($result) && ($result['f3_signed'] ?? true) === false
    && ($result['f3_signoff']['pending'] ?? 0) === 4 && is_file(PLATFORM_PATH . '/docs/RND-F3-DECISIONS.json'));
rf3_check('签字决策明细可读', is_array($result) && count($result['decisions'] ?? []) === 4
    && ($result['decisions'][0]['id'] ?? '') !== '' && ($result['decisions'][0]['status'] ?? '') === 'pending');
$src = (string) file_get_contents(PLATFORM_PATH . '/bin/rnd-f3-status.php');
rf3_check('只读无写库/删除', preg_match('/->(?:exec|prepare)\(|INSERT|UPDATE|DELETE|DROP/i', $src) !== 1);

echo PHP_EOL . 'rnd-f3-status 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

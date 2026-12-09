<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function arm_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$pdo = new PDO('sqlite::memory:');
$repo = new PdoAuthRepository($pdo);
arm_check('rd 角色映射', $repo->mapRole('rd') === 'rd');
arm_check('rnd 别名映射', $repo->mapRole('rnd') === 'rd');
arm_check('npi 角色映射', $repo->mapRole('npi') === 'npi');
arm_check('既有角色不回归', $repo->mapRole('finance') === 'finance' && $repo->mapRole('seller_admin') === 'seller'
    && $repo->mapRole('unknown') === 'buyer');
$rbac = (string) file_get_contents(PLATFORM_PATH . '/app/Security/Rbac.php');
arm_check('rbac 定义 rd/npi', str_contains($rbac, "'rd'") && str_contains($rbac, "'npi'"));

echo PHP_EOL . 'auth-role-mapping 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

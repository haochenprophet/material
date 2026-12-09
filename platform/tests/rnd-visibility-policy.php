<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rvp_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
rvp_check('admin 全量', RndVisibilityPolicy::financeScope('admin') === 'all' && RndVisibilityPolicy::canExportFinance('admin'));
rvp_check('finance 全量只读', RndVisibilityPolicy::financeScope('finance') === 'all' && RndVisibilityPolicy::canExportFinance('finance'));
rvp_check('rd 无成员 fail-closed', RndVisibilityPolicy::financeScope('rd') === 'none'
    && RndVisibilityPolicy::canViewFinance('rd') === false);
rvp_check('rd 有成员 own', RndVisibilityPolicy::financeScope('rd', true) === 'own'
    && RndVisibilityPolicy::canViewFinance('rd', true) === true && RndVisibilityPolicy::canExportFinance('rd') === false);
rvp_check('npi 默认 none', RndVisibilityPolicy::financeScope('npi') === 'none');
rvp_check('buyer/seller/qc none', RndVisibilityPolicy::canViewFinance('buyer') === false
    && RndVisibilityPolicy::canViewFinance('seller') === false && RndVisibilityPolicy::canViewFinance('qc') === false);
$panel = (string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php');
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
rvp_check('矩阵面板使用策略', str_contains($panel, 'RndVisibilityPolicy::canViewAllFinance'));
rvp_check('周报导出使用策略', substr_count($router, 'RndVisibilityPolicy::canExportFinance') >= 2);

echo PHP_EOL . 'rnd-visibility-policy 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

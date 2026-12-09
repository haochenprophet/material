<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rma_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$dataSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Data/RndFunctionMatrixPageData.php');
$panelSrc = (string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php');
$routerSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');

rma_check('矩阵 data 支持可见性参数', str_contains($dataSrc, 'array $visibility = []')
    && str_contains($dataSrc, '$showFinance') && str_contains($dataSrc, '$enforceSecrecy'));
rma_check('矩阵财务不可见时清空行', str_contains($dataSrc, 'if (!$showFinance)')
    && str_contains($dataSrc, 'finance_restricted'));
rma_check('矩阵硬件按密级过滤', str_contains($dataSrc, 'RndExcellencePageData::canViewSecrecy'));
rma_check('面板财务仅全量角色可见', str_contains($panelSrc, 'RndVisibilityPolicy::canViewAllFinance')
    && str_contains($panelSrc, "'enforce_secrecy' => Auth::check()"));
rma_check('周报导出仅全量角色', substr_count($routerSrc, 'RndVisibilityPolicy::canExportFinance') >= 2
    && str_contains($routerSrc, "weeklyReport(['finance'"));
rma_check('导出不传审计明细', str_contains($routerSrc, "'audit' => false"));

echo PHP_EOL . 'rnd-matrix-authz 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

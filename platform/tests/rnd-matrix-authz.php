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
rma_check('次级数据函数接收可见性', str_contains($dataSrc, 'changeImpact(?int $programId, string $kind, int $id, string $toStatus, array $visibility = [])')
    && str_contains($dataSrc, 'functionFocus(?int $programId = null, array $visibility = [])')
    && str_contains($dataSrc, 'featureActions(?int $programId = null, array $visibility = [])')
    && str_contains($dataSrc, 'ownerSuggestions(?int $programId = null, array $visibility = [])'));
rma_check('重复/审计/财务缺口按可见程序过滤', substr_count($dataSrc, "in_array((int) (\$row['program_id'] ?? 0), \$visibleProgramIds, true)") >= 3
    && str_contains($dataSrc, "duplicateItems = array_values(array_filter")
    && str_contains($dataSrc, "if (!\$showAudit) {\n                    \$hardwareAuditRows = [];\n                    \$itemAuditRows = [];\n                    \$featureAuditRows = [];"));
rma_check('面板将可见性传给次级区块', substr_count($panelSrc, '$fmVisibility)') >= 4);
$pulseSrc = (string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-portfolio-pulse.php');
rma_check('驾驶舱按成员可见性加载/行动', str_contains($pulseSrc, 'memberProgramIdsForUser')
    && str_contains($pulseSrc, 'RndFunctionMatrixPageData::data(null, $rkVisibility)')
    && str_contains($pulseSrc, 'RndFunctionMatrixPageData::nextActions($rkVisibility)')
    && str_contains($dataSrc, 'public static function nextActions(array $visibility = [])'));

echo PHP_EOL . 'rnd-matrix-authz 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

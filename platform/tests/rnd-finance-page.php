<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rfp_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$rbac = (string) file_get_contents(PLATFORM_PATH . '/app/Security/Rbac.php');
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$page = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-finance.php');
$financePage = (string) file_get_contents(PLATFORM_PATH . '/views/pages/finance.php');
$dataSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Data/RndFunctionMatrixPageData.php');

rfp_check('finance 角色有 rnd.finance.view', str_contains($rbac, "'rnd.finance.view'"));
rfp_check('Router 注册 /rnd/finance', str_contains($router, "'/rnd/finance' => ['view' => 'rnd-finance'")
    && str_contains($router, "'permission' => 'rnd.finance.view'"));
rfp_check('页面只读财务可见性', str_contains($page, "'finance' => true")
    && str_contains($page, "'enforce_secrecy' => true") && str_contains($page, "'audit' => false"));
rfp_check('页面不渲染矩阵/硬件 payload', !str_contains($page, 'hardware_rows') && !str_contains($page, 'matrix'));
rfp_check('财务总览提供入口', str_contains($financePage, "Auth::can('rnd.finance.view')")
    && str_contains($financePage, '/rnd/finance'));
rfp_check('data 支持 finance opt-in', str_contains($dataSrc, '$showFinance'));
rfp_check('finance CSV 导出端点', str_contains($router, '/rnd/finance/report.csv')
    && str_contains($router, 'fputcsv') && str_contains($router, 'rnd.finance.view'));
rfp_check('页面提供 CSV 下载', str_contains($page, 'Download CSV') && str_contains($page, '/rnd/finance/report.csv'));
rfp_check('导出用途表单对齐 ExportGuard', str_contains($page, 'id="rnd-export-purpose"')
    && str_contains($page, 'name="purpose"') && str_contains($page, 'required'));
rfp_check('金额单位与面板/CSV 一致（不除 100）', !str_contains($page, '/ 100') && !str_contains($page, '$cents'));
rfp_check('CSV purpose 服务端必填', str_contains($router, 'purpose_required')
    && str_contains($router, "\$exportPurpose === ''"));
rfp_check('财务表 caption', substr_count($page, "'caption' =>") >= 2);
rfp_check('CSV 导出写 rnd_export 审计', str_contains($router, "RndExportAudit::log('csv'")
    && is_file(PLATFORM_PATH . '/app/RndExportAudit.php'));
rfp_check('CSV 文本列防公式注入', str_contains($router, 'CsvSafe::cell')
    && is_file(PLATFORM_PATH . '/app/CsvSafe.php'));

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/rnd/finance';
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_GET = [];
Auth::attempt('finance@demo', 'demo123');
ob_start();
try { CuiRouter::dispatch(); } catch (Throwable $e) { ob_end_clean(); echo 'THROW:' . $e->getMessage(); }
$financeHtml = (string) ob_get_clean();
preg_match('~<title>(.*?)</title>~s', $financeHtml, $titleMatch);
rfp_check('finance 渲染只读财务页', str_contains($financeHtml, 'R&amp;D Finance (read-only)') || str_contains($financeHtml, 'R&D Finance (read-only)'), ($titleMatch[1] ?? ''));

rfp_check('npi 无 rnd.finance.view 权限', Rbac::can('npi', 'rnd.finance.view') === false
    && Rbac::can('finance', 'rnd.finance.view') === true);


echo PHP_EOL . 'rnd-finance-page 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

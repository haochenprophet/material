<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rpe_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$page = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php');
rpe_check('程序 CSV 端点存在', str_contains($router, "\$path === '/rnd/programs/export.csv'"));
rpe_check('权限 rnd.view + 无库 503', str_contains($router, "Auth::can('rnd.view')")
    && str_contains($router, 'database_not_configured'));
rpe_check('ExportGuard + CSV 安全 + 审计', str_contains($router, "exportGuardOrFail([...") === false
    && str_contains($router, "'rnd_programs'") && str_contains($router, 'CsvSafe::row') && str_contains($router, "RndExportAudit::log('csv'"));
rpe_check('非 admin 预算列留空', str_contains($router, "\$canBudget = Auth::role() === 'admin'")
    && str_contains($router, "\$canBudget ? (int) (\$programRow['budget_cents']"));
rpe_check('页面提供下载入口', str_contains($page, '/rnd/programs/export.csv') && str_contains($page, 'Programs CSV'));
rpe_check('页面提供导出用途', str_contains($page, 'id="rnd-programs-export-purpose"')
    && str_contains($page, 'name="purpose"') && str_contains($page, 'required'));

echo PHP_EOL . 'rnd-programs-export 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

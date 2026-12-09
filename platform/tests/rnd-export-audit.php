<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rea_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$class = (string) file_get_contents(PLATFORM_PATH . '/app/RndExportAudit.php');
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
rea_check('导出审计类存在', $class !== '' && str_contains($class, "function log"));
rea_check('写 rnd_export 且容错', str_contains($class, "'rnd_export'") && str_contains($class, 'catch (Throwable'));
rea_check('无删除/写业务表', preg_match('/\b(DELETE|DROP|TRUNCATE|UPDATE)\b/i', $class) !== 1);
rea_check('财务 CSV 走统一审计', str_contains($router, "RndExportAudit::log('csv'"));
rea_check('周报 MD/JSON 走统一审计', str_contains($router, "RndExportAudit::log('md'")
    && str_contains($router, "RndExportAudit::log('json'"));
rea_check('无库时返回 false 不抛异常', @(function (): bool { return RndExportAudit::log('x'); })() === false);

$demandAction = (string) file_get_contents(PLATFORM_PATH . '/app/Domain/DemandCenterAction.php');
rea_check('需求行/导入错误导出审计', str_contains($demandAction, "'demand_lines'")
    && str_contains($demandAction, "'demand_import_errors'"));
rea_check('需求导出 GET 可达且跳过 POST CSRF', str_contains($router, "DemandCenterAction::handle(\$path, 'GET')")
    && str_contains($demandAction, 'public static function handle(string $path, string $method')
    && str_contains($demandAction, "if (\$method === 'POST')"));
$guard = ExportGuard::plan(['rows' => 100, 'columns' => ['id', 'amount'], 'purpose' => 'finance', 'role' => 'finance']);
rea_check('ExportGuard finance 允许常规导出', $guard['allowed'] === true);
$guardBlocked = ExportGuard::plan(['rows' => 10, 'columns' => ['id', 'password'], 'purpose' => 'x', 'role' => 'finance']);
rea_check('ExportGuard 敏感列阻断', $guardBlocked['allowed'] === false);
rea_check('财务 CSV 接线 ExportGuard', str_contains($router, 'ExportGuard::plan(')
    && str_contains($router, "'export_guard_blocked'"));
rea_check('导出守卫覆盖多端点', substr_count($router, 'exportGuardOrFail(') >= 5
    && str_contains($router, "private static function exportGuardOrFail"));
echo PHP_EOL . 'rnd-export-audit 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

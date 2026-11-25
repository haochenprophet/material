<?php
declare(strict_types=1);
// UI-only test: use demo auth so it does not depend on live DB auth/throttle state.
putenv('AUTH_SOURCE=demo');
putenv('CATALOG_SOURCE=demo');
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0; $fail = 0;
function admin_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
function admin_render(string $path): string
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_GET = [];
    ob_start();
    CuiRouter::dispatch();
    return (string) ob_get_clean();
}

echo '格物致知 admin UI tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
Auth::logout();
admin_check('管理员登录', Auth::attempt('admin@demo', 'demo123') && Auth::role() === 'admin');
$html = admin_render('/admin/orders');
admin_check('后台单一 h1', substr_count($html, '<h1') === 1);
admin_check('后台模块 tabs', str_contains($html, 'admin-tabs') && str_contains($html, '/admin/listings'));
admin_check('订单 KPI', str_contains($html, 'kpis') && str_contains($html, 'orders-table'));
admin_check('异常提示', str_contains($html, '异常订单'));
Auth::logout();
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

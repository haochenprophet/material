<?php
declare(strict_types=1);

/** 交易洞察权限与脱敏测试。 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL; }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY AUTOINCREMENT, order_no TEXT, status TEXT, total REAL, currency TEXT, buyer_org_id INTEGER, buyer_user_id INTEGER, created_at TEXT)');
$pdo->exec('CREATE TABLE sales_order_line (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, material_id INTEGER, qty REAL)');
$pdo->exec('CREATE TABLE material (id INTEGER PRIMARY KEY AUTOINCREMENT, part_number TEXT, name TEXT)');
$now = date('Y-m-d H:i:s');
$pdo->prepare('INSERT INTO sales_order (order_no,status,total,currency,buyer_org_id,buyer_user_id,created_at) VALUES (?,?,?,?,?,?,?)')->execute(['SO-20261201-123456', 'completed', 12800, 'CNY', 10, 1, $now]);
$pdo->prepare('INSERT INTO sales_order (order_no,status,total,currency,buyer_org_id,buyer_user_id,created_at) VALUES (?,?,?,?,?,?,?)')->execute(['SO-20261202-654321', 'paid', 68000, 'CNY', 10, 1, $now]);
$pdo->exec("INSERT INTO material (part_number,name) VALUES ('STM32F103C8T6','MCU')");
$pdo->exec('INSERT INTO sales_order_line (order_id,material_id,qty) VALUES (1,1,100)');
$pdo->exec('INSERT INTO sales_order_line (order_id,material_id,qty) VALUES (2,1,50)');

$service = new TradeInsightService($pdo);
$buyers = $service->activeBuyers(90);
$check('活跃买家聚合', (int) $buyers['buyers'] === 1 && (int) $buyers['orders'] === 2 && (int) $buyers['repeat_buyers'] === 1);
$deals = $service->recentDeals(10);
$check('最近成交脱敏', count($deals) === 2 && str_contains((string) $deals[0]['order_no'], '****') && !str_contains((string) $deals[0]['order_no'], '20261201'));
$check('金额区间脱敏', in_array($deals[0]['amount_band'], ['¥1–5 万', '¥5–20 万'], true));
$materials = $service->materialStats(10);
$check('近期物料聚合', count($materials) === 1 && (float) $materials[0]['qty'] === 150.0 && (int) $materials[0]['order_count'] === 2);
$check('单号与金额脱敏工具', TradeInsightService::maskOrderNo('SO-20261201-123456') === 'SO-202****3456' && TradeInsightService::amountBand(5000) === '< ¥1 万');

$check('源头工厂仅登录交易角色', Rbac::can('buyer', 'listing.view') && Rbac::can('seller', 'listing.view'));
$check('交易洞察仅财务/管理员', Rbac::can('finance', 'trade.insight.view') && Rbac::can('admin', 'trade.insight.view') && !Rbac::can('buyer', 'trade.insight.view') && !Rbac::can('seller', 'trade.insight.view'));
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$sources = (string) file_get_contents(PLATFORM_PATH . '/views/pages/sources.php');
$active = (string) file_get_contents(PLATFORM_PATH . '/views/pages/active-buyers.php');
$insights = (string) file_get_contents(PLATFORM_PATH . '/views/pages/trade-insights.php');
$home = (string) file_get_contents(PLATFORM_PATH . '/views/pages/home.php');
$check('三个入口路由有登录权限约束', str_contains($router, "'/sources'") && str_contains($router, "'/active-buyers'") && str_contains($router, "'/trade/insights'") && str_contains($router, "'permission' => 'trade.insight.view'"));
$check('页面有二次登录与权限校验', str_contains($sources, 'Auth::check()') && str_contains($sources, "Auth::can('listing.view')") && str_contains($active, 'Auth::can(\'trade.insight.view\')') && str_contains($insights, 'Auth::can(\'trade.insight.view\')'));
$check('页面有隐私边界提示', str_contains($sources, '不展示联系人') && str_contains($active, '不展示买家身份') && str_contains($insights, '不展示买卖双方身份'));
$check('首页三个信任指标可点击', str_contains($home, "Cui::url('/sources')") && str_contains($home, "Cui::url('/active-buyers')") && str_contains($home, "Cui::url('/trade/insights')") && str_contains($home, 'trust-link'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

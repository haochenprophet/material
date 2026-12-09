<?php
declare(strict_types=1);

/** 买卖双向角色 + 用户注册入口测试。 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL; }
};

$check('买家具备销售能力', Rbac::can('buyer', 'listing.create') && Rbac::can('buyer', 'listing.view') && Rbac::can('buyer', 'settlement.view'));
$check('卖家具备采购能力', Rbac::can('seller', 'quote.create') && Rbac::can('seller', 'bom.upload') && Rbac::can('seller', 'order.view'));
$check('买卖双向能力声明', Rbac::tradeCapabilities('buyer') === ['buy', 'sell'] && Rbac::tradeCapabilities('seller') === ['buy', 'sell']);
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$register = (string) file_get_contents(PLATFORM_PATH . '/views/pages/register.php');
$home = (string) file_get_contents(PLATFORM_PATH . '/views/pages/home.php');
$check('注册页和路由已注册', str_contains($router, "'/register'") && str_contains($router, '$path === \'/register\'') && str_contains($router, 'INSERT INTO `user`'));
$login = (string) file_get_contents(PLATFORM_PATH . '/views/pages/login.php');
$check('登录页提供注册入口', str_contains($login, "Cui::url('/register')") && str_contains($login, '注册账号'));
$check('注册页表达买卖双向', str_contains($register, '买卖双向') && str_contains($register, '买家可卖、卖家可买') && str_contains($register, "'name' => 'display_name'") && str_contains($register, "'name' => 'account'"));
$check('首页广告接入注册/入驻双 CTA', str_contains($home, "Cui::url('/register')") && str_contains($home, "Cui::url('/merchant')") && str_contains($home, '用户注册') && str_contains($home, '商家入驻'));
$buyerAccount = (string) file_get_contents(PLATFORM_PATH . '/views/pages/account.php');
$sellerWorkbench = (string) file_get_contents(PLATFORM_PATH . '/views/pages/seller-workbench.php');
$buyerOrders = (string) file_get_contents(PLATFORM_PATH . '/views/pages/buyer-orders.php');
$check('买家页面提供我要卖入口', str_contains($buyerAccount, "'我要卖'") && str_contains($buyerAccount, "'/seller'") && str_contains($buyerOrders, "'我要卖'"));
$check('卖家工作台提供我要买入口', str_contains($sellerWorkbench, "'我要买'") && str_contains($sellerWorkbench, "'/buyer/requirements'"));
$check('首页保留原底部汇总框', str_contains($home, "'class' => 'trust-card'") && str_contains($home, '120+'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

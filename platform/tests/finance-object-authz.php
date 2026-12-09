<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function foa_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$paymentRepo = (string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoPaymentIntentRepository.php');
$orderRepo = (string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoOrderLifecycleRepository.php');
$paymentService = (string) file_get_contents(PLATFORM_PATH . '/app/Domain/PaymentIntentService.php');
$orderService = (string) file_get_contents(PLATFORM_PATH . '/app/Domain/TradeOrderLifecycleService.php');

foa_check('结算/信用页面仅审批角色', substr_count($router, "'permission' => 'settlement.approve'") >= 2);
foa_check('结算 JSON/动作仅审批角色', substr_count($router, "settlement.approve") >= 4);
foa_check('买家 JSON 强制 buyer_id', str_contains($router, "\$_GET['buyer_id'] = \$actorBuyerId")
    && str_contains($router, "Auth::role() === 'buyer'"));
foa_check('支付 summary 按买家过滤', str_contains($paymentRepo, 'summary(?int $buyerId')
    && str_contains($paymentRepo, 'WHERE buyer_id=? GROUP BY status,channel')
    && str_contains($paymentService, 'summary(?int $buyerId'));
foa_check('订单 summary 按买家过滤', str_contains($orderRepo, 'summary(?int $buyerId')
    && str_contains($orderRepo, 'WHERE buyer_id=? GROUP BY status')
    && str_contains($orderService, 'summary(?int $buyerId'));
foa_check('Router 传递 actorBuyerId 到 summary', substr_count($router, 'safeSummary($actorBuyerId') >= 2);

echo PHP_EOL . 'finance-object-authz 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

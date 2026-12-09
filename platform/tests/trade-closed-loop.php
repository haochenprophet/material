<?php
declare(strict_types=1);

/** 交易闭环六阶段编排测试。 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL; }
};
$labels = static fn (array $stages): array => array_column($stages, 'label');
$states = static fn (array $stages): array => array_column($stages, 'state', 'key');

$pending = TradeClosedLoopService::stages('pending_payment');
$check('交易闭环包含六个阶段', count($pending) === 6 && $labels($pending) === ['交易达成', '物料追溯', '物流追踪', '品质检验', '交易关闭', '售后服务']);
$check('待支付时交易阶段为当前', ($states($pending)['deal'] ?? '') === 'current');
$paid = TradeClosedLoopService::stages('paid', [], true, false);
$paidStates = $states($paid);
$check('支付后交易完成、物料追溯当前', ($paidStates['deal'] ?? '') === 'done' && ($paidStates['material_trace'] ?? '') === 'done' && ($paidStates['logistics'] ?? '') === 'pending');
$shipped = TradeClosedLoopService::stages('shipped', [['status' => 'delivered']], true, false);
$shippedStates = $states($shipped);
$check('签收后物流完成，交易关闭推进', ($shippedStates['logistics'] ?? '') === 'done' && ($shippedStates['quality'] ?? '') === 'done');
$completed = TradeClosedLoopService::stages('completed', [['status' => 'delivered']], true, false);
$check('完成后交易关闭完成', ($states($completed)['close'] ?? '') === 'done');
$after = TradeClosedLoopService::stages('completed', [['status' => 'delivered']], true, true);
$check('售后中可标记售后阶段', ($states($after)['aftersales'] ?? '') === 'current');
$check('下一动作与订单状态一致', TradeClosedLoopService::nextAction('pending_payment')['key'] === 'pay' && TradeClosedLoopService::nextAction('paid')['key'] === 'ship' && TradeClosedLoopService::nextAction('shipped')['key'] === 'receive' && TradeClosedLoopService::nextAction('received')['key'] === 'settle');

$page = (string) file_get_contents(PLATFORM_PATH . '/views/pages/order.php');
$check('订单详情接入交易闭环面板', str_contains($page, 'TradeClosedLoopService::stages') && str_contains($page, '交易闭环') && str_contains($page, '物料追溯') && str_contains($page, '物流追踪') && str_contains($page, '品质检验') && str_contains($page, '交易关闭') && str_contains($page, '售后服务'));
$check('交易闭环提供阶段深链', str_contains($page, '/trace?order_no=') && str_contains($page, '/quality/analytics?order_no=') && str_contains($page, '/buyer/after-sales?order_no=') && str_contains($page, 'id="shipment"') && str_contains($page, "str_starts_with((string) \$href, '#')"));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

<?php
declare(strict_types=1);

/**
 * 履约 / 售后 / RMA domain tests（无框架依赖、不连数据库）。
 * 用法：php material/platform/tests/after-sales-service.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$failures = [];

function as_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail, $failures;
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
        return;
    }
    $fail++;
    $failures[] = $label . ($detail !== '' ? '：' . $detail : '');
    echo '  FAIL  ' . $label . ($detail !== '' ? '（' . $detail . '）' : '') . PHP_EOL;
}

function as_near(float $expected, float $actual, float $eps = 1.0e-6): bool
{
    return abs($expected - $actual) <= $eps;
}

function as_same(string $label, mixed $expected, mixed $actual): void
{
    as_check(
        $label,
        $expected === $actual,
        'expected=' . var_export($expected, true) . ' actual=' . var_export($actual, true)
    );
}

function as_throws(string $label, callable $fn, string $expectedClass = InvalidArgumentException::class): void
{
    try {
        $fn();
        as_check($label, false, '未抛异常，期望 ' . $expectedClass);
    } catch (Throwable $e) {
        as_check(
            $label,
            $e instanceof $expectedClass,
            '实际 ' . get_class($e) . ': ' . $e->getMessage()
        );
    }
}

/** @param array<int, array<string, mixed>> $rejections */
function as_codes(array $rejections): array
{
    return array_map(static fn (array $row): string => (string) ($row['code'] ?? ''), $rejections);
}

/** @param array<string, mixed> $result */
function as_has_code(array $result, string $code): bool
{
    return in_array($code, as_codes((array) ($result['rejections'] ?? [])), true);
}

/** @param array<string, mixed> $advice */
function as_recommendation_codes(array $advice): array
{
    return array_map(
        static fn (array $row): string => (string) ($row['code'] ?? ''),
        (array) ($advice['recommendations'] ?? [])
    );
}

/** @return array<string, mixed> */
function as_order(string $orderId = 'SO-1001', array $overrides = []): array
{
    $base = [
        'order_id' => $orderId,
        'status' => 'completed',
        'buyer_id' => 'BUY-01',
        'seller_id' => 'SELL-01',
        'currency' => 'CNY',
        'delivered_at' => '2026-11-20 10:00:00',
        'paid_at' => '2026-11-18 10:00:00',
        'completed_at' => '2026-11-21 10:00:00',
        'created_at' => '2026-11-17 09:00:00',
        'paid_amount' => 562.00,
        'shipping' => 12.00,
        'warehouse_id' => 'WH-SH-01',
        'items' => [
            ['sku' => 'MAT-A', 'name' => '物料A', 'quantity' => 3, 'unit_price' => 100.00],
            ['sku' => 'MAT-B', 'name' => '物料B', 'quantity' => 1, 'unit_price' => 250.00],
        ],
    ];
    return array_replace($base, $overrides);
}

$now = '2026-11-25 12:00:00';

echo '履约 / 售后 / RMA tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------------------
echo '[1/9] 类型、状态机与配置契约' . PHP_EOL;
as_same('售后类型 4 类', 4, count(AfterSalesService::types()));
as_same('类型标签', '换货/补发', AfterSalesService::typeLabels()[AfterSalesService::TYPE_EXCHANGE]);
as_check(
    '7 个 RMA 状态顺序固定',
    AfterSalesService::statuses() === ['requested', 'approved', 'rejected', 'received', 'inspected', 'resolved', 'closed'],
    json_encode(AfterSalesService::statuses())
);
as_check(
    '仅 closed 是终态',
    AfterSalesService::isTerminal('closed')
        && !AfterSalesService::isTerminal('resolved')
        && !AfterSalesService::isTerminal('rejected')
);
as_check(
    'requested 允许 approved / rejected',
    AfterSalesService::allowedTransitions('requested') === ['approved', 'rejected']
        && AfterSalesService::canTransition('requested', 'rejected')
        && !AfterSalesService::canTransition('requested', 'received')
);
as_check(
    '跳级 / 回退不可用',
    !AfterSalesService::canTransition('approved', 'inspected')
        && !AfterSalesService::canTransition('received', 'requested')
        && !AfterSalesService::canTransition('closed', 'approved')
);
as_check(
    '按类型限定解决方式',
    AfterSalesService::resolutions('return') === ['refund']
        && AfterSalesService::resolutions('exchange') === ['replacement']
        && AfterSalesService::resolutions('repair') === ['repaired', 'refund']
);
as_throws('非法重上架费率拒绝', static fn (): AfterSalesService => new AfterSalesService(['restocking_fee_rate' => 1.5]));
as_throws('非法时间窗拒绝', static fn (): AfterSalesService => new AfterSalesService(['windows' => ['return' => 0]]));
as_throws('非法风险比例拒绝', static fn (): AfterSalesService => new AfterSalesService(['risk_ratio' => 2.0]));

// ---------------------------------------------------------------------------
echo '[2/9] 资格通过 / 纯校验 / 预估金额' . PHP_EOL;
$svc2 = new AfterSalesService(['now' => $now]);
$order2 = as_order('SO-1001');
$result2 = $svc2->submit([
    'order' => $order2,
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 2]],
    'reason_code' => 'no_longer_needed',
    'note' => '买错型号',
]);
as_check('申请受理并生成 RMA', $result2['accepted'] === true && $result2['rma_no'] === 'RMA-20261125-0001');
as_same('初始状态 requested', 'requested', $result2['rma']['status'] ?? null);
as_same('申请数量与金额', 2, $result2['rma']['items'][0]['quantity'] ?? null);
as_near(200.00, (float) ($result2['rma']['gross_amount'] ?? 0));
as_check(
    '时间窗按 delivered_at 计算',
    ($result2['rma']['window']['basis'] ?? '') === 'delivered_at'
        && ($result2['rma']['window']['deadline_at'] ?? '') === '2026-11-27T10:00:00+08:00',
    json_encode($result2['rma']['window'] ?? [], JSON_UNESCAPED_UNICODE)
);
as_check(
    '买家责任预估折旧与上架费',
    as_near(5.00, (float) $result2['quote']['depreciation_amount'])
        && as_near(20.00, (float) $result2['quote']['restocking_fee'])
        && as_near(175.00, (float) $result2['quote']['refund_amount']),
    json_encode($result2['quote'], JSON_UNESCAPED_UNICODE)
);
$evaluation2 = $svc2->evaluate($order2, [
    'type' => 'return',
    'items' => [['sku' => 'MAT-B', 'quantity' => 1]],
    'reason_code' => 'damaged',
]);
as_check(
    'evaluate 纯校验结构完整',
    $evaluation2['eligible'] === true
        && count($evaluation2['checks']) === 3
        && $evaluation2['rejections'] === []
        && $evaluation2['buyer_fault'] === false
        && $evaluation2['items'][0]['sku'] === 'MAT-B',
    json_encode($evaluation2['checks'], JSON_UNESCAPED_UNICODE)
);
as_same('evaluate 不创建售后单', 1, $svc2->count());
as_throws(
    '未知售后类型拒绝',
    static fn (): array => $svc2->submit([
        'order' => as_order('SO-1002'),
        'type' => 'exchange_return',
        'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    ])
);

// ---------------------------------------------------------------------------
echo '[3/9] 时间窗与订单状态拒绝' . PHP_EOL;
$svc3 = new AfterSalesService(['now' => $now]);
$expired3 = $svc3->submit([
    'order' => as_order('SO-3001', ['delivered_at' => '2026-11-10 10:00:00']),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'defective',
]);
as_check(
    '超过退货时间窗拒绝',
    $expired3['accepted'] === false
        && as_has_code($expired3, 'RETURN_WINDOW_EXPIRED')
        && $expired3['rma'] === null
        && ($expired3['evaluation']['window']['expired'] ?? false) === true,
    json_encode($expired3['rejections'], JSON_UNESCAPED_UNICODE)
);
$exchange3 = $svc3->submit([
    'order' => as_order('SO-3002', ['delivered_at' => '2026-11-12 10:00:00']),
    'type' => 'exchange',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'damaged',
]);
as_check(
    '换货 15 天窗口比退货更宽',
    $exchange3['accepted'] === true
        && ($exchange3['rma']['window']['days'] ?? 0) === 15
        && ($exchange3['rma']['window']['basis'] ?? '') === 'delivered_at'
);
$pending3 = $svc3->submit([
    'order' => as_order('SO-3003', ['status' => 'pending_payment']),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'defective',
]);
as_check('未支付订单不可退货', $pending3['accepted'] === false && as_has_code($pending3, 'ORDER_STATUS_NOT_ELIGIBLE'));
$shipped3 = $svc3->submit([
    'order' => as_order('SO-3004', ['status' => 'shipped']),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'damaged',
]);
as_check('未收货订单不可退货', $shipped3['accepted'] === false && as_has_code($shipped3, 'ORDER_STATUS_NOT_ELIGIBLE'));
$refund3 = $svc3->submit([
    'order' => as_order('SO-3005', [
        'status' => 'paid',
        'delivered_at' => '',
        'completed_at' => '',
        'paid_at' => '2026-11-24 09:00:00',
    ]),
    'type' => 'refund',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'wrong_item',
]);
as_check(
    '仅退款允许已支付未收货 + 按 paid_at 起算',
    $refund3['accepted'] === true
        && ($refund3['rma']['window']['basis'] ?? '') === 'paid_at'
        && ($refund3['rma']['requires_return'] ?? true) === false
);
$noTime3 = $svc3->submit([
    'order' => as_order('SO-3006', [
        'delivered_at' => '',
        'completed_at' => '',
        'paid_at' => '',
        'created_at' => '',
    ]),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'defective',
]);
as_check('缺少时间基准拒绝', $noTime3['accepted'] === false && as_has_code($noTime3, 'WINDOW_BASIS_MISSING'));

// ---------------------------------------------------------------------------
echo '[4/9] 数量、明细与额度释放' . PHP_EOL;
$svc4 = new AfterSalesService(['now' => $now]);
$order4 = as_order('SO-2001');
$first4 = $svc4->submit([
    'order' => $order4,
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'defective',
]);
as_check('首笔退货占用额度', $first4['accepted'] === true);
$remaining4 = $svc4->submit([
    'order' => $order4,
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 3]],
    'reason_code' => 'defective',
]);
as_check(
    '超过剩余可售后数量拒绝',
    $remaining4['accepted'] === false && as_has_code($remaining4, 'QUANTITY_EXCEEDS_REMAINING'),
    json_encode($remaining4['rejections'], JSON_UNESCAPED_UNICODE)
);
$overPurchased4 = $svc4->submit([
    'order' => $order4,
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 5]],
    'reason_code' => 'defective',
]);
as_check('超过订单购买量拒绝', $overPurchased4['accepted'] === false && as_has_code($overPurchased4, 'QUANTITY_EXCEEDS_PURCHASED'));
$unknownSku4 = $svc4->submit([
    'order' => $order4,
    'type' => 'return',
    'items' => [['sku' => 'MAT-Z', 'quantity' => 1]],
    'reason_code' => 'defective',
]);
as_check('非订单物料拒绝', $unknownSku4['accepted'] === false && as_has_code($unknownSku4, 'ITEM_NOT_IN_ORDER'));
$zeroQty4 = $svc4->submit([
    'order' => $order4,
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 0]],
    'reason_code' => 'defective',
]);
as_check('数量为 0 拒绝', $zeroQty4['accepted'] === false && as_has_code($zeroQty4, 'ITEM_QUANTITY_INVALID'));
$emptyItems4 = $svc4->submit([
    'order' => $order4,
    'type' => 'return',
    'items' => [],
    'reason_code' => 'defective',
]);
as_check('空明细拒绝', $emptyItems4['accepted'] === false && as_has_code($emptyItems4, 'ITEMS_REQUIRED'));
as_same('被拒绝申请不落库', 1, $svc4->count());

$svc4->reject((string) $first4['rma_no'], ['reason_code' => 'NO_FAULT']);
$released4 = $svc4->submit([
    'order' => $order4,
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 3]],
    'reason_code' => 'defective',
]);
as_check('被拒绝的申请释放额度', $released4['accepted'] === true);
$merged4 = $svc4->submit([
    'order' => as_order('SO-2002'),
    'type' => 'return',
    'items' => [
        ['sku' => 'MAT-A', 'quantity' => 2],
        ['sku' => 'MAT-A', 'quantity' => 1],
    ],
    'reason_code' => 'defective',
]);
as_check(
    '重复 sku 合并数量',
    $merged4['accepted'] === true
        && count($merged4['rma']['items']) === 1
        && $merged4['rma']['items'][0]['quantity'] === 3
);

// ---------------------------------------------------------------------------
echo '[5/9] RMA 正常链路 / 拒绝 / 非法流转' . PHP_EOL;
$svc5 = new AfterSalesService(['now' => $now]);
$created5 = $svc5->submit([
    'order' => as_order('SO-3001'),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'defective',
]);
$no5 = (string) $created5['rma_no'];
$approved5 = $svc5->approve($no5);
as_check(
    'requested → approved',
    $approved5['status'] === 'approved'
        && $approved5['decision'] === 'approved'
        && $approved5['approved_at'] !== null
);
$received5 = $svc5->receive($no5);
as_check(
    'approved → received（默认全量收货）',
    $received5['status'] === 'received'
        && ($received5['receipt']['items'][0]['quantity'] ?? 0) === 1
);
$inspected5 = $svc5->inspect($no5, ['result' => 'failed', 'disposition' => 'quarantine', 'fault' => 'merchant']);
as_check(
    'received → inspected（质检结论）',
    $inspected5['status'] === 'inspected'
        && ($inspected5['inspection']['result'] ?? '') === 'failed'
        && ($inspected5['inspection']['disposition'] ?? '') === 'quarantine'
);
$resolved5 = $svc5->resolve($no5, ['resolution' => 'refund']);
as_check(
    'inspected → resolved（质量问题全额退款）',
    $resolved5['status'] === 'resolved'
        && as_near(100.00, (float) ($resolved5['refund']['refund_amount'] ?? -1))
        && as_near(100.00, (float) ($resolved5['refund_amount'] ?? -1))
);
$closed5 = $svc5->close($no5);
as_check(
    'resolved → closed 且终止',
    $closed5['status'] === 'closed'
        && $closed5['closed_at'] !== null
        && AfterSalesService::isTerminal($closed5['status'])
        && count($closed5['history']) === 6
);
as_throws('关闭后拒绝再次流转', static fn (): array => $svc5->close($no5), DomainException::class);
as_throws('未知售后单拒绝', static fn (): array => $svc5->approve('RMA-NOPE-0001'), DomainException::class);

$skip5 = $svc5->submit([
    'order' => as_order('SO-3002'),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'damaged',
]);
$skipNo5 = (string) $skip5['rma_no'];
as_throws('跳级 requested → received 拒绝', static fn (): array => $svc5->receive($skipNo5), DomainException::class);
as_throws(
    '非法解决方式拒绝',
    static function () use ($svc5, $skipNo5): void {
        $svc5->approve($skipNo5);
        $svc5->receive($skipNo5);
        $svc5->inspect($skipNo5, ['result' => 'passed', 'disposition' => 'restock']);
        $svc5->resolve($skipNo5, ['resolution' => 'replacement']);
    },
    InvalidArgumentException::class
);
as_throws(
    '未知状态目标拒绝',
    static fn (): array => $svc5->transition($skipNo5, 'shipped'),
    InvalidArgumentException::class
);
as_throws(
    '收货数量超过申请数量拒绝',
    static function () use ($svc5, $skipNo5): void {
        $svc5->resolve($skipNo5, ['resolution' => 'refund']);
        $svc5->close($skipNo5);
        $next = $svc5->submit([
            'order' => as_order('SO-3003'),
            'type' => 'return',
            'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
            'reason_code' => 'damaged',
        ]);
        $svc5->approve((string) $next['rma_no']);
        $svc5->receive((string) $next['rma_no'], [
            'received_items' => [['sku' => 'MAT-A', 'quantity' => 9]],
        ]);
    },
    InvalidArgumentException::class
);
as_throws(
    '非法质检处置拒绝',
    static function () use ($svc5): void {
        $next = $svc5->submit([
            'order' => as_order('SO-3004'),
            'type' => 'return',
            'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
            'reason_code' => 'damaged',
        ]);
        $no = (string) $next['rma_no'];
        $svc5->approve($no);
        $svc5->receive($no);
        $svc5->inspect($no, ['result' => 'passed', 'disposition' => 'burn']);
    },
    InvalidArgumentException::class
);

$reject5 = $svc5->submit([
    'order' => as_order('SO-3005'),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'other',
]);
$rejectNo5 = (string) $reject5['rma_no'];
as_throws('拒绝必须提供原因', static fn (): array => $svc5->reject($rejectNo5), InvalidArgumentException::class);
$rejected5 = $svc5->reject($rejectNo5, ['reason_code' => 'OUT_OF_POLICY', 'note' => '不符合售后政策']);
as_check(
    'requested → rejected → closed',
    $rejected5['status'] === 'rejected'
        && ($rejected5['rejection']['reason_code'] ?? '') === 'OUT_OF_POLICY'
        && $svc5->close($rejectNo5)['status'] === 'closed'
);

// ---------------------------------------------------------------------------
echo '[6/9] 退款金额 / 折旧 / 重上架费' . PHP_EOL;
$svc6 = new AfterSalesService(['now' => $now]);
$defect6 = $svc6->quote([
    'type' => 'return',
    'reason_code' => 'defective',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1, 'unit_price' => 100.00]],
    'delivered_at' => '2026-11-05 12:00:00',
    'requested_at' => '2026-11-20 12:00:00',
]);
as_check(
    '质量问题无折旧 / 无上架费',
    as_near(100.00, (float) $defect6['refund_amount'])
        && as_near(0.00, (float) $defect6['depreciation_amount'])
        && as_near(0.00, (float) $defect6['restocking_fee'])
);

$buyer6 = $svc6->quote([
    'type' => 'return',
    'reason_code' => 'no_longer_needed',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1, 'unit_price' => 100.00]],
    'delivered_at' => '2026-11-05 12:00:00',
    'requested_at' => '2026-11-20 12:00:00',
]);
as_check(
    '买家责任 15 天折旧 + 10% 上架费',
    $buyer6['depreciation_days'] === 15
        && as_near(0.075, (float) $buyer6['depreciation_rate'])
        && as_near(7.50, (float) $buyer6['depreciation_amount'])
        && as_near(10.00, (float) $buyer6['restocking_fee'])
        && as_near(82.50, (float) $buyer6['refund_amount'])
);

$cap6 = $svc6->quote([
    'type' => 'return',
    'reason_code' => 'size_mismatch',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1, 'unit_price' => 100.00]],
    'delivered_at' => '2026-07-01 12:00:00',
    'requested_at' => '2026-11-25 12:00:00',
]);
as_check(
    '折旧率封顶 30%',
    $cap6['depreciation_days'] === 147
        && as_near(0.30, (float) $cap6['depreciation_rate'])
        && as_near(30.00, (float) $cap6['depreciation_amount'])
        && as_near(60.00, (float) $cap6['refund_amount'])
);

$paid6 = $svc6->quote([
    'type' => 'refund',
    'reason_code' => 'no_longer_needed',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1, 'unit_price' => 100.00]],
    'delivered_at' => '2026-11-01 12:00:00',
    'requested_at' => '2026-11-25 12:00:00',
    'paid_amount' => 80.00,
]);
as_check(
    '退款不超过实付金额',
    as_near(80.00, (float) $paid6['refund_amount'])
        && $paid6['refund_capped_by_paid'] === true
        && as_near(80.00, (float) $paid6['paid_amount'])
);

$round6 = $svc6->quote([
    'type' => 'return',
    'reason_code' => 'no_longer_needed',
    'items' => [['sku' => 'MAT-C', 'quantity' => 3, 'unit_price' => 19.99]],
    'delivered_at' => '2026-11-15 12:00:00',
    'requested_at' => '2026-11-25 12:00:00',
]);
as_check(
    '金额按分四舍五入',
    as_near(59.97, (float) $round6['gross_amount'])
        && as_near(3.00, (float) $round6['depreciation_amount'])
        && as_near(6.00, (float) $round6['restocking_fee'])
        && as_near(50.97, (float) $round6['refund_amount'])
);

$svcShipping6 = new AfterSalesService(['now' => $now, 'deduct_shipping' => true]);
$shipping6 = $svcShipping6->quote([
    'type' => 'return',
    'reason_code' => 'no_longer_needed',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1, 'unit_price' => 100.00]],
    'delivered_at' => '2026-11-20 12:00:00',
    'requested_at' => '2026-11-20 12:00:00',
    'shipping_paid' => 12.00,
]);
as_check(
    '可配置运费扣减',
    as_near(12.00, (float) $shipping6['shipping_deduction'])
        && as_near(78.00, (float) $shipping6['refund_amount'])
);

$svcFloor6 = new AfterSalesService(['now' => $now, 'restocking_fee_rate' => 0.8]);
$floor6 = $svcFloor6->quote([
    'type' => 'return',
    'reason_code' => 'no_longer_needed',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1, 'unit_price' => 5.00]],
    'delivered_at' => '2026-07-01 12:00:00',
    'requested_at' => '2026-11-25 12:00:00',
]);
as_check('退款金额下限为 0', as_near(0.00, (float) $floor6['refund_amount']));

$exchange6 = $svc6->quote([
    'type' => 'exchange',
    'reason_code' => 'damaged',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1, 'unit_price' => 100.00]],
    'delivered_at' => '2026-11-20 12:00:00',
    'requested_at' => '2026-11-25 12:00:00',
]);
as_check(
    '换货不产生现金退款',
    $exchange6['refund_applicable'] === false
        && as_near(0.00, (float) $exchange6['refund_amount'])
        && as_near(100.00, (float) $exchange6['gross_amount'])
);

$refundNoReturn6 = $svc6->quote([
    'type' => 'refund',
    'reason_code' => 'no_longer_needed',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1, 'unit_price' => 100.00]],
    'delivered_at' => '2026-11-01 12:00:00',
    'requested_at' => '2026-11-25 12:00:00',
]);
as_check(
    '仅退款不寄回则无折旧 / 无上架费',
    $refundNoReturn6['requires_return'] === false
        && as_near(100.00, (float) $refundNoReturn6['refund_amount'])
        && as_near(0.00, (float) $refundNoReturn6['depreciation_amount'])
);

as_throws(
    '计价缺少单价拒绝',
    static fn (): array => $svc6->quote([
        'type' => 'return',
        'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    ])
);

// ---------------------------------------------------------------------------
echo '[7/9] 换货 / 补发与库存建议（只建议不执行）' . PHP_EOL;
$svc7 = new AfterSalesService(['now' => $now]);
$exchange7 = $svc7->submit([
    'order' => as_order('SO-4001'),
    'type' => 'exchange',
    'items' => [['sku' => 'MAT-A', 'quantity' => 2]],
    'reason_code' => 'damaged',
]);
$no7 = (string) $exchange7['rma_no'];
$svc7->approve($no7);
$svc7->receive($no7);
$svc7->inspect($no7, ['result' => 'passed', 'disposition' => 'restock']);
$svc7->resolve($no7, ['resolution' => 'replacement']);
$advice7 = $svc7->inventoryAdvice($no7);
$movementKinds7 = array_map(
    static fn (array $row): string => $row['kind'] . ':' . $row['purpose'],
    $advice7['movements']
);
as_check(
    '换货建议：逆向收货 + 换货出库',
    $advice7['dry_run'] === true
        && $advice7['executed'] === false
        && in_array('inbound:customer_return', $movementKinds7, true)
        && in_array('outbound:replacement', $movementKinds7, true)
        && ($advice7['movements'][0]['stock_target'] ?? '') === 'available',
    json_encode($movementKinds7)
);
as_check(
    '库存建议声明由库存域执行',
    in_array('EXECUTE_IN_INVENTORY_TRANSACTION', as_recommendation_codes($advice7), true)
        && in_array('CREATE_REPLACEMENT_SHIPMENT', as_recommendation_codes($advice7), true)
        && $advice7['inventory_rows_used'] === 0
);
$transfer7 = $svc7->inventoryAdvice($no7, [
    ['sku' => 'MAT-A', 'warehouse_id' => 'WH-SH-01', 'quantity' => 1],
    ['sku' => 'MAT-A', 'warehouse_id' => 'WH-HZ-01', 'quantity' => 5],
]);
as_check(
    '目标仓不足建议仓间调拨',
    $transfer7['shortages'] === []
        && count($transfer7['transfer_suggestions']) === 1
        && $transfer7['transfer_suggestions'][0]['from_warehouse'] === 'WH-HZ-01'
        && as_near(1.0, (float) $transfer7['transfer_suggestions'][0]['quantity'])
        && in_array('CREATE_WAREHOUSE_TRANSFER', as_recommendation_codes($transfer7), true),
    json_encode($transfer7['transfer_suggestions'], JSON_UNESCAPED_UNICODE)
);
$shortage7 = $svc7->inventoryAdvice($no7, [['sku' => 'MAT-A', 'warehouse_id' => 'WH-SH-01', 'quantity' => 1]]);
as_check(
    '总库存不足输出缺口与采购建议',
    count($shortage7['shortages']) === 1
        && as_near(1.0, (float) $shortage7['shortages'][0]['shortage'])
        && in_array('CREATE_PURCHASE_ORDER', as_recommendation_codes($shortage7), true),
    json_encode($shortage7['shortages'], JSON_UNESCAPED_UNICODE)
);
$quarantine7 = $svc7->inventoryAdvice($no7, [], ['disposition' => 'quarantine']);
as_check(
    '可覆盖质检处置为隔离',
    $quarantine7['disposition'] === 'quarantine'
        && $quarantine7['movements'][0]['stock_target'] === 'quarantine'
);

$reship7 = $svc7->submit([
    'order' => as_order('SO-4002'),
    'type' => 'exchange',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'missing_parts',
    'reship' => true,
]);
$noReship7 = (string) $reship7['rma_no'];
$reshipAdvice7 = $svc7->inventoryAdvice($noReship7);
$reshipKinds7 = array_map(
    static fn (array $row): string => $row['kind'] . ':' . $row['purpose'],
    $reshipAdvice7['movements']
);
as_check(
    '补发不要求寄回且只做出库建议',
    ($reship7['rma']['requires_return'] ?? true) === false
        && in_array('outbound:reship', $reshipKinds7, true)
        && !in_array('inbound:customer_return', $reshipKinds7, true)
        && $reshipAdvice7['mode'] === 'reship',
    json_encode($reshipKinds7)
);
$refund7 = $svc7->submit([
    'order' => as_order('SO-4003'),
    'type' => 'refund',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'wrong_item',
]);
$refundAdvice7 = $svc7->inventoryAdvice((string) $refund7['rma_no']);
as_check(
    '仅退款无库存动作',
    $refundAdvice7['movements'] === []
        && in_array('NO_INVENTORY_MOVEMENT', as_recommendation_codes($refundAdvice7), true)
);

// ---------------------------------------------------------------------------
echo '[8/9] SLA / 超时 / 关闭考核' . PHP_EOL;
$svc8 = new AfterSalesService(['now' => $now]);
$onTrack8 = $svc8->submit([
    'order' => as_order('SO-5001'),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'defective',
    'requested_at' => '2026-11-24 20:00:00',
]);
$onTrackNo8 = (string) $onTrack8['rma_no'];
$onTrackSla8 = $svc8->sla($onTrackNo8);
as_check(
    'SLA on_track 与剩余分钟',
    $onTrackSla8['sla_status'] === 'on_track'
        && $onTrackSla8['is_overdue'] === false
        && $onTrackSla8['remaining_minutes'] === 480
        && $onTrackSla8['due_at'] === '2026-11-25T20:00:00+08:00',
    json_encode($onTrackSla8, JSON_UNESCAPED_UNICODE)
);
$atRisk8 = $svc8->submit([
    'order' => as_order('SO-5002'),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'defective',
    'requested_at' => '2026-11-24 16:00:00',
]);
$atRiskNo8 = (string) $atRisk8['rma_no'];
as_check(
    'SLA at_risk 风险窗',
    $svc8->sla($atRiskNo8)['sla_status'] === 'at_risk'
        && $svc8->sla($atRiskNo8)['is_overdue'] === false
);
$breached8 = $svc8->submit([
    'order' => as_order('SO-5003'),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'defective',
    'requested_at' => '2026-11-23 00:00:00',
]);
$breachedNo8 = (string) $breached8['rma_no'];
$breachedSla8 = $svc8->sla($breachedNo8);
as_check(
    'SLA 超时判定 breached',
    $breachedSla8['sla_status'] === 'breached'
        && $breachedSla8['is_overdue'] === true
        && $breachedSla8['overdue_minutes'] === 2160
        && $breachedSla8['delay_minutes'] === 2160,
    json_encode($breachedSla8, JSON_UNESCAPED_UNICODE)
);
$overdue8 = $svc8->overdue();
as_check(
    'overdue 只列未关闭超时单',
    $overdue8['count'] === 1
        && $overdue8['items'][0]['rma_no'] === $breachedNo8,
    json_encode($overdue8['items'], JSON_UNESCAPED_UNICODE)
);
$replay8 = $svc8->sla($onTrackNo8, '2026-11-26 12:00:00');
as_check(
    '可回放未来时点判定超时',
    $replay8['sla_status'] === 'breached'
        && $replay8['is_overdue'] === true
        && $replay8['overdue_minutes'] === 960
);

$closedMet8 = $svc8->submit([
    'order' => as_order('SO-5004'),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'defective',
    'requested_at' => '2026-11-24 10:00:00',
]);
$closedMetNo8 = (string) $closedMet8['rma_no'];
$svc8->approve($closedMetNo8, ['at' => '2026-11-24 11:00:00']);
$svc8->receive($closedMetNo8, ['at' => '2026-11-24 12:00:00']);
$svc8->inspect($closedMetNo8, ['at' => '2026-11-24 13:00:00', 'result' => 'failed', 'disposition' => 'quarantine']);
$svc8->resolve($closedMetNo8, ['at' => '2026-11-24 14:00:00', 'resolution' => 'refund']);
$svc8->close($closedMetNo8, ['at' => '2026-11-24 15:00:00']);
$closedMetSla8 = $svc8->sla($closedMetNo8);
as_check(
    '关闭单 SLA met',
    $closedMetSla8['sla_status'] === 'met'
        && $closedMetSla8['on_time'] === true
        && $closedMetSla8['is_overdue'] === false
        && ($closedMetSla8['closed_within_sla'] ?? false) === true,
    json_encode($closedMetSla8, JSON_UNESCAPED_UNICODE)
);

$closedLate8 = $svc8->submit([
    'order' => as_order('SO-5005'),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'defective',
    'requested_at' => '2026-11-20 10:00:00',
]);
$closedLateNo8 = (string) $closedLate8['rma_no'];
$svc8->approve($closedLateNo8, ['at' => '2026-11-22 10:00:00']);
$svc8->receive($closedLateNo8, ['at' => '2026-11-22 11:00:00']);
$svc8->inspect($closedLateNo8, ['at' => '2026-11-22 12:00:00', 'result' => 'failed', 'disposition' => 'quarantine']);
$svc8->resolve($closedLateNo8, ['at' => '2026-11-22 13:00:00', 'resolution' => 'refund']);
$svc8->close($closedLateNo8, ['at' => '2026-11-22 14:00:00']);
$closedLateSla8 = $svc8->sla($closedLateNo8);
as_check(
    '关闭单逾期阶段计 breached',
    $closedLateSla8['sla_status'] === 'breached'
        && $closedLateSla8['on_time'] === false
        && $closedLateSla8['is_overdue'] === false
        && $closedLateSla8['delay_minutes'] === 1440
        && ($closedLateSla8['breached_stages'][0]['stage'] ?? '') === 'requested',
    json_encode($closedLateSla8, JSON_UNESCAPED_UNICODE)
);
$stats8 = $svc8->slaStats();
as_check(
    'SLA 汇总结构',
    $stats8['total'] === 5
        && $stats8['active'] === 3
        && $stats8['closed'] === 2
        && $stats8['overdue'] === 1
        && isset($stats8['by_type']['return']),
    json_encode($stats8, JSON_UNESCAPED_UNICODE)
);
as_throws(
    '流转时间早于状态进入时间拒绝',
    static fn (): array => $svc8->approve($onTrackNo8, ['at' => '2026-11-24 19:00:00']),
);
as_throws(
    '流转时间晚于当前时间拒绝',
    static fn (): array => $svc8->approve($onTrackNo8, ['at' => '2026-11-25 13:00:00']),
);

// ---------------------------------------------------------------------------
echo '[9/9] 边界校验 / 报告 / 纯数组快照 / 只读边界' . PHP_EOL;
$svc9 = new AfterSalesService(['now' => $now]);
as_throws('缺少订单快照拒绝', static fn (): array => $svc9->submit([
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
]));
as_throws('缺少售后类型拒绝', static fn (): array => $svc9->submit([
    'order' => as_order('SO-9001'),
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
]));
as_throws('时间格式非法拒绝', static fn (): array => $svc9->submit([
    'order' => as_order('SO-9002'),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'requested_at' => 'not-a-date',
]));
as_throws('申请时间晚于当前拒绝', static fn (): array => $svc9->submit([
    'order' => as_order('SO-9003'),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'requested_at' => '2026-11-26 12:00:00',
]));
$auto9 = $svc9->submit([
    'order' => as_order('SO-9004'),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'defective',
]);
as_throws('售后单号重复拒绝', static fn (): array => $svc9->submit([
    'order' => as_order('SO-9005'),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'defective',
    'rma_no' => (string) $auto9['rma_no'],
]), DomainException::class);
as_throws('售后单号格式非法拒绝', static fn (): array => $svc9->submit([
    'order' => as_order('SO-9006'),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'defective',
    'rma_no' => 'RMA 123',
]));

$snapshot9 = $svc9->exportState();
$svc9b = new AfterSalesService(['now' => $now]);
$svc9b->importState($snapshot9);
as_check(
    '纯数组快照可迁移',
    $svc9b->count() === $svc9->count()
        && $svc9b->find((string) $auto9['rma_no'])['status'] === 'requested'
);
$afterImport9 = $svc9b->submit([
    'order' => as_order('SO-9007'),
    'type' => 'return',
    'items' => [['sku' => 'MAT-A', 'quantity' => 1]],
    'reason_code' => 'defective',
]);
as_check(
    '导入后自动编号延续',
    str_ends_with((string) $afterImport9['rma_no'], '-0002'),
    (string) $afterImport9['rma_no']
);
$report9 = $svc9->report((string) $auto9['rma_no']);
as_check(
    '组合报告结构',
    isset($report9['rma'], $report9['quote'], $report9['inventory_advice'], $report9['sla'])
        && ($report9['sla']['sla_status'] ?? '') === 'on_track'
        && ($report9['inventory_advice']['executed'] ?? true) === false
);
$source9 = (string) file_get_contents(dirname(__DIR__) . '/app/Data/AfterSalesService.php');
as_check(
    '领域类不访问数据库 / 网络',
    !str_contains($source9, 'PDO')
        && !str_contains($source9, '->prepare(')
        && !str_contains($source9, '->query(')
        && !str_contains($source9, '->exec(')
        && !str_contains($source9, 'beginTransaction')
        && !str_contains($source9, 'curl_')
);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
if ($fail > 0) {
    foreach ($failures as $failure) {
        echo ' - ' . $failure . PHP_EOL;
    }
    exit(1);
}
exit(0);

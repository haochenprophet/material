<?php
declare(strict_types=1);

/**
 * 发票 / 税务领域测试（PHP 内置断言，无 PHPUnit）。
 *
 * 用法：php material/platform/tests/invoice-tax-engine.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$failures = [];

function it_check(string $name, bool $condition, string $detail = ''): void
{
    global $pass, $fail, $failures;
    if ($condition) {
        $pass++;
        echo '  PASS  ' . $name . PHP_EOL;
        return;
    }
    $fail++;
    $failures[] = $name . ($detail !== '' ? ': ' . $detail : '');
    echo '  FAIL  ' . $name . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL;
}

function it_same(string $name, mixed $expected, mixed $actual, float $epsilon = 0.005): void
{
    $numeric = (is_int($expected) || is_float($expected)) && (is_int($actual) || is_float($actual));
    if ($numeric) {
        it_check(
            $name,
            abs((float) $expected - (float) $actual) <= $epsilon,
            'expected=' . var_export($expected, true) . ' actual=' . var_export($actual, true)
        );
        return;
    }
    it_check(
        $name,
        $expected === $actual,
        'expected=' . var_export($expected, true) . ' actual=' . var_export($actual, true)
    );
}

/** @param class-string<Throwable> $class */
function it_throws(string $name, callable $fn, string $class = InvalidArgumentException::class): void
{
    try {
        $fn();
    } catch (Throwable $error) {
        it_check($name, $error instanceof $class, 'got ' . $error::class . ': ' . $error->getMessage());
        return;
    }
    it_check($name, false, '未抛出 ' . $class);
}

/** @param list<array<string,mixed>> $findings */
function it_has_code(array $findings, string $code): bool
{
    foreach ($findings as $finding) {
        if (($finding['code'] ?? '') === $code) {
            return true;
        }
    }
    return false;
}

/** @param list<array<string,mixed>> $findings */
function it_finding(array $findings, string $code): ?array
{
    foreach ($findings as $finding) {
        if (($finding['code'] ?? '') === $code) {
            return $finding;
        }
    }
    return null;
}

$engine = new InvoiceTaxEngine();

/** 基础蓝字发票：未税 1000，13%，价税合计 1130。 */
function it_blue_fixture(): array
{
    global $engine;

    return $engine->buildInvoice([
        'invoice_id' => 'INV-1',
        'invoice_no' => 'NO-1',
        'direction' => 'output',
        'kind' => 'blue',
        'order_id' => 'SO-1',
        'settlement_id' => 'ST-1',
        'buyer' => ['name' => '测试买方', 'tax_no' => '91310000TEST'],
        'seller' => ['name' => '测试卖方', 'tax_no' => '91310000SELL'],
        'lines' => [
            ['name' => '物料 A', 'qty' => 10, 'unit_price' => 100.00, 'tax_rate' => 0.13],
        ],
    ]);
}

/** 多税率 + 含税行 + 运费发票：未税 300、税额 28、价税合计 328。 */
function it_multi_fixture(): array
{
    global $engine;

    return $engine->buildInvoice([
        'invoice_id' => 'INV-M',
        'invoice_no' => 'NO-M',
        'direction' => 'output',
        'kind' => 'blue',
        'buyer' => ['name' => '测试买方', 'tax_no' => '91310000MULTI'],
        'lines' => [
            ['name' => 'A', 'qty' => 2, 'unit_price' => 56.50, 'tax_rate' => 0.13, 'tax_inclusive' => true],
            ['name' => 'B', 'qty' => 1, 'unit_price' => 100.00, 'tax_rate' => 0.06],
        ],
        'freight' => 100.00,
        'freight_tax_rate' => 0.09,
    ]);
}

echo '发票税务领域测试 · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// =====================================================================
// 1. 含税 / 未税换算
// =====================================================================
echo '[1/7] 含税 / 未税换算' . PHP_EOL;
$converted = $engine->exclusiveToInclusive(100, 0.13);
it_same('未税 100 @13% 税额', 13.0, $converted['tax']);
it_same('未税 100 @13% 含税', 113.0, $converted['gross']);

$converted = $engine->inclusiveToExclusive(113, 0.13);
it_same('含税 113 @13% 未税', 100.0, $converted['net']);
it_same('含税 113 @13% 税额', 13.0, $converted['tax']);
it_same('含税 113 @13% 价税合计守恒', 113.0, $converted['net'] + $converted['tax']);

$converted = $engine->inclusiveToExclusive(100, 0.0);
it_same('零税率税额为 0', 0.0, $converted['tax']);
it_same('零税率未税等于含税', 100.0, $converted['net']);

$converted = $engine->inclusiveToExclusive(-113, 0.13);
it_same('负数含税（红冲）未税', -100.0, $converted['net']);
it_same('负数含税（红冲）税额', -13.0, $converted['tax']);

$converted = $engine->inclusiveToExclusive(1.00, 0.13);
it_same('1 分边界未税 0.88', 0.88, $converted['net']);
it_same('1 分边界税额 0.12', 0.12, $converted['tax']);
it_same('1 分边界价税合计守恒', 1.00, $converted['net'] + $converted['tax']);

$converted = $engine->exclusiveToInclusive('200.00', '0.09');
it_same('字符串入参 200 @9% 税额', 18.0, $converted['tax']);
it_same('字符串入参 200 @9% 含税', 218.0, $converted['gross']);

it_throws('税率 1.13 非法', static fn () => $engine->exclusiveToInclusive(100, 1.13));
it_throws('税率 -0.1 非法', static fn () => $engine->exclusiveToInclusive(100, -0.1));
it_throws('税率非数字非法', static fn () => $engine->exclusiveToInclusive(100, 'abc'));

// =====================================================================
// 2. 多税率 / 折扣 / 运费 / 含税行
// =====================================================================
echo PHP_EOL . '[2/7] 发票构建：多税率 / 折扣 / 运费' . PHP_EOL;
$multi = it_multi_fixture();
it_same('多税率发票未税合计', 300.0, $multi['totals']['net']);
it_same('多税率发票税额合计', 28.0, $multi['totals']['tax']);
it_same('多税率发票价税合计', 328.0, $multi['totals']['gross']);
it_same('运费未税 100', 100.0, $multi['totals']['charge_net']);
it_same('运费税额 9', 9.0, $multi['totals']['charge_tax']);
it_same('按税率分组数量', 3, count($multi['by_rate']));
it_same('13% 分组未税', 100.0, $multi['by_rate'][0]['net']);
it_same('13% 分组税额', 13.0, $multi['by_rate'][0]['tax']);
it_same('9% 分组为运费行', 1, $multi['by_rate'][1]['charge_count']);
it_same('含税行未税', 100.0, $multi['lines'][0]['net']);
it_same('含税行税额', 13.0, $multi['lines'][0]['tax']);
it_check('含税行标记保留', $multi['lines'][0]['tax_inclusive'] === true);
it_check('多税率发票 valid', $multi['valid']);
it_same('多税率发票无告警', 0, count($multi['warnings']));

$discounted = $engine->buildInvoice([
    'direction' => 'output',
    'invoice_no' => 'NO-D',
    'lines' => [
        ['name' => 'A', 'qty' => 1, 'unit_price' => 400.00, 'tax_rate' => 0.13],
        ['name' => 'B', 'qty' => 1, 'unit_price' => 600.00, 'tax_rate' => 0.13],
    ],
    'discount' => 100.00,
]);
it_same('文档折扣后未税', 900.0, $discounted['totals']['net']);
it_same('文档折扣后税额', 117.0, $discounted['totals']['tax']);
it_same('文档折扣后价税合计', 1017.0, $discounted['totals']['gross']);
it_same('折扣按比例分摊行 1', 360.0, $discounted['lines'][0]['net']);
it_same('折扣按比例分摊行 2', 540.0, $discounted['lines'][1]['net']);
it_same('折扣合计', 100.0, $discounted['totals']['discount']);

$lineDiscounted = $engine->buildInvoice([
    'direction' => 'output',
    'invoice_no' => 'NO-L',
    'lines' => [
        ['name' => 'A', 'qty' => 1, 'unit_price' => 1000.00, 'tax_rate' => 0.13, 'discount_rate' => 0.10],
    ],
]);
it_same('行折扣率未税', 900.0, $lineDiscounted['lines'][0]['net']);
it_same('行折扣率税额', 117.0, $lineDiscounted['lines'][0]['tax']);

$docRateDiscounted = $engine->buildInvoice([
    'direction' => 'output',
    'invoice_no' => 'NO-DR',
    'lines' => [
        ['name' => 'A', 'qty' => 1, 'unit_price' => 400.00, 'tax_rate' => 0.13],
        ['name' => 'B', 'qty' => 1, 'unit_price' => 600.00, 'tax_rate' => 0.13],
    ],
    'discount_rate' => 0.10,
]);
it_same('文档折扣率未税', 900.0, $docRateDiscounted['totals']['net']);

// =====================================================================
// 3. 税额舍入与边界
// =====================================================================
echo PHP_EOL . '[3/7] 税额舍入与边界' . PHP_EOL;
$tiny = $engine->buildInvoice([
    'direction' => 'output',
    'invoice_no' => 'NO-T',
    'lines' => [['name' => 'T', 'qty' => 1, 'unit_price' => 0.10, 'tax_rate' => 0.06]],
]);
it_same('0.10 × 6% 税额 half_up 为 0.01', 0.01, $tiny['totals']['tax']);

$downEngine = new InvoiceTaxEngine(2, InvoiceTaxEngine::ROUND_DOWN);
$tinyDown = $downEngine->buildInvoice([
    'direction' => 'output',
    'invoice_no' => 'NO-TD',
    'lines' => [['name' => 'T', 'qty' => 1, 'unit_price' => 0.10, 'tax_rate' => 0.06]],
]);
it_same('0.10 × 6% 税额 down 为 0.00', 0.00, $tinyDown['totals']['tax']);

it_same('half_even 2.5 → 2', 2.0, InvoiceTaxEngine::roundMoney(2.5, InvoiceTaxEngine::ROUND_HALF_EVEN, 0));
it_same('half_even 3.5 → 4', 4.0, InvoiceTaxEngine::roundMoney(3.5, InvoiceTaxEngine::ROUND_HALF_EVEN, 0));
it_same('half_up 1.2345@3 → 1.235', 1.235, InvoiceTaxEngine::roundMoney(1.2345, InvoiceTaxEngine::ROUND_HALF_UP, 3));
it_same('up 1.231 → 1.24', 1.24, InvoiceTaxEngine::roundMoney(1.231, InvoiceTaxEngine::ROUND_UP, 2));
it_same('down 1.239 → 1.23', 1.23, InvoiceTaxEngine::roundMoney(1.239, InvoiceTaxEngine::ROUND_DOWN, 2));
it_same('负数 half_up -0.005 → -0.01', -0.01, InvoiceTaxEngine::roundMoney(-0.005, InvoiceTaxEngine::ROUND_HALF_UP, 2));
it_throws(
    '舍入精度 7 非法',
    static fn () => new InvoiceTaxEngine(7),
);
it_throws(
    '未知舍入模式非法',
    static fn () => new InvoiceTaxEngine(2, 'banker'),
);
it_throws(
    '负容差非法',
    static fn () => new InvoiceTaxEngine(2, InvoiceTaxEngine::ROUND_HALF_UP, -0.01),
);

// =====================================================================
// 4. 作废 / 红冲规则
// =====================================================================
echo PHP_EOL . '[4/7] 作废 / 红冲规则' . PHP_EOL;
$blue = it_blue_fixture();
it_same('基础蓝票未税', 1000.0, $blue['totals']['net']);
it_same('基础蓝票税额', 130.0, $blue['totals']['tax']);
it_same('基础蓝票价税合计', 1130.0, $blue['totals']['gross']);

$decision = $engine->canTransition(['status' => 'pending'], InvoiceTaxEngine::ACTION_ISSUE);
it_check('pending 可开具', $decision['allowed'] === true);
it_same('pending 可开具码', InvoiceTaxEngine::CODE_OK, $decision['code']);
$issuedByTransition = $engine->transition(['status' => 'pending'], InvoiceTaxEngine::ACTION_ISSUE);
it_same('transition 后状态为 issued', 'issued', $issuedByTransition['invoice']['status']);

$decision = $engine->canTransition(['status' => 'issued'], InvoiceTaxEngine::ACTION_ISSUE);
it_same('issued 不可重复开具', InvoiceTaxEngine::CODE_ALREADY_ISSUED, $decision['code']);

$decision = $engine->canTransition(['status' => 'issued'], InvoiceTaxEngine::ACTION_VOID);
it_same('跨月作废需红冲', InvoiceTaxEngine::CODE_VOID_CROSS_PERIOD, $decision['code']);
$decision = $engine->canTransition(['status' => 'issued'], InvoiceTaxEngine::ACTION_VOID, ['same_period' => true]);
it_check('当月未认证可作废', $decision['allowed'] === true);

$decision = $engine->canTransition(['status' => 'pending'], InvoiceTaxEngine::ACTION_VOID);
it_check('pending 可作废', $decision['allowed'] === true);

$decision = $engine->canTransition(['status' => 'pending'], InvoiceTaxEngine::ACTION_RED);
it_same('pending 不可红冲', InvoiceTaxEngine::CODE_PENDING_CANNOT_RED, $decision['code']);
$decision = $engine->canTransition(['status' => 'void'], InvoiceTaxEngine::ACTION_RED);
it_same('void 不可红冲', InvoiceTaxEngine::CODE_VOID_CANNOT_RED, $decision['code']);
$decision = $engine->canTransition(['status' => 'red', 'kind' => 'red'], InvoiceTaxEngine::ACTION_RED);
it_same('红字发票不可再红冲', InvoiceTaxEngine::CODE_RED_CANNOT_RED, $decision['code']);
$decision = $engine->canTransition(['status' => 'issued', 'kind' => 'blue'], InvoiceTaxEngine::ACTION_RED);
it_check('蓝字 issued 可红冲', $decision['allowed'] === true);

$fullRed = $engine->createRedInvoice($blue, ['reason' => '全额退货']);
it_check('全额红冲成功', $fullRed['ok'] === true);
it_same('红字发票价税合计为负', -1130.0, $fullRed['invoice']['totals']['gross']);
it_same('红字发票未税为负', -1000.0, $fullRed['invoice']['totals']['net']);
it_same('红字发票税额为负', -130.0, $fullRed['invoice']['totals']['tax']);
it_same('全额红冲后原票状态', 'red', $fullRed['original']['status']);
it_same('全额红冲累计金额', 1130.0, $fullRed['original']['red_amount']);
it_same('全额红冲剩余金额', 0.0, $fullRed['remaining_after']);

$partialRed = $engine->createRedInvoice($blue, ['reason' => '部分退货', 'gross' => 339.00]);
it_check('部分红冲成功', $partialRed['ok'] === true);
it_same('部分红冲价税合计为负', -339.0, $partialRed['invoice']['totals']['gross']);
it_same('部分红冲剩余前金额', 1130.0, $partialRed['remaining_before']);
it_same('部分红冲剩余金额', 791.0, $partialRed['remaining_after']);
it_same('部分红冲后原票仍为 issued', 'issued', $partialRed['original']['status']);

$overRed = $engine->createRedInvoice($blue, ['reason' => '超额', 'gross' => 1300.00]);
it_check('超额红冲被拒绝', $overRed['ok'] === false);
it_same('超额红冲拒绝码', InvoiceTaxEngine::CODE_RED_EXCEEDS_ORIGINAL, $overRed['code']);

$noReason = $engine->createRedInvoice($blue, ['gross' => 100.00]);
it_same('红冲缺少原因拒绝码', InvoiceTaxEngine::CODE_RED_REASON_REQUIRED, $noReason['code']);

$pendingRed = $engine->createRedInvoice(['status' => 'pending', 'direction' => 'output'], ['reason' => 'x']);
it_same('pending 原票不可红冲', InvoiceTaxEngine::CODE_PENDING_CANNOT_RED, $pendingRed['code']);

$voidRed = $engine->createRedInvoice(
    ['status' => 'void', 'direction' => 'output', 'invoice_id' => 'INV-V'],
    ['reason' => 'x']
);
it_same('void 原票不可红冲', InvoiceTaxEngine::CODE_VOID_CANNOT_RED, $voidRed['code']);

$repeatRed = $engine->createRedInvoice($fullRed['original'], ['reason' => '再次红冲']);
it_same('全额红冲后不可再红冲', InvoiceTaxEngine::CODE_RED_ALREADY_FULL, $repeatRed['code']);

$multi = it_multi_fixture();
$multiRed = $engine->createRedInvoice($multi, ['reason' => '多税率全额红冲']);
it_check('多税率全额红冲成功', $multiRed['ok'] === true);
$offsetSummary = $engine->taxSummary([$multi, $multiRed['invoice']]);
it_same('多税率蓝红相抵净额', 0.0, $offsetSummary['totals']['gross']);

$multiPartial = $engine->createRedInvoice($multi, ['reason' => '多税率部分红冲', 'gross' => 300.00]);
it_same('多税率部分红冲需明细/税率', InvoiceTaxEngine::CODE_RED_RATE_REQUIRED, $multiPartial['code']);

$lineRed = $engine->createRedInvoice($blue, [
    'reason' => '按明细红冲',
    'lines' => [['name' => '部分', 'net' => 100.00, 'tax' => 13.00, 'tax_rate' => 0.13]],
]);
it_check('按明细红冲成功', $lineRed['ok'] === true);
it_same('按明细红冲价税合计', -113.0, $lineRed['invoice']['totals']['gross']);

it_throws(
    'assertTransition 跨月作废抛 DomainException',
    static fn () => $engine->assertTransition(
        ['status' => 'issued', 'kind' => 'blue', 'direction' => 'output', 'amount' => 100, 'tax_amount' => 13],
        InvoiceTaxEngine::ACTION_VOID
    ),
    DomainException::class
);

$partialTransition = $engine->transition($blue, InvoiceTaxEngine::ACTION_RED, ['red_gross' => 339.00]);
it_same('迁移部分红冲后状态', 'issued', $partialTransition['invoice']['status']);
it_same('迁移部分红冲累计金额', 339.0, $partialTransition['invoice']['red_amount']);
$fullTransition = $engine->transition(
    $partialTransition['invoice'],
    InvoiceTaxEngine::ACTION_RED,
    ['red_gross' => 791.00]
);
it_same('迁移补足后状态为 red', 'red', $fullTransition['invoice']['status']);

// =====================================================================
// 5. 发票与订单 / 结算匹配校验
// =====================================================================
echo PHP_EOL . '[5/7] 发票与订单 / 结算匹配校验' . PHP_EOL;

$cleanMatch = $engine->match([
    'orders' => [['order_id' => 'SO-1', 'total' => 1130.00, 'status' => 'completed', 'currency' => 'CNY']],
    'settlements' => [[
        'settlement_id' => 'ST-1',
        'order_id' => 'SO-1',
        'gross_amount' => 1130.00,
        'net_amount' => 1000.00,
        'status' => 'paid',
        'currency' => 'CNY',
    ]],
    'invoices' => [[
        'invoice_id' => 'INV-1',
        'invoice_no' => 'NO-1',
        'direction' => 'output',
        'status' => 'issued',
        'amount' => 1000.00,
        'tax_amount' => 130.00,
        'tax_rate' => 0.13,
        'order_id' => 'SO-1',
        'settlement_id' => 'ST-1',
        'currency' => 'CNY',
    ]],
]);
it_check('干净票单匹配 ok', $cleanMatch['summary']['ok'] === true);
it_same('干净票单无 findings', 0, count($cleanMatch['findings']));
it_same('订单开票差异为 0', 0.0, $cleanMatch['order_rollup']['SO-1']['difference']);
it_same('结算开票差异为 0', 0.0, $cleanMatch['settlement_rollup']['ST-1']['difference']);

$taxMismatch = $engine->match([
    'orders' => [['order_id' => 'SO-1', 'total' => 114.00, 'status' => 'completed']],
    'invoices' => [[
        'invoice_id' => 'INV-2',
        'invoice_no' => 'NO-2',
        'direction' => 'output',
        'status' => 'issued',
        'amount' => 100.00,
        'tax_amount' => 14.00,
        'tax_rate' => 0.13,
        'order_id' => 'SO-1',
    ]],
]);
it_check('税额与税率不符被识别', it_has_code($taxMismatch['findings'], InvoiceTaxEngine::CODE_INVOICE_TAX_MISMATCH));
it_same('税额差异金额', 1.0, (it_finding($taxMismatch['findings'], InvoiceTaxEngine::CODE_INVOICE_TAX_MISMATCH) ?? [])['amount'] ?? -1);

$missingOrder = $engine->match([
    'invoices' => [[
        'invoice_id' => 'INV-3',
        'invoice_no' => 'NO-3',
        'direction' => 'output',
        'status' => 'issued',
        'amount' => 100.00,
        'tax_amount' => 13.00,
        'tax_rate' => 0.13,
        'order_id' => 'SO-MISSING',
    ]],
]);
it_check('订单缺失被识别', it_has_code($missingOrder['findings'], InvoiceTaxEngine::CODE_INVOICE_ORDER_MISSING));

$missingSettlement = $engine->match([
    'invoices' => [[
        'invoice_id' => 'INV-4',
        'invoice_no' => 'NO-4',
        'direction' => 'output',
        'status' => 'issued',
        'amount' => 100.00,
        'tax_amount' => 13.00,
        'tax_rate' => 0.13,
        'settlement_id' => 'ST-MISSING',
    ]],
]);
it_check('结算缺失被识别', it_has_code($missingSettlement['findings'], InvoiceTaxEngine::CODE_INVOICE_SETTLEMENT_MISSING));

$overInvoiced = $engine->match([
    'orders' => [['order_id' => 'SO-1', 'total' => 500.00, 'status' => 'completed']],
    'invoices' => [[
        'invoice_id' => 'INV-5',
        'invoice_no' => 'NO-5',
        'direction' => 'output',
        'status' => 'issued',
        'amount' => 1000.00,
        'tax_amount' => 130.00,
        'tax_rate' => 0.13,
        'order_id' => 'SO-1',
    ]],
]);
it_check('订单超额开票被识别', it_has_code($overInvoiced['findings'], InvoiceTaxEngine::CODE_ORDER_OVER_INVOICED));
it_same('超额开票 summary 不 ok', false, $overInvoiced['summary']['ok']);

$underInvoiced = $engine->match([
    'orders' => [['order_id' => 'SO-1', 'total' => 1130.00, 'status' => 'completed']],
    'invoices' => [[
        'invoice_id' => 'INV-6',
        'invoice_no' => 'NO-6',
        'direction' => 'output',
        'status' => 'issued',
        'amount' => 300.00,
        'tax_amount' => 39.00,
        'tax_rate' => 0.13,
        'order_id' => 'SO-1',
    ]],
]);
it_check('订单少开票被预警', it_has_code($underInvoiced['findings'], InvoiceTaxEngine::CODE_ORDER_UNDER_INVOICED));
it_check('少开票仅为 warning，summary ok', $underInvoiced['summary']['ok'] === true);

$duplicated = $engine->match([
    'orders' => [['order_id' => 'SO-1', 'total' => 1130.00, 'status' => 'completed']],
    'invoices' => [
        ['invoice_id' => 'INV-7', 'invoice_no' => 'DUP-NO', 'direction' => 'output', 'status' => 'issued', 'amount' => 500.00, 'tax_amount' => 65.00, 'tax_rate' => 0.13, 'order_id' => 'SO-1'],
        ['invoice_id' => 'INV-8', 'invoice_no' => 'DUP-NO', 'direction' => 'output', 'status' => 'issued', 'amount' => 500.00, 'tax_amount' => 65.00, 'tax_rate' => 0.13, 'order_id' => 'SO-1'],
    ],
]);
it_check('重复发票号被识别', it_has_code($duplicated['findings'], InvoiceTaxEngine::CODE_INVOICE_DUPLICATE_NO));

$redOffset = $engine->match([
    'orders' => [['order_id' => 'SO-1', 'total' => 1017.00, 'status' => 'completed']],
    'invoices' => [
        ['invoice_id' => 'INV-9', 'invoice_no' => 'NO-9', 'direction' => 'output', 'status' => 'issued', 'amount' => 1000.00, 'tax_amount' => 130.00, 'tax_rate' => 0.13, 'order_id' => 'SO-1'],
        ['invoice_id' => 'INV-9R', 'invoice_no' => 'NO-9R', 'direction' => 'output', 'status' => 'red', 'kind' => 'red', 'amount' => -100.00, 'tax_amount' => -13.00, 'tax_rate' => 0.13, 'order_id' => 'SO-1', 'original_invoice_id' => 'INV-9'],
    ],
]);
it_check('红字负数抵消后匹配 ok', $redOffset['summary']['ok'] === true);
it_same('红字抵消后开票净额', 1017.0, $redOffset['order_rollup']['SO-1']['invoiced_gross']);

$redExceed = $engine->match([
    'orders' => [['order_id' => 'SO-1', 'total' => 1130.00, 'status' => 'completed']],
    'invoices' => [
        ['invoice_id' => 'INV-A', 'invoice_no' => 'NO-A', 'direction' => 'output', 'status' => 'issued', 'amount' => 1000.00, 'tax_amount' => 130.00, 'tax_rate' => 0.13, 'order_id' => 'SO-1'],
        ['invoice_id' => 'INV-AR', 'invoice_no' => 'NO-AR', 'direction' => 'output', 'status' => 'red', 'kind' => 'red', 'amount' => -1200.00, 'tax_amount' => 0.00, 'tax_rate' => 0.0, 'order_id' => 'SO-1', 'original_invoice_id' => 'INV-A'],
    ],
]);
it_check('红冲超出原票被识别', it_has_code($redExceed['findings'], InvoiceTaxEngine::CODE_INVOICE_RED_EXCEEDS_ORIGINAL));

$redNoOriginal = $engine->match([
    'invoices' => [[
        'invoice_id' => 'INV-B',
        'invoice_no' => 'NO-B',
        'direction' => 'output',
        'status' => 'red',
        'kind' => 'red',
        'amount' => -100.00,
        'tax_amount' => -13.00,
        'tax_rate' => 0.13,
    ]],
]);
it_check('红字缺原票被识别', it_has_code($redNoOriginal['findings'], InvoiceTaxEngine::CODE_INVOICE_RED_ORIGINAL_MISSING));

$currencyMismatch = $engine->match([
    'orders' => [['order_id' => 'SO-1', 'total' => 1130.00, 'status' => 'completed', 'currency' => 'CNY']],
    'invoices' => [[
        'invoice_id' => 'INV-C',
        'invoice_no' => 'NO-C',
        'direction' => 'output',
        'status' => 'issued',
        'amount' => 1000.00,
        'tax_amount' => 130.00,
        'tax_rate' => 0.13,
        'order_id' => 'SO-1',
        'currency' => 'USD',
    ]],
]);
it_check('币种不一致被识别', it_has_code($currencyMismatch['findings'], InvoiceTaxEngine::CODE_INVOICE_CURRENCY_MISMATCH));

$unlinked = $engine->match([
    'invoices' => [[
        'invoice_id' => 'INV-U',
        'invoice_no' => 'NO-U',
        'direction' => 'output',
        'status' => 'issued',
        'amount' => 100.00,
        'tax_amount' => 13.00,
        'tax_rate' => 0.13,
    ]],
]);
it_check('未关联票单给出 warning', it_has_code($unlinked['findings'], InvoiceTaxEngine::CODE_INVOICE_UNLINKED));
it_check('未关联不阻断 ok', $unlinked['summary']['ok'] === true);

$settlementMismatch = $engine->match([
    'orders' => [['order_id' => 'SO-1', 'total' => 1130.00, 'status' => 'completed']],
    'settlements' => [[
        'settlement_id' => 'ST-1',
        'order_id' => 'SO-1',
        'gross_amount' => 1000.00,
        'status' => 'paid',
    ]],
    'invoices' => [[
        'invoice_id' => 'INV-D',
        'invoice_no' => 'NO-D2',
        'direction' => 'output',
        'status' => 'issued',
        'amount' => 1000.00,
        'tax_amount' => 130.00,
        'tax_rate' => 0.13,
        'order_id' => 'SO-1',
        'settlement_id' => 'ST-1',
    ]],
]);
it_check('结算金额差异被识别', it_has_code($settlementMismatch['findings'], InvoiceTaxEngine::CODE_SETTLEMENT_INVOICE_MISMATCH));

$settlementOrderMismatch = $engine->match([
    'orders' => [['order_id' => 'SO-1', 'total' => 1130.00, 'status' => 'completed']],
    'settlements' => [[
        'settlement_id' => 'ST-2',
        'order_id' => 'SO-2',
        'gross_amount' => 1130.00,
        'status' => 'paid',
    ]],
    'invoices' => [[
        'invoice_id' => 'INV-E',
        'invoice_no' => 'NO-E',
        'direction' => 'output',
        'status' => 'issued',
        'amount' => 1000.00,
        'tax_amount' => 130.00,
        'tax_rate' => 0.13,
        'order_id' => 'SO-1',
        'settlement_id' => 'ST-2',
    ]],
]);
it_check('结算与发票订单不一致被识别', it_has_code($settlementOrderMismatch['findings'], InvoiceTaxEngine::CODE_SETTLEMENT_ORDER_MISMATCH));

$settlementNotInvoiced = $engine->match([
    'settlements' => [[
        'settlement_id' => 'ST-3',
        'order_id' => 'SO-3',
        'gross_amount' => 500.00,
        'status' => 'paid',
    ]],
]);
it_check('已付结算缺票被预警', it_has_code($settlementNotInvoiced['findings'], InvoiceTaxEngine::CODE_SETTLEMENT_NOT_INVOICED));

$netBasis = $engine->match([
    'orders' => [['order_id' => 'SO-1', 'total' => 1130.00, 'status' => 'completed']],
    'settlements' => [[
        'settlement_id' => 'ST-1',
        'order_id' => 'SO-1',
        'gross_amount' => 1130.00,
        'net_amount' => 1000.00,
        'status' => 'paid',
    ]],
    'invoices' => [[
        'invoice_id' => 'INV-F',
        'invoice_no' => 'NO-F',
        'direction' => 'output',
        'status' => 'issued',
        'amount' => 1000.00,
        'tax_amount' => 130.00,
        'tax_rate' => 0.13,
        'order_id' => 'SO-1',
        'settlement_id' => 'ST-1',
    ]],
    'settlement_tax_basis' => 'net',
]);
it_check('结算按未税口径匹配 ok', $netBasis['summary']['ok'] === true);

it_throws(
    '非法 settlement_tax_basis 抛异常',
    static fn () => $engine->match(['settlement_tax_basis' => 'tax']),
);

// =====================================================================
// 6. 税务汇总
// =====================================================================
echo PHP_EOL . '[6/7] 税务汇总' . PHP_EOL;

$summary = $engine->taxSummary([
    ['direction' => 'output', 'status' => 'issued', 'amount' => 1000.00, 'tax_amount' => 130.00, 'tax_rate' => 0.13],
    ['direction' => 'input', 'status' => 'issued', 'amount' => 500.00, 'tax_amount' => 65.00, 'tax_rate' => 0.13],
    ['direction' => 'output', 'status' => 'void', 'amount' => 999.00, 'tax_amount' => 129.87, 'tax_rate' => 0.13],
]);
it_same('销项税额', 130.0, $summary['totals']['output_tax']);
it_same('进项税额', 65.0, $summary['totals']['input_tax']);
it_same('应纳税额', 65.0, $summary['totals']['tax_payable']);
it_same('汇总计入张数', 2, $summary['included_count']);
it_same('作废发票被排除', 1, $summary['excluded_count']);

$pendingOnly = $engine->taxSummary([
    ['direction' => 'output', 'status' => 'pending', 'amount' => 200.00, 'tax_amount' => 26.00, 'tax_rate' => 0.13],
]);
it_same('pending 默认排除', 0, $pendingOnly['included_count']);
$pendingIncluded = $engine->taxSummary(
    [['direction' => 'output', 'status' => 'pending', 'amount' => 200.00, 'tax_amount' => 26.00, 'tax_rate' => 0.13]],
    ['include_pending' => true]
);
it_same('pending 可选计入', 1, $pendingIncluded['included_count']);
it_same('pending 计入后销项税', 26.0, $pendingIncluded['totals']['output_tax']);

$redSummary = $engine->taxSummary([
    ['direction' => 'output', 'status' => 'issued', 'amount' => 1000.00, 'tax_amount' => 130.00, 'tax_rate' => 0.13],
    ['direction' => 'output', 'status' => 'red', 'amount' => -300.00, 'tax_amount' => -39.00, 'tax_rate' => 0.13],
    ['direction' => 'input', 'status' => 'issued', 'amount' => 500.00, 'tax_amount' => 65.00, 'tax_rate' => 0.13],
]);
it_same('红字冲减后销项税', 91.0, $redSummary['totals']['output_tax']);
it_same('红字冲减后应纳税额', 26.0, $redSummary['totals']['tax_payable']);
it_same('红字税额合计为负', -39.0, $redSummary['totals']['red_tax']);

$multiRateSummary = $engine->taxSummary([
    ['direction' => 'output', 'status' => 'issued', 'amount' => 100.00, 'tax_amount' => 13.00, 'tax_rate' => 0.13],
    ['direction' => 'output', 'status' => 'issued', 'amount' => 100.00, 'tax_amount' => 9.00, 'tax_rate' => 0.09],
    ['direction' => 'output', 'status' => 'issued', 'amount' => 100.00, 'tax_amount' => 6.00, 'tax_rate' => 0.06],
]);
it_same('多税率汇总分组数', 3, count($multiRateSummary['by_rate']));
it_same('多税率汇总税额', 28.0, $multiRateSummary['totals']['output_tax']);
it_same('税率降序第一组', 0.13, $multiRateSummary['by_rate'][0]['tax_rate']);

$summaryOfBuilt = $engine->taxSummary([$multi]);
it_same('构建结果可直接汇总', 1, $summaryOfBuilt['included_count']);
it_same('构建结果汇总税额', 28.0, $summaryOfBuilt['totals']['tax']);

$positiveRed = $engine->taxSummary([
    ['direction' => 'output', 'status' => 'red', 'kind' => 'red', 'amount' => 300.00, 'tax_amount' => 39.00, 'tax_rate' => 0.13],
]);
it_same('正数红票自动取负', -39.0, $positiveRed['totals']['output_tax']);
it_same('正数红票取负计数', 1, $positiveRed['red_sign_normalized']);

$outputOnly = $engine->taxSummary(
    [
        ['direction' => 'output', 'status' => 'issued', 'amount' => 100.00, 'tax_amount' => 13.00, 'tax_rate' => 0.13],
        ['direction' => 'input', 'status' => 'issued', 'amount' => 100.00, 'tax_amount' => 13.00, 'tax_rate' => 0.13],
    ],
    ['direction' => 'output']
);
it_same('方向过滤只计销项', 1, $outputOnly['included_count']);
it_same('方向过滤进项税为 0', 0.0, $outputOnly['totals']['input_tax']);

it_throws(
    '税率汇总缺少 direction 抛异常',
    static fn () => $engine->taxSummary([
        ['status' => 'issued', 'amount' => 100.00, 'tax_amount' => 13.00],
    ]),
);

// =====================================================================
// 7. 构建告警 / 非法输入
// =====================================================================
echo PHP_EOL . '[7/7] 构建告警 / 非法输入' . PHP_EOL;

$noInvoiceNo = $engine->buildInvoice([
    'direction' => 'output',
    'lines' => [['name' => 'A', 'qty' => 1, 'unit_price' => 100.00, 'tax_rate' => 0.13]],
]);
it_check('缺少发票号给出 warning', it_has_code($noInvoiceNo['warnings'], InvoiceTaxEngine::CODE_INVOICE_NO_MISSING));
it_check('缺少购买方税号给出 warning', it_has_code($noInvoiceNo['warnings'], InvoiceTaxEngine::CODE_BUYER_TAX_NO_MISSING));
it_check('缺少发票号不影响 valid', $noInvoiceNo['valid'] === true);

$zeroRate = $engine->buildInvoice([
    'direction' => 'output',
    'invoice_no' => 'NO-Z',
    'buyer' => ['name' => '买方', 'tax_no' => '91310000ZERO'],
    'lines' => [['name' => '免税', 'qty' => 1, 'unit_price' => 100.00, 'tax_rate' => 0.0]],
]);
it_check('零税率行给出 info', it_has_code($zeroRate['warnings'], InvoiceTaxEngine::CODE_ZERO_RATE_LINE));
it_same('零税率发票税额为 0', 0.0, $zeroRate['totals']['tax']);

$zeroFreight = $engine->buildInvoice([
    'direction' => 'output',
    'invoice_no' => 'NO-ZF',
    'buyer' => ['name' => '买方', 'tax_no' => '91310000ZF'],
    'lines' => [['name' => 'A', 'qty' => 1, 'unit_price' => 100.00, 'tax_rate' => 0.13]],
    'freight' => 10.00,
]);
it_check('运费零税率给出 info', it_has_code($zeroFreight['warnings'], InvoiceTaxEngine::CODE_FREIGHT_ZERO_RATE));

$zeroAmount = $engine->buildInvoice([
    'direction' => 'output',
    'invoice_no' => 'NO-0',
    'buyer' => ['name' => '买方', 'tax_no' => '91310000Z'],
    'lines' => [['name' => '零额', 'qty' => 1, 'unit_price' => 0.0, 'tax_rate' => 0.13]],
]);
it_check('金额为 0 时 valid=false', $zeroAmount['valid'] === false);
it_check('金额为 0 给出错误码', it_has_code($zeroAmount['errors'], InvoiceTaxEngine::CODE_AMOUNT_NOT_POSITIVE));

it_throws('缺少明细行抛异常', static fn () => $engine->buildInvoice([
    'direction' => 'output',
    'lines' => [],
]));
it_throws('非法方向抛异常', static fn () => $engine->buildInvoice([
    'direction' => 'sideways',
    'lines' => [['name' => 'A', 'unit_price' => 100, 'tax_rate' => 0.13]],
]));
it_throws('税率 1.13 构建抛异常', static fn () => $engine->buildInvoice([
    'direction' => 'output',
    'lines' => [['name' => 'A', 'unit_price' => 100, 'tax_rate' => 1.13]],
]));
it_throws('红字缺少原票抛异常', static fn () => $engine->buildInvoice([
    'direction' => 'output',
    'kind' => 'red',
    'lines' => [['name' => 'A', 'unit_price' => 100, 'tax_rate' => 0.13]],
]));
it_throws('行折扣超过未税金额抛异常', static fn () => $engine->buildInvoice([
    'direction' => 'output',
    'lines' => [['name' => 'A', 'unit_price' => 100, 'tax_rate' => 0.13, 'discount' => 101]],
]));
it_throws('行折扣与折扣率同时出现抛异常', static fn () => $engine->buildInvoice([
    'direction' => 'output',
    'lines' => [['name' => 'A', 'unit_price' => 100, 'tax_rate' => 0.13, 'discount' => 10, 'discount_rate' => 0.1]],
]));
it_throws('红字状态必须为 red', static fn () => $engine->buildInvoice([
    'direction' => 'output',
    'kind' => 'red',
    'status' => 'issued',
    'original_invoice_id' => 'INV-1',
    'lines' => [['name' => 'A', 'unit_price' => 100, 'tax_rate' => 0.13]],
]));
it_throws('缺少税率的明细抛异常', static fn () => $engine->buildInvoice([
    'direction' => 'output',
    'lines' => [['name' => 'A', 'unit_price' => 100]],
]));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
if ($fail > 0) {
    foreach ($failures as $failure) {
        echo ' - ' . $failure . PHP_EOL;
    }
    exit(1);
}
exit(0);

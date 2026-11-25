<?php
declare(strict_types=1);

/**
 * 信用 / 账期 / AR 账龄领域测试（PHP 内置断言，无 PHPUnit）。
 * 用法：php material/platform/tests/credit-terms-engine.php
 *
 * 覆盖：账期与到期日、额度与超额、账龄分桶、逾期判定、
 *       风险等级与冻结/解冻建议、分期计划、输出结构与非法输入边界。
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;

function ct_check(string $name, bool $condition, string $detail = ''): void
{
    global $pass, $fail;
    if ($condition) {
        $pass++;
        echo '  PASS  ' . $name . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $name . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL;
    }
}

function ct_same(string $name, mixed $expected, mixed $actual, float $epsilon = 1e-6): void
{
    ct_check($name, ct_equal($expected, $actual, $epsilon), 'expected=' . var_export($expected, true) . ' actual=' . var_export($actual, true));
}

/** 递归比较，数组内的浮点同样带容差（避免 333.33 之类字面量比较误报）。 */
function ct_equal(mixed $expected, mixed $actual, float $epsilon): bool
{
    if (is_array($expected) && is_array($actual)) {
        if (array_keys($expected) !== array_keys($actual) || count($expected) !== count($actual)) {
            return false;
        }
        foreach ($expected as $key => $value) {
            if (!ct_equal($value, $actual[$key], $epsilon)) {
                return false;
            }
        }

        return true;
    }
    if (is_float($expected) || is_float($actual)) {
        return abs((float) $expected - (float) $actual) < $epsilon;
    }

    return $expected === $actual;
}

function ct_throws(string $name, callable $callback): void
{
    try {
        $callback();
        ct_check($name, false, '预期抛 InvalidArgumentException，但未抛异常');
    } catch (InvalidArgumentException) {
        ct_check($name, true);
    } catch (Throwable $e) {
        ct_check($name, false, '抛出异常类型不符：' . $e::class);
    }
}

/** @param list<array<string, mixed>> $reasons */
function ct_has(array $reasons, string $code): bool
{
    foreach ($reasons as $reason) {
        if (($reason['code'] ?? '') === $code) {
            return true;
        }
    }

    return false;
}

/** @param list<array<string, mixed>> $reasons */
function ct_count_code(array $reasons, string $code): int
{
    $count = 0;
    foreach ($reasons as $reason) {
        if (($reason['code'] ?? '') === $code) {
            $count++;
        }
    }

    return $count;
}

/** @param list<array<string, mixed>> $reasons */
function ct_count_severity(array $reasons, string $severity): int
{
    $count = 0;
    foreach ($reasons as $reason) {
        if (($reason['severity'] ?? '') === $severity) {
            $count++;
        }
    }

    return $count;
}

/** @return array<string, mixed> */
function ct_customer(float $limit = 100000.0, array $extra = []): array
{
    return array_replace([
        'customer_id' => 'C-100',
        'name' => '格物制造',
        'credit_limit' => $limit,
        'terms' => 'net_30',
    ], $extra);
}

/** @return array<string, mixed> */
function ct_invoice(string $id, float $amount, string $dueDate, float $paid = 0.0, string $status = 'open', array $extra = []): array
{
    return array_replace([
        'invoice_id' => $id,
        'amount' => $amount,
        'paid_amount' => $paid,
        'invoice_date' => '2026-01-01',
        'due_date' => $dueDate,
        'status' => $status,
    ], $extra);
}

$engine = new CreditTermsEngine(['as_of' => '2026-11-25']);
$asOf = '2026-11-25';

echo '格物致知 credit / terms engine tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ================================================================ 1. 账期与到期日

echo '[1/7] 账期与到期日' . PHP_EOL;

$net30 = $engine->terms('net30');
ct_same('net30 别名归一化为 net_30', 'net_30', $net30['code']);
ct_same('net_30 天数为 30 且占用额度', [30, true, 'net'], [$net30['net_days'], $net30['credit_supported'], $net30['kind']]);

$net60 = $engine->terms('NET-60');
ct_same('NET-60 别名归一化为 net_60', 'net_60', $net60['code']);
ct_same('net_60 天数为 60', 60, $net60['net_days']);

$monthly = $engine->terms('月结');
ct_same('月结归一化为 monthly_30', 'monthly_30', $monthly['code']);
ct_same('月结类型与结算天数', ['monthly', 30, 'month_end'], [$monthly['kind'], $monthly['settlement_days'], $monthly['due_basis']]);

$prepay = $engine->terms('预付');
ct_same('预付不占用信用额度', [false, 'prepay'], [$prepay['credit_supported'], $prepay['kind']]);
$cod = $engine->terms('货到付款');
ct_same('货到付款以交付日为到期基准', [false, 'delivery_date'], [$cod['credit_supported'], $cod['due_basis']]);

ct_same('net_30 到期日 11-01 → 12-01', '2026-12-01', $engine->dueDate('net_30', '2026-11-01'));
ct_same('net_60 到期日 11-01 → 12-31', '2026-12-31', $engine->dueDate('net_60', '2026-11-01'));
ct_same('net_90 到期日 11-01 → 2027-01-30', '2027-01-30', $engine->dueDate('net_90', '2026-11-01'));
ct_same('月结 30 天 03-15 → 04-30', '2026-04-30', $engine->dueDate('monthly_30', '2026-03-15'));
ct_same('月结 30 天 02-10 → 03-30（月末 02-28）', '2026-03-30', $engine->dueDate('monthly_30', '2026-02-10'));
ct_same('预付到期日即开票日', '2026-11-01', $engine->dueDate('prepay', '2026-11-01'));
ct_same('货到付款取交付日', '2026-11-20', $engine->dueDate('cod', '2026-11-01', ['delivery_date' => '2026-11-20']));
ct_same('货到付款无交付日退回开票日', '2026-11-01', $engine->dueDate('cod', '2026-11-01'));
ct_same('宽限期 +5 天', '2026-12-06', $engine->dueDate('net_30', '2026-11-01', ['grace_days' => 5]));
ct_throws('未知账期代码抛异常', static fn (): array => $engine->terms('net_45'));
ct_throws('非法开票日抛异常', static fn (): string => $engine->dueDate('net_30', '2026-02-30'));

// ================================================================ 2. 信用额度与超额

echo PHP_EOL . '[2/7] 信用额度与超额' . PHP_EOL;

$invoice50k = [ct_invoice('INV-50K', 50000.0, '2026-12-31')];
$base = $engine->assess(ct_customer(), $invoice50k, ['as_of' => $asOf]);
ct_same('额度 10 万 / 已用 5 万', [100000.0, 50000.0, 50000.0], [
    $base['credit']['limit'],
    $base['credit']['used'],
    $base['credit']['available'],
]);
ct_same('使用率 0.5 且未超额', [0.5, false], [$base['credit']['utilization'], $base['credit']['over_limit']]);
ct_same('额度充足时允许下单', ['allow', true], [$base['credit']['decision'], $base['credit']['can_place_order']]);
ct_same('干净客户风险低 / 无动作', ['low', 'none'], [$base['risk']['level'], $base['credit_action']['action']]);
ct_same('干净客户无 critical/warning', [0, 0, true], [
    $base['summary']['critical'],
    $base['summary']['warning'],
    $base['summary']['ok'],
]);

$tolEqual = $engine->assess(ct_customer(1000.0), [ct_invoice('T-1', 1000.005, '2026-12-31')], ['as_of' => $asOf]);
ct_same('容差内（1000.005→1000.01）不判超额', [1000.01, false, 0.0], [
    $tolEqual['credit']['used'],
    $tolEqual['credit']['over_limit'],
    $tolEqual['credit']['available'],
]);
$tolOver = $engine->assess(ct_customer(1000.0), [ct_invoice('T-2', 1000.02, '2026-12-31')], ['as_of' => $asOf]);
ct_same('超出容差 0.02 判超额', [true, 0.02, 0.0, -0.02], [
    $tolOver['credit']['over_limit'],
    $tolOver['credit']['over_limit_amount'],
    $tolOver['credit']['available'],
    $tolOver['credit']['raw_available'],
]);

$over = $engine->assess(ct_customer(), [ct_invoice('OVER', 100500.0, '2026-12-31')], ['as_of' => $asOf]);
ct_same('已用 100500 > 额度 100000 判超额', [true, 500.0, 0.0, -500.0], [
    $over['credit']['over_limit'],
    $over['credit']['over_limit_amount'],
    $over['credit']['available'],
    $over['credit']['raw_available'],
]);
ct_same('超额客户拒绝新增赊销', ['reject', false], [$over['credit']['decision'], $over['credit']['can_place_order']]);
ct_check('超额输出 CREDIT_OVER_LIMIT', ct_has($over['reasons'], CreditTermsEngine::CODE_OVER_LIMIT));

$approval = $engine->assess(ct_customer(), $invoice50k, ['as_of' => $asOf, 'requested_amount' => 60000.0]);
ct_same('申请 6 万后预计 11 万，落入 10% 审批带', ['allow_with_approval', 110000.0, 10000.0], [
    $approval['credit']['decision'],
    $approval['credit']['projected_used'],
    $approval['credit']['projected_over_limit_amount'],
]);
ct_check('审批带输出 CREDIT_ORDER_OVER_LIMIT_APPROVAL', ct_has($approval['reasons'], CreditTermsEngine::CODE_ORDER_OVER_LIMIT_APPROVAL));

$rejected = $engine->assess(ct_customer(), $invoice50k, ['as_of' => $asOf, 'requested_amount' => 60001.0]);
ct_same('申请 6.0001 万超出审批带 → 拒绝', ['reject', 10001.0], [
    $rejected['credit']['decision'],
    $rejected['credit']['projected_over_limit_amount'],
]);
ct_check('拒绝输出 CREDIT_ORDER_OVER_LIMIT', ct_has($rejected['reasons'], CreditTermsEngine::CODE_ORDER_OVER_LIMIT));

$near = $engine->assess(ct_customer(), [ct_invoice('NEAR', 95000.0, '2026-12-31')], ['as_of' => $asOf]);
ct_same('使用率 95% 触发审批线', ['allow_with_approval', 0.95], [
    $near['credit']['decision'],
    $near['credit']['utilization'],
]);
ct_check('审批线输出 CREDIT_NEAR_LIMIT', ct_has($near['reasons'], CreditTermsEngine::CODE_NEAR_LIMIT));

$frozen = $engine->assess(ct_customer(100000.0, ['status' => 'frozen']), $invoice50k, ['as_of' => $asOf]);
ct_same('冻结客户直接拒绝', ['reject', true], [$frozen['credit']['decision'], $frozen['credit']['frozen']]);
ct_check('冻结输出 CREDIT_ACCOUNT_FROZEN', ct_has($frozen['reasons'], CreditTermsEngine::CODE_ACCOUNT_FROZEN));

$prepayAssess = $engine->assess(ct_customer(100000.0, ['terms' => 'prepay']), [ct_invoice('PRE', 30000.0, '2026-12-31')], ['as_of' => $asOf]);
ct_same('预付账期不占用额度，允许下单', ['allow', false], [
    $prepayAssess['credit']['decision'],
    $prepayAssess['credit']['terms_credit_supported'],
]);
ct_check('预付输出 TERMS_NO_CREDIT info', ct_has($prepayAssess['reasons'], CreditTermsEngine::CODE_TERMS_NO_CREDIT));
ct_same('仅 info 时 summary.ok 为 true', true, $prepayAssess['summary']['ok']);

$missingLimit = $engine->assess([], [ct_invoice('MISS', 1000.0, '2026-12-31')], ['as_of' => $asOf]);
ct_same('未维护额度按 0 处理并判超额', [0.0, true, true, 'reject'], [
    $missingLimit['credit']['limit'],
    $missingLimit['credit']['limit_missing'],
    $missingLimit['credit']['over_limit'],
    $missingLimit['credit']['decision'],
]);
ct_check('未维护额度输出 CREDIT_LIMIT_MISSING', ct_has($missingLimit['reasons'], CreditTermsEngine::CODE_LIMIT_MISSING));

$zeroLimitOrder = $engine->assess(['credit_limit' => 0.0, 'terms' => 'net_30'], [], ['as_of' => $asOf, 'requested_amount' => 100.0]);
ct_same('零额度客户申请 100 元被拒', ['reject', 100.0], [
    $zeroLimitOrder['credit']['decision'],
    $zeroLimitOrder['credit']['projected_over_limit_amount'],
]);

$pending = $engine->assess(ct_customer(), [ct_invoice('PEND', 40000.0, '2026-12-31')], [
    'as_of' => $asOf,
    'pending_exposure' => 70000.0,
]);
ct_same('在途订单占用额度 → 已用 11 万超额', [110000.0, true], [
    $pending['credit']['used'],
    $pending['credit']['over_limit'],
]);
$pendingOff = $engine->assess(ct_customer(), [ct_invoice('PEND', 40000.0, '2026-12-31')], [
    'as_of' => $asOf,
    'pending_exposure' => 70000.0,
    'include_pending' => false,
]);
ct_same('include_pending=false 时不占用额度', [40000.0, false], [
    $pendingOff['credit']['used'],
    $pendingOff['credit']['over_limit'],
]);

// ================================================================ 3. AR 账龄分桶

echo PHP_EOL . '[3/7] AR 账龄分桶' . PHP_EOL;

$agingInvoices = [
    ct_invoice('INV-30', 1000.0, '2026-10-26'),
    ct_invoice('INV-31', 1000.0, '2026-10-25'),
    ct_invoice('INV-90', 1000.0, '2026-08-27'),
    ct_invoice('INV-91', 1000.0, '2026-08-26'),
];
$aging = $engine->aging($agingInvoices, $asOf);
ct_same('账龄桶固定为四档', ['0-30', '31-60', '61-90', '90+'], array_keys($aging['buckets']));
ct_same('逾期 30 天落入 0-30', [1000.0, 1], [$aging['buckets']['0-30']['amount'], $aging['buckets']['0-30']['count']]);
ct_same('逾期 31 天落入 31-60', 1000.0, $aging['buckets']['31-60']['amount']);
ct_same('逾期 90 天落入 61-90', 1000.0, $aging['buckets']['61-90']['amount']);
ct_same('逾期 91 天落入 90+', 1000.0, $aging['buckets']['90+']['amount']);
ct_same('各桶占比 25%', [0.25, 0.25, 0.25, 0.25], [
    $aging['buckets']['0-30']['share'],
    $aging['buckets']['31-60']['share'],
    $aging['buckets']['61-90']['share'],
    $aging['buckets']['90+']['share'],
]);
ct_same('账龄合计 / 逾期 / 最长逾期', [4000.0, 4000.0, 4, 91], [
    $aging['total_outstanding'],
    $aging['overdue_amount'],
    $aging['overdue_count'],
    $aging['max_days_past_due'],
]);
ct_same('加权平均逾期天数 60.5', 60.5, $aging['weighted_avg_days_past_due']);
ct_same('最早到期日 2026-08-26', '2026-08-26', $aging['oldest_due_date']);

$notDue = $engine->aging([
    ct_invoice('FUTURE', 500.0, '2026-12-31'),
    ct_invoice('TODAY', 500.0, '2026-11-25'),
], $asOf);
ct_same('未到期发票不判逾期', [0, 0.0, 1000.0, 500.0], [
    $notDue['overdue_count'],
    $notDue['overdue_amount'],
    $notDue['not_due_amount'],
    $notDue['due_today_amount'],
]);
ct_same('未到期发票仍落在 0-30 桶', 1000.0, $notDue['buckets']['0-30']['amount']);

$partial = $engine->aging([ct_invoice('PART', 1000.0, '2026-12-31', 400.0)], $asOf);
ct_same('部分收款按净额计账龄', [600.0, 600.0], [
    $partial['invoices'][0]['outstanding'],
    $partial['total_outstanding'],
]);

$closed = $engine->aging([ct_invoice('CLOSED', 1000.0, '2026-12-31', 1000.0, 'paid')], $asOf);
ct_same('已结清发票不计入 AR', [0.0, 1], [$closed['total_outstanding'], $closed['closed_count']]);

$void = $engine->aging([ct_invoice('VOID', 1000.0, '2026-12-31', 0.0, 'void')], $asOf);
ct_same('作废发票不计入 AR', [0.0, 1, null], [
    $void['total_outstanding'],
    $void['excluded_count'],
    $void['invoices'][0]['bucket'],
]);

$overpaid = $engine->aging([ct_invoice('OVERPAID', 1000.0, '2026-12-31', 1200.0)], $asOf);
ct_check('超收发票输出 INVOICE_OVERPAID 告警', ct_has($overpaid['reasons'], CreditTermsEngine::CODE_INVOICE_OVERPAID));
ct_same('超收发票未结金额为 0', [0.0, true], [$overpaid['total_outstanding'], $overpaid['invoices'][0]['overpaid']]);

$drift = $engine->aging([ct_invoice('DRIFT', 1000.0, '2026-12-31', 0.0, 'paid')], $asOf);
ct_check('已结清状态仍有余额输出 INVOICE_STATUS_DRIFT', ct_has($drift['reasons'], CreditTermsEngine::CODE_INVOICE_STATUS_DRIFT));
ct_same('状态漂移发票仍按未结应收计入', [1000.0, true], [
    $drift['total_outstanding'],
    $drift['invoices'][0]['status_mismatch'],
]);

$currency = $engine->aging([ct_invoice('USD', 1000.0, '2026-12-31', 0.0, 'open', ['currency' => 'USD'])], $asOf);
ct_check('币种不一致输出 INVOICE_CURRENCY_MISMATCH', ct_has($currency['reasons'], CreditTermsEngine::CODE_INVOICE_CURRENCY_MISMATCH));

$dueBeforeIssue = $engine->aging([
    ['invoice_id' => 'DBI', 'amount' => 1000.0, 'invoice_date' => '2026-11-10', 'due_date' => '2026-11-01', 'status' => 'open'],
], $asOf);
ct_check('到期日早于开票日输出 INVOICE_DUE_BEFORE_ISSUE', ct_has($dueBeforeIssue['reasons'], CreditTermsEngine::CODE_INVOICE_DUE_BEFORE_ISSUE));

$emptyAging = $engine->aging([], $asOf);
ct_same('空 AR：合计 / 加权账龄 / 占比都为 0', [0.0, 0.0, 0.0, 0.0], [
    $emptyAging['total_outstanding'],
    $emptyAging['weighted_avg_days_past_due'],
    $emptyAging['buckets']['0-30']['share'],
    $emptyAging['buckets']['90+']['share'],
]);

// ================================================================ 4. 逾期判定

echo PHP_EOL . '[4/7] 逾期判定' . PHP_EOL;

$dueToday = $engine->overdue([ct_invoice('TODAY', 1000.0, '2026-11-25')], $asOf);
ct_same('到期当天不算逾期', [0, false], [$dueToday['count'], $dueToday['has_overdue']]);

$dueYesterday = $engine->overdue([ct_invoice('YESTERDAY', 1000.0, '2026-11-24')], $asOf);
ct_same('逾期 1 天被识别', [1, 1000.0, 1], [
    $dueYesterday['count'],
    $dueYesterday['amount'],
    $dueYesterday['max_days_past_due'],
]);

$overdueMixed = $engine->overdue([
    ct_invoice('OD-1', 1000.0, '2026-11-24'),
    ct_invoice('OD-95', 2000.0, '2026-08-22'),
    ct_invoice('OD-FUTURE', 3000.0, '2026-12-31'),
], $asOf);
ct_same('逾期明细只含已逾期未结发票', [2, 3000.0, 95], [
    $overdueMixed['count'],
    $overdueMixed['amount'],
    $overdueMixed['max_days_past_due'],
]);

$severe = $engine->assess(ct_customer(), [ct_invoice('SEV', 30000.0, '2026-08-22')], ['as_of' => $asOf]);
ct_same('逾期 95 天识别为严重逾期', [95, 30000.0], [
    $severe['overdue']['max_days_past_due'],
    $severe['overdue']['amount'],
]);
ct_check('严重逾期输出 AR_SEVERE_OVERDUE critical', ct_has($severe['reasons'], CreditTermsEngine::CODE_AR_SEVERE_OVERDUE));
$severeReason = null;
foreach ($severe['reasons'] as $reason) {
    if ($reason['code'] === CreditTermsEngine::CODE_AR_SEVERE_OVERDUE) {
        $severeReason = $reason;
    }
}
ct_same('严重逾期原因为 critical 级别', 'critical', $severeReason['severity'] ?? null);

$moderate = $engine->assess(ct_customer(), [ct_invoice('MOD', 20000.0, '2026-10-11')], ['as_of' => $asOf]);
ct_same('逾期 45 天 / 90 天阈值内仍为警告', [45, 'watch'], [
    $moderate['overdue']['max_days_past_due'],
    $moderate['credit_action']['action'],
]);
ct_check('普通逾期输出 AR_OVERDUE warning', ct_has($moderate['reasons'], CreditTermsEngine::CODE_AR_OVERDUE));

$noOverdue = $engine->assess(ct_customer(), $invoice50k, ['as_of' => $asOf]);
ct_check('无逾期不输出 AR_OVERDUE / AR_SEVERE_OVERDUE', !ct_has($noOverdue['reasons'], CreditTermsEngine::CODE_AR_OVERDUE)
    && !ct_has($noOverdue['reasons'], CreditTermsEngine::CODE_AR_SEVERE_OVERDUE));

// ================================================================ 5. 风险与冻结 / 解冻

echo PHP_EOL . '[5/7] 风险等级与冻结 / 解冻建议' . PHP_EOL;

ct_same('干净客户风险分 2 / 低风险', [2, 'low'], [$base['risk']['score'], $base['risk']['level']]);
ct_same('严重逾期 95 天 → 高风险 + 冻结建议', ['high', 47, 'freeze_suggested', true], [
    $severe['risk']['level'],
    $severe['risk']['score'],
    $severe['credit_action']['action'],
    $severe['credit_action']['suggest_freeze'],
]);
ct_check('冻结建议输出 CREDIT_FREEZE_SUGGESTED critical', ct_has($severe['reasons'], CreditTermsEngine::CODE_FREEZE_SUGGESTED));

$overFreeze = $engine->assess(ct_customer(), [ct_invoice('OVER-130', 130000.0, '2026-12-31')], ['as_of' => $asOf]);
ct_same('超额 30% → 高风险 + 冻结建议', [1.3, 'high', 45, 'freeze_suggested'], [
    $overFreeze['credit']['utilization'],
    $overFreeze['risk']['level'],
    $overFreeze['risk']['score'],
    $overFreeze['credit_action']['action'],
]);

$critical = $engine->assess(ct_customer(), [ct_invoice('CRIT', 105000.0, '2026-08-22')], ['as_of' => $asOf]);
ct_same('超额 + 严重逾期 → critical / 87 分', ['critical', 87, 'freeze_suggested'], [
    $critical['risk']['level'],
    $critical['risk']['score'],
    $critical['credit_action']['action'],
]);

$watch = $engine->assess(ct_customer(), [ct_invoice('WATCH', 85000.0, '2026-12-31')], ['as_of' => $asOf]);
ct_same('使用率 85% → 观察名单', ['watch', false], [
    $watch['credit_action']['action'],
    $watch['credit_action']['suggest_freeze'],
]);
ct_check('观察名单输出 CREDIT_WATCH warning', ct_has($watch['reasons'], CreditTermsEngine::CODE_WATCH));

$frozenClean = $engine->assess(ct_customer(100000.0, ['status' => 'frozen']), [ct_invoice('FZ-OK', 20000.0, '2026-12-31')], ['as_of' => $asOf]);
ct_same('冻结但账况干净 → 建议解冻', ['unfreeze_suggested', true, 'low', 8], [
    $frozenClean['credit_action']['action'],
    $frozenClean['credit_action']['suggest_unfreeze'],
    $frozenClean['risk']['level'],
    $frozenClean['risk']['score'],
]);
ct_check('解冻建议输出 CREDIT_UNFREEZE_SUGGESTED', ct_has($frozenClean['reasons'], CreditTermsEngine::CODE_UNFREEZE_SUGGESTED));

$frozenOverdue = $engine->assess(ct_customer(100000.0, ['status' => 'frozen']), [ct_invoice('FZ-OD', 20000.0, '2026-10-11')], ['as_of' => $asOf]);
ct_same('冻结且逾期 45 天 → 保持冻结', ['keep_frozen', false, 'medium', 35], [
    $frozenOverdue['credit_action']['action'],
    $frozenOverdue['credit_action']['suggest_unfreeze'],
    $frozenOverdue['risk']['level'],
    $frozenOverdue['risk']['score'],
]);
ct_check('保持冻结输出 CREDIT_KEEP_FROZEN', ct_has($frozenOverdue['reasons'], CreditTermsEngine::CODE_KEEP_FROZEN));

$metrics = $engine->assess(ct_customer(100000.0, [
    'metrics' => [
        'metric_date' => '2026-11-24',
        'gmv' => 12345.67,
        'response_rate' => 60.0,
        'delivery_score' => 3.2,
        'quality_score' => 4.0,
    ],
]), [ct_invoice('METRIC', 10000.0, '2026-12-31')], ['as_of' => $asOf]);
ct_same('弱指标信号数量 2', 2, count($metrics['risk']['metrics']['weak_signals']));
ct_same('指标原样回显 GMV / 响应率', [12345.67, 60.0], [
    $metrics['risk']['metrics']['gmv'],
    $metrics['risk']['metrics']['response_rate'],
]);
ct_same('弱指标加项最多 8 分', [8, 2], [
    $metrics['risk']['score'],
    ct_count_code($metrics['reasons'], CreditTermsEngine::CODE_METRIC_WEAK),
]);

$concentration = $engine->assess(ct_customer(), $agingInvoices, ['as_of' => $asOf]);
ct_check('90+ 账龄占比 25% 输出集中度告警', ct_has($concentration['reasons'], CreditTermsEngine::CODE_AR_AGING_CONCENTRATION));
ct_same('账龄集中度告警为 warning', 'warning', (static function (array $reasons): string {
    foreach ($reasons as $reason) {
        if ($reason['code'] === CreditTermsEngine::CODE_AR_AGING_CONCENTRATION) {
            return $reason['severity'];
        }
    }

    return 'missing';
})($concentration['reasons']));

$rank = [CreditTermsEngine::SEVERITY_CRITICAL => 0, CreditTermsEngine::SEVERITY_WARNING => 1, CreditTermsEngine::SEVERITY_INFO => 2];
$ordered = true;
$lastRank = -1;
foreach ($concentration['reasons'] as $reason) {
    $current = $rank[$reason['severity']] ?? 9;
    if ($current < $lastRank) {
        $ordered = false;
    }
    $lastRank = $current;
}
ct_check('reasons 按 critical → warning → info 排序', $ordered);

// ================================================================ 6. 分期 / 账期计划

echo PHP_EOL . '[6/7] 分期 / 账期计划' . PHP_EOL;

$plan = $engine->installmentPlan([
    'total' => 3600.0,
    'installments' => 3,
    'first_due' => '2026-12-01',
    'interval' => 'monthly',
]);
ct_same('三期等额 3600 → 1200 / 1200 / 1200', [1200.0, 1200.0, 1200.0], array_column($plan['installments'], 'amount'));
ct_same('按月分摊到期日', ['2026-12-01', '2027-01-01', '2027-02-01'], array_column($plan['installments'], 'due_date'));
ct_same('首末期与合计校验', ['2026-12-01', '2027-02-01', true], [
    $plan['first_due'],
    $plan['last_due'],
    $plan['totals']['matches_total'],
]);

$rounding = $engine->installmentPlan(['total' => 1000.0, 'installments' => 3, 'first_due' => '2026-12-01']);
ct_same('1000 三等分尾差归入末期', [333.33, 333.33, 333.34], array_column($rounding['installments'], 'amount'));
ct_same('尾差方案合计仍为 1000', [1000.0, 0.0], [
    $rounding['totals']['amount'],
    $rounding['totals']['difference'],
]);

$explicit = $engine->installmentPlan([
    'total' => 1000.0,
    'amounts' => [400.0, 600.0],
    'first_due' => '2026-12-01',
]);
ct_same('显式金额分期', ['explicit', [400.0, 600.0]], [
    $explicit['method'],
    array_column($explicit['installments'], 'amount'),
]);

$ratioPlan = $engine->installmentPlan([
    'total' => 1000.0,
    'ratios' => [0.5, 0.5],
    'first_due' => '2026-12-01',
]);
ct_same('比例分期 50% / 50%', ['ratio', [500.0, 500.0]], [
    $ratioPlan['method'],
    array_column($ratioPlan['installments'], 'amount'),
]);

$explicitDates = $engine->installmentPlan([
    'total' => 1000.0,
    'installments' => 2,
    'due_dates' => ['2026-12-10', '2027-01-10'],
]);
ct_same('显式到期日优先', ['2026-12-10', '2027-01-10'], array_column($explicitDates['installments'], 'due_date'));

$monthEnd = $engine->installmentPlan(['total' => 3600.0, 'installments' => 3, 'first_due' => '2026-01-31']);
ct_same('月末分期夹取（1-31 → 2-28 → 3-31）', ['2026-01-31', '2026-02-28', '2026-03-31'], array_column($monthEnd['installments'], 'due_date'));

$daysPlan = $engine->installmentPlan([
    'total' => 3000.0,
    'installments' => 3,
    'first_due' => '2026-12-01',
    'interval' => 'days',
    'interval_days' => 15,
]);
ct_same('按天间隔 15 天', ['2026-12-01', '2026-12-16', '2026-12-31'], array_column($daysPlan['installments'], 'due_date'));
ct_same('interval_days 回显', 15, $daysPlan['interval_days']);

ct_throws('分期总额 <= 0 抛异常', static fn (): array => $engine->installmentPlan(['total' => 0.0, 'installments' => 3, 'first_due' => '2026-12-01']));
ct_throws('分期数 0 抛异常', static fn (): array => $engine->installmentPlan(['total' => 100.0, 'installments' => 0, 'first_due' => '2026-12-01']));
ct_throws('比例合计 != 1 抛异常', static fn (): array => $engine->installmentPlan(['total' => 100.0, 'ratios' => [0.6, 0.3], 'first_due' => '2026-12-01']));
ct_throws('显式金额合计 != total 抛异常', static fn (): array => $engine->installmentPlan(['total' => 1000.0, 'amounts' => [400.0, 500.0], 'first_due' => '2026-12-01']));
ct_throws('due_dates 数量不匹配抛异常', static fn (): array => $engine->installmentPlan(['total' => 1000.0, 'installments' => 2, 'due_dates' => ['2026-12-10']]));
ct_throws('未知 interval 抛异常', static fn (): array => $engine->installmentPlan(['total' => 100.0, 'installments' => 2, 'first_due' => '2026-12-01', 'interval' => 'weekly']));
ct_throws('缺少 first_due 抛异常', static fn (): array => $engine->installmentPlan(['total' => 100.0, 'installments' => 2]));

// ================================================================ 7. 输出结构 / 边界

echo PHP_EOL . '[7/7] 输出结构与非法输入边界' . PHP_EOL;

$requiredTop = ['as_of', 'currency', 'customer', 'terms', 'credit', 'aging', 'overdue', 'risk', 'credit_action', 'reasons', 'summary'];
$missingKeys = array_diff($requiredTop, array_keys($base));
ct_same('assess 顶层字段完整', [], array_values($missingKeys));
ct_same('as_of / 客户 / 账期回显', ['2026-11-25', 'C-100', 'net_30'], [
    $base['as_of'],
    $base['customer']['id'],
    $base['terms']['code'],
]);
ct_same('账龄桶顺序固定', ['0-30', '31-60', '61-90', '90+'], array_keys($base['aging']['buckets']));

$structured = true;
foreach ($concentration['reasons'] as $reason) {
    if (!is_string($reason['code'] ?? null) || $reason['code'] === '') {
        $structured = false;
    }
    if (!in_array($reason['severity'] ?? '', ['critical', 'warning', 'info'], true)) {
        $structured = false;
    }
    if (!is_string($reason['scope'] ?? null) || $reason['scope'] === '') {
        $structured = false;
    }
    if (!array_key_exists('invoice_id', $reason) || !($reason['invoice_id'] === null || is_string($reason['invoice_id']))) {
        $structured = false;
    }
    if (!array_key_exists('amount', $reason) || !($reason['amount'] === null || is_float($reason['amount']))) {
        $structured = false;
    }
    if (!is_string($reason['message'] ?? null) || $reason['message'] === '') {
        $structured = false;
    }
}
ct_check('reasons 结构完整（code/severity/scope/invoice_id/amount/message）', $structured);

$dateOk = true;
foreach ($concentration['aging']['invoices'] as $invoice) {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $invoice['due_date']) !== 1) {
        $dateOk = false;
    }
    if (!in_array($invoice['bucket'], ['0-30', '31-60', '61-90', '90+'], true)) {
        $dateOk = false;
    }
}
ct_check('发票到期日为 YYYY-MM-DD 且桶值合法', $dateOk);

$summaryConsistent = $concentration['summary']['critical'] === ct_count_severity($concentration['reasons'], 'critical')
    && $concentration['summary']['warning'] === ct_count_severity($concentration['reasons'], 'warning')
    && $concentration['summary']['info'] === ct_count_severity($concentration['reasons'], 'info')
    && $concentration['summary']['ok'] === ($concentration['summary']['critical'] === 0 && $concentration['summary']['warning'] === 0);
ct_check('summary 计数与 reasons 一致', $summaryConsistent);

$idempotent = json_encode($engine->assess(ct_customer(), $agingInvoices, ['as_of' => $asOf]), JSON_UNESCAPED_UNICODE)
    === json_encode($engine->assess(ct_customer(), $agingInvoices, ['as_of' => $asOf]), JSON_UNESCAPED_UNICODE);
ct_check('同一输入两次评估结果一致', $idempotent);

$position = $engine->creditPosition(ct_customer(), $invoice50k, ['as_of' => $asOf]);
ct_same('creditPosition 与 assess 口径一致', [50000.0, 'allow'], [$position['used'], $position['decision']]);

$profile = $engine->riskProfile(ct_customer(), [ct_invoice('PROF', 30000.0, '2026-08-22')], ['as_of' => $asOf]);
ct_same('riskProfile 返回风险 + 动作', ['high', 'freeze_suggested'], [
    $profile['risk']['level'],
    $profile['credit_action']['action'],
]);

ct_throws('非法 as_of 抛异常', static fn (): array => $engine->aging([], '2026-13-01'));
ct_throws('负信用额度抛异常', static fn (): array => $engine->assess(['credit_limit' => -1.0], []));
ct_throws('非数组发票抛异常', static fn (): array => $engine->aging(['not-an-array'], $asOf));
ct_throws('发票缺少 amount 抛异常', static fn (): array => $engine->aging([['invoice_id' => 'X', 'due_date' => '2026-12-31']], $asOf));
ct_throws('发票未知账期抛异常', static fn (): array => $engine->aging([
    ['invoice_id' => 'X', 'amount' => 100.0, 'invoice_date' => '2026-01-01', 'terms' => 'net_45'],
], $asOf));
ct_throws('非法容差构造抛异常', static fn (): CreditTermsEngine => new CreditTermsEngine(['tolerance' => -1.0]));

$blank = $engine->assess([], [], ['as_of' => $asOf]);
ct_same('空客户空 AR 仍返回完整结构', [0.0, true, 0.0], [
    $blank['credit']['limit'],
    $blank['credit']['limit_missing'],
    $blank['aging']['total_outstanding'],
]);
ct_same('空输入默认账期 net_30 并留痕', ['net_30', true], [
    $blank['terms']['code'],
    ct_has($blank['reasons'], CreditTermsEngine::CODE_TERMS_DEFAULTED),
]);

ct_same('空 AR 零额度仍允许（无申请）', 'allow', $blank['credit']['decision']);
ct_same('空 AR 无风险动作', ['low', 'none'], [$blank['risk']['level'], $blank['credit_action']['action']]);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

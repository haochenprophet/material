<?php
declare(strict_types=1);

/**
 * 总账 / 复式记账领域测试（纯数组、无 DB、无 Composer、无 PHPUnit）。
 * 用法：php material/platform/tests/general-ledger.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/Data/GeneralLedger.php';

$pass = 0;
$fail = 0;
$failures = [];

function gl_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail, $failures;
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
        return;
    }
    $fail++;
    $failures[] = $label . ($detail !== '' ? '：' . $detail : '');
    echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL;
}

/** @return list<string> */
function gl_codes(array $result): array
{
    $codes = [];
    foreach (($result['errors'] ?? []) as $error) {
        if (is_array($error) && isset($error['code']) && is_string($error['code'])) {
            $codes[] = $error['code'];
        }
    }

    return $codes;
}

function gl_has_code(array $result, string $code): bool
{
    return in_array($code, gl_codes($result), true);
}

function gl_money(float $expected, float $actual): bool
{
    return abs($expected - $actual) < 0.0001;
}

/** @param list<array<string, mixed>> $rows */
function gl_row(array $rows, string $code): ?array
{
    foreach ($rows as $row) {
        if ((string) ($row['code'] ?? '') === $code) {
            return $row;
        }
    }

    return null;
}

/** @param list<array<string, mixed>> $parties */
function gl_party(array $parties, string $party): ?array
{
    foreach ($parties as $row) {
        if ((string) ($row['party'] ?? '') === $party) {
            return $row;
        }
    }

    return null;
}

/**
 * @param list<array<string, mixed>> $lines
 * @return array<string, mixed>
 */
function gl_entry(string $id, string $period, array $lines, string $memo = ''): array
{
    return [
        'id' => $id,
        'period' => $period,
        'date' => $period . '-15',
        'memo' => $memo,
        'ref' => $id,
        'lines' => $lines,
    ];
}

echo '物料平台 总账/复式记账 tests · PHP ' . PHP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------------------
echo '[1] 科目表与分录校验' . PHP_EOL;
// ---------------------------------------------------------------------------
$gl = new GeneralLedger();
$types = [];
foreach ($gl->chart() as $account) {
    $types[$account['type']] = true;
}
ksort($types);
gl_check(
    '科目表覆盖资产/负债/权益/收入/费用五类',
    array_keys($types) === ['asset', 'equity', 'expense', 'liability', 'revenue']
);

$arAccount = $gl->account('1122');
gl_check(
    '应收账款为资产并启用客户辅助核算',
    is_array($arAccount) && $arAccount['type'] === 'asset' && $arAccount['aux_type'] === 'customer'
);

$apAccount = $gl->account('2202');
gl_check(
    '应付账款为负债并启用供应商辅助核算',
    is_array($apAccount) && $apAccount['type'] === 'liability' && $apAccount['aux_type'] === 'supplier'
);

$unbalanced = $gl->post(gl_entry('BAD-1', '2026-11', [
    ['account' => '1002', 'debit' => 100.0],
    ['account' => '6001', 'credit' => 90.0],
]));
gl_check(
    '不平衡分录被拒绝',
    $unbalanced['ok'] === false && $unbalanced['posted'] === false && gl_has_code($unbalanced, 'ENTRY_UNBALANCED')
);
gl_check('被拒绝的分录不落账', $gl->entryCount() === 0);

$oneLine = $gl->validateEntry(gl_entry('BAD-2', '2026-11', [
    ['account' => '1002', 'debit' => 100.0],
]));
gl_check('单条分录被拒绝', gl_has_code($oneLine, 'ENTRY_TOO_FEW_LINES'));

$bothSides = $gl->validateEntry(gl_entry('BAD-3', '2026-11', [
    ['account' => '1002', 'debit' => 100.0, 'credit' => 100.0],
]));
gl_check('单条明细同时借贷被拒绝', gl_has_code($bothSides, 'LINE_BOTH_SIDES'));

$zero = $gl->validateEntry(gl_entry('BAD-4', '2026-11', [
    ['account' => '1002', 'debit' => 0.0],
    ['account' => '6001', 'credit' => 0.0],
]));
gl_check('零金额被拒绝', gl_has_code($zero, 'LINE_ZERO_AMOUNT'));

$negative = $gl->validateEntry(gl_entry('BAD-5', '2026-11', [
    ['account' => '1002', 'debit' => -5.0],
    ['account' => '6001', 'credit' => -5.0],
]));
gl_check('负金额被拒绝', gl_has_code($negative, 'LINE_NEGATIVE_AMOUNT'));

$unknown = $gl->validateEntry(gl_entry('BAD-6', '2026-11', [
    ['account' => '9999', 'debit' => 100.0],
    ['account' => '1002', 'credit' => 100.0],
]));
gl_check('未知科目被拒绝', gl_has_code($unknown, 'ACCOUNT_UNKNOWN'));

$mismatch = $gl->validateEntry([
    'id' => 'BAD-7',
    'period' => '2026-11',
    'date' => '2026-12-01',
    'lines' => [
        ['account' => '1002', 'debit' => 100.0],
        ['account' => '6001', 'credit' => 100.0],
    ],
]);
gl_check('日期与会计期间不一致被拒绝', gl_has_code($mismatch, 'ENTRY_PERIOD_DATE_MISMATCH'));

$missingParty = $gl->validateEntry(gl_entry('BAD-8', '2026-11', [
    ['account' => '1122', 'debit' => 100.0],
    ['account' => '6001', 'credit' => 100.0],
]));
gl_check('AR 科目缺少客户辅助核算被拒绝', gl_has_code($missingParty, 'PARTY_REQUIRED'));

$partyNotApplicable = $gl->validateEntry(gl_entry('BAD-9', '2026-11', [
    ['account' => '1002', 'debit' => 100.0, 'party' => 'CUST-X'],
    ['account' => '6001', 'credit' => 100.0],
]));
gl_check('非辅助核算科目指定 party 被拒绝', gl_has_code($partyNotApplicable, 'PARTY_NOT_APPLICABLE'));

$tooSmall = $gl->validateEntry(gl_entry('BAD-10', '2026-11', [
    ['account' => '1002', 'debit' => 0.004],
    ['account' => '6001', 'credit' => 0.004],
]));
gl_check('低于金额精度的分录被拒绝', gl_has_code($tooSmall, 'LINE_AMOUNT_TOO_SMALL'));

$structured = true;
foreach ([$unbalanced, $oneLine, $bothSides, $zero, $negative, $unknown, $mismatch, $missingParty] as $result) {
    foreach ($result['errors'] as $error) {
        if (!is_string($error['code'] ?? null) || $error['code'] === '') {
            $structured = false;
        }
        if (($error['severity'] ?? '') !== 'error') {
            $structured = false;
        }
        if (!is_string($error['message'] ?? null) || $error['message'] === '') {
            $structured = false;
        }
        if (!array_key_exists('field', $error) || !array_key_exists('line', $error)) {
            $structured = false;
        }
    }
}
gl_check(
    '错误对象结构完整（code/severity/message/field/line）',
    $structured && count($unbalanced['errors']) > 0
);

$rounding = new GeneralLedger();
$rounded = $rounding->post(gl_entry('ROUND-1', '2026-11', [
    ['account' => '1403', 'debit' => 33.333],
    ['account' => '1002', 'debit' => 66.667],
    ['account' => '4001', 'credit' => 100.0],
]));
gl_check(
    '金额按 2 位四舍五入后过账',
    $rounded['ok'] === true
    && gl_money(100.0, (float) $rounded['entry']['debit'])
    && gl_money(100.0, (float) $rounded['entry']['credit'])
);

$auto = new GeneralLedger();
$autoResult = $auto->post(gl_entry('', '2026-11', [
    ['account' => '1001', 'debit' => 10.0],
    ['account' => '4001', 'credit' => 10.0],
]));
gl_check(
    '自动生成分录编号',
    $autoResult['ok'] === true
    && str_starts_with((string) $autoResult['entry']['id'], 'JE-')
    && $auto->entryCount() === 1
);

$duplicate = new GeneralLedger();
$duplicateFirst = $duplicate->post(gl_entry('DUP-1', '2026-11', [
    ['account' => '1001', 'debit' => 10.0],
    ['account' => '4001', 'credit' => 10.0],
]));
$duplicateSecond = $duplicate->post(gl_entry('DUP-1', '2026-11', [
    ['account' => '1001', 'debit' => 20.0],
    ['account' => '4001', 'credit' => 20.0],
]));
gl_check(
    '重复分录号被拒绝',
    $duplicateFirst['ok'] === true && $duplicateSecond['ok'] === false && gl_has_code($duplicateSecond, 'ENTRY_DUPLICATE_ID')
);

$invalidChartThrew = false;
try {
    new GeneralLedger([['code' => '9999', 'name' => '未知科目', 'type' => 'mystery']]);
} catch (InvalidArgumentException) {
    $invalidChartThrew = true;
}
gl_check('非法科目类型在构造时被拒绝', $invalidChartThrew);

// ---------------------------------------------------------------------------
echo PHP_EOL . '[2] 过账、试算平衡与科目余额' . PHP_EOL;
// ---------------------------------------------------------------------------
$gl = new GeneralLedger();

$entryAInput = gl_entry('NOV-001', '2026-11', [
    ['account' => '1122', 'debit' => 1130.0, 'party' => 'CUST-1', 'memo' => '赊销'],
    ['account' => '6001', 'credit' => 1000.0, 'memo' => '销售收入'],
    ['account' => '2221', 'credit' => 130.0, 'memo' => '销项税'],
], '销售订单 SO-1001');
$entryAInput['ref'] = 'sales_order:SO-1001';
$entryA = $gl->post($entryAInput);
gl_check(
    '销售分录过账成功',
    $entryA['ok'] === true && $entryA['entry']['ref'] === 'sales_order:SO-1001'
);

$arBeforeCollection = $gl->accountsReceivable('2026-11');
$cust1Before = gl_party($arBeforeCollection['parties'], 'CUST-1');
gl_check(
    'AR 辅助核算按客户汇总',
    $arBeforeCollection['ok'] === true
    && $arBeforeCollection['reconciled'] === true
    && is_array($cust1Before)
    && gl_money(1130.0, (float) $cust1Before['balance'])
    && $cust1Before['side'] === 'debit'
);
gl_check(
    'AR 辅助账与控制科目勾稽一致',
    gl_money(1130.0, (float) $arBeforeCollection['control']['balance'])
    && gl_money(0.0, (float) $arBeforeCollection['difference'])
);

$entryB = $gl->post(gl_entry('NOV-002', '2026-11', [
    ['account' => '1002', 'debit' => 1130.0, 'memo' => '收款'],
    ['account' => '1122', 'credit' => 1130.0, 'party' => 'CUST-1', 'memo' => '冲销应收'],
], '支付 PAY-1001'));

$entryC = $gl->post(gl_entry('NOV-003', '2026-11', [
    ['account' => '1403', 'debit' => 500.0, 'memo' => '采购入库'],
    ['account' => '2202', 'credit' => 500.0, 'party' => 'SUP-1', 'memo' => '应付供应商'],
], '采购单 PO-2001'));
gl_check('采购分录过账成功', $entryC['ok'] === true);

$apReport = $gl->accountsPayable('2026-11');
$sup1 = gl_party($apReport['parties'], 'SUP-1');
gl_check(
    'AP 辅助核算按供应商汇总',
    $apReport['ok'] === true
    && $apReport['reconciled'] === true
    && is_array($sup1)
    && gl_money(-500.0, (float) $sup1['balance'])
    && $sup1['side'] === 'credit'
    && gl_money(-500.0, (float) $apReport['control']['balance'])
);

$entryE = $gl->post(gl_entry('NOV-004', '2026-11', [
    ['account' => '6601', 'debit' => 80.0, 'memo' => '销售费用'],
    ['account' => '1002', 'credit' => 80.0, 'memo' => '银行付款'],
]));
gl_check(
    '四张期间内分录全部过账',
    $entryB['ok'] === true && $entryE['ok'] === true && $gl->entryCount() === 4
);

$tbNov = $gl->trialBalance('2026-11');
gl_check(
    '试算平衡表借贷合计相等',
    $tbNov['ok'] === true
    && $tbNov['balanced'] === true
    && gl_money(2840.0, (float) $tbNov['totals']['debit'])
    && gl_money(2840.0, (float) $tbNov['totals']['credit'])
);

$bankRow = gl_row($tbNov['rows'], '1002');
gl_check(
    '试算表银行存款余额 1050',
    is_array($bankRow) && gl_money(1050.0, (float) $bankRow['balance'])
);

$bank = $gl->accountBalance('1002', '2026-11');
gl_check(
    '科目余额：银行存款 1050 借方',
    $bank['ok'] === true
    && gl_money(1050.0, (float) $bank['balance'])
    && $bank['side'] === 'debit'
    && gl_money(1050.0, (float) $bank['normal_amount'])
);

$apBalance = $gl->accountBalance('2202', '2026-11');
gl_check(
    '科目余额：应付账款 500 贷方',
    $apBalance['ok'] === true
    && gl_money(-500.0, (float) $apBalance['balance'])
    && $apBalance['side'] === 'credit'
    && gl_money(500.0, (float) $apBalance['normal_amount'])
);

$before = $gl->accountBalance('1002', '2026-10');
gl_check(
    '期间过滤：10 月无发生额',
    $before['ok'] === true && gl_money(0.0, (float) $before['balance']) && $before['side'] === null
);

$arBalance = $gl->accountBalance('1122', '2026-11');
gl_check('应收账款收回后余额归零', $arBalance['ok'] === true && gl_money(0.0, (float) $arBalance['balance']));

$entryD = $gl->post(gl_entry('DEC-001', '2026-12', [
    ['account' => '2202', 'debit' => 500.0, 'party' => 'SUP-1', 'memo' => '支付供应商'],
    ['account' => '1002', 'credit' => 500.0, 'memo' => '银行付款'],
], '支付 PAY-2001'));
$entryF = $gl->post(gl_entry('DEC-002', '2026-12', [
    ['account' => '1122', 'debit' => 200.0, 'party' => 'CUST-2', 'memo' => '赊销'],
    ['account' => '6001', 'credit' => 200.0, 'memo' => '销售收入'],
], '销售订单 SO-1002'));
gl_check('跨期间分录过账成功', $entryD['ok'] === true && $entryF['ok'] === true);

$tbNovAgain = $gl->trialBalance('2026-11');
$tbDec = $gl->trialBalance('2026-12');
gl_check(
    '试算表按期间滚动',
    gl_money(2840.0, (float) $tbNovAgain['totals']['debit'])
    && gl_money(3540.0, (float) $tbDec['totals']['debit'])
    && $tbDec['balanced'] === true
);

$arDec = $gl->accountsReceivable('2026-12');
$cust2 = gl_party($arDec['parties'], 'CUST-2');
gl_check(
    'AR 辅助核算跨期余额正确',
    $arDec['ok'] === true
    && $arDec['reconciled'] === true
    && is_array($cust2)
    && gl_money(200.0, (float) $cust2['balance'])
    && gl_money(200.0, (float) $arDec['control']['balance'])
);

$apDec = $gl->accountsPayable('2026-12');
$sup1Dec = gl_party($apDec['parties'], 'SUP-1');
gl_check(
    'AP 辅助核算付款后余额归零',
    $apDec['ok'] === true
    && $apDec['reconciled'] === true
    && is_array($sup1Dec)
    && gl_money(0.0, (float) $sup1Dec['balance'])
    && gl_money(0.0, (float) $apDec['control']['balance'])
);

$cust1Dec = $gl->accountBalance('1122', '2026-12', 'CUST-1');
$cust2Dec = $gl->accountBalance('1122', '2026-12', 'CUST-2');
gl_check(
    '科目余额支持按客户过滤',
    $cust1Dec['ok'] === true
    && gl_money(0.0, (float) $cust1Dec['balance'])
    && $cust2Dec['ok'] === true
    && gl_money(200.0, (float) $cust2Dec['balance'])
);

// ---------------------------------------------------------------------------
echo PHP_EOL . '[3] 利润表与资产负债表' . PHP_EOL;
// ---------------------------------------------------------------------------
$plNov = $gl->profitAndLoss('2026-11');
gl_check(
    'P&L：11 月收入 1000 / 费用 80 / 净利 920',
    $plNov['ok'] === true
    && gl_money(1000.0, (float) $plNov['totals']['revenue'])
    && gl_money(80.0, (float) $plNov['totals']['expense'])
    && gl_money(920.0, (float) $plNov['totals']['net_income'])
);

$revenueRow = gl_row($plNov['revenue'], '6001');
gl_check(
    'P&L 收入科目行正确',
    is_array($revenueRow) && gl_money(1000.0, (float) $revenueRow['amount'])
);

$plDec = $gl->profitAndLoss('2026-12');
gl_check(
    'P&L：12 月净利 200',
    gl_money(200.0, (float) $plDec['totals']['revenue'])
    && gl_money(0.0, (float) $plDec['totals']['expense'])
    && gl_money(200.0, (float) $plDec['totals']['net_income'])
);

$plRange = $gl->profitAndLoss('2026-11', '2026-12');
gl_check(
    'P&L：期间范围汇总 1120',
    gl_money(1200.0, (float) $plRange['totals']['revenue'])
    && gl_money(80.0, (float) $plRange['totals']['expense'])
    && gl_money(1120.0, (float) $plRange['totals']['net_income'])
);

$reverse = $gl->profitAndLoss('2026-12', '2026-11');
gl_check('P&L：倒置期间范围被拒绝', $reverse['ok'] === false && gl_has_code($reverse, 'PERIOD_RANGE_INVALID'));

$invalidPl = $gl->profitAndLoss('2026-13');
gl_check('P&L：非法期间返回结构化错误', $invalidPl['ok'] === false && gl_has_code($invalidPl, 'PERIOD_INVALID'));

$bsNov = $gl->balanceSheet('2026-11');
gl_check(
    '资产负债表：11 月资产=负债+权益',
    $bsNov['ok'] === true
    && $bsNov['balanced'] === true
    && gl_money(1550.0, (float) $bsNov['totals']['assets'])
    && gl_money(630.0, (float) $bsNov['totals']['liabilities'])
    && gl_money(920.0, (float) $bsNov['totals']['equity'])
    && gl_money(1550.0, (float) $bsNov['totals']['liabilities_and_equity'])
);

$synthetic = gl_row($bsNov['equity'], '3999');
gl_check(
    '资产负债表：未结转损益行等于净利润',
    is_array($synthetic)
    && $synthetic['synthetic'] === true
    && gl_money(920.0, (float) $synthetic['amount'])
    && gl_money(920.0, (float) $bsNov['current_earnings'])
);

$bsDec = $gl->balanceSheet('2026-12');
gl_check(
    '资产负债表：12 月资产=负债+权益',
    $bsDec['ok'] === true
    && $bsDec['balanced'] === true
    && gl_money(1250.0, (float) $bsDec['totals']['assets'])
    && gl_money(130.0, (float) $bsDec['totals']['liabilities'])
    && gl_money(1120.0, (float) $bsDec['totals']['equity'])
    && gl_money(0.0, (float) $bsDec['totals']['difference'])
);

// ---------------------------------------------------------------------------
echo PHP_EOL . '[4] 期间关账' . PHP_EOL;
// ---------------------------------------------------------------------------
$closeGl = new GeneralLedger();
$seed = $closeGl->post(gl_entry('CLOSE-1', '2026-11', [
    ['account' => '1001', 'debit' => 100.0],
    ['account' => '4001', 'credit' => 100.0],
]));
gl_check('关账前准备分录过账', $seed['ok'] === true);

$pendingBad = [
    'id' => 'PEND-BAD',
    'period' => '2026-11',
    'date' => '2026-11-30',
    'lines' => [
        ['account' => '1002', 'debit' => 50.0],
        ['account' => '6001', 'credit' => 40.0],
    ],
];
$badClose = $closeGl->closePeriod('2026-11', ['pending_entries' => [$pendingBad]]);
gl_check(
    '未平衡的待过账分录阻止关账',
    $badClose['ok'] === false
    && $badClose['closed'] === false
    && gl_has_code($badClose, 'ENTRY_UNBALANCED')
    && gl_has_code($badClose, 'CLOSE_PENDING_ENTRIES')
);
gl_check('关账失败后期间仍未关闭', $closeGl->isPeriodClosed('2026-11') === false);

$pendingGood = [
    'id' => 'PEND-GOOD',
    'period' => '2026-11',
    'date' => '2026-11-30',
    'lines' => [
        ['account' => '1002', 'debit' => 50.0],
        ['account' => '4001', 'credit' => 50.0],
    ],
];
$pendingBlocked = $closeGl->closePeriod('2026-11', ['pending_entries' => [$pendingGood]]);
gl_check(
    '未过账的合法分录同样阻止关账',
    $pendingBlocked['ok'] === false && gl_has_code($pendingBlocked, 'CLOSE_PENDING_ENTRIES')
);

gl_check('待过账分录过账成功', $closeGl->post($pendingGood)['ok'] === true);

$closed = $closeGl->closePeriod('2026-11', [
    'closed_at' => '2026-12-01T00:00:00+08:00',
    'closed_by' => 'finance-dev',
]);
gl_check(
    '期间关账成功',
    $closed['ok'] === true
    && $closed['closed'] === true
    && $closed['period'] === '2026-11'
    && $closed['closed_by'] === 'finance-dev'
);
gl_check(
    '关账返回结构化汇总',
    $closed['trial_balance']['balanced'] === true
    && gl_money(150.0, (float) $closed['trial_balance']['debit'])
    && gl_money(150.0, (float) $closed['balance_sheet']['assets'])
    && $closed['balance_sheet']['balanced'] === true
    && gl_money(0.0, (float) $closed['profit_and_loss']['net_income'])
);
gl_check(
    '关账后期间状态可查询',
    $closeGl->isPeriodClosed('2026-11') === true && $closeGl->closedPeriods() === ['2026-11']
);

$late = $closeGl->post(gl_entry('LATE-1', '2026-11', [
    ['account' => '1001', 'debit' => 10.0],
    ['account' => '4001', 'credit' => 10.0],
]));
gl_check(
    '已关账期间拒绝新分录且不落账',
    $late['ok'] === false && gl_has_code($late, 'PERIOD_CLOSED') && $closeGl->entryCount() === 2
);

$nextPeriod = $closeGl->post(gl_entry('DEC-1', '2026-12', [
    ['account' => '1001', 'debit' => 10.0],
    ['account' => '4001', 'credit' => 10.0],
]));
gl_check('未关账期间仍可过账', $nextPeriod['ok'] === true);

$doubleClose = $closeGl->closePeriod('2026-11');
gl_check(
    '重复关账被拒绝',
    $doubleClose['ok'] === false && gl_has_code($doubleClose, 'PERIOD_ALREADY_CLOSED')
);

$backwardClose = $closeGl->closePeriod('2026-10');
gl_check(
    '倒序关账被拒绝',
    $backwardClose['ok'] === false && gl_has_code($backwardClose, 'CLOSE_PERIOD_ORDER')
);

// ---------------------------------------------------------------------------
echo PHP_EOL . '[5] 边界与结构化错误' . PHP_EOL;
// ---------------------------------------------------------------------------
$empty = new GeneralLedger();
$emptyTb = $empty->trialBalance('2026-11');
gl_check(
    '空账套试算平衡为零',
    $emptyTb['ok'] === true
    && $emptyTb['balanced'] === true
    && $emptyTb['rows'] === []
    && gl_money(0.0, (float) $emptyTb['totals']['debit'])
    && gl_money(0.0, (float) $emptyTb['totals']['credit'])
);

$emptyPl = $empty->profitAndLoss('2026-11');
gl_check(
    '空账套利润表为零',
    $emptyPl['ok'] === true
    && gl_money(0.0, (float) $emptyPl['totals']['revenue'])
    && gl_money(0.0, (float) $emptyPl['totals']['net_income'])
);

$emptyBs = $empty->balanceSheet('2026-11');
gl_check(
    '空账套资产负债表平衡',
    $emptyBs['ok'] === true
    && $emptyBs['balanced'] === true
    && gl_money(0.0, (float) $emptyBs['totals']['assets'])
    && gl_money(0.0, (float) $emptyBs['totals']['liabilities_and_equity'])
);

$emptyAux = $empty->auxiliaryBalances('customer');
gl_check(
    '空账套辅助核算勾稽一致',
    $emptyAux['ok'] === true && $emptyAux['reconciled'] === true && $emptyAux['parties'] === []
);

$invalidAux = $empty->auxiliaryBalances('employee');
gl_check(
    '非法辅助核算类型返回结构化错误',
    $invalidAux['ok'] === false && gl_has_code($invalidAux, 'AUX_TYPE_INVALID')
);

$invalidTb = $empty->trialBalance('2026-13');
gl_check(
    '非法期间的试算表返回结构化错误',
    $invalidTb['ok'] === false && gl_has_code($invalidTb, 'PERIOD_INVALID')
);

$unknownBalance = $empty->accountBalance('9999');
gl_check(
    '未知科目的余额查询返回结构化错误',
    $unknownBalance['ok'] === false && gl_has_code($unknownBalance, 'ACCOUNT_UNKNOWN')
);

$batch = new GeneralLedger();
$batchResult = $batch->postAll([
    gl_entry('BATCH-1', '2026-11', [
        ['account' => '1001', 'debit' => 10.0],
        ['account' => '4001', 'credit' => 10.0],
    ]),
    gl_entry('BATCH-2', '2026-11', [
        ['account' => '1001', 'debit' => 10.0],
        ['account' => '4001', 'credit' => 9.0],
    ]),
]);
gl_check(
    '批量过账：合法成功、非法拒绝',
    $batchResult['ok'] === false
    && $batchResult['posted'] === 1
    && $batchResult['rejected'] === 1
    && $batchResult['errors'][0]['entry_index'] === 1
    && $batch->entryCount() === 1
);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
if ($fail > 0) {
    foreach ($failures as $failure) {
        echo '  ! ' . $failure . PHP_EOL;
    }
}
exit($fail === 0 ? 0 : 1);

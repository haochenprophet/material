<?php
declare(strict_types=1);

/**
 * RfqEngine 采购询价 / 报价校验 / 横向比价 / 授标测试。
 * 纯数组，不访问数据库、不调用外部供应商系统。
 * 用法：php material/platform/tests/rfq-engine.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

const TEST_AS_OF = '2026-11-25';
const TEST_DEADLINE = '2026-12-05';

$pass = 0;
$fail = 0;

function check(string $name, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  PASS  {$name}" . PHP_EOL;
    } else {
        $fail++;
        echo "  FAIL  {$name}" . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL;
    }
}

function eq(float $a, float $b, float $eps = 0.000001): bool
{
    return abs($a - $b) <= $eps;
}

/** @param array<string, mixed> $detail */
function hasReason(array $detail, string $code): bool
{
    foreach (($detail['reasons'] ?? []) as $reason) {
        if (($reason['code'] ?? '') === $code) {
            return true;
        }
    }

    return false;
}

/** @param array<string, mixed> $detail */
function reasonCodes(array $detail): string
{
    $codes = [];
    foreach (($detail['reasons'] ?? []) as $reason) {
        $codes[] = (string) ($reason['code'] ?? '?');
    }

    return $codes === [] ? '(none)' : implode(',', $codes);
}

function throwsInvalidArgument(callable $callback): bool
{
    try {
        $callback();
    } catch (InvalidArgumentException) {
        return true;
    }

    return false;
}

/**
 * @param list<array<string, mixed>> $quotes
 * @return array<string, mixed>|null
 */
function quoteBySupplier(array $quotes, string $code): ?array
{
    foreach ($quotes as $quote) {
        if (($quote['supplier_code'] ?? '') === $code) {
            return $quote;
        }
    }

    return null;
}

// ------------------------------------------------------------------ 测试夹具

$engine = new RfqEngine();

/**
 * 基准 RFQ：2 行需求，邀请 S1 / S2，S3 停用。
 *
 * @return array<string, mixed>
 */
function baseRfq(RfqEngine $engine): array
{
    return $engine->createRfq([
        'project_id' => 'PROJ-88',
        'code' => 'RFQ-TEST-001',
        'title' => 'CNC 结构件询价',
        'buyer' => '张工',
        'currency' => 'CNY',
        'deadline' => TEST_DEADLINE,
        'lines' => [
            ['line_no' => 1, 'demand_id' => 501, 'material_part' => 'PART-A', 'material_name' => '铝板', 'quantity' => 100, 'target_price' => 20.0, 'need_date' => '2026-12-20'],
            ['line_no' => 2, 'demand_id' => 502, 'material_part' => 'PART-B', 'material_name' => '钢件', 'quantity' => 200, 'target_price' => 5.0, 'need_date' => '2026-12-31'],
        ],
        'suppliers' => [
            ['supplier_code' => 'S1', 'name' => '供应商一', 'status' => 'active'],
            ['supplier_code' => 'S2', 'name' => '供应商二', 'status' => 'approved'],
            ['supplier_code' => 'S3', 'name' => '供应商三', 'status' => 'suspended'],
        ],
    ], ['as_of' => TEST_AS_OF]);
}

/** @return array<string, mixed> */
function quoteS1(string $code = 'Q-S1'): array
{
    return [
        'quote_code' => $code,
        'supplier_code' => 'S1',
        'supplier_name' => '供应商一',
        'currency' => 'CNY',
        'status' => 'submitted',
        'tax_rate' => 0.13,
        'payment_days' => 30,
        'quality_score' => 90,
        'submitted_at' => '2026-12-01',
        'valid_until' => '2026-12-31',
        'lines' => [
            ['line_no' => 1, 'material_part' => 'PART-A', 'unit_price' => 17.0, 'lead_days' => 5, 'moq' => 10],
            ['line_no' => 2, 'material_part' => 'PART-B', 'unit_price' => 6.5, 'lead_days' => 30, 'moq' => 20],
        ],
    ];
}

/** @return array<string, mixed> */
function quoteS2(string $code = 'Q-S2'): array
{
    return [
        'quote_code' => $code,
        'supplier_code' => 'S2',
        'supplier_name' => '供应商二',
        'currency' => 'CNY',
        'status' => 'submitted',
        'tax_rate' => 0.13,
        'payment_days' => 30,
        'quality_score' => 85,
        'submitted_at' => '2026-12-02',
        'valid_until' => '2026-12-31',
        'lines' => [
            ['line_no' => 1, 'material_part' => 'PART-A', 'unit_price' => 22.0, 'lead_days' => 25, 'moq' => 10],
            ['line_no' => 2, 'material_part' => 'PART-B', 'unit_price' => 4.5, 'lead_days' => 5, 'moq' => 20],
        ],
    ];
}

$rfq = baseRfq($engine);

// ------------------------------------------------------------------ 1. RFQ 创建

echo '【RFQ 创建 / 供应商邀请】' . PHP_EOL;
check('创建后编号与项目正确', $rfq['code'] === 'RFQ-TEST-001' && $rfq['project_id'] === 'PROJ-88');
check('创建后状态为开放（已邀请）', $rfq['status'] === RfqEngine::RFQ_OPEN, (string) $rfq['status']);
check('需求行数 2', $rfq['line_count'] === 2);
check('目标价预算 3000', eq((float) $rfq['estimated_amount'], 3000.0) && $rfq['estimated_complete'] === true);
check('邀请 2 家、拒绝 1 家', $rfq['invited_count'] === 2 && $rfq['rejected_count'] === 1);
check('停用供应商被标记', hasReason($rfq, RfqEngine::CODE_SUPPLIER_INACTIVE), reasonCodes($rfq));

$draftRfq = $engine->createRfq([
    'project_id' => 'PROJ-99',
    'deadline' => TEST_DEADLINE,
    'lines' => [['material_part' => 'PART-X', 'quantity' => 10]],
], ['as_of' => TEST_AS_OF]);
check('无供应商时保持 draft', $draftRfq['status'] === RfqEngine::RFQ_DRAFT && $draftRfq['invited_count'] === 0);

check('缺 project_id 抛异常', throwsInvalidArgument(static fn (): array => $engine->createRfq(['deadline' => TEST_DEADLINE, 'lines' => [['material_part' => 'A', 'quantity' => 1]]])));
check('缺 deadline 抛异常', throwsInvalidArgument(static fn (): array => $engine->createRfq(['project_id' => 'P', 'lines' => [['material_part' => 'A', 'quantity' => 1]]])));
check('行号重复抛异常', throwsInvalidArgument(static fn (): array => $engine->createRfq([
    'project_id' => 'P',
    'deadline' => TEST_DEADLINE,
    'lines' => [
        ['line_no' => 1, 'material_part' => 'A', 'quantity' => 1],
        ['line_no' => 1, 'material_part' => 'B', 'quantity' => 1],
    ],
])));
check('非法日期抛异常', throwsInvalidArgument(static fn (): array => $engine->createRfq([
    'project_id' => 'P',
    'deadline' => '2026-02-30',
    'lines' => [['material_part' => 'A', 'quantity' => 1]],
])));

$reinvited = $engine->inviteSuppliers($rfq, [
    ['supplier_code' => 'S1', 'name' => '供应商一', 'status' => 'active'],
    ['supplier_code' => 'S4', 'name' => '供应商四', 'status' => 'active', 'blacklisted' => true],
]);
check('重复邀请去重', $reinvited['invited_count'] === 2 && hasReason($reinvited, RfqEngine::CODE_SUPPLIER_DUPLICATE));
check('黑名单供应商被拦截', hasReason($reinvited, RfqEngine::CODE_SUPPLIER_BLACKLISTED), reasonCodes($reinvited));

// ------------------------------------------------------------------ 2. 报价截止

echo PHP_EOL . '【报价截止】' . PHP_EOL;
$closed = $engine->closeRfq($rfq, [
    ['quote_code' => 'Q-S1', 'supplier_code' => 'S1', 'submitted_at' => '2026-12-01'],
    ['quote_code' => 'Q-S2', 'supplier_code' => 'S2', 'submitted_at' => '2026-12-04'],
    ['quote_code' => 'Q-LATE', 'supplier_code' => 'S2', 'submitted_at' => '2026-12-10'],
], ['as_of' => '2026-12-06']);
check('截止后状态 closed', $closed['status'] === RfqEngine::RFQ_CLOSED && $closed['closed_at'] === '2026-12-06');
check('按时报价计入 accepted', $closed['accepted_quote_codes'] === ['Q-S1', 'Q-S2']);
check('晚交报价单独标记', $closed['late_quote_codes'] === ['Q-LATE'] && hasReason($closed, RfqEngine::CODE_QUOTE_LATE));

$early = $engine->closeRfq($draftRfq, [], ['as_of' => '2026-12-01']);
check('提前截止标记 early_close', $early['closed_early'] === true && hasReason($early, RfqEngine::CODE_EARLY_CLOSE));
$reclosed = $engine->closeRfq($early, [], ['as_of' => '2026-12-02']);
check('重复截止幂等留痕', $reclosed['status'] === RfqEngine::RFQ_CLOSED && hasReason($reclosed, RfqEngine::CODE_ALREADY_CLOSED));

$locked = $engine->closeRfq($draftRfq, [], ['as_of' => '2026-12-01', 'allow_early_close' => false]);
check('禁止提前截止时保持原状态', $locked['status'] === RfqEngine::RFQ_DRAFT && hasReason($locked, RfqEngine::CODE_EARLY_CLOSE_LOCKED));

// ------------------------------------------------------------------ 3. 报价校验

echo PHP_EOL . '【报价校验：资格 / 币种 / MOQ / 交期 / 税率】' . PHP_EOL;
$q1 = $engine->validateQuote($rfq, quoteS1());
check('正常报价 valid', $q1['valid'] === true && $q1['covers_all_lines'] === true, reasonCodes($q1));
check('小计 3000 / 税 390 / 合计 3390', eq((float) $q1['subtotal'], 3000.0) && eq((float) $q1['tax_amount'], 390.0) && eq((float) $q1['total'], 3390.0));
check('行级金额正确', eq((float) $q1['lines'][0]['line_amount'], 1700.0) && eq((float) $q1['lines'][1]['line_amount'], 1300.0));
check('报价行数 2 / 交期 30 天', $q1['line_count'] === 2 && $q1['lead_days_max'] === 30);

$notInvited = $engine->validateQuote($rfq, array_replace(quoteS1('Q-S9'), ['supplier_code' => 'S9']));
check('未受邀供应商报价无效', $notInvited['valid'] === false && hasReason($notInvited, RfqEngine::CODE_SUPPLIER_NOT_INVITED));

$usd = $engine->validateQuote($rfq, array_replace(quoteS1('Q-USD'), ['currency' => 'USD']));
check('币种不一致报价无效', $usd['valid'] === false && hasReason($usd, RfqEngine::CODE_CURRENCY_MISMATCH));

$missingCurrency = quoteS1('Q-NOCUR');
unset($missingCurrency['currency']);
$noCurrency = $engine->validateQuote($rfq, $missingCurrency);
check('缺币种报价无效', $noCurrency['valid'] === false && hasReason($noCurrency, RfqEngine::CODE_CURRENCY_INVALID));

$moqQuote = quoteS1('Q-MOQ');
$moqQuote['lines'][0]['moq'] = 150;
$moqReject = $engine->validateQuote($rfq, $moqQuote);
check('MOQ 不足默认拒绝', $moqReject['valid'] === false && hasReason($moqReject, RfqEngine::CODE_MOQ_VIOLATION));
$moqRound = $engine->validateQuote($rfq, $moqQuote, ['moq_policy' => 'round_up']);
check('MOQ 允许上调后有效', $moqRound['valid'] === true && eq((float) $moqRound['lines'][0]['award_quantity'], 150.0));
check('MOQ 上调重算金额 2550', eq((float) $moqRound['lines'][0]['line_amount'], 2550.0) && hasReason($moqRound, RfqEngine::CODE_MOQ_ROUNDED_UP));

$leadQuote = quoteS1('Q-LEAD');
$leadQuote['lines'][0]['lead_days'] = 40;
$leadBad = $engine->validateQuote($rfq, $leadQuote);
check('交期晚于需求日无效', $leadBad['valid'] === false && hasReason($leadBad, RfqEngine::CODE_LEAD_TIME_EXCEEDED));
$leadWarn = $engine->validateQuote($rfq, $leadQuote, ['strict_lead_time' => false]);
check('宽松交期只告警', $leadWarn['valid'] === true && hasReason($leadWarn, RfqEngine::CODE_LEAD_TIME_EXCEEDED));

$taxQuote = quoteS1('Q-TAX');
$taxQuote['tax_rate'] = 1.5;
$taxBad = $engine->validateQuote($rfq, $taxQuote);
check('非法税率无效', $taxBad['valid'] === false && hasReason($taxBad, RfqEngine::CODE_TAX_RATE_INVALID));

$taxPercent = quoteS1('Q-TAX-PCT');
$taxPercent['tax_rate'] = '13%';
$taxPct = $engine->validateQuote($rfq, $taxPercent);
check('百分比税率解析 13%', $taxPct['valid'] === true && eq((float) $taxPct['tax_rate'], 0.13));

$noTax = quoteS1('Q-NOTAX');
unset($noTax['tax_rate']);
$noTaxModel = $engine->validateQuote($rfq, $noTax);
check('缺税率按默认税率留痕', $noTaxModel['valid'] === true && hasReason($noTaxModel, RfqEngine::CODE_TAX_RATE_DEFAULTED) && eq((float) $noTaxModel['tax_rate'], 0.13));

$lateQuote = quoteS1('Q-TAXLATE');
$lateQuote['submitted_at'] = '2026-12-10';
$lateModel = $engine->validateQuote($rfq, $lateQuote);
check('晚交报价无效', $lateModel['valid'] === false && $lateModel['late'] === true && hasReason($lateModel, RfqEngine::CODE_QUOTE_LATE));

$totalMismatch = quoteS1('Q-TOTAL');
$totalMismatch['total_amount'] = 9999.0;
check('声明总额不一致无效', hasReason($engine->validateQuote($rfq, $totalMismatch), RfqEngine::CODE_TOTAL_MISMATCH));
$taxMismatch = quoteS1('Q-TAXAMT');
$taxMismatch['tax_amount'] = 1.0;
check('声明税额不一致无效', hasReason($engine->validateQuote($rfq, $taxMismatch), RfqEngine::CODE_TAX_AMOUNT_MISMATCH));
$withinTolerance = quoteS1('Q-TOL');
$withinTolerance['total_amount'] = 3390.005;
check('容差内总额通过', $engine->validateQuote($rfq, $withinTolerance)['valid'] === true);

$partialLines = quoteS1('Q-PARTIAL');
$partialLines['lines'] = [$partialLines['lines'][0]];
check('缺行默认无效', $engine->validateQuote($rfq, $partialLines)['valid'] === false);
$partialAllowed = $engine->validateQuote($rfq, $partialLines, ['require_all_lines' => false]);
check('宽松缺行只告警', $partialAllowed['valid'] === true && $partialAllowed['covers_all_lines'] === false && hasReason($partialAllowed, RfqEngine::CODE_LINE_MISSING));

$unknownLine = quoteS1('Q-UNKNOWN');
$unknownLine['lines'][] = ['material_part' => 'PART-ZZZ', 'unit_price' => 1.0, 'lead_days' => 1];
check('未知物料行无效', hasReason($engine->validateQuote($rfq, $unknownLine), RfqEngine::CODE_LINE_UNKNOWN));

$emptyLines = quoteS1('Q-EMPTY');
$emptyLines['lines'] = [];
check('空明细报价无效', hasReason($engine->validateQuote($rfq, $emptyLines), RfqEngine::CODE_LINE_MISSING));

$shortQty = quoteS1('Q-SHORT');
$shortQty['lines'][0]['quantity'] = 90;
check('可供量不足无效', hasReason($engine->validateQuote($rfq, $shortQty), RfqEngine::CODE_QTY_SHORT));
$shortAllowed = $engine->validateQuote($rfq, $shortQty, ['allow_partial_quantity' => true]);
check('允许部分数量时仅告警', $shortAllowed['valid'] === true && hasReason($shortAllowed, RfqEngine::CODE_QTY_SHORT));
check('部分数量按可供量 90 授标', eq((float) $shortAllowed['lines'][0]['award_quantity'], 90.0) && $shortAllowed['full_coverage'] === false);

$looseTax = quoteS1('Q-LOOSE-TOTAL');
$looseTax['total_amount'] = 9999.0;
$looseTaxModel = $engine->validateQuote($rfq, $looseTax, ['strict_totals' => false]);
check('宽松金额校验只告警', $looseTaxModel['valid'] === true && hasReason($looseTaxModel, RfqEngine::CODE_TOTAL_MISMATCH));

$netQuote = quoteS1('Q-NET');
$netQuote['payment_days'] = 'net_60';
$netModel = $engine->validateQuote($rfq, $netQuote);
check('账期字符串 net_60 解析', $netModel['payment_days'] === 60);

check('单价 0 抛异常', throwsInvalidArgument(static fn (): array => $engine->validateQuote($rfq, array_replace(quoteS1('Q-ZERO'), ['lines' => [['line_no' => 1, 'material_part' => 'PART-A', 'unit_price' => 0.0]]]))));

// ------------------------------------------------------------------ 4. 横向比价

echo PHP_EOL . '【多供应商横向比价】' . PHP_EOL;
$comparison = $engine->compareQuotes($rfq, [quoteS1(), quoteS2()]);
check('有效报价 2 份', $comparison['eligible_count'] === 2 && $comparison['quote_count'] === 2, (string) $comparison['eligible_count']);
check('综合排名 S2 第一', $comparison['ranked'] === ['S2', 'S1'], implode(',', $comparison['ranked']));
check('最佳整体为 S2', $comparison['best_overall'] === 'S2');
check('综合得分 S2 96.73 / S1 79', eq((float) $comparison['suppliers'][0]['composite_score'], 96.73) && eq((float) $comparison['suppliers'][1]['composite_score'], 79.0));
check('行 A 最优价 S1 / 行 B 最优价 S2', $comparison['lines'][0]['best_price']['supplier_code'] === 'S1' && $comparison['lines'][1]['best_price']['supplier_code'] === 'S2');
check('行 A 最高行得分 S1 / 行 B S2', $comparison['lines'][0]['quotes'][0]['supplier_code'] === 'S1' && $comparison['lines'][1]['quotes'][0]['supplier_code'] === 'S2');
check('最低总价 3000 / 最高 3100', eq((float) $comparison['savings']['lowest_total'], 3000.0) && eq((float) $comparison['savings']['highest_total'], 3100.0));
check('相对预算节省 0（最低价等于预算）', eq((float) $comparison['savings']['potential_vs_budget'], 0.0));

$singleSource = $engine->compareQuotes($rfq, [quoteS1()]);
check('单一有效报价触发单一来源告警', hasReason($singleSource, RfqEngine::CODE_SINGLE_SOURCE) && $singleSource['eligible_count'] === 1);

$duplicate = $engine->compareQuotes($rfq, [quoteS1('Q-S1-OLD'), array_replace(quoteS1('Q-S1-NEW'), ['submitted_at' => '2026-12-03'])]);
check('同供应商多份报价去重', $duplicate['eligible_count'] === 1 && $duplicate['superseded_count'] === 1 && hasReason($duplicate, RfqEngine::CODE_QUOTE_DUPLICATE));

$noEligible = $engine->compareQuotes($rfq, [array_replace(quoteS1('Q-S9'), ['supplier_code' => 'S9'])]);
check('无有效报价比价告警', $noEligible['eligible_count'] === 0 && hasReason($noEligible, RfqEngine::CODE_NO_ELIGIBLE_QUOTE));

// ------------------------------------------------------------------ 5. 授标

echo PHP_EOL . '【授标 / 拆单 / 未中标原因】' . PHP_EOL;
$splitAward = $engine->award($rfq, [quoteS1(), quoteS2()]);
check('auto 模式选择拆单', $splitAward['mode'] === RfqEngine::MODE_SPLIT && $splitAward['awarded'] === true, $splitAward['mode']);
check('拆单 2 家供应商 / 2 行', $splitAward['totals']['supplier_count'] === 2 && $splitAward['totals']['line_count'] === 2);
check('行 A 授标 S1 / 行 B 授标 S2', $splitAward['line_awards'][0]['supplier_code'] === 'S1' && $splitAward['line_awards'][1]['supplier_code'] === 'S2');
check('拆单合计 2600 + 税 338 = 2938', eq((float) $splitAward['totals']['subtotal'], 2600.0) && eq((float) $splitAward['totals']['tax_amount'], 338.0) && eq((float) $splitAward['totals']['total'], 2938.0));
check('相对单授节省 565', eq((float) $splitAward['totals']['savings_vs_single'], 565.0) && eq((float) $splitAward['totals']['single_best_total'], 3503.0));
check('相对预算节省 400', eq((float) $splitAward['totals']['savings_vs_budget'], 400.0));
check('中标报价状态建议 accepted', $splitAward['quote_updates'][0]['resulting_status'] === 'accepted' && $splitAward['quote_updates'][1]['resulting_status'] === 'accepted');

$singleAward = $engine->award($rfq, [quoteS1(), quoteS2()], ['award_mode' => 'single']);
check('single 模式单供应商授标', $singleAward['mode'] === RfqEngine::MODE_SINGLE && $singleAward['status'] === 'awarded');
check('单授选择 S2 / 合计 3503', $singleAward['awards'][0]['supplier_code'] === 'S2' && eq((float) $singleAward['totals']['total'], 3503.0));
check('未中标 S1 原因为综合得分', $singleAward['not_awarded'][0]['supplier_code'] === 'S1' && $singleAward['not_awarded'][0]['reason_code'] === RfqEngine::CODE_NOT_SELECTED_SCORE);
check('未中标报价状态建议 rejected', $singleAward['quote_updates'][0]['resulting_status'] === 'rejected');

$capAward = $engine->award($rfq, [quoteS1(), quoteS2()], ['award_mode' => 'split', 'max_suppliers' => 1]);
check('拆单上限 1 家仍完成授标', $capAward['mode'] === RfqEngine::MODE_SPLIT && $capAward['totals']['supplier_count'] === 1);
check('受上限保护的供应商原因 CAP', $capAward['not_awarded'][0]['supplier_code'] === 'S1' && $capAward['not_awarded'][0]['reason_code'] === RfqEngine::CODE_NOT_SELECTED_CAP);

$narrowQ2 = quoteS2('Q-NARROW');
$narrowQ2['lines'][0]['unit_price'] = 17.1;
$narrowQ2['lines'][0]['lead_days'] = 5;
$narrowQ2['lines'][1]['unit_price'] = 6.4;
$notWorth = $engine->award($rfq, [quoteS1(), $narrowQ2]);
check('拆单节省不足时回退单授', $notWorth['mode'] === RfqEngine::MODE_SINGLE && $notWorth['awards'][0]['supplier_code'] === 'S2');
check('拆单不划算原因留痕', hasReason($notWorth, RfqEngine::CODE_SPLIT_NOT_WORTH), reasonCodes($notWorth));

$singleOnly = $engine->award($rfq, [quoteS1()]);
check('仅一份报价单授且提示单一来源', $singleOnly['mode'] === RfqEngine::MODE_SINGLE && hasReason($singleOnly, RfqEngine::CODE_SINGLE_SOURCE));

$noAward = $engine->award($rfq, [array_replace(quoteS1('Q-S9'), ['supplier_code' => 'S9'])]);
check('无有效报价无法授标', $noAward['awarded'] === false && $noAward['status'] === 'no_award' && hasReason($noAward, RfqEngine::CODE_NO_ELIGIBLE_QUOTE));
check('无效报价原因回填校验码', $noAward['not_awarded'][0]['reason_code'] === RfqEngine::CODE_SUPPLIER_NOT_INVITED);

// ------------------------------------------------------------------ 6. 边界：部分授标

echo PHP_EOL . '【边界：部分授标 / 拆单回退】' . PHP_EOL;
$partialQuote = quoteS1('Q-PART');
$partialQuote['lines'] = [$partialQuote['lines'][0]];
$partialAward = $engine->award($rfq, [$partialQuote], ['require_all_lines' => false, 'allow_partial_award' => true, 'award_mode' => 'split']);
check('允许部分授标时 status=partial', $partialAward['status'] === 'partial' && $partialAward['mode'] === RfqEngine::MODE_PARTIAL);
check('未覆盖行被显式列出', count($partialAward['uncovered_lines']) === 1 && $partialAward['uncovered_lines'][0]['material_part'] === 'PART-B');
check('部分授标合计仅行 A 金额', eq((float) $partialAward['totals']['subtotal'], 1700.0) && hasReason($partialAward, RfqEngine::CODE_AWARD_PARTIAL));

$strictAward = $engine->award($rfq, [$partialQuote], ['require_all_lines' => false]);
check('不允许部分授标时 no_award', $strictAward['status'] === 'no_award' && hasReason($strictAward, RfqEngine::CODE_NO_COVERING_QUOTE));

// ------------------------------------------------------------------ 7. 一站式评估

echo PHP_EOL . '【一站式评估 assess】' . PHP_EOL;
$assess = $engine->assess($rfq, [quoteS1(), quoteS2()]);
check('assess 返回比价与授标', isset($assess['comparison'], $assess['award']) && $assess['award']['mode'] === RfqEngine::MODE_SPLIT);
check('assess 汇总原因信息', isset($assess['summary']['codes']) && is_array($assess['summary']['codes']));

check('权重负数抛异常', throwsInvalidArgument(static fn (): RfqEngine => new RfqEngine(['weights' => ['price' => -1]])));
check('非法 as_of 抛异常', throwsInvalidArgument(static fn (): array => $engine->validateQuote($rfq, quoteS1(), ['as_of' => '2026-13-01'])));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);

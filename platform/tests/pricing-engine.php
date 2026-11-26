<?php
declare(strict_types=1);

/**
 * PricingEngine 价格 / 报价引擎测试（纯数组，不访问数据库、不调用外部汇率服务）。
 * 用法：php material/platform/tests/pricing-engine.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

const TEST_DATE = '2026-11-25';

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

function throws(callable $fn): bool
{
    try {
        $fn();
        return false;
    } catch (Throwable) {
        return true;
    }
}

/** @param array<string, mixed> $result */
function hasChange(array $result, string $code): bool
{
    foreach (($result['changes'] ?? []) as $change) {
        if (($change['code'] ?? '') === $code) {
            return true;
        }
    }

    return false;
}

/** @param array<string, mixed> $result */
function hasWarning(array $result, string $code): bool
{
    foreach (($result['warnings'] ?? []) as $warning) {
        if (($warning['code'] ?? '') === $code) {
            return true;
        }
    }

    return false;
}

/** @return array<string, mixed> 固定价格簿夹具 */
function pricingBook(): array
{
    return [
        'base_currency' => 'CNY',
        'fx' => ['USD' => 7.1, 'EUR' => 7.8],
        'entries' => [
            // 阶梯价：18.5 / 17.8 / 16.9，MOQ 100，整箱 100
            [
                'key' => 'tier-TIER-SKU',
                'sku' => 'TIER-SKU',
                'type' => 'standard',
                'currency' => 'CNY',
                'list_price' => 18.5,
                'cost' => 12.0,
                'moq' => 100,
                'increment' => 100,
                'tiers' => [
                    ['min_qty' => 100, 'price' => 18.5],
                    ['min_qty' => 500, 'price' => 17.8],
                    ['min_qty' => 1000, 'price' => 16.9],
                ],
                'effective_from' => '2026-01-01',
            ],
            // MOQ 100
            [
                'key' => 'moq-MOQ-SKU',
                'sku' => 'MOQ-SKU',
                'currency' => 'CNY',
                'list_price' => 10.0,
                'cost' => 6.0,
                'moq' => 100,
                'effective_from' => '2026-01-01',
            ],
            // 客户等级价：A 10% / B 20% / C 50%
            [
                'key' => 'cust-CUST-SKU',
                'sku' => 'CUST-SKU',
                'type' => 'customer',
                'currency' => 'CNY',
                'list_price' => 18.5,
                'cost' => 5.0,
                'max_discount' => 0.20,
                'customer_tiers' => ['A' => 0.10, 'B' => 0.20, 'C' => 0.50],
                'effective_from' => '2026-01-01',
            ],
            // 阶梯 + 数量折扣（1000 起 2%）
            [
                'key' => 'qty-QD-SKU',
                'sku' => 'QD-SKU',
                'currency' => 'CNY',
                'list_price' => 10.0,
                'cost' => 6.0,
                'tiers' => [['min_qty' => 1000, 'price' => 9.5]],
                'quantity_discounts' => [['min_qty' => 1000, 'rate' => 0.02]],
                'effective_from' => '2026-01-01',
            ],
            // 毛利校验专用
            [
                'key' => 'margin-MARGIN-SKU',
                'sku' => 'MARGIN-SKU',
                'currency' => 'CNY',
                'list_price' => 18.5,
                'cost' => 12.0,
                'min_margin' => 0.10,
                'max_discount' => 0.90,
                'customer_tiers' => ['P20' => 0.20, 'P50' => 0.50],
                'effective_from' => '2026-01-01',
            ],
            // 供应商美元价：3 USD / 成本 2 USD
            [
                'key' => 'sup-FX-SKU',
                'sku' => 'FX-SKU',
                'type' => 'supplier',
                'supplier_id' => 'S009',
                'currency' => 'USD',
                'list_price' => 3.0,
                'cost' => 2.0,
                'moq' => 1000,
                'effective_from' => '2026-01-01',
            ],
            // 价格优先级：通用 / 客户专属 / 供应商 / 未来生效 / 停用
            [
                'key' => 'prio-generic',
                'sku' => 'PRIORITY-SKU',
                'type' => 'standard',
                'currency' => 'CNY',
                'list_price' => 20.0,
                'cost' => 10.0,
                'effective_from' => '2026-01-01',
            ],
            [
                'key' => 'prio-C001',
                'sku' => 'PRIORITY-SKU',
                'type' => 'customer',
                'customer_id' => 'C001',
                'currency' => 'CNY',
                'list_price' => 18.0,
                'cost' => 10.0,
                'effective_from' => '2026-01-01',
            ],
            [
                'key' => 'prio-sup-S007',
                'sku' => 'PRIORITY-SKU',
                'type' => 'supplier',
                'supplier_id' => 'S007',
                'currency' => 'CNY',
                'list_price' => 19.5,
                'cost' => 10.0,
                'effective_from' => '2026-01-01',
            ],
            [
                'key' => 'prio-future',
                'sku' => 'PRIORITY-SKU',
                'type' => 'standard',
                'currency' => 'CNY',
                'list_price' => 15.0,
                'cost' => 10.0,
                'effective_from' => '2026-12-01',
            ],
            [
                'key' => 'prio-inactive',
                'sku' => 'PRIORITY-SKU',
                'type' => 'standard',
                'currency' => 'CNY',
                'list_price' => 14.0,
                'cost' => 10.0,
                'effective_from' => '2026-01-01',
                'status' => 'inactive',
            ],
            // 未登记汇率的币种
            [
                'key' => 'jpy-JPY-SKU',
                'sku' => 'JPY-SKU',
                'currency' => 'JPY',
                'list_price' => 1000.0,
                'cost' => 800.0,
                'effective_from' => '2026-01-01',
            ],
            // 无成本
            [
                'key' => 'nocost-NOCOST-SKU',
                'sku' => 'NOCOST-SKU',
                'currency' => 'CNY',
                'list_price' => 10.0,
                'effective_from' => '2026-01-01',
            ],
        ],
    ];
}

/** @param array<string, mixed> $extra @return array<string, mixed> */
function opts(array $extra = []): array
{
    return $extra + ['date' => TEST_DATE];
}

echo '格物致知 pricing-engine tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$book = pricingBook();
$engine = new PricingEngine($book);

// ---------------------------------------------------------------------------
echo '[1] 阶梯价 / MOQ / 步长' . PHP_EOL;
$d = $engine->priceLine(['sku' => 'TIER-SKU', 'qty' => 1200], null, opts());
check('阶梯价命中 1000+ 档（16.90）', eq($d['unit_price'], 16.9) && ($d['tier']['min_qty'] ?? 0) === 1000.0, reasonCodes($d));
check('阶梯价金额 = 1200 × 16.90', eq($d['amount'], 20280.0), 'amount=' . var_export($d['amount'], true));
$d = $engine->priceLine(['sku' => 'TIER-SKU', 'qty' => 600], null, opts());
check('阶梯价命中 500 档（17.80）', eq($d['unit_price'], 17.8));
$d = $engine->priceLine(['sku' => 'TIER-SKU', 'qty' => 300], null, opts());
check('阶梯价未达 500 档回退原价（18.50）', eq($d['unit_price'], 18.5));
$d = $engine->priceLine(['sku' => 'TIER-SKU', 'qty' => 100], null, opts());
check('MOQ 边界可下单（100）', $d['status'] === PricingEngine::STATUS_OK && eq($d['unit_price'], 18.5), reasonCodes($d));
$d = $engine->priceLine(['sku' => 'TIER-SKU', 'qty' => 50], null, opts());
check('低于 MOQ 拒绝', $d['status'] === PricingEngine::STATUS_REJECTED && hasReason($d, PricingEngine::REASON_BELOW_MOQ), reasonCodes($d));
$d = $engine->priceLine(['sku' => 'TIER-SKU', 'qty' => 150], null, opts());
check('非整箱数量拒绝', $d['status'] === PricingEngine::STATUS_REJECTED && hasReason($d, PricingEngine::REASON_QTY_STEP_MISMATCH), reasonCodes($d));
$d = $engine->priceLine(['sku' => 'NO-SUCH-SKU', 'qty' => 10], null, opts());
check('无价格簿条目拒绝', $d['status'] === PricingEngine::STATUS_REJECTED && hasReason($d, PricingEngine::REASON_NO_PRICE), reasonCodes($d));
$d = $engine->priceLine(['sku' => 'TIER-SKU', 'qty' => 0], null, opts());
check('数量为 0 拒绝', hasReason($d, PricingEngine::REASON_INVALID_QTY), reasonCodes($d));
$d = $engine->priceLine(['qty' => 10], null, opts());
check('缺少 SKU 拒绝', hasReason($d, PricingEngine::REASON_MISSING_SKU), reasonCodes($d));

// ---------------------------------------------------------------------------
echo PHP_EOL . '[2] 价格优先级（客户价 / 供应商 / 生效期 / 停用）' . PHP_EOL;
$d = $engine->priceLine(['sku' => 'PRIORITY-SKU', 'qty' => 10, 'customer_id' => 'C001'], null, opts());
check('客户专属价优先（18.00）', eq($d['unit_price'], 18.0) && $d['entry_key'] === 'prio-C001', 'entry=' . var_export($d['entry_key'], true));
$d = $engine->priceLine(['sku' => 'PRIORITY-SKU', 'qty' => 10], null, opts());
check('无客户时用通用价（20.00）', eq($d['unit_price'], 20.0) && $d['entry_key'] === 'prio-generic');
$d = $engine->priceLine(['sku' => 'PRIORITY-SKU', 'qty' => 10, 'supplier_id' => 'S007'], null, opts());
check('供应商精确匹配优先（19.50）', eq($d['unit_price'], 19.5) && $d['entry_key'] === 'prio-sup-S007');
$d = $engine->priceLine(['sku' => 'PRIORITY-SKU', 'qty' => 10], null, opts(['date' => '2026-12-02']));
check('未来生效条目按日期接管（15.00）', eq($d['unit_price'], 15.0) && $d['entry_key'] === 'prio-future');
$d = $engine->priceLine(['sku' => 'PRIORITY-SKU', 'qty' => 10], null, opts());
check('停用 / 未生效条目被跳过（20.00）', eq($d['unit_price'], 20.0));

// ---------------------------------------------------------------------------
echo PHP_EOL . '[3] 客户等级价' . PHP_EOL;
$d = $engine->priceLine(['sku' => 'CUST-SKU', 'qty' => 1, 'customer_tier' => 'A'], null, opts());
check('等级 A 9 折（16.65）', eq($d['unit_price'], 16.65) && $d['customer_tier_discount'] === 0.10, 'unit=' . var_export($d['unit_price'], true));
$d = $engine->priceLine(['sku' => 'CUST-SKU', 'qty' => 1, 'customer_tier' => 'B'], null, opts());
check('等级 B 8 折（14.80）且折扣等于阈值不审批', eq($d['unit_price'], 14.8) && $d['status'] === PricingEngine::STATUS_OK, reasonCodes($d));
$d = $engine->priceLine(['sku' => 'CUST-SKU', 'qty' => 1, 'customer_tier' => 'C'], null, opts());
check('等级 C 5 折触发折扣审批', $d['status'] === PricingEngine::STATUS_NEEDS_APPROVAL && hasReason($d, PricingEngine::REASON_DISCOUNT_OVER_THRESHOLD), reasonCodes($d));
$d = $engine->priceLine(['sku' => 'CUST-SKU', 'qty' => 1], null, opts());
check('未指定等级按原价（18.50）', eq($d['unit_price'], 18.5));
$d = $engine->priceLine(['sku' => 'CUST-SKU', 'qty' => 1, 'customer_tier' => 'Z'], null, opts());
check('未知等级无折扣（18.50）', eq($d['unit_price'], 18.5) && $d['customer_tier_discount'] === 0.0);

// ---------------------------------------------------------------------------
echo PHP_EOL . '[4] 数量折扣' . PHP_EOL;
$d = $engine->priceLine(['sku' => 'QD-SKU', 'qty' => 1000], null, opts());
check('阶梯 9.50 叠加 2% 数量折扣（9.31）', eq($d['unit_price'], 9.31) && $d['quantity_discount'] === 0.02, 'unit=' . var_export($d['unit_price'], true));
$d = $engine->priceLine(['sku' => 'QD-SKU', 'qty' => 999], null, opts());
check('未达数量折扣门槛不叠加（10.00）', eq($d['unit_price'], 10.0) && $d['quantity_discount'] === 0.0);

// ---------------------------------------------------------------------------
echo PHP_EOL . '[5] 成本 + 目标毛利 → 最低售价' . PHP_EOL;
check('最低售价：成本 12 / 目标毛利 25% → 16.00', eq(PricingEngine::minimumPrice(12.0, 0.25), 16.0));
check('最低售价：成本 12 / 目标毛利 20% → 15.00', eq(PricingEngine::minimumPrice(12.0, 0.20), 15.0));
check('毛利率：20 售价 / 12 成本 → 40%', eq(PricingEngine::margin(20.0, 12.0), 0.4));
$d = $engine->priceLine(['sku' => 'MARGIN-SKU', 'qty' => 1, 'customer_tier' => 'P20'], null, opts(['target_margin' => 0.25]));
check('低于目标毛利最低售价需审批', $d['status'] === PricingEngine::STATUS_NEEDS_APPROVAL
    && hasReason($d, PricingEngine::REASON_BELOW_TARGET_PRICE)
    && !hasReason($d, PricingEngine::REASON_BELOW_MARGIN_FLOOR), reasonCodes($d));
check('目标最低售价已写入明细（16.00）', eq((float) $d['target_price_base'], 16.0), 'target=' . var_export($d['target_price_base'], true));
$d = $engine->priceLine(['sku' => 'MARGIN-SKU', 'qty' => 1], null, opts(['target_margin' => 0.25]));
check('达到目标毛利不审批', $d['status'] === PricingEngine::STATUS_OK, reasonCodes($d));
$d = $engine->priceLine(['sku' => 'MARGIN-SKU', 'qty' => 1, 'customer_tier' => 'P20'], null, opts(['target_margin' => 0.10]));
check('目标毛利 10% 时 14.80 达标', $d['status'] === PricingEngine::STATUS_OK, reasonCodes($d));
$d = $engine->priceLine(['sku' => 'MARGIN-SKU', 'qty' => 1, 'customer_tier' => 'P50'], null, opts());
check('低于毛利底线需审批', $d['status'] === PricingEngine::STATUS_NEEDS_APPROVAL
    && hasReason($d, PricingEngine::REASON_BELOW_MARGIN_FLOOR), reasonCodes($d));
check('负毛利写入明细（-29.73%）', eq((float) $d['gross_margin'], -0.2973), 'margin=' . var_export($d['gross_margin'], true));
$d = $engine->priceLine(['sku' => 'MARGIN-SKU', 'qty' => 1, 'customer_tier' => 'P20'], null, opts(['min_margin' => 0.30]));
check('毛利底线可被 options 抬高（1 - 12/17.14 < 30%）', hasReason($d, PricingEngine::REASON_BELOW_MARGIN_FLOOR), reasonCodes($d));
$d = $engine->priceLine(['sku' => 'NOCOST-SKU', 'qty' => 1], null, opts());
check('无成本时跳过毛利校验', $d['status'] === PricingEngine::STATUS_OK && $d['cost_base'] === null && $d['gross_margin'] === null, reasonCodes($d));
check('非法目标毛利抛异常', (static function (): bool {
    try {
        PricingEngine::minimumPrice(12.0, 1.0);
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
})());

// ---------------------------------------------------------------------------
echo PHP_EOL . '[6] 折扣阈值 / 手工改价审批' . PHP_EOL;
$d = $engine->priceLine(['sku' => 'CUST-SKU', 'qty' => 1, 'customer_tier' => 'C'], null, opts(['max_discount' => 0.60]));
check('调高折扣阈值后 5 折不审批', $d['status'] === PricingEngine::STATUS_OK, reasonCodes($d));
$d = $engine->priceLine(['sku' => 'MARGIN-SKU', 'qty' => 1, 'override_price' => 17.0], null, opts());
check('手工改价需审批', $d['status'] === PricingEngine::STATUS_NEEDS_APPROVAL
    && hasReason($d, PricingEngine::REASON_MANUAL_OVERRIDE)
    && $d['override_applied'] === true, reasonCodes($d));
check('改价结果即成交单价（17.00）', eq($d['unit_price'], 17.0));
$d = $engine->priceLine(['sku' => 'MARGIN-SKU', 'qty' => 1, 'override_price' => 0], null, opts());
check('非法改价拒绝', $d['status'] === PricingEngine::STATUS_REJECTED && hasReason($d, PricingEngine::REASON_INVALID_OVERRIDE), reasonCodes($d));

// ---------------------------------------------------------------------------
echo PHP_EOL . '[7] 汇率换算' . PHP_EOL;
check('USD → CNY：100 × 7.1 = 710', eq(PricingEngine::convert($book, 100.0, 'USD', 'CNY'), 710.0));
check('CNY → USD：710 / 7.1 = 100', eq(PricingEngine::convert($book, 710.0, 'CNY', 'USD'), 100.0));
check('汇率表：USD = 7.1 CNY', eq(PricingEngine::fxRate($book, 'usd'), 7.1));
$d = $engine->priceLine(['sku' => 'FX-SKU', 'qty' => 1000], null, opts());
check('美元价格簿折算人民币（21.30）', eq($d['unit_price'], 21.3) && $d['currency'] === 'CNY', 'unit=' . var_export($d['unit_price'], true));
check('美元成本折算人民币（14.20）', eq((float) $d['cost_base'], 14.2));
$d = $engine->priceLine(['sku' => 'FX-SKU', 'qty' => 1000], null, opts(['currency' => 'USD']));
check('按 USD 报价输出 3.00', eq($d['unit_price'], 3.0) && $d['currency'] === 'USD' && eq($d['amount'], 3000.0), 'unit=' . var_export($d['unit_price'], true));
$d = $engine->priceLine(['sku' => 'JPY-SKU', 'qty' => 1], null, opts());
check('价格簿币种无汇率拒绝', $d['status'] === PricingEngine::STATUS_REJECTED && hasReason($d, PricingEngine::REASON_UNSUPPORTED_CURRENCY), reasonCodes($d));
$d = $engine->priceLine(['sku' => 'TIER-SKU', 'qty' => 1200], null, opts(['currency' => 'GBP']));
check('报价币种无汇率拒绝', hasReason($d, PricingEngine::REASON_UNSUPPORTED_CURRENCY), reasonCodes($d));

// ---------------------------------------------------------------------------
echo PHP_EOL . '[8] 税费与舍入策略' . PHP_EOL;
$d = $engine->priceLine(['sku' => 'TIER-SKU', 'qty' => 1000], null, opts());
check('默认税率 13%：16900 → 税 2197 / 合计 19097', eq($d['tax'], 2197.0) && eq($d['total'], 19097.0), 'tax=' . var_export($d['tax'], true));
$d = $engine->priceLine(['sku' => 'TIER-SKU', 'qty' => 1000], null, opts(['tax_rate' => 0.06]));
check('行税率 6%：16900 → 税 1014 / 合计 17914', eq($d['tax'], 1014.0) && eq($d['total'], 17914.0));
check('half_up：18.456 → 18.46', eq(PricingEngine::roundMoney(18.456), 18.46));
check('half_up：18.454 → 18.45', eq(PricingEngine::roundMoney(18.454), 18.45));
check('half_up 3 位：18.4567 → 18.457', eq(PricingEngine::roundMoney(18.4567, PricingEngine::ROUND_HALF_UP, 3), 18.457));
check('half_even：2.5 → 2.0', eq(PricingEngine::roundMoney(2.5, PricingEngine::ROUND_HALF_EVEN, 0), 2.0));
check('up：10.001 → 10.01', eq(PricingEngine::roundMoney(10.001, PricingEngine::ROUND_UP), 10.01));
check('down：10.009 → 10.00', eq(PricingEngine::roundMoney(10.009, PricingEngine::ROUND_DOWN), 10.0));
check('未知舍入模式抛异常', (static function (): bool {
    try {
        PricingEngine::roundMoney(1.0, 'bankers_99');
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
})());
$d = $engine->priceLine(['sku' => 'TIER-SKU', 'qty' => 1200], null, opts(['rounding' => 'up']));
check('舍入策略可透传到定价（up 仍为 16.90）', eq($d['unit_price'], 16.9), 'unit=' . var_export($d['unit_price'], true));

// ---------------------------------------------------------------------------
echo PHP_EOL . '[9] 整单报价聚合' . PHP_EOL;
$quote = $engine->quote([
    ['sku' => 'TIER-SKU', 'qty' => 1000],
    ['sku' => 'CUST-SKU', 'qty' => 1, 'customer_tier' => 'B'],
], null, opts());
check('整单小计 16914.80', eq($quote['subtotal'], 16914.8), 'subtotal=' . var_export($quote['subtotal'], true));
check('整单税额 2198.92', eq($quote['tax'], 2198.92), 'tax=' . var_export($quote['tax'], true));
check('整单合计 19113.72', eq($quote['total'], 19113.72) && $quote['line_count'] === 2, 'total=' . var_export($quote['total'], true));
check('整单无审批时 status=ok', $quote['status'] === PricingEngine::STATUS_OK && $quote['requires_approval'] === false, reasonCodes($quote));

$quote = $engine->quote([
    ['sku' => 'TIER-SKU', 'qty' => 1000],
    ['sku' => 'MOQ-SKU', 'qty' => 50],
], null, opts());
check('整单含拒绝行 → rejected 且被拒行不计金额', $quote['status'] === PricingEngine::STATUS_REJECTED
    && $quote['ok'] === false
    && eq($quote['subtotal'], 16900.0), 'subtotal=' . var_export($quote['subtotal'], true));
check('整单拒因带行号', ($quote['reasons'][0]['line_no'] ?? 0) === 2 && ($quote['reasons'][0]['code'] ?? '') === PricingEngine::REASON_BELOW_MOQ, 'reasons=' . reasonCodes($quote));

$quote = $engine->quote([
    ['sku' => 'MARGIN-SKU', 'qty' => 1, 'customer_tier' => 'P50'],
    ['sku' => 'TIER-SKU', 'qty' => 100],
], null, opts());
check('整单含审批行 → needs_approval', $quote['status'] === PricingEngine::STATUS_NEEDS_APPROVAL
    && $quote['requires_approval'] === true, reasonCodes($quote));
check('整单审批原因带行号 1', ($quote['reasons'][0]['line_no'] ?? 0) === 1
    && ($quote['reasons'][0]['code'] ?? '') === PricingEngine::REASON_BELOW_MARGIN_FLOOR, 'reasons=' . reasonCodes($quote));
check('整单仍可继续走审批流程（ok=true）', $quote['ok'] === true);

// ---------------------------------------------------------------------------
echo PHP_EOL . '[10] 量价阶梯（标准 10 档 / 10K 后默认平价）' . PHP_EOL;
$ladder = PricingEngine::standardLadder([18.5, 18.2, 17.8, 17.2, 16.6, 16.2]);
check('标准 10 档断点 1 → 10000K+', count($ladder['rungs']) === 10
    && $ladder['breaks'][0] === 1.0 && $ladder['breaks'][9] === 10000000.0);
check('档位标签与需求一致', implode('|', array_column($ladder['rungs'], 'label'))
    === '1-10|10-100|100-1K|1K-5K|5K-10K|10K-100K|100K-1000K|1000K-5000K|5000K-10000K|10000K+');
check('10K 档标签与价格（16.20）', $ladder['rungs'][5]['label'] === '10K-100K'
    && eq((float) $ladder['rungs'][5]['price'], 16.2));
$flatPrices = [];
for ($i = 6; $i < 10; $i++) {
    $flatPrices[] = (float) $ladder['rungs'][$i]['price'];
}
check('10K 以后默认等于 10K（16.20×4）', $flatPrices === [16.2, 16.2, 16.2, 16.2], implode(',', $flatPrices));
check('10K 以后来源标记 default_flat', array_column(array_slice($ladder['rungs'], 6), 'source') === ['default_flat', 'default_flat', 'default_flat', 'default_flat']);
check('显式档位来源标记 explicit', $ladder['rungs'][0]['source'] === 'explicit' && $ladder['rungs'][5]['source'] === 'explicit');

$d = PricingEngine::ladderPrice($ladder, 5);
check('1-10 档：5 × 18.50 = 92.50', $d['found'] === true && $d['rung']['label'] === '1-10'
    && eq($d['unit_price'], 18.5) && eq($d['total'], 92.5), 'unit=' . var_export($d['unit_price'], true));
$d = PricingEngine::ladderPrice($ladder, 10);
check('10 件进入 10-100 档（18.20）', $d['rung']['label'] === '10-100' && eq($d['unit_price'], 18.2) && eq($d['total'], 182.0));
$d = PricingEngine::ladderPrice($ladder, 100);
check('100 件进入 100-1K 档（17.80）', $d['rung']['label'] === '100-1K' && eq($d['unit_price'], 17.8));
$d = PricingEngine::ladderPrice($ladder, 1000);
check('1K 件进入 1K-5K 档（17.20）', $d['rung']['label'] === '1K-5K' && eq($d['unit_price'], 17.2));
$d = PricingEngine::ladderPrice($ladder, 5000);
check('5K 件进入 5K-10K 档（16.60）', $d['rung']['label'] === '5K-10K' && eq($d['unit_price'], 16.6));
$d = PricingEngine::ladderPrice($ladder, 10000);
check('10K 件进入 10K-100K 档（16.20）', $d['rung']['label'] === '10K-100K' && eq($d['unit_price'], 16.2));
$d = PricingEngine::ladderPrice($ladder, 100000);
check('100K 件默认=10K 价（16.20）', $d['rung']['label'] === '100K-1000K' && eq($d['unit_price'], 16.2));
$d = PricingEngine::ladderPrice($ladder, 1000000);
check('1000K 件默认=10K 价（16.20）', $d['rung']['label'] === '1000K-5000K' && eq($d['unit_price'], 16.2));
$d = PricingEngine::ladderPrice($ladder, 5000000);
check('5000K 件默认=10K 价（16.20）', $d['rung']['label'] === '5000K-10000K' && eq($d['unit_price'], 16.2));
$d = PricingEngine::ladderPrice($ladder, 10000000);
check('10000K 档默认=10K 价（16.20）', $d['rung']['label'] === '10000K+' && eq($d['unit_price'], 16.2));
$d = PricingEngine::ladderPrice($ladder, 50000000);
check('超过 10000K 仍用末档（16.20）', $d['rung']['label'] === '10000K+' && eq($d['unit_price'], 16.2));
$d = PricingEngine::ladderPrice($ladder, 10000);
check('阶梯折扣率相对首档（12.43%）', eq($d['discount_rate'], round((18.5 - 16.2) / 18.5, 4)));
$d = PricingEngine::ladderPrice($ladder, 5);
check('下一断点提示（10 件 / 18.20）', eq((float) $d['next_break']['min_qty'], 10.0)
    && eq((float) $d['next_break']['unit_price'], 18.2));
$d = PricingEngine::ladderPrice($ladder, 10000000);
check('末档无下一断点', $d['next_break'] === null);

$overridden = PricingEngine::standardLadder([18.5, 18.2, 17.8, 17.2, 16.6, 16.2, 16.0, 15.8, 15.5, 15.2]);
check('10K 后可显式覆盖阶梯价', eq((float) $overridden['rungs'][6]['price'], 16.0)
    && $overridden['rungs'][6]['source'] === 'explicit' && eq((float) $overridden['rungs'][9]['price'], 15.2));
$keyed = PricingEngine::standardLadder(['1-10' => 18.5, '10K' => 16.2]);
check('标签键 / 数量简写导入', eq((float) $keyed['rungs'][0]['price'], 18.5) && eq((float) $keyed['rungs'][5]['price'], 16.2));
$partial = PricingEngine::standardLadder([1 => 18.5, 10 => 18.2, 100 => 17.8]);
check('缺档按前一档继承', eq((float) $partial['rungs'][2]['price'], 17.8)
    && eq((float) $partial['rungs'][3]['price'], 17.8) && $partial['rungs'][3]['source'] === 'inherited');
check('继承后 10K 及以后同价', eq((float) $partial['rungs'][5]['price'], 17.8) && eq((float) $partial['rungs'][9]['price'], 17.8));
check('10K 锚点靠继承给出告警', in_array(
    PricingEngine::LADDER_ISSUE_FLAT_ANCHOR_INHERITED,
    array_column(PricingEngine::validateLadder($partial)['warnings'], 'code'),
    true
));
$template = PricingEngine::standardLadderTemplate();
check('标准模板 10 档待填价', count($template['rungs']) === 10
    && $template['rungs'][0]['price'] === null && $template['normalized'] === false);

$custom = PricingEngine::normalizeLadder(['rungs' => [
    ['min_qty' => 1000, 'price' => 4.5],
    ['min_qty' => 100, 'price' => 5.0],
]]);
check('乱序自定义断点自动排序', count($custom['rungs']) === 2 && eq($custom['rungs'][0]['min_qty'], 100.0));
check('自定义断点标签（100-1K）', $custom['rungs'][0]['label'] === '100-1K');

$tiers = PricingEngine::ladderToTiers($ladder);
check('阶梯转 tiers（10 条，与原价一致）', count($tiers) === 10
    && eq($tiers[0]['min_qty'], 1.0) && eq($tiers[0]['price'], 18.5) && eq($tiers[9]['price'], 16.2));
$fromTiers = PricingEngine::ladderFromTiers([['min_qty' => 100, 'price' => 5.0], ['min_qty' => 1000, 'price' => 4.5]]);
check('tiers 反向量价阶梯', count($fromTiers['rungs']) === 2 && eq((float) $fromTiers['rungs'][1]['price'], 4.5));
$entry = PricingEngine::ladderToEntry($ladder, ['sku' => 'LADDER-SKU', 'type' => 'standard', 'currency' => 'CNY', 'cost' => 9.0]);
check('阶梯转价格簿条目', eq((float) $entry['list_price'], 18.5) && count($entry['tiers']) === 10
    && eq((float) $entry['moq'], 1.0) && isset($entry['ladder']));
check('阶梯条目可放入价格簿', $entry['sku'] === 'LADDER-SKU' && $entry['cost'] === 9.0);

$ladderEntry = PricingEngine::ladderToEntry($ladder, ['sku' => 'LADDER-SKU', 'type' => 'standard', 'currency' => 'CNY', 'cost' => 9.0]);
$ladderBook = ['base_currency' => 'CNY', 'fx' => ['USD' => 7.1], 'entries' => [$ladderEntry]];
$ladderEngine = new PricingEngine($ladderBook);
$d = $ladderEngine->priceLine(['sku' => 'LADDER-SKU', 'qty' => 1200], null, opts());
check('价格簿量价阶梯：1200 件走 1K-5K 档（17.20）', eq($d['unit_price'], 17.2)
    && $d['status'] === PricingEngine::STATUS_OK, reasonCodes($d));
check('明细带阶梯档位标签', ($d['ladder']['label'] ?? '') === '1K-5K'
    && eq((float) ($d['ladder']['min_qty'] ?? 0), 1000.0));
$d = $ladderEngine->priceLine(['sku' => 'LADDER-SKU', 'qty' => 6000], null, opts());
check('6000 件走 5K-10K 档（16.60）', eq($d['unit_price'], 16.6));
$d = $ladderEngine->priceLine(['sku' => 'LADDER-SKU', 'qty' => 120000], null, opts());
check('120K 件默认=10K 价（16.20）', eq($d['unit_price'], 16.2) && $d['ladder']['label'] === '100K-1000K');
$d = $ladderEngine->priceLine(['sku' => 'LADDER-SKU', 'qty' => 10000000], null, opts());
check('10000K 件默认=10K 价（16.20）', eq($d['unit_price'], 16.2) && $d['ladder']['label'] === '10000K+');
$d = $ladderEngine->priceLine(['sku' => 'LADDER-SKU', 'qty' => 0.5], null, opts());
check('低于首档拒绝 below_ladder_min', $d['status'] === PricingEngine::STATUS_REJECTED
    && hasReason($d, PricingEngine::REASON_BELOW_LADDER_MIN), reasonCodes($d));

$ladderEntryA = PricingEngine::ladderToEntry($ladder, ['sku' => 'LADDER-A', 'cost' => 9.0, 'customer_tiers' => ['A' => 0.10]]);
$ladderEngineA = new PricingEngine(['base_currency' => 'CNY', 'entries' => [$ladderEntryA]]);
$d = $ladderEngineA->priceLine(['sku' => 'LADDER-A', 'qty' => 1200, 'customer_tier' => 'A'], null, opts());
check('阶梯价叠加客户等级折扣（17.20 × 0.9 = 15.48）', eq($d['unit_price'], 15.48), 'unit=' . var_export($d['unit_price'], true));

$ladderEntryM = PricingEngine::ladderToEntry($ladder, ['sku' => 'LADDER-M', 'cost' => 17.0, 'min_margin' => 0.10, 'max_discount' => 0.90]);
$ladderEngineM = new PricingEngine(['base_currency' => 'CNY', 'entries' => [$ladderEntryM]]);
$d = $ladderEngineM->priceLine(['sku' => 'LADDER-M', 'qty' => 1200], null, opts());
check('阶梯价触发毛利底线审批', $d['status'] === PricingEngine::STATUS_NEEDS_APPROVAL
    && hasReason($d, PricingEngine::REASON_BELOW_MARGIN_FLOOR), reasonCodes($d));

$d = PricingEngine::ladderPrice($ladder, 200, PricingEngine::LADDER_MODE_INCREMENTAL);
check('累进计价 200 件总额 3603.00', eq($d['total'], 3603.0), 'total=' . var_export($d['total'], true));
check('累进平均单价 18.02 / 边际 17.80', eq($d['unit_price'], 18.02) && eq($d['marginal_price'], 17.8));
$allUnits = PricingEngine::ladderPrice($ladder, 200);
check('整单计价 200 件 3560.00 低于累进', eq($allUnits['total'], 3560.0) && $allUnits['total'] < $d['total']);

$d = PricingEngine::ladderPrice($custom, 50);
check('低于首档 ladderPrice 未命中', $d['found'] === false && $d['reason'] === PricingEngine::REASON_BELOW_LADDER_MIN);
check('非法数量抛异常', throws(static fn () => PricingEngine::ladderPrice($ladder, 0)));
check('首档无价格抛异常', throws(static fn () => PricingEngine::normalizeLadder(['rungs' => [['min_qty' => 1, 'price' => null]]])));
check('断点重复抛异常', throws(static fn () => PricingEngine::normalizeLadder(['rungs' => [['min_qty' => 1, 'price' => 5.0], ['min_qty' => 1, 'price' => 4.0]]])));
check('价格随数量上升抛异常', throws(static fn () => PricingEngine::normalizeLadder(['rungs' => [['min_qty' => 1, 'price' => 5.0], ['min_qty' => 10, 'price' => 6.0]]])));
check('validateLadder 拒绝涨价阶梯', (static function (): bool {
    $result = PricingEngine::validateLadder(['rungs' => [['min_qty' => 1, 'price' => 5.0], ['min_qty' => 10, 'price' => 6.0]]]);
    return $result['ok'] === false && $result['errors'] !== [];
})());
check('买多更便宜告警', in_array(
    PricingEngine::LADDER_ISSUE_TOTAL_INVERSION,
    array_column(PricingEngine::validateLadder(['rungs' => [['min_qty' => 1, 'price' => 100], ['min_qty' => 10, 'price' => 50]]])['warnings'], 'code'),
    true
));
check('首档未覆盖低量告警', in_array(
    PricingEngine::LADDER_ISSUE_UNCOVERED_LOW_QTY,
    array_column(PricingEngine::validateLadder($custom)['warnings'], 'code'),
    true
));
check('价格数量超过档数抛异常', throws(static fn () => PricingEngine::standardLadder([18.5, 18.2, 17.8, 17.2, 16.6, 16.2, 16.0, 15.8, 15.5, 15.2, 15.0])));

$ladderInc = PricingEngine::standardLadder([18.5, 18.2, 17.8, 17.2, 16.6, 16.2], ['mode' => PricingEngine::LADDER_MODE_INCREMENTAL]);
$ladderEngineI = new PricingEngine(['base_currency' => 'CNY', 'entries' => [
    PricingEngine::ladderToEntry($ladderInc, ['sku' => 'LADDER-I', 'cost' => 9.0]),
]]);
check('价格簿不支持 incremental 模式', throws(static fn () => $ladderEngineI->priceLine(['sku' => 'LADDER-I', 'qty' => 2000], null, opts())));

// ---------------------------------------------------------------------------
echo PHP_EOL . '[11] 阶梯报价优化（3 档 → 标准 10 档）' . PHP_EOL;
$screenshotTiers = [
    ['min_qty' => 1, 'price' => 18.50],
    ['min_qty' => 10, 'price' => 17.20],
    ['min_qty' => 100, 'price' => 15.80],
];
$opt = PricingEngine::optimizeLadder($screenshotTiers);
check('优化成功且扩展为标准 10 档', $opt['ok'] === true && count($opt['rows']) === 10
    && count($opt['ladder']['rungs']) === 10, implode(',', $opt['errors']));
check('区间文案与截图一致（1–9 / 10–99 / 100–999）', $opt['rows'][0]['range'] === '1–9'
    && $opt['rows'][1]['range'] === '10–99' && $opt['rows'][2]['range'] === '100–999');
check('大数区间使用千分位（1,000–4,999）', $opt['rows'][3]['range'] === '1,000–4,999');
check('末档区间 10,000,000+', $opt['rows'][9]['range'] === '10,000,000+');
check('三档原价保留（18.50 / 17.20 / 15.80）', eq($opt['rows'][0]['price'], 18.5)
    && eq($opt['rows'][1]['price'], 17.2) && eq($opt['rows'][2]['price'], 15.8));
check('1K / 5K / 10K 缺档按上一档继承', $opt['rows'][3]['source'] === 'inherited'
    && eq($opt['rows'][3]['price'], 15.8) && $opt['rows'][5]['source'] === 'inherited');
check('10K 之后默认与 10K 同价', eq($opt['rows'][6]['price'], 15.8)
    && eq($opt['rows'][9]['price'], 15.8) && $opt['rows'][6]['source'] === 'default_flat');
check('优化后最大折扣 14.59%', eq((float) $opt['summary']['max_discount'], 0.1459));
check('变更清单含扩展与 10K 平价', hasChange($opt, PricingEngine::OPT_CHANGE_EXTENDED)
    && hasChange($opt, PricingEngine::OPT_CHANGE_FLAT_AFTER));
check('正常阶梯无降幅告警', $opt['warnings'] === []);
check('优化后阶梯通过校验', PricingEngine::validateLadder($opt['ladder'])['ok'] === true);
check('后台行数据：价格输入格式 18.50', $opt['rows'][0]['price_input'] === '18.50');
check('后台行数据：折扣标签 -14.6%', $opt['rows'][2]['discount_label'] === '-14.6%');
check('后台行数据：默认平价来源标签', $opt['rows'][6]['source_label'] === '默认同 10K');
check('后台行数据：表单字段名', $opt['rows'][3]['input_name'] === 'tier_price[1000]');

$optTarget = PricingEngine::optimizeLadder($screenshotTiers, ['target_price_at_flat_after' => 14.80]);
check('给定 10K 目标价后 1K 档插值 15.29', eq($optTarget['rows'][3]['price'], 15.29),
    'price=' . var_export($optTarget['rows'][3]['price'], true));
check('5K 档插值 14.95', eq($optTarget['rows'][4]['price'], 14.95),
    'price=' . var_export($optTarget['rows'][4]['price'], true));
check('10K 档采用目标价 14.80', eq($optTarget['rows'][5]['price'], 14.8)
    && $optTarget['rows'][5]['source'] === 'target');
check('目标价后 100K+ 仍与 10K 同价', eq($optTarget['rows'][9]['price'], 14.8));
check('目标曲线最大折扣 20%', eq((float) $optTarget['summary']['max_discount'], 0.2));

$optFloor = PricingEngine::optimizeLadder($screenshotTiers, ['cost' => 14.5, 'min_margin' => 0.10]);
check('毛利底线抬价（15.80 → 16.12）', eq($optFloor['rows'][2]['price'], 16.12)
    && eq($optFloor['rows'][9]['price'], 16.12), 'price=' . var_export($optFloor['rows'][2]['price'], true));
check('变更清单含毛利兜底', hasChange($optFloor, PricingEngine::OPT_CHANGE_RAISED_FLOOR));

$optCap = PricingEngine::optimizeLadder($screenshotTiers, ['max_discount' => 0.10]);
check('最大折扣封顶（15.80 → 16.65）', eq($optCap['rows'][2]['price'], 16.65)
    && hasChange($optCap, PricingEngine::OPT_CHANGE_CAPPED_DISCOUNT));

$steepTiers = [
    ['min_qty' => 1, 'price' => 18.50],
    ['min_qty' => 10, 'price' => 17.20],
    ['min_qty' => 100, 'price' => 12.00],
];
$optStep = PricingEngine::optimizeLadder($steepTiers, ['max_discount' => 1.0]);
check('相邻降幅过大给出告警', hasWarning($optStep, PricingEngine::OPT_CHANGE_STEP_OVER_THRESHOLD));
$optClamp = PricingEngine::optimizeLadder($steepTiers, ['max_discount' => 1.0, 'clamp_steps' => true]);
check('clamp_steps 自动收紧（12.00 → 14.62）', eq($optClamp['rows'][2]['price'], 14.62)
    && hasChange($optClamp, PricingEngine::OPT_CHANGE_STEP_CLAMPED), 'price=' . var_export($optClamp['rows'][2]['price'], true));
check('收紧后 10K 之后仍平价（14.62）', eq($optClamp['rows'][9]['price'], 14.62));

$optInv = PricingEngine::optimizeLadder([
    ['min_qty' => 1, 'price' => 10.0],
    ['min_qty' => 10, 'price' => 10.0],
    ['min_qty' => 100, 'price' => 0.50],
], ['standard' => false, 'max_discount' => 1.0]);
check('断点总价倒挂修复（0.50 → 1.00）', eq($optInv['rows'][2]['price'], 1.0)
    && hasChange($optInv, PricingEngine::OPT_CHANGE_RAISED_ABSOLUTE_INVERSION), 'price=' . var_export($optInv['rows'][2]['price'], true));

$optCustom = PricingEngine::optimizeLadder([
    ['min_qty' => 1, 'price' => 18.5],
    ['min_qty' => 10, 'price' => 17.2],
    ['min_qty' => 250, 'price' => 16.0],
]);
check('非标准断点保留自定义', count($optCustom['rows']) === 3
    && hasChange($optCustom, PricingEngine::OPT_CHANGE_CUSTOM_BREAKS));
check('非法阶梯返回 errors 而不抛异常', PricingEngine::optimizeLadder([['min_qty' => 1, 'price' => null]])['ok'] === false);

$rowsAlt = PricingEngine::tierEditorRows($opt['ladder'], ['unit' => '元/件', 'name_prefix' => 'price']);
check('行数据单位 / 字段名可配置', $rowsAlt[0]['unit'] === '元/件' && $rowsAlt[0]['input_name'] === 'price[1]');

// ---------------------------------------------------------------------------
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);

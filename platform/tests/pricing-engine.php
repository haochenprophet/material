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
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);

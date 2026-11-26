<?php
declare(strict_types=1);

/**
 * 价格 / 报价领域引擎（PricingEngine）。
 *
 * 设计约束：
 * 1. 纯数组输入输出：不访问数据库、不读配置文件、不调用外部汇率服务；
 * 2. 无 Composer 依赖，PHP 8.4 + declare(strict_types=1)；
 * 3. 业务拒绝（缺价 / MOQ / 币种 / 改价非法）不抛异常，返回 status=rejected + reasons；
 *    只有配置错误（未知舍入模式、非法税率 / 毛利）才抛 InvalidArgumentException。
 *
 * 口径约定：
 * - 基准币种 base_currency：价格簿内部记账币种，成本、毛利、折扣校验全部在基准币种完成；
 * - 报价币种 quote currency：客户看到的未税单价币种，最后一步换算并按策略舍入；
 * - fx 汇率表：1 单位该币种 = X 单位基准币种（如 USD => 7.1 表示 1 USD = 7.1 CNY）；
 * - 价格簿条目 list_price / tier.price / cost 均为「条目币种」；line.cost_base 为基准币种；
 * - 输出单价为未税价，税额单独给出（与 quote_line.tax_rate / quote.tax 对齐）；
 * - 量价阶梯：标准 10 档（1-10 … 10000K+），支持 all-units / incremental 两种口径，
 *   10K 之后未显式定价的档位默认与 10K 档同价，可导入为价格簿 tiers / 条目。
 */
final class PricingEngine
{
    // ---- 舍入策略 ----
    public const ROUND_HALF_UP = 'half_up';
    public const ROUND_HALF_EVEN = 'half_even';
    public const ROUND_UP = 'up';
    public const ROUND_DOWN = 'down';

    // ---- 定价结论 ----
    public const STATUS_OK = 'ok';
    public const STATUS_NEEDS_APPROVAL = 'needs_approval';
    public const STATUS_REJECTED = 'rejected';

    // ---- 拒绝原因 ----
    public const REASON_MISSING_SKU = 'missing_sku';
    public const REASON_INVALID_QTY = 'invalid_qty';
    public const REASON_NO_PRICE = 'no_price';
    public const REASON_BELOW_MOQ = 'below_moq';
    public const REASON_QTY_STEP_MISMATCH = 'qty_step_mismatch';
    public const REASON_UNSUPPORTED_CURRENCY = 'unsupported_currency';
    public const REASON_INVALID_OVERRIDE = 'invalid_override';
    public const REASON_BELOW_LADDER_MIN = 'below_ladder_min';

    // ---- 审批原因 ----
    public const REASON_MANUAL_OVERRIDE = 'manual_override';
    public const REASON_BELOW_MARGIN_FLOOR = 'below_margin_floor';
    public const REASON_BELOW_TARGET_PRICE = 'below_target_price';
    public const REASON_DISCOUNT_OVER_THRESHOLD = 'discount_over_threshold';

    public const DEFAULT_TAX_RATE = 0.13;
    public const DEFAULT_MIN_MARGIN = 0.10;
    public const DEFAULT_MAX_DISCOUNT = 0.20;

    // ---- 量价阶梯（price break ladder） ----
    public const LADDER_MODE_ALL_UNITS = 'all_units';
    public const LADDER_MODE_INCREMENTAL = 'incremental';
    public const LADDER_FLAT_AFTER = 10000;
    /** 标准 10 档断点：1-10 / 10-100 / 100-1K / 1K-5K / 5K-10K / 10K-100K / 100K-1000K / 1000K-5000K / 5000K-10000K / 10000K+ */
    public const LADDER_BREAKS = [1, 10, 100, 1000, 5000, 10000, 100000, 1000000, 5000000, 10000000];

    // ---- 量价阶梯校验告警码 ----
    public const LADDER_ISSUE_TOTAL_INVERSION = 'total_price_inversion';
    public const LADDER_ISSUE_STEEP_DISCOUNT = 'steep_discount';
    public const LADDER_ISSUE_FLAT_ANCHOR_INHERITED = 'flat_anchor_inherited';
    public const LADDER_ISSUE_UNCOVERED_LOW_QTY = 'uncovered_low_qty';
    public const LADDER_ISSUE_IGNORED_PRICE_KEY = 'ignored_price_key';

    // ---- 阶梯优化变更码 ----
    public const OPT_CHANGE_EXTENDED = 'extended';
    public const OPT_CHANGE_INTERPOLATED = 'interpolated';
    public const OPT_CHANGE_FLAT_AFTER = 'flat_after';
    public const OPT_CHANGE_RAISED_FLOOR = 'raised_to_margin_floor';
    public const OPT_CHANGE_CAPPED_DISCOUNT = 'capped_max_discount';
    public const OPT_CHANGE_RAISED_ABSOLUTE_INVERSION = 'raised_absolute_inversion';
    public const OPT_CHANGE_STEP_OVER_THRESHOLD = 'step_over_threshold';
    public const OPT_CHANGE_STEP_CLAMPED = 'step_clamped';
    public const OPT_CHANGE_CUSTOM_BREAKS = 'kept_custom_breaks';

    /**
     * @param array<string, mixed> $book 默认价格簿，可在调用时用 $book 参数覆盖
     */
    public function __construct(private readonly array $book = [])
    {
    }

    /**
     * 计算单个报价行。
     *
     * @param array{
     *   sku?: string, qty?: int|float, supplier_id?: string|null, customer_id?: string|null,
     *   customer_tier?: string|null, currency?: string, tax_rate?: int|float,
     *   override_price?: int|float|string|null, cost_base?: int|float
     * } $line
     * @param array<string, mixed>|null $book 价格簿（null 用构造函数注入的默认值）
     * @param array<string, mixed> $options currency/date/tax_rate/customer_tier/rounding/scale/
     *        min_margin/target_margin/max_discount/quantity_discounts/customer_tier_discounts
     * @return array<string, mixed> 定价明细（含 status / reasons）
     */
    public function priceLine(array $line, ?array $book = null, array $options = [], int $lineNo = 1): array
    {
        $book = $book ?? $this->book;
        $mode = (string) ($options['rounding'] ?? self::ROUND_HALF_UP);
        self::assertRoundingMode($mode);
        $scale = self::normalizeScale($options['scale'] ?? 2);

        $baseCurrency = self::baseCurrencyOf($book);
        $quoteCurrency = self::normalizeCurrency(
            (string) ($options['currency'] ?? ($line['currency'] ?? $baseCurrency)),
            $baseCurrency
        );
        $date = (string) ($options['date'] ?? date('Y-m-d'));
        $taxRate = self::resolveTaxRate($line, $options);
        $fx = self::fxMap($book);

        $sku = trim((string) ($line['sku'] ?? ''));
        $tierName = $line['customer_tier'] ?? $options['customer_tier'] ?? null;
        $tierName = is_scalar($tierName) && (string) $tierName !== '' ? (string) $tierName : null;
        $qtyRaw = $line['qty'] ?? null;

        $detail = [
            'line_no' => $lineNo,
            'ok' => false,
            'status' => self::STATUS_REJECTED,
            'sku' => $sku,
            'qty' => null,
            'currency' => $quoteCurrency,
            'base_currency' => $baseCurrency,
            'entry_key' => null,
            'entry_type' => null,
            'entry_currency' => null,
            'supplier_id' => $line['supplier_id'] ?? null,
            'customer_id' => $line['customer_id'] ?? null,
            'customer_tier' => $tierName,
            'list_price' => null,
            'list_price_base' => null,
            'tier' => null,
            'ladder' => null,
            'customer_tier_discount' => 0.0,
            'quantity_discount' => 0.0,
            'discount_rate' => 0.0,
            'override_price' => null,
            'override_applied' => false,
            'unit_price' => null,
            'unit_price_base' => null,
            'amount' => 0.0,
            'tax_rate' => $taxRate,
            'tax' => 0.0,
            'total' => 0.0,
            'cost_base' => null,
            'gross_margin' => null,
            'min_margin' => null,
            'min_price_base' => null,
            'target_margin' => null,
            'target_price_base' => null,
            'max_discount' => null,
            'requires_approval' => false,
            'reasons' => [],
        ];

        if ($sku === '') {
            return $this->rejectLine($detail, self::REASON_MISSING_SKU, '缺少 SKU');
        }
        if (!is_numeric($qtyRaw) || (float) $qtyRaw <= 0) {
            return $this->rejectLine($detail, self::REASON_INVALID_QTY, '数量必须为大于 0 的数字');
        }
        $qty = (float) $qtyRaw;
        $detail['qty'] = $qty;

        if ($quoteCurrency !== $baseCurrency && !isset($fx[$quoteCurrency])) {
            return $this->rejectLine(
                $detail,
                self::REASON_UNSUPPORTED_CURRENCY,
                '报价币种 ' . $quoteCurrency . ' 不在汇率表中'
            );
        }

        // 1. 选价格簿条目（供应商 / 客户 / 币种 / 生效期 / 状态）
        [$entry, $entryIndex] = $this->selectEntry($book, $line, $date);
        if ($entry === null) {
            return $this->rejectLine($detail, self::REASON_NO_PRICE, 'SKU ' . $sku . ' 无可用价格簿条目');
        }
        $entryCurrency = self::normalizeCurrency(
            (string) ($entry['currency'] ?? $baseCurrency),
            $baseCurrency
        );
        $entryRate = $fx[$entryCurrency] ?? null;
        if ($entryRate === null) {
            return $this->rejectLine(
                $detail,
                self::REASON_UNSUPPORTED_CURRENCY,
                '价格簿币种 ' . $entryCurrency . ' 不在汇率表中'
            );
        }

        // 1.5 量价阶梯（可选）：条目定义 ladder 时，由阶梯提供原价与阶梯档
        if (isset($entry['ladder']) && is_array($entry['ladder']) && $entry['ladder'] !== []) {
            $ladder = self::normalizeLadder($entry['ladder']);
            if ($ladder['mode'] !== self::LADDER_MODE_ALL_UNITS) {
                throw new InvalidArgumentException(
                    '价格簿 ladder 仅支持 all_units 模式；incremental 请使用 PricingEngine::ladderPrice() 测算'
                );
            }
            $entry['list_price'] = (float) $ladder['rungs'][0]['price'];
            $entry['tiers'] = self::ladderToTiers($ladder);
            $ladderRung = self::findLadderRung($ladder, $qty);
            if ($ladderRung === null) {
                return $this->rejectLine(
                    $detail,
                    self::REASON_BELOW_LADDER_MIN,
                    '数量 ' . self::formatQty($qty) . ' 低于量价阶梯首档 '
                    . self::formatQty((float) $ladder['rungs'][0]['min_qty'])
                );
            }
            $detail['ladder'] = [
                'label' => $ladderRung['label'],
                'min_qty' => $ladderRung['min_qty'],
                'max_qty' => $ladderRung['max_qty'],
                'mode' => self::LADDER_MODE_ALL_UNITS,
            ];
        }

        $listPriceEntry = (float) ($entry['list_price'] ?? 0);
        if ($listPriceEntry <= 0) {
            return $this->rejectLine($detail, self::REASON_NO_PRICE, '价格簿条目缺少有效的 list_price');
        }

        // 2. 阶梯价：取 min_qty <= qty 的最大档，未命中原价
        $tier = $this->pickTier($entry, $qty);
        $listBaseRaw = $listPriceEntry * $entryRate;
        $unitBaseRaw = ($tier !== null ? (float) $tier['price'] : $listPriceEntry) * $entryRate;
        $quoteFactor = $quoteCurrency === $baseCurrency ? 1.0 : 1.0 / (float) $fx[$quoteCurrency];

        $detail['entry_key'] = (string) ($entry['key'] ?? ('entry-' . (string) $entryIndex));
        $detail['entry_type'] = (string) ($entry['type'] ?? 'standard');
        $detail['entry_currency'] = $entryCurrency;
        $detail['list_price_base'] = self::roundMoney($listBaseRaw, $mode, $scale);
        $detail['list_price'] = self::roundMoney($listBaseRaw * $quoteFactor, $mode, $scale);
        $detail['tier'] = $this->tierDetail($tier, $entryRate, $quoteFactor, $mode, $scale);

        // 3. MOQ 与起订步长（不可审批，直接拒绝）
        $moq = (float) ($entry['moq'] ?? 1);
        if ($moq > 0 && $qty + 1e-9 < $moq) {
            return $this->rejectLine(
                $detail,
                self::REASON_BELOW_MOQ,
                '数量 ' . self::formatQty($qty) . ' 低于 MOQ ' . self::formatQty($moq)
            );
        }
        $increment = isset($entry['increment']) && is_numeric($entry['increment'])
            ? (float) $entry['increment'] : 0.0;
        if ($increment > 0) {
            $ratio = $qty / $increment;
            if (abs($ratio - round($ratio)) > 1e-9) {
                return $this->rejectLine(
                    $detail,
                    self::REASON_QTY_STEP_MISMATCH,
                    '数量 ' . self::formatQty($qty) . ' 不是起订步长 ' . self::formatQty($increment) . ' 的整数倍'
                );
            }
        }

        // 4. 手工改价（覆盖一切折扣；改价本身需审批）
        $overrideApplied = false;
        $override = $line['override_price'] ?? null;
        if ($override !== null && $override !== '' && $override !== false) {
            if (!is_numeric($override) || (float) $override <= 0) {
                return $this->rejectLine($detail, self::REASON_INVALID_OVERRIDE, '手工改价必须为大于 0 的数字');
            }
            $overrideApplied = true;
            $detail['override_price'] = (float) $override;
            $detail['override_applied'] = true;
            // 改价按报价币种给出，换算回基准币种参与毛利校验
            $unitBaseRaw = (float) $override * (float) ($fx[$quoteCurrency] ?? 1.0);
        }

        // 5. 客户等级价 + 数量折扣（改价时不叠加）
        $ctDiscount = 0.0;
        $qdRate = 0.0;
        if (!$overrideApplied) {
            $ctDiscount = $this->customerTierDiscount($entry, $options, $tierName);
            if ($ctDiscount > 0.0) {
                $unitBaseRaw *= (1.0 - $ctDiscount);
            }
            $qdRate = $this->quantityDiscount($entry, $options, $qty);
            if ($qdRate > 0.0) {
                $unitBaseRaw *= (1.0 - $qdRate);
            }
        }
        $detail['customer_tier_discount'] = $ctDiscount;
        $detail['quantity_discount'] = $qdRate;

        // 6. 折扣率（相对原价）与最终单价
        $discountRate = $listBaseRaw > 0 ? ($listBaseRaw - $unitBaseRaw) / $listBaseRaw : 0.0;
        $discountRate = max(0.0, $discountRate);
        $detail['discount_rate'] = round($discountRate, 4);

        $netBase = self::roundMoney($unitBaseRaw, $mode, $scale);
        $unitPrice = self::roundMoney($unitBaseRaw * $quoteFactor, $mode, $scale);
        $detail['unit_price_base'] = $netBase;
        $detail['unit_price'] = $unitPrice;
        $detail['amount'] = self::roundMoney($qty * $unitPrice, $mode, $scale);
        $detail['tax'] = self::roundMoney($detail['amount'] * $taxRate, $mode, $scale);
        $detail['total'] = self::roundMoney($detail['amount'] + $detail['tax'], $mode, $scale);

        // 7. 成本与毛利（成本缺失时跳过毛利校验，仅提示 null）
        $costBase = $this->resolveCostBase($line, $entry, $book, $fx, $baseCurrency, $date);
        if ($costBase !== null) {
            $detail['cost_base'] = self::roundMoney($costBase, $mode, $scale);
            if ($netBase > 0.0) {
                $grossMargin = ($netBase - $costBase) / $netBase;
                $detail['gross_margin'] = round($grossMargin, 4);

                // 8a. 毛利底线 → 审批
                $minMargin = $this->marginOption($options, $entry, 'min_margin')
                    ?? self::DEFAULT_MIN_MARGIN;
                $detail['min_margin'] = $minMargin;
                $minPriceRaw = $costBase / (1.0 - $minMargin);
                $detail['min_price_base'] = self::roundMoney($minPriceRaw, $mode, $scale);
                if ($netBase + 1e-9 < $minPriceRaw) {
                    $detail['reasons'][] = self::reason(
                        self::REASON_BELOW_MARGIN_FLOOR,
                        '毛利率 ' . self::percent($grossMargin) . ' 低于底线 ' . self::percent($minMargin)
                        . '，最低售价 ' . self::formatQty(self::roundMoney($minPriceRaw, $mode, $scale))
                        . ' ' . $baseCurrency
                    );
                }

                // 8b. 目标毛利 → 最低售价校验（仅调用方显式给出 target_margin 时）
                $targetMargin = $this->marginOption($options, $entry, 'target_margin');
                if ($targetMargin !== null) {
                    $targetPriceRaw = $costBase / (1.0 - $targetMargin);
                    $detail['target_margin'] = $targetMargin;
                    $detail['target_price_base'] = self::roundMoney($targetPriceRaw, $mode, $scale);
                    if ($netBase + 1e-9 < $targetPriceRaw) {
                        $detail['reasons'][] = self::reason(
                            self::REASON_BELOW_TARGET_PRICE,
                            '单价 ' . self::formatQty($netBase) . ' ' . $baseCurrency
                            . ' 低于目标毛利 ' . self::percent($targetMargin) . ' 所需最低售价 '
                            . self::formatQty($detail['target_price_base']) . ' ' . $baseCurrency
                        );
                    }
                }
            }
        }

        // 8c. 折扣阈值 → 审批
        $maxDiscount = $this->maxDiscountOption($options, $entry);
        $detail['max_discount'] = $maxDiscount;
        if ($discountRate > $maxDiscount + 1e-9) {
            $detail['reasons'][] = self::reason(
                self::REASON_DISCOUNT_OVER_THRESHOLD,
                '折扣 ' . self::percent($discountRate) . ' 超过阈值 ' . self::percent($maxDiscount)
            );
        }

        // 8d. 手工改价 → 审批
        if ($overrideApplied) {
            $detail['reasons'][] = self::reason(
                self::REASON_MANUAL_OVERRIDE,
                '存在手工改价 ' . self::formatQty((float) $override) . ' ' . $quoteCurrency
            );
        }

        $requiresApproval = $detail['reasons'] !== [];
        $detail['requires_approval'] = $requiresApproval;
        $detail['status'] = $requiresApproval ? self::STATUS_NEEDS_APPROVAL : self::STATUS_OK;
        $detail['ok'] = true;

        return $detail;
    }

    /**
     * 整单报价：逐行定价并按行汇总金额与税额。
     *
     * 单行为 rejected 时整单 rejected；否则任一行为 needs_approval 时整单 needs_approval。
     * 被拒绝行金额计 0，不进入小计。
     *
     * @param array<int, array<string, mixed>> $lines
     * @param array<string, mixed>|null $book
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function quote(array $lines, ?array $book = null, array $options = []): array
    {
        $book = $book ?? $this->book;
        $mode = (string) ($options['rounding'] ?? self::ROUND_HALF_UP);
        self::assertRoundingMode($mode);
        $scale = self::normalizeScale($options['scale'] ?? 2);
        $baseCurrency = self::baseCurrencyOf($book);
        $quoteCurrency = self::normalizeCurrency(
            (string) ($options['currency'] ?? $baseCurrency),
            $baseCurrency
        );
        $effectiveOptions = $options;
        $effectiveOptions['currency'] = $quoteCurrency;

        $lineDetails = [];
        $reasons = [];
        $subtotal = 0.0;
        $taxTotal = 0.0;
        $qtyTotal = 0.0;
        $status = self::STATUS_OK;

        $lineNo = 0;
        foreach ($lines as $line) {
            $lineNo++;
            $detail = $this->priceLine(is_array($line) ? $line : [], $book, $effectiveOptions, $lineNo);
            $lineDetails[] = $detail;
            $subtotal += (float) $detail['amount'];
            $taxTotal += (float) $detail['tax'];
            $qtyTotal += (float) ($detail['qty'] ?? 0.0);

            if ($detail['status'] === self::STATUS_REJECTED) {
                $status = self::STATUS_REJECTED;
            } elseif ($detail['status'] === self::STATUS_NEEDS_APPROVAL && $status !== self::STATUS_REJECTED) {
                $status = self::STATUS_NEEDS_APPROVAL;
            }
            foreach ($detail['reasons'] as $reason) {
                $reason['line_no'] = $lineNo;
                $reason['sku'] = $detail['sku'];
                $reasons[] = $reason;
            }
        }

        $subtotal = self::roundMoney($subtotal, $mode, $scale);
        $taxTotal = self::roundMoney($taxTotal, $mode, $scale);

        return [
            'ok' => $status !== self::STATUS_REJECTED,
            'status' => $status,
            'currency' => $quoteCurrency,
            'base_currency' => $baseCurrency,
            'line_count' => count($lineDetails),
            'qty_total' => $qtyTotal,
            'subtotal' => $subtotal,
            'tax' => $taxTotal,
            'total' => self::roundMoney($subtotal + $taxTotal, $mode, $scale),
            'requires_approval' => $status === self::STATUS_NEEDS_APPROVAL,
            'lines' => $lineDetails,
            'reasons' => $reasons,
        ];
    }

    /**
     * 成本 + 目标毛利 → 最低售价：cost / (1 - margin)。
     */
    public static function minimumPrice(
        float $cost,
        float $targetMargin,
        string $mode = self::ROUND_HALF_UP,
        int $scale = 2
    ): float {
        if ($cost < 0.0) {
            throw new InvalidArgumentException('成本不能为负数');
        }
        if ($targetMargin < 0.0 || $targetMargin >= 1.0) {
            throw new InvalidArgumentException('目标毛利必须在 [0,1) 之间');
        }
        return self::roundMoney($cost / (1.0 - $targetMargin), $mode, $scale);
    }

    /** 毛利率（0–1），price <= 0 时返回 0。 */
    public static function margin(float $price, float $cost): float
    {
        if ($price <= 0.0) {
            return 0.0;
        }
        return round(($price - $cost) / $price, 4);
    }

    /** 按策略四舍五入金额，默认保留 2 位。 */
    public static function roundMoney(float $value, string $mode = self::ROUND_HALF_UP, int $scale = 2): float
    {
        $scale = self::normalizeScale($scale);
        self::assertRoundingMode($mode);
        $factor = 10 ** $scale;

        return match ($mode) {
            self::ROUND_HALF_UP => round($value, $scale, PHP_ROUND_HALF_UP),
            self::ROUND_HALF_EVEN => round($value, $scale, PHP_ROUND_HALF_EVEN),
            self::ROUND_UP => ($value < 0 ? -1.0 : 1.0) * ceil(abs($value) * $factor - 1e-9) / $factor,
            self::ROUND_DOWN => ($value < 0 ? -1.0 : 1.0) * floor(abs($value) * $factor + 1e-9) / $factor,
        };
    }

    /** 汇率：1 单位 currency = X 单位基准币种。 */
    public static function fxRate(array $book, string $currency): float
    {
        $base = self::baseCurrencyOf($book);
        $currency = self::normalizeCurrency($currency, $base);
        $fx = self::fxMap($book);
        if (!isset($fx[$currency])) {
            throw new InvalidArgumentException('未知币种：' . $currency);
        }
        return $fx[$currency];
    }

    /** 币种换算（结果按策略舍入）。 */
    public static function convert(
        array $book,
        float $amount,
        string $from,
        string $to,
        string $mode = self::ROUND_HALF_UP,
        int $scale = 2
    ): float {
        $fx = self::fxMap($book);
        $from = self::normalizeCurrency($from, self::baseCurrencyOf($book));
        $to = self::normalizeCurrency($to, self::baseCurrencyOf($book));
        if (!isset($fx[$from])) {
            throw new InvalidArgumentException('未知币种：' . $from);
        }
        if (!isset($fx[$to])) {
            throw new InvalidArgumentException('未知币种：' . $to);
        }
        return self::roundMoney($amount * $fx[$from] / $fx[$to], $mode, $scale);
    }

    // ------------------------------------------------------------------
    // 量价阶梯（price break ladder）
    // ------------------------------------------------------------------

    /**
     * 标准 10 档量价阶梯模板（价格为 null，供后台表单 / 导入模板预置）。
     *
     * 档位：1-10 / 10-100 / 100-1K / 1K-5K / 5K-10K / 10K-100K /
     *       100K-1000K / 1000K-5000K / 5000K-10000K / 10000K+
     *
     * @param array<string, mixed> $options breaks / flat_after / mode
     * @return array<string, mixed>
     */
    public static function standardLadderTemplate(array $options = []): array
    {
        $breaks = self::ladderBreaks($options['breaks'] ?? self::LADDER_BREAKS);
        $flatAfter = (float) ($options['flat_after'] ?? self::LADDER_FLAT_AFTER);
        $mode = (string) ($options['mode'] ?? self::LADDER_MODE_ALL_UNITS);
        self::assertLadderMode($mode);

        $rungs = [];
        $count = count($breaks);
        foreach ($breaks as $index => $minQty) {
            $maxQty = $index + 1 < $count ? $breaks[$index + 1] : null;
            $rungs[] = [
                'index' => $index,
                'min_qty' => (float) $minQty,
                'max_qty' => $maxQty === null ? null : (float) $maxQty,
                'label' => self::ladderLabel((float) $minQty, $maxQty === null ? null : (float) $maxQty),
                'price' => null,
                'source' => 'missing',
            ];
        }

        return [
            'normalized' => false,
            'mode' => $mode,
            'flat_after' => $flatAfter,
            'breaks' => $breaks,
            'rungs' => $rungs,
            'issues' => [],
        ];
    }

    /**
     * 用标准 10 档断点构建并归一化量价阶梯。
     *
     * $prices 支持四种写法：
     * - 列表：`[18.5, 18.2, ...]`（按档位顺序，可少于 10 档，其余自动继承）
     * - 数量键：`[1 => 18.5, 10 => 18.2, 1000 => 17.2]`
     * - 标签键：`['1-10' => 18.5, '10K' => 16.2, '1000K' => 15.8]`
     * - 显式 null：该档留空，参与自动继承
     *
     * 未定价档位规则：低于 flat_after（默认 10000）按前一档继承；
     * 超过 flat_after 的档位默认与 10K 档相等（source = `default_flat`）。
     *
     * @param array<int|string, int|float|string|null> $prices
     * @param array<string, mixed> $options breaks / flat_after / mode / max_step_discount
     * @return array<string, mixed>
     */
    public static function standardLadder(array $prices = [], array $options = []): array
    {
        $template = self::standardLadderTemplate($options);
        $breaks = $template['breaks'];

        if (count($prices) > count($breaks)) {
            throw new InvalidArgumentException(
                '量价阶梯价格数量超过档数：' . count($prices) . ' > ' . count($breaks)
            );
        }

        $issues = [];
        $priceMap = [];
        if (array_is_list($prices)) {
            foreach ($prices as $index => $price) {
                if ($price === null) {
                    continue;
                }
                if (!is_numeric($price) || (float) $price <= 0.0) {
                    throw new InvalidArgumentException('量价阶梯价格必须为大于 0 的数字');
                }
                $priceMap[(int) $breaks[$index]] = (float) $price;
            }
        } else {
            foreach ($prices as $key => $price) {
                if ($price === null) {
                    continue;
                }
                $minQty = self::resolveLadderPriceKey($key, $template['rungs']);
                if ($minQty === null) {
                    $issues[] = self::ladderIssue(
                        self::LADDER_ISSUE_IGNORED_PRICE_KEY,
                        '无法识别的档位键：' . (string) $key
                    );
                    continue;
                }
                if (!is_numeric($price) || (float) $price <= 0.0) {
                    throw new InvalidArgumentException('量价阶梯价格必须为大于 0 的数字');
                }
                $priceMap[(int) $minQty] = (float) $price;
            }
        }

        $rungs = [];
        foreach ($template['rungs'] as $rung) {
            $rungs[] = [
                'min_qty' => (float) $rung['min_qty'],
                'price' => $priceMap[(int) $rung['min_qty']] ?? null,
            ];
        }

        return self::normalizeLadder([
            'mode' => $template['mode'],
            'flat_after' => $template['flat_after'],
            'max_step_discount' => (float) ($options['max_step_discount'] ?? 0.5),
            'rungs' => $rungs,
            'issues' => $issues,
        ]);
    }

    /**
     * 归一化量价阶梯：排序断点、补齐缺失价格、生成档位标签、检查单调性并输出告警。
     *
     * 硬错误（抛 InvalidArgumentException）：断点非正/重复、首档无价格、价格非正、价格随数量上升。
     * 软告警（写入 issues）：买多反而更便宜、相邻折扣过陡、10K 锚点靠继承、首档未覆盖低量。
     *
     * @param array<string, mixed> $ladder
     * @return array<string, mixed>
     */
    public static function normalizeLadder(array $ladder): array
    {
        if (($ladder['normalized'] ?? false) === true && isset($ladder['rungs'], $ladder['breaks'])) {
            return $ladder;
        }

        $issues = [];
        if (isset($ladder['issues']) && is_array($ladder['issues'])) {
            foreach ($ladder['issues'] as $issue) {
                if (is_array($issue)) {
                    $issues[] = $issue;
                }
            }
        }

        $rawRungs = $ladder['rungs'] ?? null;
        if ($rawRungs === null && array_is_list($ladder) && $ladder !== [] && is_array($ladder[0])) {
            $rawRungs = $ladder;
        }
        if (!is_array($rawRungs) || $rawRungs === []) {
            throw new InvalidArgumentException('量价阶梯缺少 rungs');
        }

        $mode = (string) ($ladder['mode'] ?? self::LADDER_MODE_ALL_UNITS);
        self::assertLadderMode($mode);
        $flatAfter = (float) ($ladder['flat_after'] ?? self::LADDER_FLAT_AFTER);
        $maxStep = (float) ($ladder['max_step_discount'] ?? 0.5);

        $rows = [];
        foreach ($rawRungs as $raw) {
            if (!is_array($raw)) {
                throw new InvalidArgumentException('量价阶梯档位必须是数组');
            }
            $minQty = $raw['min_qty'] ?? ($raw['qty'] ?? null);
            if (!is_numeric($minQty) || (float) $minQty <= 0.0) {
                throw new InvalidArgumentException('量价阶梯断点必须为大于 0 的数字');
            }
            $price = $raw['price'] ?? null;
            if ($price !== null && (!is_numeric($price) || (float) $price <= 0.0)) {
                throw new InvalidArgumentException('量价阶梯价格必须为大于 0 的数字，未定价请留空（null）');
            }
            $rows[] = [
                'min_qty' => (float) $minQty,
                'price' => $price === null ? null : (float) $price,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $a['min_qty'] <=> $b['min_qty']);
        $rowCount = count($rows);
        for ($i = 1; $i < $rowCount; $i++) {
            if (abs($rows[$i]['min_qty'] - $rows[$i - 1]['min_qty']) < 1e-9) {
                throw new InvalidArgumentException('量价阶梯断点重复：' . self::formatQty($rows[$i]['min_qty']));
            }
        }

        $rungs = [];
        $lastPrice = null;
        foreach ($rows as $i => $row) {
            $source = 'explicit';
            $price = $row['price'];
            if ($price === null) {
                if ($lastPrice === null) {
                    throw new InvalidArgumentException('量价阶梯首档必须给出价格');
                }
                $price = $lastPrice;
                $source = $row['min_qty'] > $flatAfter + 1e-9 ? 'default_flat' : 'inherited';
            }
            $lastPrice = $price;
            $maxQty = $i + 1 < $rowCount ? $rows[$i + 1]['min_qty'] : null;
            $rungs[] = [
                'index' => $i,
                'min_qty' => $row['min_qty'],
                'max_qty' => $maxQty,
                'label' => self::ladderLabel($row['min_qty'], $maxQty),
                'price' => $price,
                'source' => $source,
            ];
        }

        for ($i = 1, $count = count($rungs); $i < $count; $i++) {
            if ($rungs[$i]['price'] > $rungs[$i - 1]['price'] + 1e-9) {
                throw new InvalidArgumentException(
                    '量价阶梯价格必须随数量单调不增：'
                    . self::ladderLabel($rungs[$i - 1]['min_qty'], $rungs[$i]['min_qty'])
                );
            }
        }

        foreach ($rungs as $rung) {
            if (abs($rung['min_qty'] - $flatAfter) < 1e-9 && $rung['source'] === 'inherited') {
                $issues[] = self::ladderIssue(
                    self::LADDER_ISSUE_FLAT_ANCHOR_INHERITED,
                    self::formatQty($flatAfter) . ' 锚点档位未显式定价，已按前一档继承'
                );
            }
        }
        if ($rungs[0]['min_qty'] > 1.0 + 1e-9) {
            $issues[] = self::ladderIssue(
                self::LADDER_ISSUE_UNCOVERED_LOW_QTY,
                '首档从 ' . self::formatQty($rungs[0]['min_qty']) . ' 起，以下数量没有阶梯价'
            );
        }

        for ($i = 1, $count = count($rungs); $i < $count; $i++) {
            $prev = $rungs[$i - 1];
            $cur = $rungs[$i];
            $belowQty = max(0.0, $cur['min_qty'] - 1.0);
            if ($belowQty > 0.0 && $cur['min_qty'] * $cur['price'] < $belowQty * $prev['price'] - 1e-9) {
                $issues[] = self::ladderIssue(
                    self::LADDER_ISSUE_TOTAL_INVERSION,
                    '断点 ' . self::formatQty($cur['min_qty']) . ' 处买更多反而更便宜：'
                    . self::formatQty($cur['min_qty']) . '×' . self::formatQty($cur['price'])
                    . ' < ' . self::formatQty($belowQty) . '×' . self::formatQty($prev['price'])
                );
            }
            if ($prev['price'] > 0.0) {
                $stepDiscount = ($prev['price'] - $cur['price']) / $prev['price'];
                if ($stepDiscount > $maxStep + 1e-9) {
                    $issues[] = self::ladderIssue(
                        self::LADDER_ISSUE_STEEP_DISCOUNT,
                        '断点 ' . self::formatQty($cur['min_qty']) . ' 相邻折扣 '
                        . self::percent($stepDiscount) . ' 超过 ' . self::percent($maxStep)
                    );
                }
            }
        }

        return [
            'normalized' => true,
            'mode' => $mode,
            'flat_after' => $flatAfter,
            'max_step_discount' => $maxStep,
            'breaks' => array_map(static fn (array $rung): float => $rung['min_qty'], $rungs),
            'rungs' => $rungs,
            'issues' => $issues,
        ];
    }

    /**
     * 按量价阶梯报价。
     *
     * - `all_units`（默认，对外报价）：整单取数量所在档位单价；
     * - `incremental`（累进分段，成本测算）：按 (上一断点, 本断点] 分段累计。
     *
     * 数量低于首档返回 `found = false`、`reason = below_ladder_min`（业务未命中，不抛异常）；
     * 数量非法/模式未知/阶梯结构非法才抛 InvalidArgumentException。
     *
     * @param array<string, mixed> $ladder
     * @return array<string, mixed>
     */
    public static function ladderPrice(array $ladder, int|float $qty, ?string $mode = null): array
    {
        $ladder = self::normalizeLadder($ladder);
        if (!is_numeric($qty) || (float) $qty <= 0.0) {
            throw new InvalidArgumentException('数量必须为大于 0 的数字');
        }
        $qty = (float) $qty;
        $mode = $mode ?? (string) $ladder['mode'];
        self::assertLadderMode($mode);

        $rounding = (string) ($ladder['rounding'] ?? self::ROUND_HALF_UP);
        $scale = self::normalizeScale($ladder['scale'] ?? 2);
        $firstPrice = (float) $ladder['rungs'][0]['price'];
        $rung = self::findLadderRung($ladder, $qty);

        if ($rung === null) {
            return [
                'found' => false,
                'reason' => self::REASON_BELOW_LADDER_MIN,
                'qty' => $qty,
                'mode' => $mode,
                'currency' => $ladder['currency'] ?? null,
                'unit_price' => null,
                'marginal_price' => null,
                'total' => null,
                'discount_rate' => null,
                'savings' => null,
                'rung' => null,
                'next_break' => null,
            ];
        }

        if ($mode === self::LADDER_MODE_ALL_UNITS) {
            $unitPrice = self::roundMoney((float) $rung['price'], $rounding, $scale);
            $total = self::roundMoney($qty * $unitPrice, $rounding, $scale);
            $marginalPrice = $unitPrice;
        } else {
            $totalRaw = 0.0;
            $lower = 0.0;
            foreach ($ladder['rungs'] as $row) {
                $upper = $row['max_qty'] === null ? $qty : min($qty, (float) $row['max_qty']);
                $units = $upper - $lower;
                if ($units > 0.0) {
                    $totalRaw += $units * (float) $row['price'];
                }
                $lower = $row['max_qty'] === null ? $qty : (float) $row['max_qty'];
                if ($row['max_qty'] !== null && (float) $row['max_qty'] >= $qty - 1e-9) {
                    break;
                }
            }
            $total = self::roundMoney($totalRaw, $rounding, $scale);
            $unitPrice = self::roundMoney($totalRaw / $qty, $rounding, $scale);
            $marginalPrice = self::roundMoney((float) $rung['price'], $rounding, $scale);
        }

        $discountRate = $firstPrice > 0.0
            ? max(0.0, round(($firstPrice - $unitPrice) / $firstPrice, 4))
            : 0.0;
        $nextRung = $ladder['rungs'][$rung['index'] + 1] ?? null;

        return [
            'found' => true,
            'reason' => null,
            'qty' => $qty,
            'mode' => $mode,
            'currency' => $ladder['currency'] ?? null,
            'unit_price' => $unitPrice,
            'marginal_price' => $marginalPrice,
            'total' => $total,
            'discount_rate' => $discountRate,
            'savings' => self::roundMoney($qty * ($firstPrice - $unitPrice), $rounding, $scale),
            'rung' => $rung,
            'next_break' => $nextRung === null ? null : [
                'min_qty' => $nextRung['min_qty'],
                'label' => $nextRung['label'],
                'unit_price' => self::roundMoney((float) $nextRung['price'], $rounding, $scale),
            ],
        ];
    }

    /**
     * 量价阶梯 → 价格簿 tiers（保持断点，供 priceLine 复用既有折扣/毛利/审批逻辑）。
     *
     * @param array<string, mixed> $ladder
     * @return array<int, array{min_qty: float, price: float}>
     */
    public static function ladderToTiers(array $ladder): array
    {
        $ladder = self::normalizeLadder($ladder);
        $tiers = [];
        foreach ($ladder['rungs'] as $rung) {
            $tiers[] = ['min_qty' => (float) $rung['min_qty'], 'price' => (float) $rung['price']];
        }

        return $tiers;
    }

    /**
     * 价格簿 tiers → 量价阶梯（保留原有断点，不吸附标准 10 档，便于存量数据迁移）。
     *
     * @param array<int, array<string, mixed>> $tiers
     * @return array<string, mixed>
     */
    public static function ladderFromTiers(array $tiers): array
    {
        $rungs = [];
        foreach ($tiers as $tier) {
            if (!is_array($tier)) {
                continue;
            }
            $rungs[] = [
                'min_qty' => $tier['min_qty'] ?? ($tier['qty'] ?? null),
                'price' => $tier['price'] ?? null,
            ];
        }

        return self::normalizeLadder(['rungs' => $rungs]);
    }

    /**
     * 量价阶梯 → 价格簿条目（导入桥）。生成的条目可直接放入 `$book['entries']`，
     * 也可以被导入脚本落成价格簿记录。
     *
     * @param array<string, mixed> $ladder
     * @param array<string, mixed> $entry sku / supplier_id / customer_id / currency / cost / moq … 覆盖项
     * @return array<string, mixed>
     */
    public static function ladderToEntry(array $ladder, array $entry = []): array
    {
        $ladder = self::normalizeLadder($ladder);
        $first = $ladder['rungs'][0];
        $defaults = [
            'type' => 'standard',
            'currency' => 'CNY',
            'list_price' => (float) $first['price'],
            'moq' => (float) $first['min_qty'],
            'tiers' => self::ladderToTiers($ladder),
            'ladder' => $ladder,
        ];

        return array_replace($defaults, $entry);
    }

    /**
     * 校验量价阶梯配置（不抛异常，供后台表单 / 导入预检）。
     *
     * @param array<string, mixed> $ladder
     * @return array{ok: bool, errors: list<string>, warnings: list<array{code: string, message: string}>, ladder: array<string, mixed>|null}
     */
    public static function validateLadder(array $ladder): array
    {
        try {
            $normalized = self::normalizeLadder($ladder);
        } catch (InvalidArgumentException $e) {
            return ['ok' => false, 'errors' => [$e->getMessage()], 'warnings' => [], 'ladder' => null];
        }

        return ['ok' => true, 'errors' => [], 'warnings' => $normalized['issues'], 'ladder' => $normalized];
    }

    /**
     * 阶梯报价优化：从任意合法阶梯（例如后台常见的 1–9 / 10–99 / 100+ 三档）
     * 生成标准 10 档优化阶梯 + 后台行数据 + 变更清单。
     *
     * 默认策略（不凭空新增让利）：
     * - 缺失档位按前一档继承；超过 flat_after（默认 10K）的档位与 10K 同价；
     * - 给出 `target_price_at_flat_after` 时，在最后一个显式锚点与该目标价之间按「对数数量」几何插值；
     * - 毛利底线（cost + min_margin）与最大折扣（max_discount）会兜底抬价；
     * - 断点总价倒挂（买更多总价更低）会被抬到安全价；
     * - 相邻档降幅超过 max_step_discount 时告警，`clamp_steps=true` 时自动收紧。
     *
     * @param array<string, mixed> $ladder
     * @param array<string, mixed> $options standard/flat_after/target_price_at_flat_after/cost/min_margin/
     *        max_discount/max_step_discount/clamp_steps/rounding/scale/unit
     * @return array<string, mixed>
     */
    public static function optimizeLadder(array $ladder, array $options = []): array
    {
        $rounding = (string) ($options['rounding'] ?? self::ROUND_HALF_UP);
        self::assertRoundingMode($rounding);
        $scale = self::normalizeScale($options['scale'] ?? 2);
        $flatAfter = (float) ($options['flat_after'] ?? self::LADDER_FLAT_AFTER);
        $maxStep = (float) ($options['max_step_discount'] ?? 0.15);
        if ($maxStep < 0.0 || $maxStep > 1.0) {
            throw new InvalidArgumentException('max_step_discount 必须在 [0,1] 之间');
        }
        $clampSteps = (bool) ($options['clamp_steps'] ?? false);
        $maxDiscount = (float) ($options['max_discount'] ?? 0.35);
        if ($maxDiscount < 0.0 || $maxDiscount > 1.0) {
            throw new InvalidArgumentException('max_discount 必须在 [0,1] 之间');
        }
        $minMarginRaw = $options['min_margin'] ?? self::DEFAULT_MIN_MARGIN;
        if (!is_numeric($minMarginRaw) || (float) $minMarginRaw < 0.0 || (float) $minMarginRaw >= 1.0) {
            throw new InvalidArgumentException('min_margin 必须在 [0,1) 之间');
        }
        $minMargin = (float) $minMarginRaw;
        $costRaw = $options['cost'] ?? null;
        if ($costRaw !== null && (!is_numeric($costRaw) || (float) $costRaw < 0.0)) {
            throw new InvalidArgumentException('cost 不能为负数');
        }
        $cost = $costRaw === null ? null : (float) $costRaw;
        $targetRaw = $options['target_price_at_flat_after'] ?? null;
        if ($targetRaw !== null && (!is_numeric($targetRaw) || (float) $targetRaw <= 0.0)) {
            throw new InvalidArgumentException('target_price_at_flat_after 必须为大于 0 的数字');
        }
        $targetPrice = $targetRaw === null ? null : (float) $targetRaw;
        $unit = (string) ($options['unit'] ?? '元/个');
        $standardWanted = (bool) ($options['standard'] ?? true);

        try {
            $input = self::normalizeLadder($ladder);
        } catch (InvalidArgumentException $e) {
            return self::optimizeFailure($e->getMessage());
        }

        $explicit = [];
        foreach ($input['rungs'] as $rung) {
            if ($rung['source'] === 'explicit') {
                $explicit[] = ['q' => (float) $rung['min_qty'], 'p' => (float) $rung['price']];
            }
        }
        if ($explicit === []) {
            return self::optimizeFailure('量价阶梯至少需要一个显式价格');
        }

        $standardBreaks = array_map(static fn (int|float $v): float => (float) $v, self::LADDER_BREAKS);
        $useStandard = $standardWanted && abs((float) $input['breaks'][0] - 1.0) < 1e-9;
        if ($useStandard) {
            foreach ($input['breaks'] as $break) {
                $matched = false;
                foreach ($standardBreaks as $standardBreak) {
                    if (abs((float) $break - $standardBreak) < 1e-9) {
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) {
                    $useStandard = false;
                    break;
                }
            }
        }
        $breaks = $useStandard
            ? $standardBreaks
            : array_map(static fn (int|float $v): float => (float) $v, $input['breaks']);

        $changes = [];
        if ($standardWanted && !$useStandard) {
            $changes[] = [
                'code' => self::OPT_CHANGE_CUSTOM_BREAKS,
                'min_qty' => $breaks[0],
                'from' => null,
                'to' => null,
                'message' => '断点不在标准 10 档内，保留自定义 ' . count($breaks) . ' 档',
            ];
        }

        $rows = [];
        foreach ($breaks as $minQty) {
            $price = null;
            $source = 'missing';
            foreach ($explicit as $anchor) {
                if (abs($anchor['q'] - $minQty) < 1e-9) {
                    $price = $anchor['p'];
                    $source = 'explicit';
                    break;
                }
            }
            $rows[] = ['min_qty' => $minQty, 'price' => $price, 'source' => $source];
        }

        $flatIndex = 0;
        foreach ($rows as $index => $row) {
            if ($row['min_qty'] <= $flatAfter + 1e-9) {
                $flatIndex = $index;
            }
        }

        // 1) 填充缺失档位：显式锚点间几何插值 / 继承前一档 / 10K 目标价
        $lastPrice = null;
        foreach ($rows as $index => $row) {
            if ($row['price'] !== null) {
                $lastPrice = $row['price'];
                continue;
            }
            if ($row['min_qty'] > $flatAfter + 1e-9) {
                continue;
            }
            if ($targetPrice !== null && abs($row['min_qty'] - $rows[$flatIndex]['min_qty']) < 1e-9) {
                $rows[$index]['price'] = self::roundMoney($targetPrice, $rounding, $scale);
                $rows[$index]['source'] = 'target';
                $changes[] = [
                    'code' => self::OPT_CHANGE_INTERPOLATED,
                    'min_qty' => $row['min_qty'],
                    'from' => null,
                    'to' => $rows[$index]['price'],
                    'message' => self::formatBreakQty($row['min_qty']) . ' 档采用目标价 '
                        . self::formatQty($rows[$index]['price']),
                ];
                $lastPrice = $rows[$index]['price'];
                continue;
            }
            $lower = null;
            $upper = null;
            foreach ($explicit as $anchor) {
                if ($anchor['q'] < $row['min_qty'] - 1e-9 && ($lower === null || $anchor['q'] > $lower['q'])) {
                    $lower = $anchor;
                }
                if ($anchor['q'] > $row['min_qty'] + 1e-9 && ($upper === null || $anchor['q'] < $upper['q'])) {
                    $upper = $anchor;
                }
            }
            if ($targetPrice !== null && ($upper === null || $upper['q'] > $rows[$flatIndex]['min_qty'])) {
                $upper = ['q' => $rows[$flatIndex]['min_qty'], 'p' => $targetPrice];
            }
            if ($lower !== null && $upper !== null && $upper['q'] > $lower['q'] + 1e-9) {
                $rows[$index]['price'] = self::roundMoney(
                    self::interpolateLadderPrice($lower['p'], $lower['q'], $upper['p'], $upper['q'], $row['min_qty']),
                    $rounding,
                    $scale
                );
                $rows[$index]['source'] = 'interpolated';
                $changes[] = [
                    'code' => self::OPT_CHANGE_INTERPOLATED,
                    'min_qty' => $row['min_qty'],
                    'from' => null,
                    'to' => $rows[$index]['price'],
                    'message' => '在 ' . self::formatBreakQty($lower['q']) . ' 与 ' . self::formatBreakQty($upper['q'])
                        . ' 之间插值',
                ];
            } else {
                $rows[$index]['price'] = $lastPrice;
                $rows[$index]['source'] = 'inherited';
                $changes[] = [
                    'code' => self::OPT_CHANGE_EXTENDED,
                    'min_qty' => $row['min_qty'],
                    'from' => null,
                    'to' => $rows[$index]['price'],
                    'message' => '补齐 ' . self::formatBreakQty($row['min_qty']) . ' 档，按前一档继承（不新增让利）',
                ];
            }
            $lastPrice = $rows[$index]['price'];
        }

        // 2) 10K 之后默认与 10K 同价
        $flatPrice = $rows[$flatIndex]['price'];
        if ($flatPrice === null) {
            return self::optimizeFailure('10K 档及以下至少需要一个有效价格');
        }
        $flatChangeAdded = false;
        foreach ($rows as $index => $row) {
            if ($row['min_qty'] <= $flatAfter + 1e-9 || $row['source'] === 'explicit') {
                continue;
            }
            $rows[$index]['price'] = $flatPrice;
            $rows[$index]['source'] = 'default_flat';
            if (!$flatChangeAdded) {
                $changes[] = [
                    'code' => self::OPT_CHANGE_FLAT_AFTER,
                    'min_qty' => $row['min_qty'],
                    'from' => null,
                    'to' => $flatPrice,
                    'message' => self::formatBreakQty($flatAfter) . ' 之后默认与 '
                        . self::formatBreakQty($flatAfter) . ' 同价',
                ];
                $flatChangeAdded = true;
            }
        }

        // 3) 毛利底线 / 最大折扣兜底
        $firstPrice = (float) $rows[0]['price'];
        $floorPrice = $cost === null
            ? null
            : self::roundMoney($cost / (1.0 - $minMargin), self::ROUND_UP, $scale);
        $capPrice = self::roundMoney($firstPrice * (1.0 - $maxDiscount), self::ROUND_UP, $scale);
        $minAllowed = max($floorPrice ?? 0.0, $capPrice);
        if ($minAllowed > 0.0) {
            $useFloor = $floorPrice !== null && $floorPrice >= $capPrice - 1e-9;
            foreach ($rows as $index => $row) {
                if ($row['price'] >= $minAllowed - 1e-9) {
                    continue;
                }
                $before = $row['price'];
                $rows[$index]['price'] = self::roundMoney($minAllowed, $rounding, $scale);
                $rows[$index]['source'] = $useFloor ? 'floor' : 'capped';
                $changes[] = [
                    'code' => $useFloor ? self::OPT_CHANGE_RAISED_FLOOR : self::OPT_CHANGE_CAPPED_DISCOUNT,
                    'min_qty' => $row['min_qty'],
                    'from' => $before,
                    'to' => $rows[$index]['price'],
                    'message' => ($useFloor ? '低于毛利底线最低售价 ' : '低于最大折扣允许的最低售价 ')
                        . self::formatQty($rows[$index]['price']),
                ];
            }
        }

        // 4) 断点总价倒挂：断点总价低于上一断点总价 → 抬到安全价
        for ($i = 1, $count = count($rows); $i < $count; $i++) {
            $prev = $rows[$i - 1];
            $current = $rows[$i];
            if ($current['source'] === 'inherited' || $current['source'] === 'default_flat') {
                continue;
            }
            $prevTotal = $prev['min_qty'] * $prev['price'];
            if ($current['min_qty'] * $current['price'] < $prevTotal - 1e-9) {
                $safe = self::roundMoney($prevTotal / $current['min_qty'], self::ROUND_UP, $scale);
                $changes[] = [
                    'code' => self::OPT_CHANGE_RAISED_ABSOLUTE_INVERSION,
                    'min_qty' => $current['min_qty'],
                    'from' => $current['price'],
                    'to' => $safe,
                    'message' => '断点总价低于上一断点总价，抬至安全价 ' . self::formatQty($safe),
                ];
                $rows[$i]['price'] = $safe;
                $rows[$i]['source'] = 'inversion_fix';
            }
        }

        // 5) 相邻档降幅检查 / 可选收紧
        $warnings = [];
        for ($i = 1, $count = count($rows); $i < $count; $i++) {
            $prev = $rows[$i - 1];
            $current = $rows[$i];
            if ($prev['price'] <= 0.0) {
                continue;
            }
            $stepDiscount = ($prev['price'] - $current['price']) / $prev['price'];
            if ($stepDiscount <= $maxStep + 1e-9) {
                continue;
            }
            if (in_array($current['source'], ['inherited', 'default_flat'], true)) {
                continue;
            }
            if ($clampSteps
                && !in_array($current['source'], ['inherited', 'default_flat'], true)
            ) {
                $safe = self::roundMoney($prev['price'] * (1.0 - $maxStep), self::ROUND_UP, $scale);
                if ($current['price'] < $safe) {
                    $changes[] = [
                        'code' => self::OPT_CHANGE_STEP_CLAMPED,
                        'min_qty' => $current['min_qty'],
                        'from' => $current['price'],
                        'to' => $safe,
                        'message' => '降幅 ' . self::percent($stepDiscount) . ' 超过 '
                            . self::percent($maxStep) . '，收紧至 ' . self::formatQty($safe),
                    ];
                    $rows[$i]['price'] = $safe;
                    $rows[$i]['source'] = 'step_clamped';
                }
            } else {
                $warnings[] = [
                    'code' => self::OPT_CHANGE_STEP_OVER_THRESHOLD,
                    'min_qty' => $current['min_qty'],
                    'message' => '断点 ' . self::formatBreakQty($current['min_qty']) . ' 降幅 '
                        . self::percent($stepDiscount) . ' 超过阈值 ' . self::percent($maxStep),
                ];
            }
        }

        // 6) 派生档位回填：继承档跟随上一档，10K 后跟随 10K 价
        for ($i = 1, $count = count($rows); $i < $count; $i++) {
            if ($rows[$i]['source'] === 'inherited') {
                $rows[$i]['price'] = $rows[$i - 1]['price'];
            }
        }
        $flatPrice = $rows[$flatIndex]['price'];
        foreach ($rows as $index => $row) {
            if ($row['min_qty'] <= $flatAfter + 1e-9 || $row['source'] === 'explicit') {
                continue;
            }
            $rows[$index]['price'] = $flatPrice;
            $rows[$index]['source'] = 'default_flat';
        }
        for ($i = 1, $count = count($rows); $i < $count; $i++) {
            if ($rows[$i]['price'] > $rows[$i - 1]['price'] + 1e-9) {
                $rows[$i]['price'] = $rows[$i - 1]['price'];
                $rows[$i]['source'] = 'inherited';
            }
        }

        $finalRungs = array_map(
            static fn (array $row): array => ['min_qty' => $row['min_qty'], 'price' => $row['price']],
            $rows
        );
        $normalized = self::normalizeLadder([
            'rungs' => $finalRungs,
            'flat_after' => $flatAfter,
            'max_step_discount' => $maxStep,
        ]);
        foreach ($normalized['rungs'] as $index => &$rung) {
            $rung['source'] = $rows[$index]['source'] === 'missing' ? 'explicit' : $rows[$index]['source'];
        }
        unset($rung);

        $prices = array_map(static fn (array $rung): float => (float) $rung['price'], $normalized['rungs']);
        $first = (float) $prices[0];
        $lowest = min($prices);
        $summary = [
            'rung_count' => count($prices),
            'first_price' => $first,
            'lowest_price' => $lowest,
            'max_discount' => $first > 0.0 ? round(($first - $lowest) / $first, 4) : 0.0,
            'flat_after' => $flatAfter,
            'unit' => $unit,
            'cost_base' => $cost === null ? null : self::roundMoney($cost, $rounding, $scale),
            'min_margin' => $minMargin,
            'floor_price' => $floorPrice,
            'max_discount_cap_price' => $capPrice,
            'target_price_at_flat_after' => $targetPrice,
            'change_count' => count($changes),
            'warning_count' => count($warnings),
        ];

        return [
            'ok' => true,
            'errors' => [],
            'warnings' => $warnings,
            'ladder' => $normalized,
            'rows' => self::tierEditorRows($normalized, [
                'unit' => $unit,
                'rounding' => $rounding,
                'scale' => $scale,
            ]),
            'changes' => $changes,
            'summary' => $summary,
        ];
    }

    /**
     * 后台阶梯价编辑行数据（视图层可直接渲染）。
     *
     * 每行提供：区间文案（1–9 / 10–99 / 1,000–4,999 / 10,000,000+）、价格、单位、
     * 相对首档折扣、价格来源、提示文案、表单字段名，便于把静态 3 档表单升级为标准 10 档。
     *
     * @param array<string, mixed> $ladder
     * @param array<string, mixed> $options unit / name_prefix / rounding / scale
     * @return array<int, array<string, mixed>>
     */
    public static function tierEditorRows(array $ladder, array $options = []): array
    {
        $ladder = self::normalizeLadder($ladder);
        $unit = (string) ($options['unit'] ?? '元/个');
        $prefix = (string) ($options['name_prefix'] ?? 'tier_price');
        $rounding = (string) ($options['rounding'] ?? self::ROUND_HALF_UP);
        self::assertRoundingMode($rounding);
        $scale = self::normalizeScale($options['scale'] ?? 2);

        $first = (float) $ladder['rungs'][0]['price'];
        $rows = [];
        foreach ($ladder['rungs'] as $rung) {
            $price = (float) $rung['price'];
            $discount = $first > 0.0 ? max(0.0, ($first - $price) / $first) : 0.0;
            $source = (string) $rung['source'];
            $rows[] = [
                'min_qty' => (float) $rung['min_qty'],
                'max_qty' => $rung['max_qty'],
                'range' => self::ladderRangeLabel((float) $rung['min_qty'], $rung['max_qty']),
                'label' => $rung['label'],
                'price' => $price,
                'price_input' => number_format($price, $scale, '.', ''),
                'unit' => $unit,
                'discount' => round($discount, 4),
                'discount_label' => $discount > 0.0 ? '-' . number_format($discount * 100, 1) . '%' : '基准价',
                'source' => $source,
                'source_label' => self::ladderSourceLabel($source),
                'note' => self::ladderSourceNote($source),
                'input_name' => $prefix . '[' . (int) round((float) $rung['min_qty']) . ']',
                'is_anchor' => $source === 'explicit',
            ];
        }

        return $rows;
    }

    // ------------------------------------------------------------------
    // 内部实现
    // ------------------------------------------------------------------

    /**
     * 价格簿条目匹配：SKU / 状态 / 生效期 / 供应商 / 客户。
     *
     * @param array<string, mixed> $entry
     * @param array<string, mixed> $line
     */
    private function entryAllowed(array $entry, array $line, string $date): bool
    {
        $entrySku = strtoupper(trim((string) ($entry['sku'] ?? '')));
        $lineSku = strtoupper(trim((string) ($line['sku'] ?? '')));
        if ($entrySku === '' || $entrySku !== $lineSku) {
            return false;
        }
        if (strtolower(trim((string) ($entry['status'] ?? 'active'))) !== 'active') {
            return false;
        }
        $from = trim((string) ($entry['effective_from'] ?? ''));
        if ($from !== '' && strcmp($date, $from) < 0) {
            return false;
        }
        $to = trim((string) ($entry['effective_to'] ?? ''));
        if ($to !== '' && strcmp($date, $to) > 0) {
            return false;
        }

        $entrySupplier = self::scalarOrNull($entry['supplier_id'] ?? null);
        $lineSupplier = self::scalarOrNull($line['supplier_id'] ?? null);
        if ($lineSupplier !== null && $entrySupplier !== null && $entrySupplier !== '*' && $entrySupplier !== $lineSupplier) {
            return false;
        }

        $entryCustomer = self::scalarOrNull($entry['customer_id'] ?? null);
        $lineCustomer = self::scalarOrNull($line['customer_id'] ?? null);
        if ($lineCustomer !== null) {
            if ($entryCustomer !== null && $entryCustomer !== '*' && $entryCustomer !== $lineCustomer) {
                return false;
            }
        } elseif ($entryCustomer !== null && $entryCustomer !== '*') {
            // 未指定客户时不能命中客户专属价
            return false;
        }

        return true;
    }

    /**
     * 条目优先级评分：客户专属 > 通用；供应商精确匹配加分；客户价 > 标准价 > 供应商价。
     *
     * @param array<string, mixed> $entry
     * @param array<string, mixed> $line
     */
    private function entryScore(array $entry, array $line): int
    {
        $score = 0;
        $entryCustomer = self::scalarOrNull($entry['customer_id'] ?? null);
        $score += ($entryCustomer !== null && $entryCustomer !== '*') ? 100 : 50;

        $entrySupplier = self::scalarOrNull($entry['supplier_id'] ?? null);
        $lineSupplier = self::scalarOrNull($line['supplier_id'] ?? null);
        if ($lineSupplier !== null && $entrySupplier !== null && $entrySupplier === $lineSupplier) {
            $score += 30;
        }

        $score += match (strtolower(trim((string) ($entry['type'] ?? 'standard')))) {
            'customer' => 15,
            'standard' => 10,
            default => 5,
        };

        return $score;
    }

    /**
     * @param array<string, mixed> $book
     * @param array<string, mixed> $line
     * @return array{0: array<string, mixed>|null, 1: int|null}
     */
    private function selectEntry(array $book, array $line, string $date): array
    {
        $best = null;
        $bestIndex = null;
        $bestScore = -1;
        $bestFrom = '';

        $entries = $book['entries'] ?? [];
        if (!is_array($entries)) {
            return [null, null];
        }
        foreach ($entries as $index => $entry) {
            if (!is_array($entry) || !$this->entryAllowed($entry, $line, $date)) {
                continue;
            }
            $score = $this->entryScore($entry, $line);
            $from = trim((string) ($entry['effective_from'] ?? ''));
            if ($best === null
                || $score > $bestScore
                || ($score === $bestScore && strcmp($from, $bestFrom) > 0)
            ) {
                $best = $entry;
                $bestIndex = (int) $index;
                $bestScore = $score;
                $bestFrom = $from;
            }
        }

        return [$best, $bestIndex];
    }

    /** @param array<string, mixed> $entry */
    private function pickTier(array $entry, float $qty): ?array
    {
        $tiers = $entry['tiers'] ?? [];
        if (!is_array($tiers)) {
            return null;
        }
        $best = null;
        $bestQty = -1.0;
        foreach ($tiers as $tier) {
            if (!is_array($tier)) {
                continue;
            }
            $minQty = (float) ($tier['min_qty'] ?? 0.0);
            $price = (float) ($tier['price'] ?? 0.0);
            if ($price <= 0.0) {
                continue;
            }
            if ($qty + 1e-9 < $minQty) {
                continue;
            }
            if ($minQty > $bestQty) {
                $best = ['min_qty' => $minQty, 'price' => $price];
                $bestQty = $minQty;
            }
        }

        return $best;
    }

    /** @param array{min_qty: float, price: float}|null $tier */
    private function tierDetail(?array $tier, float $entryRate, float $quoteFactor, string $mode, int $scale): ?array
    {
        if ($tier === null) {
            return null;
        }

        return [
            'min_qty' => (float) $tier['min_qty'],
            'price' => self::roundMoney((float) $tier['price'] * $entryRate * $quoteFactor, $mode, $scale),
        ];
    }

    /** @param array<string, mixed> $entry @param array<string, mixed> $options */
    private function customerTierDiscount(array $entry, array $options, ?string $tier): float
    {
        if ($tier === null || $tier === '') {
            return 0.0;
        }
        $entryTiers = $entry['customer_tiers'] ?? null;
        if (is_array($entryTiers) && array_key_exists($tier, $entryTiers)) {
            return self::rateOf($entryTiers[$tier]);
        }
        $optionTiers = $options['customer_tier_discounts'] ?? null;
        if (is_array($optionTiers) && array_key_exists($tier, $optionTiers)) {
            return self::rateOf($optionTiers[$tier]);
        }

        return 0.0;
    }

    /** @param array<string, mixed> $entry @param array<string, mixed> $options */
    private function quantityDiscount(array $entry, array $options, float $qty): float
    {
        $rules = [];
        if (!empty($entry['quantity_discounts']) && is_array($entry['quantity_discounts'])) {
            $rules = $entry['quantity_discounts'];
        } elseif (!empty($options['quantity_discounts']) && is_array($options['quantity_discounts'])) {
            $rules = $options['quantity_discounts'];
        }
        if ($rules === []) {
            return 0.0;
        }

        $bestRate = 0.0;
        $bestQty = -INF;
        foreach ($rules as $rule) {
            if (!is_array($rule)) {
                continue;
            }
            $minQty = (float) ($rule['min_qty'] ?? ($rule['qty'] ?? 0.0));
            if ($qty + 1e-9 < $minQty) {
                continue;
            }
            $rate = self::rateOf($rule['rate'] ?? ($rule['discount'] ?? 0.0));
            if ($rate > 0.0 && $minQty > $bestQty) {
                $bestRate = $rate;
                $bestQty = $minQty;
            }
        }

        return $bestRate;
    }

    /**
     * 成本（基准币种）：line.cost_base > 条目 cost > 同 SKU 最便宜的供应商条目 cost。
     *
     * @param array<string, mixed> $line
     * @param array<string, mixed> $entry
     * @param array<string, mixed> $book
     * @param array<string, float> $fx
     */
    private function resolveCostBase(
        array $line,
        array $entry,
        array $book,
        array $fx,
        string $baseCurrency,
        string $date
    ): ?float {
        if (isset($line['cost_base']) && is_numeric($line['cost_base']) && (float) $line['cost_base'] >= 0) {
            return (float) $line['cost_base'];
        }

        if (isset($entry['cost']) && is_numeric($entry['cost']) && (float) $entry['cost'] > 0) {
            $entryCurrency = self::normalizeCurrency(
                (string) ($entry['currency'] ?? $baseCurrency),
                $baseCurrency
            );
            if (isset($fx[$entryCurrency])) {
                return (float) $entry['cost'] * $fx[$entryCurrency];
            }
        }

        $sku = strtoupper(trim((string) ($line['sku'] ?? '')));
        $entries = $book['entries'] ?? [];
        if (!is_array($entries)) {
            return null;
        }
        $best = null;
        foreach ($entries as $candidate) {
            if (!is_array($candidate)) {
                continue;
            }
            if (strtoupper(trim((string) ($candidate['sku'] ?? ''))) !== $sku) {
                continue;
            }
            if (strtolower(trim((string) ($candidate['status'] ?? 'active'))) !== 'active') {
                continue;
            }
            $from = trim((string) ($candidate['effective_from'] ?? ''));
            if ($from !== '' && strcmp($date, $from) < 0) {
                continue;
            }
            $to = trim((string) ($candidate['effective_to'] ?? ''));
            if ($to !== '' && strcmp($date, $to) > 0) {
                continue;
            }
            if (!isset($candidate['cost']) || !is_numeric($candidate['cost']) || (float) $candidate['cost'] <= 0) {
                continue;
            }
            $currency = self::normalizeCurrency(
                (string) ($candidate['currency'] ?? $baseCurrency),
                $baseCurrency
            );
            if (!isset($fx[$currency])) {
                continue;
            }
            $cost = (float) $candidate['cost'] * $fx[$currency];
            if ($best === null || $cost < $best) {
                $best = $cost;
            }
        }

        return $best;
    }

    /** @return array<string, mixed> */
    private static function optimizeFailure(string $message): array
    {
        return [
            'ok' => false,
            'errors' => [$message],
            'warnings' => [],
            'ladder' => null,
            'rows' => [],
            'changes' => [],
            'summary' => [],
        ];
    }

    /** 对数数量上的几何插值：数量越接近高档，价格越接近高档价。 */
    private static function interpolateLadderPrice(
        float $lowPrice,
        float $lowQty,
        float $highPrice,
        float $highQty,
        float $qty
    ): float {
        if ($lowQty <= 0.0 || $highQty <= $lowQty) {
            return $lowPrice;
        }
        if ($qty <= $lowQty) {
            return $lowPrice;
        }
        if ($qty >= $highQty) {
            return $highPrice;
        }
        $t = (log($qty) - log($lowQty)) / (log($highQty) - log($lowQty));

        return exp(log($lowPrice) + $t * (log($highPrice) - log($lowPrice)));
    }

    /** 视图友好区间：1–9 / 10–99 / 1,000–4,999 / 10,000,000+。 */
    private static function ladderRangeLabel(float $minQty, ?float $maxQty): string
    {
        $format = static function (float $value): string {
            return $value >= 1000.0
                ? number_format($value, 0, '.', ',')
                : number_format($value, 0, '.', '');
        };
        if ($maxQty === null) {
            return $format($minQty) . '+';
        }

        return $format($minQty) . '–' . $format($maxQty - 1.0);
    }

    private static function ladderSourceLabel(string $source): string
    {
        return match ($source) {
            'explicit' => '手工定价',
            'inherited' => '继承上一档',
            'default_flat' => '默认同 10K',
            'interpolated' => '按目标插值',
            'target' => '10K 目标价',
            'floor' => '毛利兜底',
            'capped' => '折扣封顶',
            'inversion_fix' => '反倒挂修正',
            'step_clamped' => '降幅收紧',
            default => '自动生成',
        };
    }

    private static function ladderSourceNote(string $source): string
    {
        return match ($source) {
            'explicit' => '手工填写的锚点价',
            'inherited' => '未单独定价，沿用上一档',
            'default_flat' => '10K 之后默认与 10K 同价',
            'interpolated' => '在锚点之间按数量几何插值',
            'target' => '采用给定的 10K 目标价',
            'floor' => '低于毛利底线，已抬到最低售价',
            'capped' => '超过最大折扣，已抬到允许最低价',
            'inversion_fix' => '原价会导致买多总价更低，已修正',
            'step_clamped' => '相邻降幅过大，已收紧',
            default => '',
        };
    }

    /** @param array<string, mixed> $ladder */
    private static function findLadderRung(array $ladder, float $qty): ?array
    {
        $found = null;
        foreach ($ladder['rungs'] as $rung) {
            if ((float) $rung['min_qty'] <= $qty + 1e-9) {
                $found = $rung;
            } else {
                break;
            }
        }

        return $found;
    }

    /** @return list<float> */
    private static function ladderBreaks(mixed $breaks): array
    {
        if (!is_array($breaks) || $breaks === []) {
            throw new InvalidArgumentException('量价阶梯断点不能为空');
        }
        $values = [];
        foreach ($breaks as $break) {
            if (!is_numeric($break) || (float) $break <= 0.0) {
                throw new InvalidArgumentException('量价阶梯断点必须为大于 0 的数字');
            }
            $values[] = (float) $break;
        }
        sort($values);
        $count = count($values);
        for ($i = 1; $i < $count; $i++) {
            if (abs($values[$i] - $values[$i - 1]) < 1e-9) {
                throw new InvalidArgumentException('量价阶梯断点重复：' . self::formatQty($values[$i]));
            }
        }

        return $values;
    }

    private static function assertLadderMode(string $mode): void
    {
        if (!in_array($mode, [self::LADDER_MODE_ALL_UNITS, self::LADDER_MODE_INCREMENTAL], true)) {
            throw new InvalidArgumentException('未知量价模式：' . $mode);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $rungs
     */
    private static function resolveLadderPriceKey(int|string $key, array $rungs): ?float
    {
        $text = trim((string) $key);
        foreach ($rungs as $rung) {
            if (strcasecmp($text, (string) $rung['label']) === 0) {
                return (float) $rung['min_qty'];
            }
        }
        $qty = self::parseLadderQtyKey($text);
        if ($qty === null) {
            return null;
        }
        foreach ($rungs as $rung) {
            if (abs((float) $rung['min_qty'] - $qty) < 1e-9) {
                return (float) $rung['min_qty'];
            }
        }

        return null;
    }

    private static function parseLadderQtyKey(string $key): ?float
    {
        $key = strtoupper(trim($key));
        if ($key === '') {
            return null;
        }
        if (is_numeric($key)) {
            return (float) $key;
        }
        if (preg_match('/^(\d+(?:\.\d+)?)\s*([KMB])$/', $key, $matches) === 1) {
            $factor = match ($matches[2]) {
                'K' => 1000.0,
                'M' => 1000000.0,
                default => 1000000000.0,
            };

            return (float) $matches[1] * $factor;
        }

        return null;
    }

    private static function ladderLabel(float $minQty, ?float $maxQty): string
    {
        return self::formatBreakQty($minQty) . ($maxQty === null ? '+' : '-' . self::formatBreakQty($maxQty));
    }

    private static function formatBreakQty(float $value): string
    {
        if ($value >= 1000.0) {
            $thousands = $value / 1000.0;
            if (abs($thousands - round($thousands)) < 1e-9) {
                return (string) (int) round($thousands) . 'K';
            }
        }

        return self::formatQty($value);
    }

    /** @return array{code: string, message: string} */
    private static function ladderIssue(string $code, string $message): array
    {
        return ['code' => $code, 'message' => $message];
    }

    /**
     * @param array<string, mixed> $detail
     * @return array<string, mixed>
     */
    private function rejectLine(array $detail, string $code, string $message): array
    {
        $detail['ok'] = false;
        $detail['status'] = self::STATUS_REJECTED;
        $detail['requires_approval'] = false;
        $detail['unit_price'] = null;
        $detail['unit_price_base'] = null;
        $detail['amount'] = 0.0;
        $detail['tax'] = 0.0;
        $detail['total'] = 0.0;
        $detail['reasons'][] = self::reason($code, $message, false);

        return $detail;
    }

    /** @return array{code: string, message: string, severity: string} */
    private static function reason(string $code, string $message, bool $approval = true): array
    {
        return [
            'code' => $code,
            'message' => $message,
            'severity' => $approval ? 'approval' : 'reject',
        ];
    }

    /** @param array<string, mixed> $options @param array<string, mixed> $entry */
    private function marginOption(array $options, array $entry, string $key): ?float
    {
        $raw = $options[$key] ?? ($entry[$key] ?? null);
        if ($raw === null) {
            return null;
        }
        if (!is_numeric($raw)) {
            throw new InvalidArgumentException($key . ' 必须为数字');
        }
        $value = (float) $raw;
        if ($value < 0.0 || $value >= 1.0) {
            throw new InvalidArgumentException($key . ' 必须在 [0,1) 之间');
        }

        return $value;
    }

    /** @param array<string, mixed> $options @param array<string, mixed> $entry */
    private function maxDiscountOption(array $options, array $entry): float
    {
        $raw = $options['max_discount'] ?? ($entry['max_discount'] ?? null);
        if ($raw === null) {
            return self::DEFAULT_MAX_DISCOUNT;
        }
        if (!is_numeric($raw)) {
            throw new InvalidArgumentException('max_discount 必须为数字');
        }
        $value = (float) $raw;
        if ($value < 0.0 || $value > 1.0) {
            throw new InvalidArgumentException('max_discount 必须在 [0,1] 之间');
        }

        return $value;
    }

    /** @param array<string, mixed> $line @param array<string, mixed> $options */
    private static function resolveTaxRate(array $line, array $options): float
    {
        $raw = $line['tax_rate'] ?? ($options['tax_rate'] ?? self::DEFAULT_TAX_RATE);
        if (!is_numeric($raw)) {
            throw new InvalidArgumentException('税率必须为数字');
        }
        $rate = (float) $raw;
        if ($rate < 0.0 || $rate > 1.0) {
            throw new InvalidArgumentException('税率必须在 [0,1] 之间');
        }

        return $rate;
    }

    /** 折扣值兼容 0.1 / ['discount'=>0.1] / ['rate'=>0.1] 三种写法，并截断到 [0,1]。 */
    private static function rateOf(mixed $value): float
    {
        if (is_numeric($value)) {
            return max(0.0, min(1.0, (float) $value));
        }
        if (is_array($value)) {
            foreach (['discount', 'rate'] as $key) {
                if (isset($value[$key]) && is_numeric($value[$key])) {
                    return max(0.0, min(1.0, (float) $value[$key]));
                }
            }
        }

        return 0.0;
    }

    private static function assertRoundingMode(string $mode): void
    {
        if (!in_array($mode, [self::ROUND_HALF_UP, self::ROUND_HALF_EVEN, self::ROUND_UP, self::ROUND_DOWN], true)) {
            throw new InvalidArgumentException('未知舍入模式：' . $mode);
        }
    }

    private static function normalizeScale(mixed $scale): int
    {
        if (!is_numeric($scale)) {
            throw new InvalidArgumentException('舍入精度必须为数字');
        }
        $value = (int) $scale;
        if ($value < 0 || $value > 6) {
            throw new InvalidArgumentException('舍入精度必须在 0–6 之间');
        }

        return $value;
    }

    private static function normalizeCurrency(string $currency, string $base): string
    {
        $currency = strtoupper(trim($currency));

        return $currency === '' ? $base : $currency;
    }

    /** @param array<string, mixed> $book */
    private static function baseCurrencyOf(array $book): string
    {
        $base = strtoupper(trim((string) ($book['base_currency'] ?? 'CNY')));

        return $base === '' ? 'CNY' : $base;
    }

    /** @param array<string, mixed> $book @return array<string, float> */
    private static function fxMap(array $book): array
    {
        $base = self::baseCurrencyOf($book);
        $map = [];
        $raw = $book['fx'] ?? [];
        if (is_array($raw)) {
            foreach ($raw as $currency => $rate) {
                $currency = strtoupper(trim((string) $currency));
                if ($currency === '' || !is_numeric($rate) || (float) $rate <= 0.0) {
                    continue;
                }
                $map[$currency] = (float) $rate;
            }
        }
        // 基准币种自身恒为 1，避免被错误汇率覆盖
        $map[$base] = 1.0;

        return $map;
    }

    private static function scalarOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_scalar($value)) {
            return null;
        }

        return trim((string) $value);
    }

    private static function percent(float $ratio): string
    {
        return number_format($ratio * 100, 2) . '%';
    }

    private static function formatQty(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }
}

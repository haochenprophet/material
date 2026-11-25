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
 * - 输出单价为未税价，税额单独给出（与 quote_line.tax_rate / quote.tax 对齐）。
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

    // ---- 审批原因 ----
    public const REASON_MANUAL_OVERRIDE = 'manual_override';
    public const REASON_BELOW_MARGIN_FLOOR = 'below_margin_floor';
    public const REASON_BELOW_TARGET_PRICE = 'below_target_price';
    public const REASON_DISCOUNT_OVER_THRESHOLD = 'discount_over_threshold';

    public const DEFAULT_TAX_RATE = 0.13;
    public const DEFAULT_MIN_MARGIN = 0.10;
    public const DEFAULT_MAX_DISCOUNT = 0.20;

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

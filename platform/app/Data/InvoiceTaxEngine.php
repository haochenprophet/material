<?php
declare(strict_types=1);

/**
 * 发票 / 税务领域引擎（InvoiceTaxEngine）。
 *
 * 设计约束：
 * 1. 纯数组输入输出：不访问 PDO / MySQL、不执行 SQL、不读写文件、不调用外部服务；
 * 2. PHP 8.4 + declare(strict_types=1)，无 Composer 依赖；
 * 3. 只负责票面金额、税额、价税分离、折扣/运费、红冲/作废规则与票单匹配校验，
 *    不生成税控发票号、不做进项认证/申报，不是税控系统的替代品；
 * 4. 合同/配置类错误（缺行、税率越界、舍入模式非法）抛 InvalidArgumentException；
 *    业务结论（不能作废、红冲超额、票单差异）返回结构化 ok/code/message 或 findings；
 * 5. 金额按 scale（默认 2 位）与 rounding（默认 half_up）逐行舍入，比较带
 *    tolerance（默认 0.01）吸收 DECIMAL(18,4) 汇总/浮点误差。
 *
 * 税务口径、与 invoice / settlement 表的映射、合规边界见
 * material/platform/docs/INVOICE-TAX-SYSTEM.md。
 */
final class InvoiceTaxEngine
{
    // ------------------------------------------------------------------ 方向

    /** 销项发票：销售方开给购买方。 */
    public const DIRECTION_OUTPUT = 'output';

    /** 进项发票：购买方从销售方取得。 */
    public const DIRECTION_INPUT = 'input';

    // ------------------------------------------------------------------ 状态

    public const STATUS_PENDING = 'pending';
    public const STATUS_ISSUED = 'issued';
    public const STATUS_VOID = 'void';
    public const STATUS_RED = 'red';

    // ------------------------------------------------------------------ 票种

    public const KIND_BLUE = 'blue';
    public const KIND_RED = 'red';

    // ------------------------------------------------------------------ 动作

    public const ACTION_ISSUE = 'issue';
    public const ACTION_VOID = 'void';
    public const ACTION_RED = 'red';

    // ------------------------------------------------------------------ 舍入

    public const ROUND_HALF_UP = 'half_up';
    public const ROUND_HALF_EVEN = 'half_even';
    public const ROUND_UP = 'up';
    public const ROUND_DOWN = 'down';

    // ------------------------------------------------------------------ 严重级

    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';
    public const SEVERITY_INFO = 'info';

    // ------------------------------------------------------------------ 通用码

    public const CODE_OK = 'OK';
    public const CODE_INVOICE_INVALID = 'INVOICE_INVALID';
    public const CODE_UNKNOWN_STATUS = 'UNKNOWN_STATUS';
    public const CODE_UNKNOWN_ACTION = 'UNKNOWN_ACTION';

    // ------------------------------------------------------------------ 构建告警/错误

    public const CODE_INVOICE_NO_MISSING = 'INVOICE_NO_MISSING';
    public const CODE_BUYER_TAX_NO_MISSING = 'BUYER_TAX_NO_MISSING';
    public const CODE_ZERO_RATE_LINE = 'ZERO_RATE_LINE';
    public const CODE_FREIGHT_ZERO_RATE = 'FREIGHT_ZERO_RATE';
    public const CODE_AMOUNT_NOT_POSITIVE = 'AMOUNT_NOT_POSITIVE';

    // ------------------------------------------------------------------ 状态机

    public const CODE_NOT_PENDING = 'NOT_PENDING';
    public const CODE_ALREADY_ISSUED = 'ALREADY_ISSUED';
    public const CODE_ALREADY_VOID = 'ALREADY_VOID';
    public const CODE_VOID_CANNOT_ISSUE = 'VOID_CANNOT_ISSUE';
    public const CODE_RED_CANNOT_ISSUE = 'RED_CANNOT_ISSUE';
    public const CODE_VOID_CROSS_PERIOD = 'VOID_CROSS_PERIOD_NEED_RED';
    public const CODE_RED_CANNOT_VOID = 'RED_CANNOT_VOID';
    public const CODE_VOID_CANNOT_RED = 'VOID_CANNOT_RED';
    public const CODE_PENDING_CANNOT_RED = 'PENDING_CANNOT_RED';
    public const CODE_RED_CANNOT_RED = 'RED_CANNOT_RED';
    public const CODE_RED_ALREADY_FULL = 'RED_ALREADY_FULL';
    public const CODE_RED_REASON_REQUIRED = 'RED_REASON_REQUIRED';
    public const CODE_RED_EXCEEDS_ORIGINAL = 'RED_EXCEEDS_ORIGINAL';
    public const CODE_RED_AMOUNT_INVALID = 'RED_AMOUNT_INVALID';
    public const CODE_RED_ORIGINAL_MISSING = 'RED_ORIGINAL_MISSING';
    public const CODE_RED_RATE_REQUIRED = 'RED_RATE_REQUIRED';
    public const CODE_ORIGINAL_INVALID = 'ORIGINAL_INVALID';

    // ------------------------------------------------------------------ 匹配校验

    public const CODE_INVOICE_DUPLICATE_NO = 'INVOICE_DUPLICATE_NO';
    public const CODE_INVOICE_ORDER_MISSING = 'INVOICE_ORDER_MISSING';
    public const CODE_INVOICE_SETTLEMENT_MISSING = 'INVOICE_SETTLEMENT_MISSING';
    public const CODE_INVOICE_UNLINKED = 'INVOICE_UNLINKED';
    public const CODE_INVOICE_DIRECTION_INVALID = 'INVOICE_DIRECTION_INVALID';
    public const CODE_INVOICE_STATUS_INVALID = 'INVOICE_STATUS_INVALID';
    public const CODE_INVOICE_TAX_MISMATCH = 'INVOICE_TAX_MISMATCH';
    public const CODE_INVOICE_RED_ORIGINAL_MISSING = 'INVOICE_RED_ORIGINAL_MISSING';
    public const CODE_INVOICE_RED_EXCEEDS_ORIGINAL = 'INVOICE_RED_EXCEEDS_ORIGINAL';
    public const CODE_INVOICE_RED_DIRECTION_MISMATCH = 'INVOICE_RED_DIRECTION_MISMATCH';
    public const CODE_INVOICE_CURRENCY_MISMATCH = 'INVOICE_CURRENCY_MISMATCH';
    public const CODE_ORDER_OVER_INVOICED = 'ORDER_OVER_INVOICED';
    public const CODE_ORDER_UNDER_INVOICED = 'ORDER_UNDER_INVOICED';
    public const CODE_SETTLEMENT_INVOICE_MISMATCH = 'SETTLEMENT_INVOICE_MISMATCH';
    public const CODE_SETTLEMENT_ORDER_MISMATCH = 'SETTLEMENT_ORDER_MISMATCH';
    public const CODE_SETTLEMENT_NOT_INVOICED = 'SETTLEMENT_NOT_INVOICED';
    public const CODE_RED_SIGN_NORMALIZED = 'RED_SIGN_NORMALIZED';

    /** invoice.status 合法值。 */
    private const VALID_STATUSES = [
        self::STATUS_PENDING => true,
        self::STATUS_ISSUED => true,
        self::STATUS_VOID => true,
        self::STATUS_RED => true,
    ];

    /** 表示“已完成/已收款、应当有票”的订单状态（仅用于少开票预警）。 */
    private const FINALIZED_ORDER_STATUSES = [
        'paid' => true,
        'completed' => true,
        'received' => true,
        'shipped' => true,
        'after_sales' => true,
    ];

    /** 表示“已付款/已核对、应当有票”的结算状态（仅用于缺票预警）。 */
    private const SETTLEMENT_INVOICED_STATUSES = [
        'approved' => true,
        'paid' => true,
        'reconciled' => true,
    ];

    private const SEVERITY_RANK = [
        self::SEVERITY_ERROR => 0,
        self::SEVERITY_WARNING => 1,
        self::SEVERITY_INFO => 2,
    ];

    private const EPSILON = 1e-9;

    private readonly int $scale;
    private readonly string $rounding;
    private readonly float $tolerance;

    public function __construct(int $scale = 2, string $rounding = self::ROUND_HALF_UP, float $tolerance = 0.01)
    {
        $this->scale = self::normalizeScale($scale);
        self::assertRoundingMode($rounding);
        if (!is_finite($tolerance) || $tolerance < 0.0) {
            throw new InvalidArgumentException('金额容差必须是非负有限数');
        }
        $this->rounding = $rounding;
        $this->tolerance = $tolerance;
    }

    public function scale(): int
    {
        return $this->scale;
    }

    public function rounding(): string
    {
        return $this->rounding;
    }

    public function tolerance(): float
    {
        return $this->tolerance;
    }

    // ==================================================================
    // 1. 含税 / 未税换算
    // ==================================================================

    /**
     * 未税金额 → 价税分离。
     *
     * 税额 = round(未税 × 税率)，含税合计 = 未税 + 税额。
     *
     * @return array{net:float,tax_rate:float,tax:float,gross:float}
     */
    public function exclusiveToInclusive(int|float|string $net, int|float|string $rate): array
    {
        $netValue = self::roundMoney($this->parseMoney($net, 'net'), $this->rounding, $this->scale);
        $rateValue = $this->parseRate($rate);
        $tax = self::roundMoney($netValue * $rateValue, $this->rounding, $this->scale);
        $gross = self::roundMoney($netValue + $tax, $this->rounding, $this->scale);

        return ['net' => $netValue, 'tax_rate' => $rateValue, 'tax' => $tax, 'gross' => $gross];
    }

    /**
     * 含税金额 → 价税分离。
     *
     * 未税 = round(含税 / (1 + 税率))，税额 = 含税 - 未税，保证未税 + 税额 = 输入含税金额。
     * 这是“由价税合计反算”的口径，与“税额 = 未税 × 税率”在个别分值上可能相差 1 分；
     * 发票明细行以未税 × 税率重算（见 buildInvoice），文档中有说明。
     *
     * @return array{net:float,tax_rate:float,tax:float,gross:float}
     */
    public function inclusiveToExclusive(int|float|string $gross, int|float|string $rate): array
    {
        $grossValue = self::roundMoney($this->parseMoney($gross, 'gross'), $this->rounding, $this->scale);
        $rateValue = $this->parseRate($rate);
        if ($rateValue === 0.0) {
            return ['net' => $grossValue, 'tax_rate' => 0.0, 'tax' => 0.0, 'gross' => $grossValue];
        }
        $net = self::roundMoney($grossValue / (1.0 + $rateValue), $this->rounding, $this->scale);
        $tax = self::roundMoney($grossValue - $net, $this->rounding, $this->scale);

        return ['net' => $net, 'tax_rate' => $rateValue, 'tax' => $tax, 'gross' => $grossValue];
    }

    // ==================================================================
    // 2. 发票构建（多税率 / 折扣 / 运费 / 税额舍入）
    // ==================================================================

    /**
     * 构建一张发票明细与税务汇总。
     *
     * 输入（关键字段）：
     * - direction: output|input
     * - kind: blue|red（红字需 original_invoice_id）
     * - status: pending|issued|void|red（默认蓝字 issued / 红字 red）
     * - lines: 至少一行；每行支持 qty/unit_price 或 net（未税金额），tax_rate，
     *   tax_inclusive，discount（未税金额）/discount_rate
     * - discount / discount_rate: 文档级折扣（未税金额，按行未税金额比例分摊）
     * - freight / freight_net + freight_tax_rate，或 charges 列表（独立税率）
     *
     * 红字发票由本方法统一把金额/数量取负，调用方传入正数。
     *
     * @return array<string,mixed>
     */
    public function buildInvoice(array $input): array
    {
        $direction = $this->parseDirection($input['direction'] ?? null);

        $kind = strtolower(trim((string) ($input['kind'] ?? self::KIND_BLUE)));
        if (!in_array($kind, [self::KIND_BLUE, self::KIND_RED], true)) {
            throw new InvalidArgumentException('未知发票票种 kind：' . $kind);
        }

        $defaultStatus = $kind === self::KIND_RED ? self::STATUS_RED : self::STATUS_ISSUED;
        $status = strtolower(trim((string) ($input['status'] ?? $defaultStatus)));
        if (!isset(self::VALID_STATUSES[$status])) {
            throw new InvalidArgumentException('未知发票状态 status：' . $status);
        }
        if ($kind === self::KIND_RED && $status !== self::STATUS_RED) {
            throw new InvalidArgumentException('红字发票 status 必须为 red');
        }
        if ($kind === self::KIND_BLUE && $status === self::STATUS_RED) {
            throw new InvalidArgumentException('蓝字发票不能直接构建为 red 状态，请使用 createRedInvoice');
        }

        $currency = strtoupper(trim((string) ($input['currency'] ?? 'CNY')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('币种必须是 3 位字母代码，例如 CNY');
        }

        $originalInvoiceId = trim((string) ($input['original_invoice_id'] ?? $input['red_of'] ?? ''));
        if ($kind === self::KIND_RED && $originalInvoiceId === '') {
            throw new InvalidArgumentException('红字发票必须提供 original_invoice_id（原蓝字发票标识）');
        }

        $defaultRate = null;
        if (isset($input['default_tax_rate'])) {
            $defaultRate = $this->parseRate($input['default_tax_rate'], 'default_tax_rate');
        }

        $lineRows = $input['lines'] ?? null;
        if (!is_array($lineRows) || $lineRows === []) {
            throw new InvalidArgumentException('发票至少需要一行明细 lines');
        }

        $baseLines = [];
        $lineNo = 0;
        foreach ($lineRows as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException('发票明细行必须是数组');
            }
            $lineNo++;
            $baseLines[] = $this->computeLineBase($row, $lineNo, $defaultRate);
        }

        // 文档级折扣：按行未税金额（扣除行折扣后）比例分摊，末行吸收分位差。
        $weights = [];
        foreach ($baseLines as $base) {
            $weights[] = self::roundMoney(
                $base['net_before'] - $base['line_discount'],
                $this->rounding,
                $this->scale
            );
        }

        $docDiscount = 0.0;
        $hasDiscountAmount = isset($input['discount']) && $input['discount'] !== null;
        $hasDiscountRate = isset($input['discount_rate']) && $input['discount_rate'] !== null;
        if ($hasDiscountAmount && $hasDiscountRate) {
            throw new InvalidArgumentException('文档级 discount 与 discount_rate 只能二选一');
        }
        if ($hasDiscountRate) {
            $rate = $this->parseRate($input['discount_rate'], 'discount_rate');
            $docDiscount = self::roundMoney(array_sum($weights) * $rate, $this->rounding, $this->scale);
        } elseif ($hasDiscountAmount) {
            $docDiscount = $this->parseMoney($input['discount'], 'discount', false);
        }
        $allocation = $this->allocateDiscount($docDiscount, $weights);

        $lines = [];
        $goodsNet = 0.0;
        $goodsTax = 0.0;
        $zeroRateLines = 0;
        foreach ($baseLines as $index => $base) {
            $net = self::roundMoney(
                $base['net_before'] - $base['line_discount'] - $allocation[$index],
                $this->rounding,
                $this->scale
            );
            if ($net < -self::EPSILON) {
                throw new InvalidArgumentException('第 ' . ($index + 1) . ' 行折扣超过可折扣未税金额');
            }

            if ($base['tax_override'] !== null) {
                $tax = self::roundMoney($base['tax_override'], $this->rounding, $this->scale);
            } elseif (
                $base['tax_inclusive']
                && abs($base['line_discount']) < self::EPSILON
                && abs($allocation[$index]) < self::EPSILON
            ) {
                // 含税行无折扣：税额 = 含税金额 - 未税金额，保证行价税合计等于票面含税金额。
                $tax = self::roundMoney($base['gross_before'] - $net, $this->rounding, $this->scale);
            } else {
                $tax = self::roundMoney($net * $base['tax_rate'], $this->rounding, $this->scale);
            }
            $gross = self::roundMoney($net + $tax, $this->rounding, $this->scale);

            if ($base['tax_rate'] <= self::EPSILON) {
                $zeroRateLines++;
            }

            $lineDiscount = self::roundMoney($base['line_discount'], $this->rounding, $this->scale);
            $docDiscountLine = self::roundMoney($allocation[$index], $this->rounding, $this->scale);
            $lines[] = [
                'line_no' => $index + 1,
                'line_id' => $base['line_id'],
                'sku' => $base['sku'],
                'name' => $base['name'],
                'qty' => $base['qty'],
                'unit_price' => $base['unit_price'],
                'tax_inclusive' => $base['tax_inclusive'],
                'tax_rate' => $base['tax_rate'],
                'gross_net_before' => self::roundMoney($base['net_before'], $this->rounding, $this->scale),
                'line_discount' => $lineDiscount,
                'doc_discount' => $docDiscountLine,
                'discount' => self::roundMoney($lineDiscount + $docDiscountLine, $this->rounding, $this->scale),
                'net' => $net,
                'tax' => $tax,
                'gross' => $gross,
            ];

            $goodsNet = self::roundMoney($goodsNet + $net, $this->rounding, $this->scale);
            $goodsTax = self::roundMoney($goodsTax + $tax, $this->rounding, $this->scale);
        }

        [$charges, $chargeNet, $chargeTax, $zeroRateCharge] = $this->buildCharges($input, $defaultRate);

        $totals = [
            'gross_net_before' => $this->sumBaseNet($baseLines),
            'discount' => self::roundMoney(
                array_sum(array_column($lines, 'discount')),
                $this->rounding,
                $this->scale
            ),
            'goods_net' => $goodsNet,
            'goods_tax' => $goodsTax,
            'goods_gross' => self::roundMoney($goodsNet + $goodsTax, $this->rounding, $this->scale),
            'charge_net' => $chargeNet,
            'charge_tax' => $chargeTax,
            'charge_gross' => self::roundMoney($chargeNet + $chargeTax, $this->rounding, $this->scale),
            'net' => self::roundMoney($goodsNet + $chargeNet, $this->rounding, $this->scale),
            'tax' => self::roundMoney($goodsTax + $chargeTax, $this->rounding, $this->scale),
            'line_count' => count($lines),
            'charge_count' => count($charges),
            'tax_inclusive_lines' => $this->countInclusiveLines($lines),
        ];
        $totals['gross'] = self::roundMoney($totals['net'] + $totals['tax'], $this->rounding, $this->scale);

        $buyer = $this->party($input, 'buyer');
        $seller = $this->party($input, 'seller');
        $invoiceNo = trim((string) ($input['invoice_no'] ?? ''));

        $errors = [];
        $warnings = [];
        if ($invoiceNo === '') {
            $warnings[] = $this->notice(
                self::CODE_INVOICE_NO_MISSING,
                'invoice_no',
                self::SEVERITY_WARNING,
                '发票号由税控/电子发票服务平台回填，领域引擎不生成发票号'
            );
        }
        if ($direction === self::DIRECTION_OUTPUT && $buyer['tax_no'] === '') {
            $warnings[] = $this->notice(
                self::CODE_BUYER_TAX_NO_MISSING,
                'buyer.tax_no',
                self::SEVERITY_WARNING,
                '销项发票购买方税号为空，增值税专用发票通常需要购买方税号'
            );
        }
        if ($zeroRateLines > 0) {
            $warnings[] = $this->notice(
                self::CODE_ZERO_RATE_LINE,
                'lines',
                self::SEVERITY_INFO,
                '存在税率为 0 的明细行（免税/不征税需按税务口径单独确认）'
            );
        }
        if ($zeroRateCharge) {
            $warnings[] = $this->notice(
                self::CODE_FREIGHT_ZERO_RATE,
                'charges',
                self::SEVERITY_INFO,
                '运费/附加费用税率为 0，请确认是否适用免税或运输服务税率'
            );
        }
        if ($totals['gross'] <= self::EPSILON) {
            $errors[] = $this->notice(
                self::CODE_AMOUNT_NOT_POSITIVE,
                'totals.gross',
                self::SEVERITY_ERROR,
                '发票价税合计必须大于 0'
            );
        }

        $document = [
            'invoice_id' => trim((string) ($input['invoice_id'] ?? $input['id'] ?? '')),
            'invoice_no' => $invoiceNo,
            'direction' => $direction,
            'kind' => $kind,
            'status' => $status,
            'currency' => $currency,
            'order_id' => trim((string) ($input['order_id'] ?? '')),
            'settlement_id' => trim((string) ($input['settlement_id'] ?? '')),
            'original_invoice_id' => $originalInvoiceId,
            'red_reason' => trim((string) ($input['red_reason'] ?? $input['reason'] ?? '')),
            'issued_at' => trim((string) ($input['issued_at'] ?? '')),
            'buyer' => $buyer,
            'seller' => $seller,
            'notes' => trim((string) ($input['notes'] ?? '')),
            'lines' => $lines,
            'charges' => $charges,
            'by_rate' => $this->groupByRate($lines, $charges),
            'totals' => $totals,
            'valid' => $errors === [],
            'errors' => $errors,
            'warnings' => $warnings,
            'meta' => [
                'scale' => $this->scale,
                'rounding' => $this->rounding,
                'tolerance' => $this->tolerance,
            ],
        ];

        return $kind === self::KIND_RED ? $this->negateDocument($document) : $document;
    }

    // ==================================================================
    // 3. 税务汇总
    // ==================================================================

    /**
     * 跨发票税务汇总。
     *
     * 输入兼容两类记录：
     * - buildInvoice() 的输出（优先按 by_rate / totals 汇总）；
     * - invoice 表行或规范化数组：direction + status + amount(未税) + tax_amount + tax_rate。
     *
     * 默认计入 issued 与 red；pending 默认排除（include_pending=true 可纳入），void 排除。
     * 红字发票金额应为负数；normalize_red_sign=true（默认）会对正数红票取负，防止反向冲销。
     *
     * @return array<string,mixed>
     */
    public function taxSummary(array $invoices, array $options = []): array
    {
        $includePending = (bool) ($options['include_pending'] ?? false);
        $normalizeRedSign = (bool) ($options['normalize_red_sign'] ?? true);
        $directionFilter = null;
        if (isset($options['direction'])) {
            $directionFilter = $this->parseDirection($options['direction']);
        }

        $byDirection = [
            self::DIRECTION_OUTPUT => $this->emptyDirectionBucket(),
            self::DIRECTION_INPUT => $this->emptyDirectionBucket(),
        ];
        $rateBuckets = [];
        $included = 0;
        $excluded = 0;
        $redSignNormalized = 0;
        $totals = [
            'net' => 0.0,
            'tax' => 0.0,
            'gross' => 0.0,
            'output_tax' => 0.0,
            'input_tax' => 0.0,
            'red_tax' => 0.0,
            'output_red_tax' => 0.0,
            'input_red_tax' => 0.0,
        ];

        foreach (self::rows($invoices) as $invoice) {
            $status = $this->invoiceStatus($invoice);
            $isRed = $this->invoiceIsRed($invoice);

            if ($status === self::STATUS_PENDING && !$includePending) {
                $excluded++;
                continue;
            }
            if (!in_array($status, [self::STATUS_PENDING, self::STATUS_ISSUED, self::STATUS_RED], true)) {
                $excluded++;
                continue;
            }

            $direction = $this->parseDirection($invoice['direction'] ?? null);
            if ($directionFilter !== null && $direction !== $directionFilter) {
                $excluded++;
                continue;
            }

            $parts = $this->invoiceRateParts($invoice);
            if ($isRed && $normalizeRedSign) {
                $flipped = false;
                foreach ($parts as &$part) {
                    if ($part['net'] > 0.0) {
                        $part['net'] = -$part['net'];
                        $flipped = true;
                    }
                    if ($part['tax'] > 0.0) {
                        $part['tax'] = -$part['tax'];
                        $flipped = true;
                    }
                }
                unset($part);
                if ($flipped) {
                    $redSignNormalized++;
                }
            }

            $included++;
            $byDirection[$direction]['count']++;
            if ($isRed) {
                $byDirection[$direction]['red_count']++;
            }

            foreach ($parts as $part) {
                $net = self::roundMoney($part['net'], $this->rounding, $this->scale);
                $tax = self::roundMoney($part['tax'], $this->rounding, $this->scale);
                $gross = self::roundMoney($net + $tax, $this->rounding, $this->scale);
                $rate = $part['tax_rate'];

                $byDirection[$direction]['net'] = $this->roundMoney(
                    $byDirection[$direction]['net'] + $net,
                    $this->rounding,
                    $this->scale
                );
                $byDirection[$direction]['tax'] = $this->roundMoney(
                    $byDirection[$direction]['tax'] + $tax,
                    $this->rounding,
                    $this->scale
                );
                $byDirection[$direction]['gross'] = $this->roundMoney(
                    $byDirection[$direction]['gross'] + $gross,
                    $this->rounding,
                    $this->scale
                );

                $totals['net'] = $this->roundMoney($totals['net'] + $net, $this->rounding, $this->scale);
                $totals['tax'] = $this->roundMoney($totals['tax'] + $tax, $this->rounding, $this->scale);
                $totals['gross'] = $this->roundMoney($totals['gross'] + $gross, $this->rounding, $this->scale);

                if ($direction === self::DIRECTION_OUTPUT) {
                    $totals['output_tax'] = $this->roundMoney($totals['output_tax'] + $tax, $this->rounding, $this->scale);
                } else {
                    $totals['input_tax'] = $this->roundMoney($totals['input_tax'] + $tax, $this->rounding, $this->scale);
                }

                if ($isRed) {
                    $totals['red_tax'] = $this->roundMoney($totals['red_tax'] + $tax, $this->rounding, $this->scale);
                    $byDirection[$direction]['red_net'] = $this->roundMoney(
                        $byDirection[$direction]['red_net'] + $net,
                        $this->rounding,
                        $this->scale
                    );
                    $byDirection[$direction]['red_tax'] = $this->roundMoney(
                        $byDirection[$direction]['red_tax'] + $tax,
                        $this->rounding,
                        $this->scale
                    );
                    if ($direction === self::DIRECTION_OUTPUT) {
                        $totals['output_red_tax'] = $this->roundMoney(
                            $totals['output_red_tax'] + $tax,
                            $this->rounding,
                            $this->scale
                        );
                    } else {
                        $totals['input_red_tax'] = $this->roundMoney(
                            $totals['input_red_tax'] + $tax,
                            $this->rounding,
                            $this->scale
                        );
                    }
                }

                $key = self::rateKey($rate);
                if (!isset($rateBuckets[$key])) {
                    $rateBuckets[$key] = [
                        'tax_rate' => $rate,
                        'net' => 0.0,
                        'tax' => 0.0,
                        'gross' => 0.0,
                        'count' => 0,
                    ];
                }
                $rateBuckets[$key]['net'] = $this->roundMoney(
                    $rateBuckets[$key]['net'] + $net,
                    $this->rounding,
                    $this->scale
                );
                $rateBuckets[$key]['tax'] = $this->roundMoney(
                    $rateBuckets[$key]['tax'] + $tax,
                    $this->rounding,
                    $this->scale
                );
                $rateBuckets[$key]['gross'] = $this->roundMoney(
                    $rateBuckets[$key]['gross'] + $gross,
                    $this->rounding,
                    $this->scale
                );
                $rateBuckets[$key]['count']++;
            }
        }

        $byRate = array_values($rateBuckets);
        usort(
            $byRate,
            static fn (array $left, array $right): int => $right['tax_rate'] <=> $left['tax_rate']
        );

        $taxPayable = self::roundMoney(
            $totals['output_tax'] - $totals['input_tax'],
            $this->rounding,
            $this->scale
        );

        return [
            'by_direction' => $byDirection,
            'by_rate' => $byRate,
            'totals' => [
                'net' => $totals['net'],
                'tax' => $totals['tax'],
                'gross' => $totals['gross'],
                'output_tax' => $totals['output_tax'],
                'input_tax' => $totals['input_tax'],
                'tax_payable' => $taxPayable,
                'red_tax' => $totals['red_tax'],
                'output_red_tax' => $totals['output_red_tax'],
                'input_red_tax' => $totals['input_red_tax'],
            ],
            'included_count' => $included,
            'excluded_count' => $excluded,
            'red_sign_normalized' => $redSignNormalized,
            'meta' => [
                'scale' => $this->scale,
                'rounding' => $this->rounding,
                'tolerance' => $this->tolerance,
            ],
        ];
    }

    // ==================================================================
    // 4. 作废 / 红冲状态机
    // ==================================================================

    /**
     * 判断发票是否允许某个动作，不修改输入。
     *
     * @return array{allowed:bool,code:string,message:string}
     */
    public function canTransition(array $invoice, string $action, array $context = []): array
    {
        $status = $this->invoiceStatus($invoice);
        $kind = $this->invoiceKind($invoice);

        if (!isset(self::VALID_STATUSES[$status])) {
            return $this->decision(false, self::CODE_UNKNOWN_STATUS, '未知发票状态：' . $status);
        }

        return match ($action) {
            self::ACTION_ISSUE => $this->canIssue($status),
            self::ACTION_VOID => $this->canVoid($status, $kind, $context),
            self::ACTION_RED => $this->canRed($status, $kind),
            default => throw new InvalidArgumentException('未知发票动作：' . $action),
        };
    }

    /**
     * 执行状态迁移，返回迁移结果与更新后的发票副本。
     *
     * @return array{ok:bool,code:string,message:string,invoice:array<string,mixed>,applied:bool}
     */
    public function transition(array $invoice, string $action, array $context = []): array
    {
        $decision = $this->canTransition($invoice, $action, $context);
        if (!$decision['allowed']) {
            return [
                'ok' => false,
                'code' => $decision['code'],
                'message' => $decision['message'],
                'invoice' => $invoice,
                'applied' => false,
            ];
        }

        $updated = $invoice;

        switch ($action) {
            case self::ACTION_ISSUE:
                $updated['status'] = self::STATUS_ISSUED;
                if (trim((string) ($updated['invoice_no'] ?? '')) === '' && isset($context['invoice_no'])) {
                    $updated['invoice_no'] = trim((string) $context['invoice_no']);
                }
                if (trim((string) ($updated['issued_at'] ?? '')) === '' && isset($context['issued_at'])) {
                    $updated['issued_at'] = trim((string) $context['issued_at']);
                }
                break;

            case self::ACTION_VOID:
                $updated['status'] = self::STATUS_VOID;
                if (isset($context['voided_at'])) {
                    $updated['voided_at'] = trim((string) $context['voided_at']);
                }
                if (isset($context['reason'])) {
                    $updated['void_reason'] = trim((string) $context['reason']);
                }
                break;

            case self::ACTION_RED:
                $redGross = $this->parseMoney($context['red_gross'] ?? null, 'red_gross');
                if ($redGross <= 0.0) {
                    return [
                        'ok' => false,
                        'code' => self::CODE_RED_AMOUNT_INVALID,
                        'message' => '红冲金额必须大于 0',
                        'invoice' => $invoice,
                        'applied' => false,
                    ];
                }
                $amounts = $this->invoiceAmounts($invoice);
                $originalGross = abs($amounts['gross']);
                $existing = abs($this->parseMoney(
                    $invoice['red_amount'] ?? $context['existing_red_gross'] ?? 0.0,
                    'red_amount'
                ));
                $cumulative = self::roundMoney($existing + $redGross, $this->rounding, $this->scale);
                if ($cumulative - $originalGross > $this->tolerance) {
                    return [
                        'ok' => false,
                        'code' => self::CODE_RED_EXCEEDS_ORIGINAL,
                        'message' => '累计红冲金额 ' . $this->formatMoney($cumulative)
                            . ' 超过原发票价税合计 ' . $this->formatMoney($originalGross),
                        'invoice' => $invoice,
                        'applied' => false,
                    ];
                }
                $updated['red_amount'] = $cumulative;
                $events = is_array($invoice['red_events'] ?? null) ? $invoice['red_events'] : [];
                $events[] = [
                    'gross' => self::roundMoney($redGross, $this->rounding, $this->scale),
                    'at' => trim((string) ($context['red_at'] ?? '')),
                    'reason' => trim((string) ($context['reason'] ?? '')),
                ];
                $updated['red_events'] = $events;
                $updated['status'] = $cumulative >= $originalGross - $this->tolerance
                    ? self::STATUS_RED
                    : self::STATUS_ISSUED;
                break;
        }

        return [
            'ok' => true,
            'code' => self::CODE_OK,
            'message' => $decision['message'],
            'invoice' => $updated,
            'applied' => true,
        ];
    }

    /**
     * 与 transition 相同，但不允许时抛 DomainException（便于调用方 fail-fast）。
     *
     * @return array{ok:bool,code:string,message:string,invoice:array<string,mixed>,applied:bool}
     */
    public function assertTransition(array $invoice, string $action, array $context = []): array
    {
        $result = $this->transition($invoice, $action, $context);
        if (!$result['ok']) {
            throw new DomainException($result['code'] . ': ' . $result['message']);
        }

        return $result;
    }

    /**
     * 基于原蓝字发票创建红字发票。
     *
     * $request 支持：
     * - reason（必填）
     * - lines：自定义红冲明细（正数，引擎统一取负）
     * - net + tax：按未税/税额精确红冲
     * - gross：按价税合计红冲（多税率原票需同时给 tax_rate 或 lines）
     * - 不传金额：默认全额红冲；若原票已部分红冲，则按剩余金额红冲（仅单税率）
     *
     * @return array{ok:bool,code:string,message:string,invoice:?array<string,mixed>,
     *   original:array<string,mixed>,red_gross:float,remaining_before:float,remaining_after:float,
     *   errors:list<array{code:string,message:string}>}
     */
    public function createRedInvoice(array $original, array $request = [], array $context = []): array
    {
        $status = $this->invoiceStatus($original);
        $kind = $this->invoiceKind($original);
        $direction = '';
        try {
            $direction = $this->parseDirection($original['direction'] ?? null);
        } catch (InvalidArgumentException) {
            return $this->redRejection(
                self::CODE_ORIGINAL_INVALID,
                '原发票缺少合法 direction，无法红冲',
                $original
            );
        }

        if ($kind === self::KIND_RED) {
            return $this->redRejection(self::CODE_RED_CANNOT_RED, '红字发票不能再红冲', $original);
        }
        if ($status === self::STATUS_PENDING) {
            return $this->redRejection(self::CODE_PENDING_CANNOT_RED, '待开具发票不能红冲，应先开具或直接作废', $original);
        }
        if ($status === self::STATUS_VOID) {
            return $this->redRejection(self::CODE_VOID_CANNOT_RED, '已作废发票不能红冲', $original);
        }
        if ($status === self::STATUS_RED) {
            return $this->redRejection(self::CODE_RED_ALREADY_FULL, '原蓝字发票已全额红冲，不能再次红冲', $original);
        }
        if ($status !== self::STATUS_ISSUED) {
            return $this->redRejection(self::CODE_ORIGINAL_INVALID, '原发票状态不可红冲：' . $status, $original);
        }

        $originalId = trim((string) ($original['invoice_id'] ?? $original['invoice_no'] ?? ''));
        if ($originalId === '') {
            return $this->redRejection(
                self::CODE_RED_ORIGINAL_MISSING,
                '原发票缺少 invoice_id / invoice_no，无法建立红冲关联',
                $original
            );
        }

        $reason = trim((string) ($request['reason'] ?? ''));
        if ($reason === '') {
            return $this->redRejection(
                self::CODE_RED_REASON_REQUIRED,
                '红冲必须填写原因 reason（用于税务留痕）',
                $original
            );
        }

        $amounts = $this->invoiceAmounts($original);
        $originalGross = abs($amounts['gross']);
        if ($originalGross <= self::EPSILON) {
            return $this->redRejection(self::CODE_ORIGINAL_INVALID, '原发票价税合计为 0，无法红冲', $original);
        }

        $alreadyRed = abs($this->parseMoney(
            $context['existing_red_gross'] ?? $original['red_amount'] ?? 0.0,
            'existing_red_gross'
        ));
        $remaining = self::roundMoney($originalGross - $alreadyRed, $this->rounding, $this->scale);
        if ($remaining <= self::EPSILON) {
            return $this->redRejection(
                self::CODE_RED_ALREADY_FULL,
                '原发票剩余可红冲金额为 0',
                $original,
                $remaining
            );
        }

        $lines = null;
        $charges = null;
        $explicitNet = null;
        $explicitTax = null;
        $rate = null;

        if (isset($request['lines']) && is_array($request['lines']) && $request['lines'] !== []) {
            $lines = $request['lines'];
            if (isset($request['charges']) && is_array($request['charges'])) {
                $charges = $request['charges'];
            }
        } elseif (isset($request['gross']) && !isset($request['net']) && !isset($request['tax'])) {
            $explicitGross = $this->parseMoney($request['gross'], 'red.gross');
            if ($explicitGross <= 0.0) {
                return $this->redRejection(self::CODE_RED_AMOUNT_INVALID, '红冲金额必须大于 0', $original, $remaining);
            }
            if (isset($request['tax_rate'])) {
                $rate = $this->parseRate($request['tax_rate'], 'red.tax_rate');
            } else {
                $rate = $this->singleRate($original);
            }
            if ($rate === null) {
                return $this->redRejection(
                    self::CODE_RED_RATE_REQUIRED,
                    '原发票为多税率，仅按价税合计红冲需提供 lines 或 tax_rate 拆分税额',
                    $original,
                    $remaining
                );
            }
            $split = $this->inclusiveToExclusive($explicitGross, $rate);
            $explicitNet = $split['net'];
            $explicitTax = $split['tax'];
        } elseif (isset($request['net']) || isset($request['tax'])) {
            $explicitNet = $this->parseMoney($request['net'] ?? 0.0, 'red.net', false);
            $explicitTax = $this->parseMoney($request['tax'] ?? 0.0, 'red.tax', false);
            if ($explicitNet + $explicitTax <= self::EPSILON) {
                return $this->redRejection(self::CODE_RED_AMOUNT_INVALID, '红冲税额合计必须大于 0', $original, $remaining);
            }
            if (isset($request['tax_rate'])) {
                $rate = $this->parseRate($request['tax_rate'], 'red.tax_rate');
            } else {
                $rate = $this->singleRate($original);
                if ($rate === null && $explicitNet > self::EPSILON) {
                    $implied = $explicitTax / $explicitNet;
                    $rate = $implied >= 0.0 && $implied <= 1.0 ? round($implied, 6) : 0.0;
                }
            }
        } else {
            // 自动红冲：优先按原票结构全额取负；部分红冲则按剩余金额 + 单税率拆分。
            if ($alreadyRed <= self::EPSILON && $this->hasLineStructure($original)) {
                $lines = $this->redoLinesFromOriginal($original);
                $charges = $this->redoChargesFromOriginal($original);
            } else {
                $rate = $this->singleRate($original);
                if ($rate === null) {
                    return $this->redRejection(
                        self::CODE_RED_RATE_REQUIRED,
                        '原发票为多税率，按剩余金额红冲需提供 lines 拆分税额',
                        $original,
                        $remaining
                    );
                }
                $split = $this->inclusiveToExclusive($remaining, $rate);
                $explicitNet = $split['net'];
                $explicitTax = $split['tax'];
            }
        }

        if ($rate === null && $lines === null) {
            $rate = $this->singleRate($original) ?? 0.0;
        }

        if ($lines === null) {
            if ($explicitNet === null || $explicitTax === null) {
                return $this->redRejection(
                    self::CODE_RED_AMOUNT_INVALID,
                    '红冲金额拆分失败',
                    $original,
                    $remaining
                );
            }
            $lines = [[
                'name' => '红字冲销',
                'net' => $explicitNet,
                'tax' => $explicitTax,
                'tax_rate' => $rate ?? 0.0,
            ]];
        }

        $redInput = [
            'invoice_id' => trim((string) ($request['invoice_id'] ?? '')),
            'invoice_no' => trim((string) ($request['invoice_no'] ?? '')),
            'direction' => $direction,
            'kind' => self::KIND_RED,
            'status' => self::STATUS_RED,
            'currency' => strtoupper(trim((string) ($original['currency'] ?? 'CNY'))),
            'order_id' => trim((string) ($original['order_id'] ?? $request['order_id'] ?? '')),
            'settlement_id' => trim((string) ($original['settlement_id'] ?? $request['settlement_id'] ?? '')),
            'original_invoice_id' => $originalId,
            'red_reason' => $reason,
            'issued_at' => trim((string) ($request['issued_at'] ?? '')),
            'buyer' => is_array($original['buyer'] ?? null) ? $original['buyer'] : null,
            'seller' => is_array($original['seller'] ?? null) ? $original['seller'] : null,
            'notes' => trim((string) ($request['notes'] ?? '')),
            'lines' => $lines,
        ];
        if ($charges !== null && $charges !== []) {
            $redInput['charges'] = $charges;
        }
        if ($rate !== null) {
            $redInput['default_tax_rate'] = $rate;
        }

        $red = $this->buildInvoice($redInput);
        if (!$red['valid']) {
            $first = $red['errors'][0] ?? null;
            return $this->redRejection(
                is_array($first) ? (string) ($first['code'] ?? self::CODE_INVOICE_INVALID) : self::CODE_INVOICE_INVALID,
                is_array($first) ? (string) ($first['message'] ?? '红字发票构建失败') : '红字发票构建失败',
                $original,
                $remaining
            );
        }

        $redGross = abs($red['totals']['gross']);
        if ($redGross <= self::EPSILON) {
            return $this->redRejection(self::CODE_RED_AMOUNT_INVALID, '红冲金额必须大于 0', $original, $remaining);
        }
        if ($redGross - $remaining > $this->tolerance) {
            return $this->redRejection(
                self::CODE_RED_EXCEEDS_ORIGINAL,
                '红冲金额 ' . $this->formatMoney($redGross)
                    . ' 超过剩余可红冲金额 ' . $this->formatMoney($remaining),
                $original,
                $remaining
            );
        }

        $newOriginal = $original;
        $newOriginal['red_amount'] = self::roundMoney($alreadyRed + $redGross, $this->rounding, $this->scale);
        $newOriginal['status'] = $newOriginal['red_amount'] >= $originalGross - $this->tolerance
            ? self::STATUS_RED
            : self::STATUS_ISSUED;
        $events = is_array($original['red_events'] ?? null) ? $original['red_events'] : [];
        $events[] = [
            'gross' => self::roundMoney($redGross, $this->rounding, $this->scale),
            'reason' => $reason,
            'red_invoice_id' => (string) ($red['invoice_id'] ?? ''),
        ];
        $newOriginal['red_events'] = $events;

        return [
            'ok' => true,
            'code' => self::CODE_OK,
            'message' => '红字发票构建成功',
            'invoice' => $red,
            'original' => $newOriginal,
            'red_gross' => self::roundMoney($redGross, $this->rounding, $this->scale),
            'remaining_before' => self::roundMoney($remaining, $this->rounding, $this->scale),
            'remaining_after' => self::roundMoney($remaining - $redGross, $this->rounding, $this->scale),
            'errors' => [],
        ];
    }

    // ==================================================================
    // 5. 发票与订单 / 结算匹配校验
    // ==================================================================

    /**
     * 发票与订单 / 结算匹配校验。
     *
     * 输入：
     * - invoices: 发票行（direction/status/amount(未税)/tax_amount/tax_rate/order_id/settlement_id）
     *   或 buildInvoice() 输出；
     * - orders: order_id + total（价税合计）+ status + currency；
     * - settlements: settlement_id + order_id + gross_amount + net_amount + status + currency。
     *
     * @return array<string,mixed>
     */
    public function match(array $input): array
    {
        $settlementBasis = strtolower(trim((string) (
            $input['settlement_tax_basis']
            ?? $input['options']['settlement_tax_basis']
            ?? 'gross'
        )));
        if (!in_array($settlementBasis, ['gross', 'net'], true)) {
            throw new InvalidArgumentException('settlement_tax_basis 只能为 gross 或 net');
        }

        $orderIndex = $this->indexOrders($input['orders'] ?? []);
        $settlementIndex = $this->indexSettlements($input['settlements'] ?? []);

        $normalized = [];
        $byNo = [];
        $byReference = [];
        $rowIndex = 0;
        foreach (self::rows($input['invoices'] ?? []) as $row) {
            $normalizedRow = $this->normalizeInvoiceForMatch($row, $rowIndex);
            $normalized[] = $normalizedRow;
            $byReference[$normalizedRow['invoice_id']] = $rowIndex;
            if ($normalizedRow['invoice_no'] !== '') {
                $byReference[$normalizedRow['invoice_no']] = $rowIndex;
                $byNo[$normalizedRow['invoice_no']][] = $rowIndex;
            }
            $rowIndex++;
        }

        $findings = [];
        $seen = [];
        $orderInvoiced = [];
        $settlementInvoiced = [];
        $redByOriginal = [];

        foreach ($normalized as $invoice) {
            $refs = [
                'invoice_id' => $invoice['invoice_id'],
                'invoice_no' => $invoice['invoice_no'],
                'order_id' => $invoice['order_id'] !== '' ? $invoice['order_id'] : null,
                'settlement_id' => $invoice['settlement_id'] !== '' ? $invoice['settlement_id'] : null,
            ];

            if ($invoice['status'] === self::STATUS_VOID) {
                continue;
            }
            if (!in_array($invoice['status'], [self::STATUS_PENDING, self::STATUS_ISSUED, self::STATUS_RED], true)) {
                $this->pushFinding($findings, $seen, $this->finding(
                    self::CODE_INVOICE_STATUS_INVALID,
                    self::SEVERITY_ERROR,
                    '未知发票状态：' . $invoice['status'],
                    $refs
                ));
                continue;
            }
            if (!in_array($invoice['direction'], [self::DIRECTION_OUTPUT, self::DIRECTION_INPUT], true)) {
                $this->pushFinding($findings, $seen, $this->finding(
                    self::CODE_INVOICE_DIRECTION_INVALID,
                    self::SEVERITY_ERROR,
                    '发票方向必须为 output（销项）或 input（进项）',
                    $refs
                ));
                continue;
            }

            if ($invoice['order_id'] === '' && $invoice['settlement_id'] === '') {
                $this->pushFinding($findings, $seen, $this->finding(
                    self::CODE_INVOICE_UNLINKED,
                    self::SEVERITY_WARNING,
                    '发票未关联订单或结算，无法参与票单核对',
                    $refs
                ));
            }

            if ($invoice['order_id'] !== '' && !isset($orderIndex[$invoice['order_id']])) {
                $this->pushFinding($findings, $seen, $this->finding(
                    self::CODE_INVOICE_ORDER_MISSING,
                    self::SEVERITY_ERROR,
                    '发票引用的订单不存在：' . $invoice['order_id'],
                    $refs
                ));
            }
            if ($invoice['settlement_id'] !== '' && !isset($settlementIndex[$invoice['settlement_id']])) {
                $this->pushFinding($findings, $seen, $this->finding(
                    self::CODE_INVOICE_SETTLEMENT_MISSING,
                    self::SEVERITY_ERROR,
                    '发票引用的结算单不存在：' . $invoice['settlement_id'],
                    $refs
                ));
            }

            if ($invoice['order_id'] !== '' && isset($orderIndex[$invoice['order_id']])) {
                $order = $orderIndex[$invoice['order_id']];
                if (
                    $invoice['currency'] !== ''
                    && $order['currency'] !== ''
                    && $invoice['currency'] !== $order['currency']
                ) {
                    $this->pushFinding($findings, $seen, $this->finding(
                        self::CODE_INVOICE_CURRENCY_MISMATCH,
                        self::SEVERITY_ERROR,
                        '发票币种 ' . $invoice['currency'] . ' 与订单币种 ' . $order['currency'] . ' 不一致',
                        $refs
                    ));
                }
            }
            if ($invoice['settlement_id'] !== '' && isset($settlementIndex[$invoice['settlement_id']])) {
                $settlement = $settlementIndex[$invoice['settlement_id']];
                if (
                    $invoice['currency'] !== ''
                    && $settlement['currency'] !== ''
                    && $invoice['currency'] !== $settlement['currency']
                ) {
                    $this->pushFinding($findings, $seen, $this->finding(
                        self::CODE_INVOICE_CURRENCY_MISMATCH,
                        self::SEVERITY_ERROR,
                        '发票币种 ' . $invoice['currency'] . ' 与结算币种 ' . $settlement['currency'] . ' 不一致',
                        $refs
                    ));
                }
                if (
                    $settlement['order_id'] !== ''
                    && $invoice['order_id'] !== ''
                    && $settlement['order_id'] !== $invoice['order_id']
                ) {
                    $this->pushFinding($findings, $seen, $this->finding(
                        self::CODE_SETTLEMENT_ORDER_MISMATCH,
                        self::SEVERITY_ERROR,
                        '结算单订单 ' . $settlement['order_id'] . ' 与发票订单 ' . $invoice['order_id'] . ' 不一致',
                        $refs
                    ));
                }
            }

            if ($invoice['tax_rate'] !== null) {
                $expectedTax = self::roundMoney(
                    $invoice['net'] * $invoice['tax_rate'],
                    $this->rounding,
                    $this->scale
                );
                $difference = abs($invoice['tax'] - $expectedTax);
                if ($difference > $this->tolerance + self::EPSILON) {
                    $this->pushFinding($findings, $seen, $this->finding(
                        self::CODE_INVOICE_TAX_MISMATCH,
                        self::SEVERITY_ERROR,
                        '发票税额 ' . $this->formatMoney($invoice['tax'])
                            . ' 与未税金额 × 税率 ' . $this->formatMoney($expectedTax) . ' 不符',
                        $refs,
                        $difference
                    ));
                }
            }

            if ($invoice['is_red']) {
                $originalKey = $invoice['original_invoice_id'];
                if ($originalKey === '' || !isset($byReference[$originalKey])) {
                    $this->pushFinding($findings, $seen, $this->finding(
                        self::CODE_INVOICE_RED_ORIGINAL_MISSING,
                        self::SEVERITY_ERROR,
                        '红字发票缺少可关联的原蓝字发票：' . ($originalKey === '' ? '(空)' : $originalKey),
                        $refs
                    ));
                } else {
                    $original = $normalized[$byReference[$originalKey]];
                    if ($original['direction'] !== $invoice['direction']) {
                        $this->pushFinding($findings, $seen, $this->finding(
                            self::CODE_INVOICE_RED_DIRECTION_MISMATCH,
                            self::SEVERITY_ERROR,
                            '红字发票方向 ' . $invoice['direction']
                                . ' 与原发票方向 ' . $original['direction'] . ' 不一致',
                            $refs
                        ));
                    }
                    $redByOriginal[$originalKey] = ($redByOriginal[$originalKey] ?? 0.0) + abs($invoice['gross']);
                }
            }

            if ($invoice['sign_normalized']) {
                $this->pushFinding($findings, $seen, $this->finding(
                    self::CODE_RED_SIGN_NORMALIZED,
                    self::SEVERITY_INFO,
                    '红字发票以正数录入，已按负数参与汇总',
                    $refs
                ));
            }

            if ($invoice['status'] === self::STATUS_PENDING) {
                continue;
            }

            if ($invoice['order_id'] !== '' && isset($orderIndex[$invoice['order_id']])) {
                $orderInvoiced[$invoice['order_id']] = ($orderInvoiced[$invoice['order_id']] ?? 0.0)
                    + $invoice['gross'];
            }
            if ($invoice['settlement_id'] !== '' && isset($settlementIndex[$invoice['settlement_id']])) {
                if (!isset($settlementInvoiced[$invoice['settlement_id']])) {
                    $settlementInvoiced[$invoice['settlement_id']] = ['gross' => 0.0, 'net' => 0.0];
                }
                $settlementInvoiced[$invoice['settlement_id']]['gross'] += $invoice['gross'];
                $settlementInvoiced[$invoice['settlement_id']]['net'] += $invoice['net'];
            }
        }

        // 重复发票号：仅对非作废发票判定。
        foreach ($byNo as $invoiceNo => $indices) {
            $live = [];
            foreach ($indices as $index) {
                if ($normalized[$index]['status'] !== self::STATUS_VOID) {
                    $live[] = $index;
                }
            }
            if (count($live) > 1) {
                $first = $normalized[$live[0]];
                $this->pushFinding($findings, $seen, $this->finding(
                    self::CODE_INVOICE_DUPLICATE_NO,
                    self::SEVERITY_ERROR,
                    '发票号重复：' . $invoiceNo . '（' . count($live) . ' 张有效发票）',
                    [
                        'invoice_id' => $first['invoice_id'],
                        'invoice_no' => $first['invoice_no'],
                        'order_id' => $first['order_id'] !== '' ? $first['order_id'] : null,
                        'settlement_id' => null,
                    ]
                ));
            }
        }

        // 累计红冲不得超额。
        foreach ($redByOriginal as $originalKey => $redTotal) {
            if (!isset($byReference[$originalKey])) {
                continue;
            }
            $original = $normalized[$byReference[$originalKey]];
            $originalGross = abs($original['gross']);
            if ($redTotal - $originalGross > $this->tolerance + self::EPSILON) {
                $this->pushFinding($findings, $seen, $this->finding(
                    self::CODE_INVOICE_RED_EXCEEDS_ORIGINAL,
                    self::SEVERITY_ERROR,
                    '累计红冲 ' . $this->formatMoney($redTotal)
                        . ' 超过原发票价税合计 ' . $this->formatMoney($originalGross),
                    [
                        'invoice_id' => $original['invoice_id'],
                        'invoice_no' => $original['invoice_no'],
                        'order_id' => $original['order_id'] !== '' ? $original['order_id'] : null,
                        'settlement_id' => null,
                    ],
                    $redTotal - $originalGross
                ));
            }
        }

        // 订单开票总额核对。
        $orderRollup = [];
        foreach ($orderIndex as $orderId => $order) {
            $invoiced = self::roundMoney($orderInvoiced[$orderId] ?? 0.0, $this->rounding, $this->scale);
            $difference = self::roundMoney($invoiced - $order['total'], $this->rounding, $this->scale);
            $orderRollup[$orderId] = [
                'order_id' => $orderId,
                'order_total' => $order['total'],
                'invoiced_gross' => $invoiced,
                'difference' => $difference,
                'status' => $order['status'],
            ];

            if ($difference > $this->tolerance + self::EPSILON) {
                $this->pushFinding($findings, $seen, $this->finding(
                    self::CODE_ORDER_OVER_INVOICED,
                    self::SEVERITY_ERROR,
                    '订单 ' . $orderId . ' 开票金额超过订单应付 ' . $this->formatMoney($difference),
                    ['invoice_id' => null, 'invoice_no' => null, 'order_id' => $orderId, 'settlement_id' => null],
                    $difference
                ));
            } elseif (
                $difference < -$this->tolerance - self::EPSILON
                && isset(self::FINALIZED_ORDER_STATUSES[$order['status']])
            ) {
                $this->pushFinding($findings, $seen, $this->finding(
                    self::CODE_ORDER_UNDER_INVOICED,
                    self::SEVERITY_WARNING,
                    '订单 ' . $orderId . ' 已' . $order['status'] . '，仍少开票 '
                        . $this->formatMoney(-$difference),
                    ['invoice_id' => null, 'invoice_no' => null, 'order_id' => $orderId, 'settlement_id' => null],
                    -$difference
                ));
            }
        }

        // 结算开票总额核对。
        $settlementRollup = [];
        foreach ($settlementIndex as $settlementId => $settlement) {
            $sum = $settlementInvoiced[$settlementId] ?? ['gross' => 0.0, 'net' => 0.0];
            $compared = self::roundMoney(
                $settlementBasis === 'net' ? $sum['net'] : $sum['gross'],
                $this->rounding,
                $this->scale
            );
            $target = $settlementBasis === 'net' ? $settlement['net_amount'] : $settlement['gross_amount'];
            $difference = self::roundMoney($compared - $target, $this->rounding, $this->scale);
            $settlementRollup[$settlementId] = [
                'settlement_id' => $settlementId,
                'order_id' => $settlement['order_id'],
                'basis' => $settlementBasis,
                'settlement_amount' => $target,
                'invoiced_amount' => $compared,
                'difference' => $difference,
                'status' => $settlement['status'],
            ];

            if ($settlement['status'] === 'cancelled') {
                continue;
            }
            if (abs($compared) <= self::EPSILON && $target > self::EPSILON) {
                if (isset(self::SETTLEMENT_INVOICED_STATUSES[$settlement['status']])) {
                    $this->pushFinding($findings, $seen, $this->finding(
                        self::CODE_SETTLEMENT_NOT_INVOICED,
                        self::SEVERITY_WARNING,
                        '结算单 ' . $settlementId . ' 已' . $settlement['status'] . '，但未关联任何发票',
                        ['invoice_id' => null, 'invoice_no' => null, 'order_id' => $settlement['order_id'] ?: null,
                            'settlement_id' => $settlementId],
                        $target
                    ));
                }
                continue;
            }
            if (abs($difference) > $this->tolerance + self::EPSILON) {
                $this->pushFinding($findings, $seen, $this->finding(
                    self::CODE_SETTLEMENT_INVOICE_MISMATCH,
                    self::SEVERITY_ERROR,
                    '结算单 ' . $settlementId . ' 开票金额与结算'
                        . ($settlementBasis === 'net' ? '未税' : '含税') . '金额差异 '
                        . $this->formatMoney($difference),
                    ['invoice_id' => null, 'invoice_no' => null, 'order_id' => $settlement['order_id'] ?: null,
                        'settlement_id' => $settlementId],
                    $difference
                ));
            }
        }

        usort(
            $findings,
            static fn (array $left, array $right): int => self::SEVERITY_RANK[$left['severity']]
                <=> self::SEVERITY_RANK[$right['severity']]
        );

        $errorCount = 0;
        $warningCount = 0;
        $infoCount = 0;
        foreach ($findings as $finding) {
            if ($finding['severity'] === self::SEVERITY_ERROR) {
                $errorCount++;
            } elseif ($finding['severity'] === self::SEVERITY_WARNING) {
                $warningCount++;
            } else {
                $infoCount++;
            }
        }

        return [
            'findings' => $findings,
            'summary' => [
                'errors' => $errorCount,
                'warnings' => $warningCount,
                'infos' => $infoCount,
                'ok' => $errorCount === 0,
                'invoice_count' => count($normalized),
                'order_count' => count($orderIndex),
                'settlement_count' => count($settlementIndex),
            ],
            'order_rollup' => $orderRollup,
            'settlement_rollup' => $settlementRollup,
            'meta' => [
                'scale' => $this->scale,
                'rounding' => $this->rounding,
                'tolerance' => $this->tolerance,
                'settlement_tax_basis' => $settlementBasis,
            ],
        ];
    }

    // ==================================================================
    // 6. 规范化 / 舍入 / 通用工具
    // ==================================================================

    /**
     * 从发票行/构建结果中取出未税、税额、价税合计。
     *
     * @return array{net:float,tax:float,gross:float}
     */
    public function invoiceAmounts(array $invoice): array
    {
        if (isset($invoice['totals']) && is_array($invoice['totals'])) {
            $totals = $invoice['totals'];
            $net = $this->parseMoney($totals['net'] ?? 0.0, 'totals.net');
            $tax = $this->parseMoney($totals['tax'] ?? 0.0, 'totals.tax');
            $gross = isset($totals['gross'])
                ? $this->parseMoney($totals['gross'], 'totals.gross')
                : self::roundMoney($net + $tax, $this->rounding, $this->scale);

            return $this->moneyTriple($net, $tax, $gross);
        }

        if (array_key_exists('net', $invoice) || array_key_exists('tax', $invoice)) {
            $net = $this->parseMoney($invoice['net'] ?? 0.0, 'invoice.net');
            $tax = $this->parseMoney($invoice['tax'] ?? 0.0, 'invoice.tax');
            $gross = isset($invoice['gross'])
                ? $this->parseMoney($invoice['gross'], 'invoice.gross')
                : self::roundMoney($net + $tax, $this->rounding, $this->scale);

            return $this->moneyTriple($net, $tax, $gross);
        }

        if (!array_key_exists('amount', $invoice) && !array_key_exists('tax_amount', $invoice)) {
            throw new InvalidArgumentException('发票缺少金额字段：需要 totals / net+tax / amount+tax_amount');
        }
        $net = $this->parseMoney($invoice['amount'] ?? 0.0, 'invoice.amount');
        $tax = $this->parseMoney($invoice['tax_amount'] ?? 0.0, 'invoice.tax_amount');
        $gross = isset($invoice['gross'])
            ? $this->parseMoney($invoice['gross'], 'invoice.gross')
            : self::roundMoney($net + $tax, $this->rounding, $this->scale);

        return $this->moneyTriple($net, $tax, $gross);
    }

    /** 按策略四舍五入金额，默认保留 2 位。 */
    public static function roundMoney(float $value, string $mode = self::ROUND_HALF_UP, int $scale = 2): float
    {
        if (!is_finite($value)) {
            throw new InvalidArgumentException('金额必须为有限数');
        }
        $scale = self::normalizeScale($scale);
        self::assertRoundingMode($mode);
        $factor = 10 ** $scale;

        $rounded = match ($mode) {
            self::ROUND_HALF_UP => round($value, $scale, PHP_ROUND_HALF_UP),
            self::ROUND_HALF_EVEN => round($value, $scale, PHP_ROUND_HALF_EVEN),
            self::ROUND_UP => ($value < 0 ? -1.0 : 1.0) * ceil(abs($value) * $factor - 1e-9) / $factor,
            self::ROUND_DOWN => ($value < 0 ? -1.0 : 1.0) * floor(abs($value) * $factor + 1e-9) / $factor,
            default => throw new InvalidArgumentException('未知舍入模式：' . $mode),
        };

        return $rounded == 0.0 ? 0.0 : (float) $rounded;
    }

    // ==================================================================
    // 内部实现
    // ==================================================================

    /**
     * @param array<string,mixed> $line
     * @return array{net_before:float,gross_before:float,tax_override:?float,line_discount:float,
     *   tax_rate:float,tax_inclusive:bool,qty:float,unit_price:float,line_id:string,sku:string,name:string}
     */
    private function computeLineBase(array $line, int $lineNo, ?float $defaultRate): array
    {
        $field = 'lines[' . $lineNo . ']';
        $rateSource = $line['tax_rate'] ?? $line['rate'] ?? $defaultRate;
        if ($rateSource === null) {
            throw new InvalidArgumentException($field . ' 缺少 tax_rate（也可在文档级提供 default_tax_rate）');
        }
        $rate = $this->parseRate($rateSource, $field . '.tax_rate');

        $taxInclusive = (bool) ($line['tax_inclusive'] ?? $line['inclusive'] ?? false);
        $taxOverride = null;
        $qty = 1.0;
        $unitPrice = 0.0;

        if (array_key_exists('net', $line) && $line['net'] !== null) {
            if ($taxInclusive) {
                throw new InvalidArgumentException($field . ' 不能同时指定 net 与 tax_inclusive');
            }
            $netRaw = $this->parseMoney($line['net'], $field . '.net');
            if ($netRaw < 0.0) {
                throw new InvalidArgumentException($field . '.net 必须为非负数；红字发票由 kind=red 统一取负');
            }
            $netBefore = self::roundMoney($netRaw, $this->rounding, $this->scale);
            if (array_key_exists('qty', $line)) {
                $qty = $this->parsePositive($line['qty'], $field . '.qty');
            }
            if (array_key_exists('unit_price', $line) || array_key_exists('price', $line)) {
                $unitPrice = $this->parseMoney(
                    $line['unit_price'] ?? $line['price'],
                    $field . '.unit_price',
                    false
                );
            } else {
                $unitPrice = $qty > 0.0
                    ? self::roundMoney($netBefore / $qty, $this->rounding, $this->scale)
                    : $netBefore;
            }
            if (array_key_exists('tax', $line) && $line['tax'] !== null) {
                $taxOverride = self::roundMoney(
                    $this->parseMoney($line['tax'], $field . '.tax'),
                    $this->rounding,
                    $this->scale
                );
                if ($taxOverride < 0.0) {
                    throw new InvalidArgumentException($field . '.tax 必须为非负数；红字发票由 kind=red 统一取负');
                }
                $grossBefore = self::roundMoney($netBefore + $taxOverride, $this->rounding, $this->scale);
            } else {
                $grossBefore = self::roundMoney(
                    $netBefore + self::roundMoney($netBefore * $rate, $this->rounding, $this->scale),
                    $this->rounding,
                    $this->scale
                );
            }
        } else {
            $qty = $this->parsePositive($line['qty'] ?? 1, $field . '.qty');
            $unitPrice = $this->parseMoney(
                $line['unit_price'] ?? $line['price'] ?? null,
                $field . '.unit_price',
                false
            );
            if ($taxInclusive) {
                $grossBefore = self::roundMoney($qty * $unitPrice, $this->rounding, $this->scale);
                $netBefore = self::roundMoney($grossBefore / (1.0 + $rate), $this->rounding, $this->scale);
            } else {
                $netBefore = self::roundMoney($qty * $unitPrice, $this->rounding, $this->scale);
                $grossBefore = self::roundMoney(
                    $netBefore + self::roundMoney($netBefore * $rate, $this->rounding, $this->scale),
                    $this->rounding,
                    $this->scale
                );
            }
        }

        $hasAmountDiscount = isset($line['discount']) && $line['discount'] !== null;
        $hasRateDiscount = isset($line['discount_rate']) && $line['discount_rate'] !== null;
        if ($hasAmountDiscount && $hasRateDiscount) {
            throw new InvalidArgumentException($field . ' 的 discount 与 discount_rate 只能二选一');
        }
        $lineDiscount = 0.0;
        if ($hasAmountDiscount) {
            $lineDiscount = $this->parseMoney($line['discount'], $field . '.discount', false);
        } elseif ($hasRateDiscount) {
            $discountRate = $this->parseRate($line['discount_rate'], $field . '.discount_rate');
            $lineDiscount = self::roundMoney($netBefore * $discountRate, $this->rounding, $this->scale);
        }
        if ($taxOverride !== null && $lineDiscount > self::EPSILON) {
            throw new InvalidArgumentException($field . ' 指定 tax 精确税额时不能再叠加折扣');
        }
        if ($lineDiscount - $netBefore > self::EPSILON) {
            throw new InvalidArgumentException($field . ' 行折扣不能超过未税金额');
        }

        return [
            'net_before' => $netBefore,
            'gross_before' => $grossBefore,
            'tax_override' => $taxOverride,
            'line_discount' => self::roundMoney($lineDiscount, $this->rounding, $this->scale),
            'tax_rate' => $rate,
            'tax_inclusive' => $taxInclusive,
            'qty' => $qty,
            'unit_price' => $unitPrice,
            'line_id' => trim((string) ($line['line_id'] ?? $line['id'] ?? '')),
            'sku' => trim((string) ($line['sku'] ?? '')),
            'name' => trim((string) ($line['name'] ?? $line['title'] ?? '')),
        ];
    }

    /**
     * @return array{0:list<array<string,mixed>>,1:float,2:float,3:bool}
     */
    private function buildCharges(array $input, ?float $defaultRate): array
    {
        $chargeInputs = [];
        if (isset($input['charges'])) {
            foreach (self::rows($input['charges']) as $row) {
                $chargeInputs[] = $row;
            }
        }
        if (array_key_exists('freight', $input) || array_key_exists('freight_net', $input)) {
            $freight = $input['freight'] ?? $input['freight_net'];
            if (is_array($freight)) {
                $chargeInputs[] = [
                    'type' => 'freight',
                    'name' => $freight['name'] ?? '运费',
                    'net' => $freight['net'] ?? $freight['amount'] ?? 0.0,
                    'tax_rate' => $freight['tax_rate'] ?? ($input['freight_tax_rate'] ?? 0.0),
                ];
            } else {
                $chargeInputs[] = [
                    'type' => 'freight',
                    'name' => '运费',
                    'net' => $freight,
                    'tax_rate' => $input['freight_tax_rate'] ?? 0.0,
                ];
            }
        }

        $charges = [];
        $chargeNet = 0.0;
        $chargeTax = 0.0;
        $zeroRateCharge = false;
        $index = 0;
        foreach ($chargeInputs as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException('charges 行必须是数组');
            }
            $index++;
            $net = $this->parseMoney(
                $row['net'] ?? $row['amount'] ?? 0.0,
                'charges[' . $index . '].net',
                false
            );
            $rateSource = $row['tax_rate'] ?? $defaultRate ?? 0.0;
            $rate = $this->parseRate($rateSource, 'charges[' . $index . '].tax_rate');
            $tax = self::roundMoney($net * $rate, $this->rounding, $this->scale);
            $gross = self::roundMoney($net + $tax, $this->rounding, $this->scale);
            if ($rate <= self::EPSILON && $net > self::EPSILON) {
                $zeroRateCharge = true;
            }
            $charges[] = [
                'charge_no' => $index,
                'type' => trim((string) ($row['type'] ?? 'freight')),
                'name' => trim((string) ($row['name'] ?? '运费')),
                'net' => $net,
                'tax_rate' => $rate,
                'tax' => $tax,
                'gross' => $gross,
            ];
            $chargeNet = self::roundMoney($chargeNet + $net, $this->rounding, $this->scale);
            $chargeTax = self::roundMoney($chargeTax + $tax, $this->rounding, $this->scale);
        }

        return [$charges, $chargeNet, $chargeTax, $zeroRateCharge];
    }

    /**
     * @param list<array<string,mixed>> $lines
     * @param list<array<string,mixed>> $charges
     * @return list<array{tax_rate:float,net:float,tax:float,gross:float,line_count:int,charge_count:int}>
     */
    private function groupByRate(array $lines, array $charges): array
    {
        $buckets = [];
        foreach ($lines as $line) {
            $key = self::rateKey((float) $line['tax_rate']);
            if (!isset($buckets[$key])) {
                $buckets[$key] = [
                    'tax_rate' => (float) $line['tax_rate'],
                    'net' => 0.0,
                    'tax' => 0.0,
                    'gross' => 0.0,
                    'line_count' => 0,
                    'charge_count' => 0,
                ];
            }
            $buckets[$key]['net'] = self::roundMoney(
                $buckets[$key]['net'] + (float) $line['net'],
                $this->rounding,
                $this->scale
            );
            $buckets[$key]['tax'] = self::roundMoney(
                $buckets[$key]['tax'] + (float) $line['tax'],
                $this->rounding,
                $this->scale
            );
            $buckets[$key]['line_count']++;
        }
        foreach ($charges as $charge) {
            $key = self::rateKey((float) $charge['tax_rate']);
            if (!isset($buckets[$key])) {
                $buckets[$key] = [
                    'tax_rate' => (float) $charge['tax_rate'],
                    'net' => 0.0,
                    'tax' => 0.0,
                    'gross' => 0.0,
                    'line_count' => 0,
                    'charge_count' => 0,
                ];
            }
            $buckets[$key]['net'] = self::roundMoney(
                $buckets[$key]['net'] + (float) $charge['net'],
                $this->rounding,
                $this->scale
            );
            $buckets[$key]['tax'] = self::roundMoney(
                $buckets[$key]['tax'] + (float) $charge['tax'],
                $this->rounding,
                $this->scale
            );
            $buckets[$key]['charge_count']++;
        }

        $result = [];
        foreach ($buckets as $bucket) {
            $bucket['gross'] = self::roundMoney($bucket['net'] + $bucket['tax'], $this->rounding, $this->scale);
            $result[] = $bucket;
        }
        usort($result, static fn (array $left, array $right): int => $right['tax_rate'] <=> $left['tax_rate']);

        return $result;
    }

    /**
     * 按权重分摊折扣金额，末项吸收四舍五入差额。
     *
     * @param list<float> $weights
     * @return list<float>
     */
    private function allocateDiscount(float $total, array $weights): array
    {
        $count = count($weights);
        $allocation = array_fill(0, $count, 0.0);
        if ($count === 0 || $total <= self::EPSILON) {
            return $allocation;
        }
        $sum = array_sum($weights);
        if ($sum <= self::EPSILON) {
            throw new InvalidArgumentException('无法在 0 未税金额上分摊折扣');
        }
        if ($total - $sum > self::EPSILON) {
            throw new InvalidArgumentException('文档级折扣不能超过可折扣未税金额合计');
        }

        $cumulativeWeight = 0.0;
        $allocated = 0.0;
        for ($i = 0; $i < $count; $i++) {
            $cumulativeWeight += $weights[$i];
            $target = self::roundMoney($total * $cumulativeWeight / $sum, $this->rounding, $this->scale);
            $slice = self::roundMoney($target - $allocated, $this->rounding, $this->scale);
            if ($slice < 0.0) {
                $slice = 0.0;
            }
            $allocation[$i] = $slice;
            $allocated = self::roundMoney($allocated + $slice, $this->rounding, $this->scale);
        }

        $difference = self::roundMoney($total - $allocated, $this->rounding, $this->scale);
        if (abs($difference) > self::EPSILON) {
            $allocation[$count - 1] = self::roundMoney(
                $allocation[$count - 1] + $difference,
                $this->rounding,
                $this->scale
            );
        }

        return $allocation;
    }

    /**
     * @param list<array<string,mixed>> $baseLines
     */
    private function sumBaseNet(array $baseLines): float
    {
        $sum = 0.0;
        foreach ($baseLines as $base) {
            $sum = self::roundMoney($sum + $base['net_before'], $this->rounding, $this->scale);
        }

        return $sum;
    }

    /** @param list<array<string,mixed>> $lines */
    private function countInclusiveLines(array $lines): int
    {
        $count = 0;
        foreach ($lines as $line) {
            if (($line['tax_inclusive'] ?? false) === true) {
                $count++;
            }
        }

        return $count;
    }

    /** 红字发票：把所有金额字段与数量统一取负，保持“原值 - 折扣 = 净额”关系。 */
    private function negateDocument(array $document): array
    {
        $lineMoneyKeys = [
            'gross_net_before', 'line_discount', 'doc_discount', 'discount', 'net', 'tax', 'gross',
        ];
        foreach ($document['lines'] as &$line) {
            foreach ($lineMoneyKeys as $key) {
                if (array_key_exists($key, $line)) {
                    $line[$key] = $this->negate($line[$key]);
                }
            }
            if (array_key_exists('qty', $line)) {
                $line['qty'] = $this->negate($line['qty']);
            }
        }
        unset($line);

        foreach ($document['charges'] as &$charge) {
            foreach (['net', 'tax', 'gross'] as $key) {
                if (array_key_exists($key, $charge)) {
                    $charge[$key] = $this->negate($charge[$key]);
                }
            }
        }
        unset($charge);

        foreach ($document['by_rate'] as &$bucket) {
            foreach (['net', 'tax', 'gross'] as $key) {
                if (array_key_exists($key, $bucket)) {
                    $bucket[$key] = $this->negate($bucket[$key]);
                }
            }
        }
        unset($bucket);

        $totalMoneyKeys = [
            'gross_net_before', 'discount', 'goods_net', 'goods_tax', 'goods_gross',
            'charge_net', 'charge_tax', 'charge_gross', 'net', 'tax', 'gross',
        ];
        foreach ($totalMoneyKeys as $key) {
            if (array_key_exists($key, $document['totals'])) {
                $document['totals'][$key] = $this->negate($document['totals'][$key]);
            }
        }

        return $document;
    }

    private function negate(float|int $value): float
    {
        return self::roundMoney(-(float) $value, $this->rounding, $this->scale);
    }

    /**
     * @return array{allowed:bool,code:string,message:string}
     */
    private function canIssue(string $status): array
    {
        if ($status === self::STATUS_PENDING) {
            return $this->decision(true, self::CODE_OK, '待开具发票可以开具');
        }
        if ($status === self::STATUS_ISSUED) {
            return $this->decision(false, self::CODE_ALREADY_ISSUED, '发票已开具，不能重复开具');
        }
        if ($status === self::STATUS_VOID) {
            return $this->decision(false, self::CODE_VOID_CANNOT_ISSUE, '已作废发票不能开具');
        }

        return $this->decision(false, self::CODE_RED_CANNOT_ISSUE, '红字发票不能作为蓝字发票开具');
    }

    /**
     * @return array{allowed:bool,code:string,message:string}
     */
    private function canVoid(string $status, string $kind, array $context): array
    {
        if ($status === self::STATUS_PENDING) {
            return $this->decision(true, self::CODE_OK, '未开具的发票申请可以作废');
        }
        if ($status === self::STATUS_ISSUED) {
            if ($kind === self::KIND_RED) {
                return $this->decision(false, self::CODE_RED_CANNOT_VOID, '红字发票不能作废，应通过后续红冲处理');
            }
            $samePeriod = (bool) ($context['same_period'] ?? false);
            if ($samePeriod) {
                return $this->decision(true, self::CODE_OK, '当月开具且未认证的发票可以作废');
            }

            return $this->decision(
                false,
                self::CODE_VOID_CROSS_PERIOD,
                '跨月或已认证发票不能作废，应开具红字发票'
            );
        }
        if ($status === self::STATUS_RED) {
            return $this->decision(false, self::CODE_RED_CANNOT_VOID, '已红冲发票或红字发票不能作废');
        }

        return $this->decision(false, self::CODE_ALREADY_VOID, '发票已作废');
    }

    /**
     * @return array{allowed:bool,code:string,message:string}
     */
    private function canRed(string $status, string $kind): array
    {
        if ($kind === self::KIND_RED) {
            return $this->decision(false, self::CODE_RED_CANNOT_RED, '红字发票不能再红冲');
        }
        if ($status === self::STATUS_PENDING) {
            return $this->decision(false, self::CODE_PENDING_CANNOT_RED, '待开具发票不能红冲，应先开具或直接作废');
        }
        if ($status === self::STATUS_VOID) {
            return $this->decision(false, self::CODE_VOID_CANNOT_RED, '已作废发票不能红冲');
        }
        if ($status === self::STATUS_RED) {
            return $this->decision(false, self::CODE_RED_ALREADY_FULL, '发票已全额红冲，不能再次红冲');
        }

        return $this->decision(true, self::CODE_OK, '已开具蓝字发票可以开具红字发票');
    }

    /**
     * @return array{allowed:bool,code:string,message:string}
     */
    private function decision(bool $allowed, string $code, string $message): array
    {
        return ['allowed' => $allowed, 'code' => $code, 'message' => $message];
    }

    /**
     * @return array{code:string,field:string,severity:string,message:string}
     */
    private function notice(string $code, string $field, string $severity, string $message): array
    {
        return ['code' => $code, 'field' => $field, 'severity' => $severity, 'message' => $message];
    }

    /**
     * @param array<string,mixed> $refs
     * @return array{code:string,severity:string,invoice_id:?string,invoice_no:?string,
     *   order_id:?string,settlement_id:?string,amount:float,message:string}
     */
    private function finding(
        string $code,
        string $severity,
        string $message,
        array $refs = [],
        float $amount = 0.0
    ): array {
        return [
            'code' => $code,
            'severity' => $severity,
            'invoice_id' => isset($refs['invoice_id']) && $refs['invoice_id'] !== null && $refs['invoice_id'] !== ''
                ? (string) $refs['invoice_id']
                : null,
            'invoice_no' => isset($refs['invoice_no']) && $refs['invoice_no'] !== null && $refs['invoice_no'] !== ''
                ? (string) $refs['invoice_no']
                : null,
            'order_id' => isset($refs['order_id']) && $refs['order_id'] !== null && $refs['order_id'] !== ''
                ? (string) $refs['order_id']
                : null,
            'settlement_id' => isset($refs['settlement_id']) && $refs['settlement_id'] !== null && $refs['settlement_id'] !== ''
                ? (string) $refs['settlement_id']
                : null,
            'amount' => self::roundMoney($amount, $this->rounding, $this->scale),
            'message' => $message,
        ];
    }

    /**
     * @param list<array<string,mixed>> $findings
     * @param array<string,true> $seen
     */
    private function pushFinding(array &$findings, array &$seen, array $finding): void
    {
        $key = $finding['code'] . '|' . ($finding['invoice_id'] ?? '') . '|'
            . ($finding['order_id'] ?? '') . '|' . ($finding['settlement_id'] ?? '');
        if (isset($seen[$key])) {
            return;
        }
        $seen[$key] = true;
        $findings[] = $finding;
    }

    /**
     * @return array<string,mixed>
     */
    private function normalizeInvoiceForMatch(array $row, int $rowIndex): array
    {
        $status = $this->invoiceStatus($row);
        $kind = $this->invoiceKind($row);
        $isRed = $this->invoiceIsRed($row);

        $direction = strtolower(trim((string) ($row['direction'] ?? '')));
        $amounts = $this->invoiceAmounts($row);
        $signNormalized = false;
        if ($isRed && $amounts['gross'] > 0.0) {
            $amounts = [
                'net' => -abs($amounts['net']),
                'tax' => -abs($amounts['tax']),
                'gross' => -(abs($amounts['net']) + abs($amounts['tax'])),
            ];
            $signNormalized = true;
        }

        $invoiceNo = trim((string) ($row['invoice_no'] ?? ''));
        $invoiceId = trim((string) ($row['invoice_id'] ?? $row['id'] ?? ''));
        if ($invoiceId === '') {
            $invoiceId = $invoiceNo !== '' ? $invoiceNo : 'row-' . $rowIndex;
        }

        $taxRate = null;
        if (isset($row['tax_rate']) && is_numeric($row['tax_rate'])) {
            $taxRate = $this->parseRate($row['tax_rate'], 'tax_rate');
        }

        return [
            'index' => $rowIndex,
            'invoice_id' => $invoiceId,
            'invoice_no' => $invoiceNo,
            'order_id' => trim((string) ($row['order_id'] ?? '')),
            'settlement_id' => trim((string) ($row['settlement_id'] ?? '')),
            'original_invoice_id' => trim((string) (
                $row['original_invoice_id'] ?? $row['red_of'] ?? ''
            )),
            'direction' => $direction,
            'status' => $status,
            'kind' => $kind,
            'is_red' => $isRed,
            'currency' => strtoupper(trim((string) ($row['currency'] ?? ''))),
            'tax_rate' => $taxRate,
            'net' => self::roundMoney($amounts['net'], $this->rounding, $this->scale),
            'tax' => self::roundMoney($amounts['tax'], $this->rounding, $this->scale),
            'gross' => self::roundMoney($amounts['gross'], $this->rounding, $this->scale),
            'sign_normalized' => $signNormalized,
        ];
    }

    /**
     * @return array<string,array{order_id:string,total:float,status:string,currency:string}>
     */
    private function indexOrders(mixed $orders): array
    {
        $index = [];
        foreach (self::rows($orders) as $row) {
            $id = trim((string) ($row['order_id'] ?? $row['id'] ?? ''));
            if ($id === '') {
                throw new InvalidArgumentException('orders 行缺少 order_id');
            }
            $index[$id] = [
                'order_id' => $id,
                'total' => self::roundMoney(
                    $this->parseMoney($row['total'] ?? $row['total_amount'] ?? 0.0, 'orders[' . $id . '].total'),
                    $this->rounding,
                    $this->scale
                ),
                'status' => strtolower(trim((string) ($row['status'] ?? ''))),
                'currency' => strtoupper(trim((string) ($row['currency'] ?? 'CNY'))),
            ];
        }

        return $index;
    }

    /**
     * @return array<string,array{settlement_id:string,order_id:string,gross_amount:float,
     *   net_amount:float,status:string,currency:string}>
     */
    private function indexSettlements(mixed $settlements): array
    {
        $index = [];
        foreach (self::rows($settlements) as $row) {
            $id = trim((string) ($row['settlement_id'] ?? $row['settlement_no'] ?? $row['id'] ?? ''));
            if ($id === '') {
                throw new InvalidArgumentException('settlements 行缺少 settlement_id');
            }
            $gross = $this->parseMoney(
                $row['gross_amount'] ?? $row['gross'] ?? 0.0,
                'settlements[' . $id . '].gross_amount'
            );
            $net = $row['net_amount'] ?? $row['net'] ?? null;
            $index[$id] = [
                'settlement_id' => $id,
                'order_id' => trim((string) ($row['order_id'] ?? '')),
                'gross_amount' => self::roundMoney($gross, $this->rounding, $this->scale),
                'net_amount' => self::roundMoney(
                    $net === null ? $gross : $this->parseMoney($net, 'settlements[' . $id . '].net_amount'),
                    $this->rounding,
                    $this->scale
                ),
                'status' => strtolower(trim((string) ($row['status'] ?? ''))),
                'currency' => strtoupper(trim((string) ($row['currency'] ?? 'CNY'))),
            ];
        }

        return $index;
    }

    private function invoiceStatus(array $invoice): string
    {
        return strtolower(trim((string) ($invoice['status'] ?? self::STATUS_ISSUED)));
    }

    private function invoiceKind(array $invoice): string
    {
        $kind = strtolower(trim((string) ($invoice['kind'] ?? '')));
        if ($kind === '') {
            $kind = $this->invoiceStatus($invoice) === self::STATUS_RED
                ? self::KIND_RED
                : self::KIND_BLUE;
        }

        return $kind;
    }

    private function invoiceIsRed(array $invoice): bool
    {
        return $this->invoiceKind($invoice) === self::KIND_RED
            || $this->invoiceStatus($invoice) === self::STATUS_RED;
    }

    /**
     * @return list<array{tax_rate:float,net:float,tax:float}>
     */
    private function invoiceRateParts(array $invoice): array
    {
        if (isset($invoice['by_rate']) && is_array($invoice['by_rate']) && $invoice['by_rate'] !== []) {
            $parts = [];
            foreach ($invoice['by_rate'] as $bucket) {
                if (!is_array($bucket)) {
                    continue;
                }
                $parts[] = [
                    'tax_rate' => $this->parseRate($bucket['tax_rate'] ?? 0.0, 'by_rate.tax_rate'),
                    'net' => $this->parseMoney($bucket['net'] ?? 0.0, 'by_rate.net'),
                    'tax' => $this->parseMoney($bucket['tax'] ?? 0.0, 'by_rate.tax'),
                ];
            }
            if ($parts !== []) {
                return $parts;
            }
        }

        $amounts = $this->invoiceAmounts($invoice);
        $rate = $this->resolveInvoiceRate($invoice, $amounts['net'], $amounts['tax']);

        return [['tax_rate' => $rate, 'net' => $amounts['net'], 'tax' => $amounts['tax']]];
    }

    private function resolveInvoiceRate(array $invoice, float $net, float $tax): float
    {
        if (isset($invoice['tax_rate']) && is_numeric($invoice['tax_rate'])) {
            return $this->parseRate($invoice['tax_rate'], 'tax_rate');
        }
        $single = $this->singleRate($invoice);
        if ($single !== null) {
            return $single;
        }
        if (abs($net) > self::EPSILON) {
            $implied = $tax / $net;
            if ($implied >= 0.0 && $implied <= 1.0) {
                return round($implied, 6);
            }
        }

        return 0.0;
    }

    /** 单税率识别：优先 tax_rate，其次唯一 by_rate/行税率，最后按税额/未税推导。 */
    private function singleRate(array $invoice): ?float
    {
        if (isset($invoice['tax_rate']) && is_numeric($invoice['tax_rate'])) {
            return $this->parseRate($invoice['tax_rate'], 'tax_rate');
        }

        $rates = [];
        if (isset($invoice['by_rate']) && is_array($invoice['by_rate'])) {
            foreach ($invoice['by_rate'] as $bucket) {
                if (is_array($bucket) && isset($bucket['tax_rate']) && is_numeric($bucket['tax_rate'])) {
                    $rates[] = round((float) $bucket['tax_rate'], 6);
                }
            }
        }
        if ($rates === [] && isset($invoice['lines']) && is_array($invoice['lines'])) {
            foreach ($invoice['lines'] as $line) {
                if (is_array($line) && isset($line['tax_rate']) && is_numeric($line['tax_rate'])) {
                    $rates[] = round((float) $line['tax_rate'], 6);
                }
            }
        }
        $rates = array_values(array_unique($rates));
        if (count($rates) === 1) {
            return $this->parseRate($rates[0], 'tax_rate');
        }
        if (count($rates) > 1) {
            return null;
        }

        $amounts = $this->invoiceAmounts($invoice);
        if (abs($amounts['net']) > self::EPSILON) {
            $implied = $amounts['tax'] / $amounts['net'];
            if ($implied >= 0.0 && $implied <= 1.0) {
                return round($implied, 6);
            }
        }

        return null;
    }

    private function hasLineStructure(array $original): bool
    {
        return (isset($original['lines']) && is_array($original['lines']) && $original['lines'] !== [])
            || (isset($original['charges']) && is_array($original['charges']) && $original['charges'] !== []);
    }

    /**
     * 全额红冲：从原票明细还原“正数”红冲行（buildInvoice 会统一取负）。
     *
     * @return list<array<string,mixed>>
     */
    private function redoLinesFromOriginal(array $original): array
    {
        $lines = [];
        foreach (self::rows($original['lines'] ?? []) as $line) {
            $rate = isset($line['tax_rate']) && is_numeric($line['tax_rate'])
                ? $this->parseRate($line['tax_rate'], 'line.tax_rate')
                : 0.0;
            $entry = [
                'name' => trim((string) ($line['name'] ?? '')),
                'line_id' => trim((string) ($line['line_id'] ?? '')),
                'sku' => trim((string) ($line['sku'] ?? '')),
                'tax_rate' => $rate,
                'net' => abs($this->parseMoney($line['net'] ?? 0.0, 'line.net')),
                'tax' => abs($this->parseMoney($line['tax'] ?? 0.0, 'line.tax')),
            ];
            if (isset($line['qty']) && is_numeric($line['qty'])) {
                $entry['qty'] = abs((float) $line['qty']);
            }
            if (isset($line['unit_price']) && is_numeric($line['unit_price'])) {
                $entry['unit_price'] = abs((float) $line['unit_price']);
            }
            $lines[] = $entry;
        }

        if ($lines === []) {
            $amounts = $this->invoiceAmounts($original);
            $rate = $this->singleRate($original) ?? 0.0;
            $lines[] = [
                'name' => '红字冲销',
                'tax_rate' => $rate,
                'net' => abs($amounts['net']),
                'tax' => abs($amounts['tax']),
            ];
        }

        return $lines;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function redoChargesFromOriginal(array $original): array
    {
        $charges = [];
        foreach (self::rows($original['charges'] ?? []) as $charge) {
            $charges[] = [
                'type' => trim((string) ($charge['type'] ?? 'freight')),
                'name' => trim((string) ($charge['name'] ?? '运费')),
                'net' => abs($this->parseMoney($charge['net'] ?? 0.0, 'charge.net')),
                'tax_rate' => isset($charge['tax_rate']) && is_numeric($charge['tax_rate'])
                    ? $this->parseRate($charge['tax_rate'], 'charge.tax_rate')
                    : 0.0,
            ];
        }

        return $charges;
    }

    /**
     * @return array{ok:bool,code:string,message:string,invoice:null,original:array<string,mixed>,
     *   red_gross:float,remaining_before:float,remaining_after:float,
     *   errors:list<array{code:string,message:string}>}
     */
    private function redRejection(
        string $code,
        string $message,
        array $original,
        float $remaining = 0.0
    ): array {
        $remaining = self::roundMoney($remaining, $this->rounding, $this->scale);

        return [
            'ok' => false,
            'code' => $code,
            'message' => $message,
            'invoice' => null,
            'original' => $original,
            'red_gross' => 0.0,
            'remaining_before' => $remaining,
            'remaining_after' => $remaining,
            'errors' => [['code' => $code, 'message' => $message]],
        ];
    }

    /**
     * @return array{net:float,tax:float,gross:float}
     */
    private function moneyTriple(float $net, float $tax, float $gross): array
    {
        return [
            'net' => self::roundMoney($net, $this->rounding, $this->scale),
            'tax' => self::roundMoney($tax, $this->rounding, $this->scale),
            'gross' => self::roundMoney($gross, $this->rounding, $this->scale),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function party(array $input, string $key): array
    {
        $party = $input[$key] ?? null;
        if (is_array($party)) {
            return [
                'name' => trim((string) ($party['name'] ?? $party['title'] ?? '')),
                'tax_no' => trim((string) ($party['tax_no'] ?? $party['tax_id'] ?? '')),
                'address' => trim((string) ($party['address'] ?? '')),
            ];
        }

        return [
            'name' => trim((string) ($input[$key . '_name'] ?? '')),
            'tax_no' => trim((string) ($input[$key . '_tax_no'] ?? '')),
            'address' => '',
        ];
    }

    private function parseDirection(mixed $value): string
    {
        $direction = strtolower(trim((string) $value));
        if (!in_array($direction, [self::DIRECTION_OUTPUT, self::DIRECTION_INPUT], true)) {
            throw new InvalidArgumentException('发票方向必须是 output（销项）或 input（进项），当前：'
                . ($direction === '' ? '(空)' : $direction));
        }

        return $direction;
    }

    private function parseMoney(mixed $value, string $field, bool $allowNegative = true): float
    {
        if (is_int($value) || is_float($value)) {
            $number = (float) $value;
        } elseif (is_string($value) && is_numeric(trim($value))) {
            $number = (float) trim($value);
        } else {
            throw new InvalidArgumentException($field . ' 必须为数字');
        }
        if (!is_finite($number)) {
            throw new InvalidArgumentException($field . ' 必须为有限数字');
        }
        if (!$allowNegative && $number < 0.0) {
            throw new InvalidArgumentException($field . ' 不能为负数');
        }

        return $number;
    }

    private function parsePositive(mixed $value, string $field): float
    {
        $number = $this->parseMoney($value, $field);
        if ($number <= 0.0) {
            throw new InvalidArgumentException($field . ' 必须大于 0');
        }

        return $number;
    }

    private function parseRate(mixed $value, string $field = 'tax_rate'): float
    {
        $rate = $this->parseMoney($value, $field, false);
        if ($rate > 1.0 + 1e-12) {
            throw new InvalidArgumentException(
                $field . ' 必须使用小数表示（13% 写作 0.13），当前：' . $this->formatMoney($rate)
            );
        }
        if ($rate > 1.0) {
            return 1.0;
        }

        return $rate;
    }

    private function formatMoney(float $value): string
    {
        return number_format($value, $this->scale, '.', '');
    }

    /**
     * @return array{count:int,net:float,tax:float,gross:float,red_count:int,red_net:float,red_tax:float}
     */
    private function emptyDirectionBucket(): array
    {
        return [
            'count' => 0,
            'net' => 0.0,
            'tax' => 0.0,
            'gross' => 0.0,
            'red_count' => 0,
            'red_net' => 0.0,
            'red_tax' => 0.0,
        ];
    }

    private static function rateKey(float $rate): string
    {
        return number_format($rate, 4, '.', '');
    }

    /**
     * @return list<array<string,mixed>>
     */
    private static function rows(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $rows = [];
        foreach ($value as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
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
}

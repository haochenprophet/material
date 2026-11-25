<?php
declare(strict_types=1);

/**
 * 采购 RFQ 询价 / 报价校验 / 多供应商比价 / 授标领域引擎（RfqEngine）。
 *
 * 设计约束：
 * 1. 纯数组输入输出：不访问 PDO/MySQL、不执行任何 SQL/DDL、不读写文件、不调用外部
 *    供应商系统；落库、发函、审批流由调用方（Repository / 应用服务）负责；
 * 2. PHP 8.4 + declare(strict_types=1)，无 Composer 依赖；
 * 3. 输入契约错误（缺 project_id / deadline、日期非法、行号重复、单价非正数等）抛
 *    InvalidArgumentException；业务结论（供应商不合格、币种不符、MOQ 不足、交期超限、
 *    税率异常、未中标、拆单上限等）不抛异常，返回结构化结果 + reasons，便于直接展示
 *    给采购 / 审批人；
 * 4. 金额按 scale（默认 2 位小数）四舍五入，比较带 tolerance（默认 0.01），用于吸收
 *    DECIMAL 汇总 / 浮点误差；比率统一 round 到 4 位，评分 round 到 2 位；
 * 5. 不维护汇率：币种不一致直接判为无效报价，不做任何折算。
 *
 * 覆盖范围：
 * - RFQ 创建（项目、行、交期、目标价），供应商邀请与资格过滤；
 * - 报价截止（截止日、早截止、晚交报价）；
 * - 报价校验：供应商资格 / 币种 / MOQ / 交期 / 税率 / 数量 / 行完整性 / 金额一致性；
 * - 多供应商横向比价：行级价格、交期、账期、综合得分与排名；
 * - 授标：单供应商授标、按行拆单授标、未中标原因、报价状态建议；
 * - 输出结构化比较与授标建议。
 *
 * 与 sc_demand / sc_quote / sc_quote_line 的映射、采购流程边界、
 * 算法与原因码见 material/platform/docs/RFQ-SYSTEM.md。
 */
final class RfqEngine
{
    // ---------------------------------------------------------------- RFQ 状态

    public const RFQ_DRAFT = 'draft';
    public const RFQ_OPEN = 'open';
    public const RFQ_CLOSED = 'closed';
    public const RFQ_AWARDED = 'awarded';
    public const RFQ_CANCELLED = 'cancelled';

    // ---------------------------------------------------------------- 报价状态

    public const QUOTE_SUBMITTED = 'submitted';
    public const QUOTE_DRAFT = 'draft';
    public const QUOTE_ACCEPTED = 'accepted';
    public const QUOTE_REJECTED = 'rejected';
    public const QUOTE_EXPIRED = 'expired';

    // ---------------------------------------------------------------- 授标模式

    public const MODE_AUTO = 'auto';
    public const MODE_SINGLE = 'single';
    public const MODE_SPLIT = 'split';
    public const MODE_NONE = 'none';
    public const MODE_PARTIAL = 'partial';

    // ---------------------------------------------------------------- 严重级

    public const SEVERITY_INFO = 'info';
    public const SEVERITY_WARNING = 'warning';
    public const SEVERITY_ERROR = 'error';

    // ---------------------------------------------------------------- 原因码（RFQ 文档级）

    public const CODE_NO_LINES = 'RFQ_NO_LINES';
    public const CODE_DEADLINE_PASSED = 'RFQ_DEADLINE_PASSED';
    public const CODE_NO_DEADLINE = 'RFQ_NO_DEADLINE';
    public const CODE_EARLY_CLOSE = 'RFQ_EARLY_CLOSE';
    public const CODE_EARLY_CLOSE_LOCKED = 'RFQ_EARLY_CLOSE_LOCKED';
    public const CODE_ALREADY_CLOSED = 'RFQ_ALREADY_CLOSED';
    public const CODE_CANCELLED = 'RFQ_CANCELLED';
    public const CODE_NOT_CLOSED = 'RFQ_NOT_CLOSED';

    // ---------------------------------------------------------------- 原因码（供应商）

    public const CODE_SUPPLIER_MISSING = 'RFQ_SUPPLIER_MISSING';
    public const CODE_SUPPLIER_DUPLICATE = 'RFQ_SUPPLIER_DUPLICATE';
    public const CODE_SUPPLIER_INACTIVE = 'RFQ_SUPPLIER_INACTIVE';
    public const CODE_SUPPLIER_BLACKLISTED = 'RFQ_SUPPLIER_BLACKLISTED';
    public const CODE_SUPPLIER_NOT_INVITED = 'RFQ_SUPPLIER_NOT_INVITED';

    // ---------------------------------------------------------------- 原因码（报价）

    public const CODE_CURRENCY_INVALID = 'RFQ_CURRENCY_INVALID';
    public const CODE_CURRENCY_MISMATCH = 'RFQ_CURRENCY_MISMATCH';
    public const CODE_QUOTE_STATUS_INVALID = 'RFQ_QUOTE_STATUS_INVALID';
    public const CODE_QUOTE_DRAFT_STATUS = 'RFQ_QUOTE_DRAFT';
    public const CODE_QUOTE_EXPIRED = 'RFQ_QUOTE_EXPIRED';
    public const CODE_QUOTE_LATE = 'RFQ_QUOTE_LATE';
    public const CODE_QUOTE_DUPLICATE = 'RFQ_QUOTE_DUPLICATE';
    public const CODE_LINE_MISSING = 'RFQ_LINE_MISSING';
    public const CODE_LINE_UNKNOWN = 'RFQ_LINE_UNKNOWN';
    public const CODE_LINE_DUPLICATE = 'RFQ_LINE_DUPLICATE';
    public const CODE_MOQ_VIOLATION = 'RFQ_MOQ_VIOLATION';
    public const CODE_MOQ_ROUNDED_UP = 'RFQ_MOQ_ROUNDED_UP';
    public const CODE_LEAD_TIME_INVALID = 'RFQ_LEAD_TIME_INVALID';
    public const CODE_LEAD_TIME_EXCEEDED = 'RFQ_LEAD_TIME_EXCEEDED';
    public const CODE_TAX_RATE_INVALID = 'RFQ_TAX_RATE_INVALID';
    public const CODE_TAX_RATE_DEFAULTED = 'RFQ_TAX_RATE_DEFAULTED';
    public const CODE_TAX_AMOUNT_MISMATCH = 'RFQ_TAX_AMOUNT_MISMATCH';
    public const CODE_TOTAL_MISMATCH = 'RFQ_TOTAL_MISMATCH';
    public const CODE_QTY_SHORT = 'RFQ_QTY_SHORT';
    public const CODE_PAYMENT_TERMS_INVALID = 'RFQ_PAYMENT_TERMS_INVALID';
    public const CODE_QUALITY_INVALID = 'RFQ_QUALITY_INVALID';

    // ---------------------------------------------------------------- 原因码（比价 / 授标）

    public const CODE_NO_ELIGIBLE_QUOTE = 'RFQ_NO_ELIGIBLE_QUOTE';
    public const CODE_SINGLE_SOURCE = 'RFQ_SINGLE_SOURCE';
    public const CODE_NO_COVERING_QUOTE = 'RFQ_NO_COVERING_QUOTE';
    public const CODE_AWARD_SINGLE = 'RFQ_AWARD_SINGLE';
    public const CODE_AWARD_SPLIT = 'RFQ_AWARD_SPLIT';
    public const CODE_AWARD_PARTIAL = 'RFQ_AWARD_PARTIAL';
    public const CODE_NO_AWARD = 'RFQ_NO_AWARD';
    public const CODE_SPLIT_NOT_WORTH = 'RFQ_SPLIT_NOT_WORTH';
    public const CODE_SPLIT_FALLBACK = 'RFQ_SPLIT_FALLBACK';
    public const CODE_NOT_SELECTED_SCORE = 'RFQ_NOT_SELECTED_SCORE';
    public const CODE_NOT_SELECTED_LINES = 'RFQ_NOT_SELECTED_LINES';
    public const CODE_NOT_SELECTED_CAP = 'RFQ_NOT_SELECTED_CAP';
    public const CODE_NOT_SELECTED_DISQUALIFIED = 'RFQ_NOT_SELECTED_DISQUALIFIED';

    // ---------------------------------------------------------------- 默认配置

    private const DEFAULT_OPTIONS = [
        'tolerance' => 0.01,
        'scale' => 2,
        'currency' => 'CNY',
        'as_of' => null,
        'max_lead_days' => 365,
        'default_tax_rate' => 0.13,
        'default_payment_days' => 0,
        'quote_quality_default' => 80.0,
        'max_suppliers' => 3,
        'min_split_savings' => 0.02,
        'moq_policy' => 'reject',
        'strict_lead_time' => true,
        'strict_totals' => true,
        'require_invitation' => true,
        'require_all_lines' => true,
        'reject_late' => true,
        'hard_supplier_cap' => true,
        'allow_partial_award' => false,
        'allow_partial_quantity' => false,
        'allow_early_close' => true,
        'award_mode' => self::MODE_AUTO,
        'weights' => [
            'price' => 0.55,
            'lead_time' => 0.20,
            'payment_terms' => 0.15,
            'quality' => 0.10,
        ],
    ];

    /** 严重级排序：error 最前。 */
    private const SEVERITY_RANK = [
        self::SEVERITY_ERROR => 0,
        self::SEVERITY_WARNING => 1,
        self::SEVERITY_INFO => 2,
    ];

    /** 视为「不具备报价资格」的供应商状态。 */
    private const SUPPLIER_INACTIVE_STATUSES = [
        'blacklisted' => true,
        'blocked' => true,
        'suspended' => true,
        'inactive' => true,
        'disabled' => true,
        'rejected' => true,
        'frozen' => true,
        'hold' => true,
        'offboarded' => true,
        'terminated' => true,
    ];

    /** RFQ 状态别名 → 规范状态。 */
    private const RFQ_STATUS_MAP = [
        'sent' => self::RFQ_OPEN,
        'issued' => self::RFQ_OPEN,
        'sourcing' => self::RFQ_OPEN,
        'opened' => self::RFQ_OPEN,
        'quoted' => self::RFQ_OPEN,
        'closed' => self::RFQ_CLOSED,
        'ended' => self::RFQ_CLOSED,
        'finished' => self::RFQ_CLOSED,
        'awarded' => self::RFQ_AWARDED,
        'cancelled' => self::RFQ_CANCELLED,
        'canceled' => self::RFQ_CANCELLED,
        'void' => self::RFQ_CANCELLED,
    ];

    private readonly array $options;

    private readonly float $tolerance;

    private readonly int $scale;

    /**
     * @param array<string, mixed> $options 默认阈值与评分权重（见 docs/RFQ-SYSTEM.md §7）
     */
    public function __construct(array $options = [])
    {
        $resolved = array_replace(self::DEFAULT_OPTIONS, $options);

        $tolerance = self::toFloat($resolved['tolerance'], 'options.tolerance');
        if ($tolerance < 0.0) {
            throw new InvalidArgumentException('options.tolerance 必须是非负数');
        }

        $scale = self::toInt($resolved['scale'], 'options.scale');
        if ($scale < 0 || $scale > 6) {
            throw new InvalidArgumentException('options.scale 必须在 0-6 之间');
        }

        $currency = strtoupper(self::text($resolved['currency']));
        if (preg_match('/^[A-Z]{3,8}$/', $currency) !== 1) {
            throw new InvalidArgumentException('options.currency 必须是 3-8 位字母币种代码');
        }
        $resolved['currency'] = $currency;

        if ($resolved['as_of'] !== null && trim(self::text($resolved['as_of'])) !== '') {
            self::parseDate($resolved['as_of'], 'options.as_of');
        }

        $maxLead = self::toInt($resolved['max_lead_days'], 'options.max_lead_days');
        if ($maxLead < 0 || $maxLead > 3650) {
            throw new InvalidArgumentException('options.max_lead_days 必须在 0-3650 之间');
        }
        $resolved['max_lead_days'] = $maxLead;

        $taxRate = self::toFloat($resolved['default_tax_rate'], 'options.default_tax_rate');
        if ($taxRate < 0.0 || $taxRate > 1.0) {
            throw new InvalidArgumentException('options.default_tax_rate 必须在 0-1 之间');
        }
        $resolved['default_tax_rate'] = $taxRate;

        $paymentDays = self::toInt($resolved['default_payment_days'], 'options.default_payment_days');
        if ($paymentDays < 0 || $paymentDays > 3650) {
            throw new InvalidArgumentException('options.default_payment_days 必须在 0-3650 之间');
        }
        $resolved['default_payment_days'] = $paymentDays;

        $quality = self::toFloat($resolved['quote_quality_default'], 'options.quote_quality_default');
        if ($quality < 0.0 || $quality > 100.0) {
            throw new InvalidArgumentException('options.quote_quality_default 必须在 0-100 之间');
        }
        $resolved['quote_quality_default'] = $quality;

        $maxSuppliers = self::toInt($resolved['max_suppliers'], 'options.max_suppliers');
        if ($maxSuppliers < 1 || $maxSuppliers > 50) {
            throw new InvalidArgumentException('options.max_suppliers 必须在 1-50 之间');
        }
        $resolved['max_suppliers'] = $maxSuppliers;

        $minSplit = self::toFloat($resolved['min_split_savings'], 'options.min_split_savings');
        if ($minSplit < 0.0 || $minSplit > 1.0) {
            throw new InvalidArgumentException('options.min_split_savings 必须在 0-1 之间');
        }
        $resolved['min_split_savings'] = $minSplit;

        $moqPolicy = strtolower(self::text($resolved['moq_policy']));
        if (!in_array($moqPolicy, ['reject', 'round_up'], true)) {
            throw new InvalidArgumentException('options.moq_policy 只支持 reject 或 round_up');
        }
        $resolved['moq_policy'] = $moqPolicy;

        $awardMode = strtolower(self::text($resolved['award_mode']));
        if (!in_array($awardMode, [self::MODE_AUTO, self::MODE_SINGLE, self::MODE_SPLIT], true)) {
            throw new InvalidArgumentException('options.award_mode 只支持 auto / single / split');
        }
        $resolved['award_mode'] = $awardMode;

        foreach ([
            'strict_lead_time',
            'strict_totals',
            'require_invitation',
            'require_all_lines',
            'reject_late',
            'hard_supplier_cap',
            'allow_partial_award',
            'allow_partial_quantity',
            'allow_early_close',
        ] as $key) {
            $resolved[$key] = self::toBool($resolved[$key]);
        }

        $resolved['weights'] = self::resolveWeights($resolved['weights']);

        $this->options = $resolved;
        $this->tolerance = $tolerance;
        $this->scale = $scale;
    }

    public function tolerance(): float
    {
        return $this->tolerance;
    }

    /**
     * @return array{price:float,lead_time:float,payment_terms:float,quality:float}
     */
    public function weights(): array
    {
        return $this->options['weights'];
    }

    // ================================================================ RFQ 创建

    /**
     * 创建 RFQ 文档（纯内存，不落库）。
     *
     * 输入：
     * - project_id（必填）：对应 sc_project.id；
     * - deadline（必填）：报价截止日，YYYY-MM-DD；
     * - lines（必填）：需求行，字段对齐 sc_demand（material_part / quantity / need_date）；
     * - suppliers（可选）：随单邀请的供应商，内部调用 inviteSuppliers；
     * - code / title / buyer / currency（可选）。
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $options as_of / currency / tolerance ...
     * @return array<string, mixed> RFQ 文档
     */
    public function createRfq(array $input, array $options = []): array
    {
        $resolved = $this->options($options);
        $asOf = $this->resolveAsOf($resolved, null);

        if (!array_key_exists('project_id', $input) || !self::hasValue($input['project_id'])) {
            throw new InvalidArgumentException('RFQ 缺少 project_id');
        }
        if (!array_key_exists('deadline', $input) || !self::hasValue($input['deadline'])) {
            throw new InvalidArgumentException('RFQ 缺少 deadline（报价截止日）');
        }

        $deadline = self::parseDate($input['deadline'], 'rfq.deadline');
        $lines = $this->normalizeRfqLines($input['lines'] ?? null);

        $currency = strtoupper(self::text($input['currency'] ?? $resolved['currency']));
        if (preg_match('/^[A-Z]{3,8}$/', $currency) !== 1) {
            throw new InvalidArgumentException('RFQ 币种必须是 3-8 位字母代码');
        }

        $code = self::text(self::firstValue($input, ['code', 'rfq_code', 'rfq_no']));
        if ($code === '') {
            $code = self::deriveRfqCode((string) self::text($input['project_id']), $deadline, $currency, $lines);
        }

        $reasons = [];
        if ($deadline < $asOf) {
            $reasons[] = self::reason(
                self::CODE_DEADLINE_PASSED,
                self::SEVERITY_WARNING,
                'deadline',
                '报价截止日 ' . $deadline->format('Y-m-d') . ' 早于创建日 ' . $asOf->format('Y-m-d') . '，RFQ 无法进入询价中'
            );
        }

        $estimated = 0.0;
        $estimatedComplete = true;
        foreach ($lines as $line) {
            if ($line['budget_amount'] === null) {
                $estimatedComplete = false;
                continue;
            }
            $estimated += (float) $line['budget_amount'];
        }

        $doc = [
            'code' => $code,
            'project_id' => self::text($input['project_id']),
            'title' => self::text(self::firstValue($input, ['title', 'name'])),
            'buyer' => self::text(self::firstValue($input, ['buyer', 'buyer_name', 'owner'])),
            'status' => self::RFQ_DRAFT,
            'currency' => $currency,
            'deadline' => $deadline->format('Y-m-d'),
            'as_of' => $asOf->format('Y-m-d'),
            'lines' => $lines,
            'line_count' => count($lines),
            'estimated_amount' => $this->money($estimated),
            'estimated_complete' => $estimatedComplete,
            'invited_suppliers' => [],
            'invitations' => [],
            'invited_count' => 0,
            'rejected_count' => 0,
            'closed_at' => null,
            'accepted_quote_codes' => [],
            'late_quote_codes' => [],
            'reasons' => $reasons,
            'summary' => self::summarize($reasons),
        ];

        $suppliers = $input['suppliers'] ?? null;
        if (is_array($suppliers) && $suppliers !== []) {
            $invited = $this->inviteSuppliers($doc, $suppliers, $options);
            $invited['reasons'] = self::sortReasons(array_merge($reasons, $invited['reasons']));
            $invited['summary'] = self::summarize($invited['reasons']);

            return $invited;
        }

        return $doc;
    }

    // ================================================================ 供应商邀请

    /**
     * 邀请供应商：过滤停用/黑名单供应商，去重，记录邀请明细。
     *
     * @param array<string, mixed> $rfq
     * @param list<array<string, mixed>> $suppliers
     * @param array<string, mixed> $options
     * @return array<string, mixed> 更新后的 RFQ 文档
     */
    public function inviteSuppliers(array $rfq, array $suppliers, array $options = []): array
    {
        $resolved = $this->options($options);
        $doc = $this->normalizeRfq($rfq, $resolved);
        $asOf = $this->resolveAsOf($resolved, $doc);

        $reasons = [];
        $invited = [];
        $invitations = [];
        $seen = [];

        foreach ($doc['invited_suppliers'] as $existing) {
            if (!is_array($existing)) {
                $code = self::text($existing);
                if ($code === '') {
                    continue;
                }
                $row = [
                    'supplier_id' => '',
                    'supplier_code' => $code,
                    'name' => '',
                    'status' => 'active',
                    'blacklisted' => false,
                    'eligible' => true,
                    'quality_score' => null,
                    'payment_days' => null,
                ];
            } else {
                $row = $existing + [
                    'supplier_id' => '',
                    'supplier_code' => '',
                    'name' => '',
                    'status' => 'active',
                    'blacklisted' => false,
                    'eligible' => true,
                    'quality_score' => null,
                    'payment_days' => null,
                ];
                $code = $row['supplier_code'] !== '' ? (string) $row['supplier_code'] : (string) $row['name'];
                if ($code === '') {
                    continue;
                }
            }
            $invited[] = $row;
            $seen[$code] = true;
            $invitations[] = [
                'supplier_code' => $code,
                'name' => (string) ($row['name'] ?? ''),
                'status' => 'invited',
                'reason_code' => null,
                'message' => '已在邀请名单',
            ];
        }

        $position = 0;
        foreach (array_values($suppliers) as $supplier) {
            $position++;
            if (!is_array($supplier)) {
                throw new InvalidArgumentException('第 ' . $position . ' 个供应商必须是数组');
            }
            $row = self::normalizeSupplier($supplier, $position);
            $code = $row['supplier_code'] !== '' ? $row['supplier_code'] : $row['name'];
            if (isset($seen[$code])) {
                $reasons[] = self::reason(
                    self::CODE_SUPPLIER_DUPLICATE,
                    self::SEVERITY_INFO,
                    'suppliers',
                    '供应商 ' . $code . ' 重复邀请，已忽略重复记录'
                );
                continue;
            }
            $seen[$code] = true;

            if ($row['eligible'] === true) {
                $invited[] = $row;
                $invitations[] = [
                    'supplier_code' => $code,
                    'name' => $row['name'],
                    'status' => 'invited',
                    'reason_code' => null,
                    'message' => '已邀请',
                ];
                continue;
            }

            $reasonCode = $row['reject_code'] ?? self::CODE_SUPPLIER_INACTIVE;
            $reasons[] = self::reason(
                $reasonCode,
                self::SEVERITY_WARNING,
                'suppliers',
                '供应商 ' . $code . ' 状态为 ' . $row['status'] . '，未加入邀请名单'
            );
            $invitations[] = [
                'supplier_code' => $code,
                'name' => $row['name'],
                'status' => 'rejected',
                'reason_code' => $reasonCode,
                'message' => '资格不符：' . $row['status'],
            ];
        }

        $doc['invited_suppliers'] = $invited;
        $doc['invitations'] = $invitations;
        $doc['invited_count'] = count($invited);
        $doc['rejected_count'] = count($invitations) - count($invited);

        if ($doc['status'] === self::RFQ_DRAFT) {
            $deadline = $doc['deadline'] !== null ? self::parseDate($doc['deadline'], 'rfq.deadline') : null;
            if ($deadline === null || $asOf <= $deadline) {
                $doc['status'] = self::RFQ_OPEN;
            }
        }

        $doc['reasons'] = self::sortReasons(array_merge($doc['reasons'], $reasons));
        $doc['summary'] = self::summarize($doc['reasons']);

        return $doc;
    }

    // ================================================================ 报价截止

    /**
     * 关闭报价（截止）：记录截止时间，区分按时报价与晚交报价。
     *
     * 该步骤只做时间闸门，不做报价内容校验（内容校验见 validateQuote）。
     * 截止日当天仍算按时；`as_of > deadline` 视为已过截止。
     *
     * @param array<string, mixed> $rfq
     * @param list<array<string, mixed>> $quotes
     * @param array<string, mixed> $options as_of / allow_early_close
     * @return array<string, mixed> 更新后的 RFQ 文档
     */
    public function closeRfq(array $rfq, array $quotes = [], array $options = []): array
    {
        $resolved = $this->options($options);
        $doc = $this->normalizeRfq($rfq, $resolved);
        $asOf = $this->resolveAsOf($resolved, $doc);
        $reasons = [];

        if ($doc['status'] === self::RFQ_CANCELLED) {
            $reasons[] = self::reason(self::CODE_CANCELLED, self::SEVERITY_ERROR, 'rfq.status', 'RFQ 已取消，不能关闭报价');
            $doc['reasons'] = self::sortReasons(array_merge($doc['reasons'], $reasons));
            $doc['summary'] = self::summarize($doc['reasons']);

            return $doc;
        }

        if (in_array($doc['status'], [self::RFQ_CLOSED, self::RFQ_AWARDED], true)) {
            $reasons[] = self::reason(
                self::CODE_ALREADY_CLOSED,
                self::SEVERITY_INFO,
                'rfq.status',
                'RFQ 已处于 ' . $doc['status'] . ' 状态，重复关闭不改变截止结果'
            );
            $doc['reasons'] = self::sortReasons(array_merge($doc['reasons'], $reasons));
            $doc['summary'] = self::summarize($doc['reasons']);

            return $doc;
        }

        $deadline = $doc['deadline'] !== null ? self::parseDate($doc['deadline'], 'rfq.deadline') : null;
        if ($deadline === null) {
            $reasons[] = self::reason(self::CODE_NO_DEADLINE, self::SEVERITY_WARNING, 'deadline', 'RFQ 未设置报价截止日，按当前时间立即关闭');
        }

        $early = $deadline !== null && $asOf < $deadline;
        if ($early && !(bool) $resolved['allow_early_close']) {
            $reasons[] = self::reason(
                self::CODE_EARLY_CLOSE_LOCKED,
                self::SEVERITY_WARNING,
                'deadline',
                '截止日 ' . $deadline->format('Y-m-d') . ' 未到，且配置禁止提前关闭，RFQ 保持 ' . $doc['status'] . ' 状态'
            );
            $doc['reasons'] = self::sortReasons(array_merge($doc['reasons'], $reasons));
            $doc['summary'] = self::summarize($doc['reasons']);

            return $doc;
        }
        if ($early) {
            $reasons[] = self::reason(
                self::CODE_EARLY_CLOSE,
                self::SEVERITY_WARNING,
                'deadline',
                '在截止日 ' . $deadline->format('Y-m-d') . ' 之前提前关闭，截止后不再接收报价'
            );
        }

        $accepted = [];
        $late = [];
        $quoteCount = 0;
        $quotePosition = 0;
        foreach (array_values($quotes) as $quote) {
            $quotePosition++;
            if (!is_array($quote)) {
                throw new InvalidArgumentException('第 ' . $quotePosition . ' 份报价必须是数组');
            }
            $quoteCode = self::text(self::firstValue($quote, ['quote_code', 'code', 'quote_no', 'id']));
            if ($quoteCode === '') {
                $quoteCode = 'Q-' . strtoupper(substr(hash('sha256', 'close|' . $quotePosition . '|' . self::text(self::firstValue($quote, ['supplier_code', 'supplier_no'])), 0, 10)));
            }
            $submittedAt = self::parseOptionalDate(
                self::firstValue($quote, ['submitted_at', 'submitted_date', 'submit_date', 'date']),
                'quote.submitted_at'
            );

            if ($deadline !== null && $submittedAt !== null && $submittedAt > $deadline) {
                $late[] = $quoteCode;
                $reasons[] = self::reason(
                    self::CODE_QUOTE_LATE,
                    self::SEVERITY_WARNING,
                    'submitted_at',
                    '报价 ' . $quoteCode . ' 于 ' . $submittedAt->format('Y-m-d') . ' 提交，晚于截止日 ' . $deadline->format('Y-m-d')
                );
                continue;
            }

            $accepted[] = $quoteCode;
            $quoteCount++;
        }

        $doc['status'] = self::RFQ_CLOSED;
        $doc['closed_at'] = $asOf->format('Y-m-d');
        $doc['closed_early'] = $early;
        $doc['accepted_quote_codes'] = $accepted;
        $doc['late_quote_codes'] = $late;
        $doc['accepted_quote_count'] = $quoteCount;
        $doc['late_quote_count'] = count($late);
        $doc['reasons'] = self::sortReasons(array_merge($doc['reasons'], $reasons));
        $doc['summary'] = self::summarize($doc['reasons']);

        return $doc;
    }

    // ================================================================ 报价校验

    /**
     * 校验单份报价（供应商资格 / 币种 / MOQ / 交期 / 税率 / 行完整性 / 金额一致性）。
     *
     * 业务不合规以 reasons 返回（severity=error 即报价无效），契约错误抛异常。
     *
     * @param array<string, mixed> $rfq
     * @param array<string, mixed> $quote
     * @param array<string, mixed> $options
     * @return array<string, mixed> 归一化报价模型
     */
    public function validateQuote(array $rfq, array $quote, array $options = []): array
    {
        $resolved = $this->options($options);
        $doc = $this->normalizeRfq($rfq, $resolved);
        $asOf = $this->resolveAsOf($resolved, $doc);

        return $this->buildQuoteModel($doc, $quote, $resolved, $asOf, 1);
    }

    // ================================================================ 横向比价

    /**
     * 多供应商横向比价：价格 / 交期 / 账期 / 质量 → 综合得分与排名。
     *
     * 合法性：仅 valid 且未被最新报价覆盖（superseded=false）的报价参与排名。
     * 价格分 = min(100, 最低评估总价 / 本报价总价 × 100)；
     * 交期分、账期分在有效报价区间内做 min-max 归一（越快 / 账期越长越高）；
     * 质量分为报价自带 0-100 分；综合得分按 options.weights 加权。
     *
     * @param array<string, mixed> $rfq
     * @param list<array<string, mixed>> $quotes
     * @param array<string, mixed> $options weights / as_of / ...
     * @return array<string, mixed>
     */
    public function compareQuotes(array $rfq, array $quotes, array $options = []): array
    {
        $resolved = $this->options($options);
        $doc = $this->normalizeRfq($rfq, $resolved);
        $asOf = $this->resolveAsOf($resolved, $doc);
        $reasons = [];

        $models = [];
        $position = 0;
        foreach (array_values($quotes) as $quote) {
            $position++;
            if (!is_array($quote)) {
                throw new InvalidArgumentException('第 ' . $position . ' 份报价必须是数组');
            }
            $models[] = $this->buildQuoteModel($doc, $quote, $resolved, $asOf, $position);
        }

        // 同一供应商多份报价：保留提交时间最新的一份，其余标记 superseded。
        $groups = [];
        foreach ($models as $index => $model) {
            $groups[$this->supplierKey($model)][] = $index;
        }
        foreach ($groups as $supplierCode => $indexes) {
            if (count($indexes) < 2) {
                continue;
            }
            usort($indexes, static function (int $left, int $right) use ($models): int {
                $a = (string) ($models[$left]['submitted_at'] ?? '');
                $b = (string) ($models[$right]['submitted_at'] ?? '');
                if ($a !== $b) {
                    return $a < $b ? 1 : -1;
                }

                return $right <=> $left;
            });
            $keep = $indexes[0];
            foreach ($indexes as $index) {
                if ($index === $keep) {
                    $models[$index]['superseded'] = false;
                    continue;
                }
                $models[$index]['superseded'] = true;
                $models[$index]['superseded_by'] = $models[$keep]['quote_code'];
                $reasons[] = self::reason(
                    self::CODE_QUOTE_DUPLICATE,
                    self::SEVERITY_INFO,
                    'quotes',
                    '供应商 ' . $supplierCode . ' 存在多份报价，保留最新一份 ' . $models[$keep]['quote_code'] . '，忽略 ' . $models[$index]['quote_code'],
                    0.0,
                    $models[$index]['quote_code']
                );
            }
        }

        $rows = [];
        foreach ($models as $model) {
            $rows[] = $this->supplierRow($model);
        }
        $rows = $this->applySupplierScores($rows, $resolved['weights']);

        $rowByKey = [];
        foreach ($rows as $row) {
            $rowByKey[$row['supplier_key']] = $row;
        }

        $eligibleModels = [];
        foreach ($models as $model) {
            if ((bool) $model['valid'] && !(bool) $model['superseded']) {
                $eligibleModels[] = $model;
            }
        }
        $eligibleModels = $this->sortModelsByRank($eligibleModels, $rowByKey);

        $lineRows = [];
        foreach ($doc['lines'] as $rfqLine) {
            $refs = [];
            foreach ($eligibleModels as $model) {
                $line = $this->findModelLine($model, $rfqLine['line_no']);
                if ($line === null) {
                    continue;
                }
                $refs[] = [
                    'supplier_key' => $this->supplierKey($model),
                    'supplier_code' => $model['supplier_code'],
                    'supplier_name' => $model['supplier_name'],
                    'quote_code' => $model['quote_code'],
                    'unit_price' => $line['unit_price'],
                    'line_amount' => $line['line_amount'],
                    'award_quantity' => $line['award_quantity'],
                    'moq' => $line['moq'],
                    'lead_days' => $line['lead_days'],
                    'payment_days' => $model['payment_days'],
                    'quality_score' => $model['quality_score'],
                ];
            }
            $refs = $this->applyLineScores($refs, $resolved['weights']);

            $bestPrice = null;
            $bestLead = null;
            foreach ($refs as $ref) {
                if ($bestPrice === null
                    || $ref['line_amount'] < $bestPrice['line_amount']
                    || ($ref['line_amount'] === $bestPrice['line_amount'] && $ref['unit_price'] < $bestPrice['unit_price'])) {
                    $bestPrice = $ref;
                }
                if ($bestLead === null
                    || $ref['lead_days'] < $bestLead['lead_days']
                    || ($ref['lead_days'] === $bestLead['lead_days'] && $ref['line_score'] > $bestLead['line_score'])) {
                    $bestLead = $ref;
                }
            }

            $prices = [];
            foreach ($refs as $ref) {
                $prices[] = (float) $ref['unit_price'];
            }
            $minPrice = $prices === [] ? null : min($prices);
            $maxPrice = $prices === [] ? null : max($prices);
            $avgPrice = $prices === [] ? null : $this->money(array_sum($prices) / count($prices));

            $lineRows[] = [
                'line_no' => $rfqLine['line_no'],
                'material_part' => $rfqLine['material_part'],
                'material_name' => $rfqLine['material_name'],
                'quantity' => $rfqLine['quantity'],
                'need_date' => $rfqLine['need_date'],
                'target_price' => $rfqLine['target_price'],
                'budget_amount' => $rfqLine['budget_amount'],
                'quotes' => $refs,
                'quote_count' => count($refs),
                'best_price' => $bestPrice === null ? null : [
                    'supplier_key' => $bestPrice['supplier_key'],
                    'supplier_code' => $bestPrice['supplier_code'],
                    'unit_price' => $bestPrice['unit_price'],
                    'line_amount' => $bestPrice['line_amount'],
                ],
                'best_lead' => $bestLead === null ? null : [
                    'supplier_key' => $bestLead['supplier_key'],
                    'supplier_code' => $bestLead['supplier_code'],
                    'lead_days' => $bestLead['lead_days'],
                ],
                'best_score' => $refs[0]['supplier_code'] ?? null,
                'price_spread' => [
                    'min' => $minPrice,
                    'max' => $maxPrice,
                    'avg' => $avgPrice,
                    'ratio' => $maxPrice !== null && $maxPrice > 0.0 && $minPrice !== null
                        ? $this->ratio(($maxPrice - $minPrice) / $maxPrice)
                        : null,
                ],
            ];
        }

        $validRows = [];
        foreach ($rows as $row) {
            if ((bool) $row['valid'] && !(bool) $row['superseded']) {
                $validRows[] = $row;
            }
        }

        $ranked = [];
        foreach ($validRows as $row) {
            if ($row['rank'] !== null) {
                $ranked[] = $row['supplier_code'] !== '' ? $row['supplier_code'] : $row['quote_code'];
            }
        }

        if ($validRows === []) {
            $reasons[] = self::reason(self::CODE_NO_ELIGIBLE_QUOTE, self::SEVERITY_WARNING, 'quotes', '没有通过校验的有效报价，无法比价');
        } elseif (count($validRows) === 1) {
            $reasons[] = self::reason(self::CODE_SINGLE_SOURCE, self::SEVERITY_WARNING, 'quotes', '仅 1 份有效报价，比价缺乏竞争性，存在单一来源风险');
        }

        $totals = [];
        foreach ($validRows as $row) {
            $totals[] = (float) $row['evaluated_total'];
        }
        $lowest = $totals === [] ? null : min($totals);
        $highest = $totals === [] ? null : max($totals);

        $budget = null;
        if ((bool) $doc['estimated_complete']) {
            $budget = (float) $doc['estimated_amount'];
        }

        $savings = [
            'budget_amount' => $budget,
            'lowest_total' => $lowest,
            'highest_total' => $highest,
            'spread' => $lowest === null || $highest === null ? null : $this->money($highest - $lowest),
            'saving_ratio' => $lowest === null || $highest === null || $highest <= 0.0
                ? null
                : $this->ratio(($highest - $lowest) / $highest),
            'potential_vs_budget' => $lowest === null || $budget === null ? null : $this->money($budget - $lowest),
        ];

        $reasons = self::sortReasons($reasons);

        return [
            'rfq' => $doc,
            'currency' => $doc['currency'],
            'quote_count' => count($models),
            'eligible_count' => count($validRows),
            'disqualified_count' => count($rows) - count($validRows),
            'superseded_count' => count($models) - count(array_filter($models, static fn (array $model): bool => !(bool) $model['superseded'])),
            'quotes' => $models,
            'suppliers' => $rows,
            'lines' => $lineRows,
            'ranked' => $ranked,
            'best_overall' => $ranked[0] ?? null,
            'savings' => $savings,
            'reasons' => $reasons,
            'summary' => self::summarize($reasons),
        ];
    }

    // ================================================================ 授标

    /**
     * 授标建议：单供应商授标 / 按行拆单授标 / 部分授标 / 无法授标。
     *
     * 算法：
     * - single：选综合得分最高且覆盖全部 RFQ 行的报价；
     * - split：先按综合得分取前 max_suppliers 家，再按“未覆盖行最多”补齐供应商，
     *   每行按行得分最高者授标（拆单为**行级**，同一行数量不再拆分）；
     * - auto：拆单可覆盖且相对单供应商节省比例 >= min_split_savings 时拆单，否则单授；
     * - 无法覆盖全部行时：allow_partial_award=true 输出 partial，否则 no_award。
     *
     * @param array<string, mixed> $rfq
     * @param list<array<string, mixed>> $quotes
     * @param array<string, mixed> $options award_mode / max_suppliers / allow_partial_award / ...
     * @return array<string, mixed>
     */
    public function award(array $rfq, array $quotes, array $options = []): array
    {
        $resolved = $this->options($options);
        $comparison = $this->compareQuotes($rfq, $quotes, $options);
        $doc = $comparison['rfq'];
        $models = $comparison['quotes'];
        $rows = $comparison['suppliers'];

        $rowByKey = [];
        foreach ($rows as $row) {
            $rowByKey[$row['supplier_key']] = $row;
        }

        $validModels = [];
        foreach ($models as $model) {
            if ((bool) $model['valid'] && !(bool) $model['superseded']) {
                $validModels[] = $model;
            }
        }

        $requested = (string) $resolved['award_mode'];
        $mode = self::MODE_NONE;
        $plan = null;
        $singlePlan = null;
        $splitPlan = null;
        $reasons = [];

        if ($doc['status'] === self::RFQ_CANCELLED) {
            $reasons[] = self::reason(self::CODE_CANCELLED, self::SEVERITY_ERROR, 'rfq.status', 'RFQ 已取消，不能授标');
        } elseif ($validModels === []) {
            $reasons[] = self::reason(self::CODE_NO_ELIGIBLE_QUOTE, self::SEVERITY_WARNING, 'quotes', '没有通过校验的报价，无法授标');
        } else {
            $singlePlan = $this->planSingle($doc, $validModels, $rowByKey);
            $splitPlan = $this->planSplit($doc, $comparison, $validModels, $rowByKey, $resolved);
            $partialPlan = $this->planBestModel($doc, $validModels, $rowByKey);
            $allowPartial = (bool) $resolved['allow_partial_award'];

            if ($requested === self::MODE_SINGLE) {
                if ($singlePlan !== null) {
                    $mode = self::MODE_SINGLE;
                    $plan = $singlePlan;
                } elseif ($allowPartial && $partialPlan !== null) {
                    $mode = self::MODE_PARTIAL;
                    $plan = $partialPlan;
                } else {
                    $reasons[] = self::reason(self::CODE_NO_COVERING_QUOTE, self::SEVERITY_WARNING, 'award', '没有报价能够覆盖全部 RFQ 行，且未允许部分授标');
                }
            } elseif ($requested === self::MODE_SPLIT) {
                if ($splitPlan['awards'] !== [] && $splitPlan['complete']) {
                    $mode = self::MODE_SPLIT;
                    $plan = $splitPlan;
                } elseif ($splitPlan['awards'] !== [] && $allowPartial) {
                    $mode = self::MODE_PARTIAL;
                    $plan = $splitPlan;
                } elseif ($singlePlan !== null) {
                    $mode = self::MODE_SINGLE;
                    $plan = $singlePlan;
                    $reasons[] = self::reason(
                        self::CODE_SPLIT_FALLBACK,
                        self::SEVERITY_WARNING,
                        'award',
                        '拆单方案无法覆盖全部行，回退为单供应商授标'
                    );
                } elseif ($allowPartial && $partialPlan !== null) {
                    $mode = self::MODE_PARTIAL;
                    $plan = $partialPlan;
                } else {
                    $reasons[] = self::reason(self::CODE_NO_COVERING_QUOTE, self::SEVERITY_WARNING, 'award', '拆单方案未覆盖全部 RFQ 行，且未允许部分授标');
                }
            } else {
                $splitUsable = $splitPlan['complete'] && $splitPlan['supplier_count'] >= 2;
                if ($singlePlan !== null && $splitUsable) {
                    $saving = $singlePlan['total'] - $splitPlan['total'];
                    $ratio = $singlePlan['total'] > 0.0 ? $saving / $singlePlan['total'] : 0.0;
                    if ($saving > $this->tolerance && $ratio >= (float) $resolved['min_split_savings']) {
                        $mode = self::MODE_SPLIT;
                        $plan = $splitPlan;
                    } else {
                        $mode = self::MODE_SINGLE;
                        $plan = $singlePlan;
                        $reasons[] = self::reason(
                            self::CODE_SPLIT_NOT_WORTH,
                            self::SEVERITY_INFO,
                            'award',
                            '拆单仅节省 ' . self::num($saving) . '（' . self::num($ratio * 100.0) . '%），低于阈值 '
                                . self::num((float) $resolved['min_split_savings'] * 100.0) . '%，按单供应商授标'
                        );
                    }
                } elseif ($singlePlan !== null) {
                    $mode = self::MODE_SINGLE;
                    $plan = $singlePlan;
                } elseif ($splitPlan['awards'] !== [] && $splitPlan['complete']) {
                    $mode = self::MODE_SPLIT;
                    $plan = $splitPlan;
                } elseif ($allowPartial && ($splitPlan['awards'] !== [] || $partialPlan !== null)) {
                    $mode = self::MODE_PARTIAL;
                    $plan = $splitPlan['awards'] !== [] ? $splitPlan : $partialPlan;
                } else {
                    $reasons[] = self::reason(self::CODE_NO_COVERING_QUOTE, self::SEVERITY_WARNING, 'award', '没有报价能够覆盖全部 RFQ 行，且未允许部分授标');
                }
            }
        }

        $awardKeys = [];
        foreach (($plan['keys'] ?? []) as $key) {
            $awardKeys[(string) $key] = true;
        }
        $awards = $plan['awards'] ?? [];
        $lineAwards = $plan['line_awards'] ?? [];
        $uncovered = $plan['uncovered'] ?? [];
        $status = $mode === self::MODE_NONE ? 'no_award' : ($uncovered === [] ? 'awarded' : 'partial');

        if ($mode === self::MODE_SINGLE && $plan !== null) {
            $winner = $plan['awards'][0];
            $reasons[] = self::reason(
                self::CODE_AWARD_SINGLE,
                self::SEVERITY_INFO,
                'award',
                '单供应商授标：' . $winner['supplier_code'] . ' 覆盖全部 ' . $doc['line_count'] . ' 行，合计 '
                    . self::num((float) $winner['total']) . ' ' . $doc['currency']
            );
            if (count($validModels) === 1) {
                $reasons[] = self::reason(self::CODE_SINGLE_SOURCE, self::SEVERITY_WARNING, 'quotes', '仅 1 份有效报价，单一来源风险');
            }
        } elseif ($mode === self::MODE_SPLIT && $plan !== null) {
            $reasons[] = self::reason(
                self::CODE_AWARD_SPLIT,
                self::SEVERITY_INFO,
                'award',
                '拆单授标：' . count($awards) . ' 家供应商分摊 ' . $doc['line_count'] . ' 行，合计 '
                    . self::num($plan['total']) . ' ' . $doc['currency']
            );
        } elseif ($mode === self::MODE_PARTIAL && $plan !== null) {
            $uncoveredNos = array_map(static fn (array $line): int => (int) $line['line_no'], $uncovered);
            $reasons[] = self::reason(
                self::CODE_AWARD_PARTIAL,
                self::SEVERITY_WARNING,
                'award',
                '部分授标：仍有 ' . count($uncovered) . ' 行未覆盖（行 ' . implode(',', $uncoveredNos) . '）'
            );
        } elseif ($mode === self::MODE_NONE) {
            $reasons[] = self::reason(self::CODE_NO_AWARD, self::SEVERITY_WARNING, 'award', '本次未产生授标结果');
        }

        $notAwarded = $this->buildNotAwarded($models, $awardKeys, $comparison, $lineAwards, $mode, $resolved);
        $quoteUpdates = [];
        $reasonByKey = [];
        foreach ($notAwarded as $row) {
            $reasonByKey[$row['supplier_key']] = $row['reason_code'];
        }
        foreach ($models as $model) {
            $key = $this->supplierKey($model);
            $accepted = isset($awardKeys[$key]);
            $quoteUpdates[] = [
                'quote_code' => $model['quote_code'],
                'supplier_code' => $model['supplier_code'],
                'current_status' => $model['status'],
                'resulting_status' => $accepted ? self::QUOTE_ACCEPTED : self::QUOTE_REJECTED,
                'reason_code' => $accepted ? null : ($reasonByKey[$key] ?? self::CODE_NOT_SELECTED_SCORE),
            ];
        }

        $totals = $this->buildTotals($awards, $doc, $singlePlan['total'] ?? null);
        $reasons = self::sortReasons($reasons);

        return [
            'rfq_code' => $doc['code'],
            'project_id' => $doc['project_id'],
            'currency' => $doc['currency'],
            'requested_mode' => $requested,
            'mode' => $mode,
            'awarded' => $mode !== self::MODE_NONE && $awards !== [],
            'status' => $status,
            'awards' => $awards,
            'line_awards' => array_values($lineAwards),
            'uncovered_lines' => $uncovered,
            'totals' => $totals,
            'not_awarded' => $notAwarded,
            'quote_updates' => $quoteUpdates,
            'reasons' => $reasons,
            'summary' => self::summarize($reasons),
        ];
    }

    // ================================================================ 一站式评估

    /**
     * 一次完成：比价 + 授标建议 + 汇总原因（不落库）。
     *
     * @param array<string, mixed> $rfq
     * @param list<array<string, mixed>> $quotes
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function assess(array $rfq, array $quotes, array $options = []): array
    {
        $comparison = $this->compareQuotes($rfq, $quotes, $options);
        $award = $this->award($rfq, $quotes, $options);
        $reasons = self::sortReasons(array_merge($comparison['reasons'], $award['reasons']));

        return [
            'rfq' => $comparison['rfq'],
            'comparison' => $comparison,
            'award' => $award,
            'reasons' => $reasons,
            'summary' => self::summarize($reasons),
        ];
    }

    // ================================================================ 内部：配置

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function options(array $options): array
    {
        $resolved = array_replace($this->options, $options);

        foreach ([
            'strict_lead_time',
            'strict_totals',
            'require_invitation',
            'require_all_lines',
            'reject_late',
            'hard_supplier_cap',
            'allow_partial_award',
            'allow_partial_quantity',
            'allow_early_close',
        ] as $key) {
            if (array_key_exists($key, $options)) {
                $resolved[$key] = self::toBool($options[$key]);
            }
        }

        if (array_key_exists('max_suppliers', $options)) {
            $value = self::toInt($options['max_suppliers'], 'options.max_suppliers');
            if ($value < 1 || $value > 50) {
                throw new InvalidArgumentException('options.max_suppliers 必须在 1-50 之间');
            }
            $resolved['max_suppliers'] = $value;
        }
        if (array_key_exists('min_split_savings', $options)) {
            $value = self::toFloat($options['min_split_savings'], 'options.min_split_savings');
            if ($value < 0.0 || $value > 1.0) {
                throw new InvalidArgumentException('options.min_split_savings 必须在 0-1 之间');
            }
            $resolved['min_split_savings'] = $value;
        }
        if (array_key_exists('max_lead_days', $options)) {
            $value = self::toInt($options['max_lead_days'], 'options.max_lead_days');
            if ($value < 0 || $value > 3650) {
                throw new InvalidArgumentException('options.max_lead_days 必须在 0-3650 之间');
            }
            $resolved['max_lead_days'] = $value;
        }
        if (array_key_exists('tolerance', $options)) {
            $value = self::toFloat($options['tolerance'], 'options.tolerance');
            if ($value < 0.0) {
                throw new InvalidArgumentException('options.tolerance 必须是非负数');
            }
            $resolved['tolerance'] = $value;
        }
        if (array_key_exists('moq_policy', $options)) {
            $value = strtolower(self::text($options['moq_policy']));
            if (!in_array($value, ['reject', 'round_up'], true)) {
                throw new InvalidArgumentException('options.moq_policy 只支持 reject 或 round_up');
            }
            $resolved['moq_policy'] = $value;
        }
        if (array_key_exists('award_mode', $options)) {
            $value = strtolower(self::text($options['award_mode']));
            if (!in_array($value, [self::MODE_AUTO, self::MODE_SINGLE, self::MODE_SPLIT], true)) {
                throw new InvalidArgumentException('options.award_mode 只支持 auto / single / split');
            }
            $resolved['award_mode'] = $value;
        }
        if (array_key_exists('weights', $options)) {
            $resolved['weights'] = self::resolveWeights($options['weights']);
        }

        return $resolved;
    }

    /**
     * @param mixed $weights
     * @return array{price:float,lead_time:float,payment_terms:float,quality:float}
     */
    private static function resolveWeights(mixed $weights): array
    {
        if (!is_array($weights)) {
            throw new InvalidArgumentException('options.weights 必须是数组');
        }

        $base = self::DEFAULT_OPTIONS['weights'];
        $merged = array_replace($base, $weights);
        $resolved = [];
        $sum = 0.0;
        foreach (array_keys($base) as $key) {
            $value = self::toFloat($merged[$key] ?? 0, 'options.weights.' . $key);
            if ($value < 0.0) {
                throw new InvalidArgumentException('options.weights.' . $key . ' 不能为负数');
            }
            $resolved[$key] = $value;
            $sum += $value;
        }
        if ($sum <= 0.0) {
            throw new InvalidArgumentException('options.weights 至少需要一个正权重');
        }
        foreach ($resolved as $key => $value) {
            $resolved[$key] = $value / $sum;
        }

        return $resolved;
    }

    /**
     * @param array<string, mixed> $resolved
     * @param array<string, mixed>|null $doc
     */
    private function resolveAsOf(array $resolved, ?array $doc): DateTimeImmutable
    {
        $raw = $resolved['as_of'] ?? null;
        if ($raw !== null && trim(self::text($raw)) !== '') {
            return self::parseDate($raw, 'options.as_of');
        }
        if ($doc !== null) {
            $docRaw = $doc['as_of'] ?? null;
            if ($docRaw !== null && trim(self::text($docRaw)) !== '') {
                return self::parseDate($docRaw, 'rfq.as_of');
            }
        }

        return new DateTimeImmutable('today');
    }

    // ================================================================ 内部：RFQ 归一化

    /**
     * @param array<string, mixed> $rfq
     * @param array<string, mixed> $resolved
     * @return array<string, mixed>
     */
    private function normalizeRfq(array $rfq, array $resolved): array
    {
        $lines = $this->normalizeRfqLines($rfq['lines'] ?? null);

        $currency = strtoupper(self::text($rfq['currency'] ?? $resolved['currency']));
        if (preg_match('/^[A-Z]{3,8}$/', $currency) !== 1) {
            throw new InvalidArgumentException('RFQ 币种必须是 3-8 位字母代码');
        }

        $deadline = self::parseOptionalDate(
            self::firstValue($rfq, ['deadline', 'quote_deadline', 'close_date', 'due_date']),
            'rfq.deadline'
        );

        $status = strtolower(self::text(self::firstValue($rfq, ['status', 'rfq_status'])));
        if ($status === '') {
            $status = self::RFQ_DRAFT;
        } elseif (isset(self::RFQ_STATUS_MAP[$status])) {
            $status = self::RFQ_STATUS_MAP[$status];
        }

        $code = self::text(self::firstValue($rfq, ['code', 'rfq_code', 'rfq_no']));
        if ($code === '') {
            $code = self::deriveRfqCode(
                self::text(self::firstValue($rfq, ['project_id', 'project_no'])),
                $deadline,
                $currency,
                $lines
            );
        }

        $estimated = 0.0;
        $estimatedComplete = true;
        foreach ($lines as $line) {
            if ($line['budget_amount'] === null) {
                $estimatedComplete = false;
                continue;
            }
            $estimated += (float) $line['budget_amount'];
        }

        $doc = array_replace($rfq, [
            'code' => $code,
            'project_id' => self::text(self::firstValue($rfq, ['project_id', 'project_no'])),
            'title' => self::text(self::firstValue($rfq, ['title', 'name'])),
            'buyer' => self::text(self::firstValue($rfq, ['buyer', 'buyer_name', 'owner'])),
            'status' => $status,
            'currency' => $currency,
            'deadline' => $deadline === null ? null : $deadline->format('Y-m-d'),
            'lines' => $lines,
            'line_count' => count($lines),
            'estimated_amount' => $this->money($estimated),
            'estimated_complete' => $estimatedComplete,
            'invited_suppliers' => is_array($rfq['invited_suppliers'] ?? null) ? array_values($rfq['invited_suppliers']) : [],
            'invitations' => is_array($rfq['invitations'] ?? null) ? array_values($rfq['invitations']) : [],
        ]);
        $doc['reasons'] = is_array($rfq['reasons'] ?? null) ? array_values($rfq['reasons']) : [];
        $doc['summary'] = self::summarize($doc['reasons']);

        return $doc;
    }

    /**
     * @param mixed $lines
     * @return list<array<string, mixed>>
     */
    private function normalizeRfqLines(mixed $lines): array
    {
        $input = self::normalizeLineInput($lines, 'rfq.lines');
        if ($input === []) {
            throw new InvalidArgumentException('RFQ 至少需要一行需求');
        }

        $rows = [];
        $seen = [];
        $position = 0;
        foreach ($input as $line) {
            $position++;
            if (!is_array($line)) {
                throw new InvalidArgumentException('第 ' . $position . ' 行需求必须是数组');
            }

            $lineNoRaw = array_key_exists('line_no', $line) && self::hasValue($line['line_no'])
                ? $line['line_no']
                : (string) $position;
            $lineNo = self::toInt($lineNoRaw, 'rfq.lines[].line_no');
            if ($lineNo < 1) {
                throw new InvalidArgumentException('rfq.lines[].line_no 必须从 1 开始');
            }
            if (isset($seen[$lineNo])) {
                throw new InvalidArgumentException('RFQ 行号重复：' . $lineNo);
            }
            $seen[$lineNo] = true;

            $part = self::text(self::firstValue($line, ['material_part', 'part_no', 'part', 'material', 'sku', 'material_code']));
            if ($part === '') {
                throw new InvalidArgumentException('RFQ 第 ' . $lineNo . ' 行缺少 material_part');
            }

            $quantity = self::toFloat(self::firstValue($line, ['quantity', 'qty', 'demand_quantity']), 'rfq.lines[].quantity');
            if ($quantity <= 0.0) {
                throw new InvalidArgumentException('rfq.lines[].quantity 必须大于 0');
            }

            $targetRaw = self::firstValue($line, ['target_price', 'target_unit_price', 'budget_price']);
            $targetPrice = $targetRaw === null ? null : self::toFloat($targetRaw, 'rfq.lines[].target_price');
            if ($targetPrice !== null && $targetPrice < 0.0) {
                throw new InvalidArgumentException('rfq.lines[].target_price 不能为负数');
            }

            $needDate = self::parseOptionalDate(
                self::firstValue($line, ['need_date', 'required_date', 'delivery_date']),
                'rfq.lines[].need_date'
            );

            $rows[] = [
                'line_no' => $lineNo,
                'demand_id' => self::text(self::firstValue($line, ['demand_id', 'demand_no', 'id'])),
                'material_part' => $part,
                'material_name' => self::text(self::firstValue($line, ['material_name', 'name', 'part_name'])),
                'quantity' => $quantity,
                'unit' => self::text(self::firstValue($line, ['unit', 'uom'])) ?: 'pcs',
                'target_price' => $targetPrice,
                'budget_amount' => $targetPrice === null ? null : $this->money($quantity * $targetPrice),
                'need_date' => $needDate === null ? null : $needDate->format('Y-m-d'),
                'note' => self::text(self::firstValue($line, ['note', 'remark'])),
            ];
        }

        return $rows;
    }

    /**
     * 把「行列表 / 单行 / 以物料编码为键的映射」统一成 list。
     *
     * @param mixed $lines
     * @return list<array<string, mixed>>
     */
    private static function normalizeLineInput(mixed $lines, string $field): array
    {
        if ($lines === null) {
            return [];
        }
        if (!is_array($lines)) {
            throw new InvalidArgumentException($field . ' 必须是数组');
        }
        if ($lines === []) {
            return [];
        }

        $looksLikeLine = array_key_exists('material_part', $lines)
            || array_key_exists('line_no', $lines)
            || array_key_exists('unit_price', $lines)
            || array_key_exists('quantity', $lines);
        if ($looksLikeLine) {
            return [$lines];
        }

        if (array_is_list($lines)) {
            foreach ($lines as $index => $line) {
                if (!is_array($line)) {
                    throw new InvalidArgumentException($field . '[' . $index . '] 必须是数组');
                }
            }

            return $lines;
        }

        $rows = [];
        foreach ($lines as $key => $line) {
            if (!is_array($line)) {
                throw new InvalidArgumentException($field . '[' . (string) $key . '] 必须是数组');
            }
            if (!array_key_exists('material_part', $line) && !array_key_exists('line_no', $line) && is_string($key)) {
                $line['material_part'] = $key;
            }
            $rows[] = $line;
        }

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $lines
     */
    private static function deriveRfqCode(string $projectId, ?DateTimeImmutable $deadline, string $currency, array $lines): string
    {
        $parts = [];
        foreach ($lines as $line) {
            $parts[] = (string) $line['line_no'] . ':' . (string) $line['material_part'] . ':' . (string) $line['quantity'];
        }
        $seed = $projectId . '|' . ($deadline === null ? '' : $deadline->format('Y-m-d')) . '|' . $currency . '|' . implode(';', $parts);

        return 'RFQ-' . strtoupper(substr(hash('sha256', $seed), 0, 10));
    }

    /**
     * @param array<string, mixed> $supplier
     * @return array<string, mixed>
     */
    private static function normalizeSupplier(array $supplier, int $position): array
    {
        $code = self::text(self::firstValue($supplier, ['supplier_code', 'supplier_no', 'code', 'id']));
        $name = self::text(self::firstValue($supplier, ['supplier_name', 'name', 'company_name']));
        if ($code === '' && $name === '') {
            throw new InvalidArgumentException('第 ' . $position . ' 个供应商缺少 supplier_code / name');
        }

        $status = strtolower(self::text(self::firstValue($supplier, ['status', 'supplier_status', 'state'])));
        if ($status === '') {
            $status = 'active';
        }

        $blacklisted = false;
        if (array_key_exists('blacklisted', $supplier)) {
            $blacklisted = self::toBool($supplier['blacklisted']);
        }
        $inactive = isset(self::SUPPLIER_INACTIVE_STATUSES[$status]);

        $qualityRaw = self::firstValue($supplier, ['quality_score', 'quality', 'rating']);
        $quality = null;
        if ($qualityRaw !== null && trim(self::text($qualityRaw)) !== '') {
            $quality = self::toFloat($qualityRaw, 'suppliers[].quality_score');
            if ($quality < 0.0 || $quality > 100.0) {
                throw new InvalidArgumentException('suppliers[].quality_score 必须在 0-100 之间');
            }
        }

        $paymentRaw = self::firstValue($supplier, ['payment_days', 'net_days']);
        $paymentDays = null;
        if ($paymentRaw !== null && trim(self::text($paymentRaw)) !== '') {
            $paymentDays = self::parsePaymentDays($paymentRaw, 'suppliers[].payment_days');
        }

        $eligible = !$inactive && !$blacklisted;
        $rejectCode = null;
        if (!$eligible) {
            $rejectCode = $blacklisted ? self::CODE_SUPPLIER_BLACKLISTED : self::CODE_SUPPLIER_INACTIVE;
        }

        return [
            'supplier_id' => self::text(self::firstValue($supplier, ['supplier_id', 'supplier_no', 'id'])),
            'supplier_code' => $code,
            'name' => $name,
            'status' => $status,
            'blacklisted' => $blacklisted,
            'eligible' => $eligible,
            'reject_code' => $rejectCode,
            'quality_score' => $quality,
            'payment_days' => $paymentDays,
        ];
    }

    // ================================================================ 内部：报价模型

    /**
     * @param array<string, mixed> $doc
     * @param array<string, mixed> $quote
     * @param array<string, mixed> $resolved
     * @return array<string, mixed>
     */
    private function buildQuoteModel(array $doc, array $quote, array $resolved, DateTimeImmutable $asOf, int $position): array
    {
        $tolerance = (float) $resolved['tolerance'];
        $maxLead = (int) $resolved['max_lead_days'];
        $reasons = [];

        $quoteCode = self::text(self::firstValue($quote, ['quote_code', 'code', 'quote_no', 'id']));
        if ($quoteCode === '') {
            $seed = $position . '|' . self::text(self::firstValue($quote, ['supplier_code', 'supplier_no', 'supplier_id']))
                . '|' . self::text(self::firstValue($quote, ['supplier_name', 'name']));
            $quoteCode = 'Q-' . strtoupper(substr(hash('sha256', $seed), 0, 10));
        }

        $supplierCode = self::text(self::firstValue($quote, ['supplier_code', 'supplier_no', 'supplier_id']));
        $supplierName = self::text(self::firstValue($quote, ['supplier_name', 'name', 'supplier']));

        $invitedCodes = [];
        $registry = [];
        foreach ($doc['invited_suppliers'] as $supplier) {
            if (!is_array($supplier)) {
                $code = self::text($supplier);
                if ($code !== '') {
                    $invitedCodes[$code] = true;
                }
                continue;
            }
            $code = self::text(self::firstValue($supplier, ['supplier_code', 'code', 'supplier_no', 'supplier_id']));
            if ($code === '') {
                $code = self::text(self::firstValue($supplier, ['name', 'supplier_name']));
            }
            if ($code === '') {
                continue;
            }
            $invitedCodes[$code] = true;
            $registry[$code] = $supplier;
        }

        if ($supplierCode === '' && $supplierName === '') {
            $reasons[] = self::reason(self::CODE_SUPPLIER_MISSING, self::SEVERITY_ERROR, 'supplier_code', '报价缺少供应商标识（supplier_code / supplier_name）');
        }

        $invited = true;
        if ((bool) $resolved['require_invitation'] && $invitedCodes !== []) {
            $invited = $supplierCode !== '' && isset($invitedCodes[$supplierCode]);
            if (!$invited) {
                $reasons[] = self::reason(
                    self::CODE_SUPPLIER_NOT_INVITED,
                    self::SEVERITY_ERROR,
                    'supplier_code',
                    '供应商 ' . ($supplierCode !== '' ? $supplierCode : $supplierName) . ' 不在本次 RFQ 受邀名单内'
                );
            }
        }

        $supplierStatus = strtolower(self::text(self::firstValue($quote, ['supplier_status', 'seller_status'])));
        $supplierBlacklisted = false;
        if (array_key_exists('blacklisted', $quote)) {
            $supplierBlacklisted = self::toBool($quote['blacklisted']);
        }
        if ($supplierCode !== '' && isset($registry[$supplierCode])) {
            if ($supplierStatus === '') {
                $supplierStatus = strtolower(self::text(self::firstValue($registry[$supplierCode], ['status', 'supplier_status'])));
            }
            if (!$supplierBlacklisted) {
                $supplierBlacklisted = self::toBool($registry[$supplierCode]['blacklisted'] ?? false);
            }
        }
        if ($supplierBlacklisted || isset(self::SUPPLIER_INACTIVE_STATUSES[$supplierStatus])) {
            $reasonCode = $supplierBlacklisted ? self::CODE_SUPPLIER_BLACKLISTED : self::CODE_SUPPLIER_INACTIVE;
            $reasons[] = self::reason(
                $reasonCode,
                self::SEVERITY_ERROR,
                'supplier_status',
                '供应商 ' . ($supplierCode !== '' ? $supplierCode : $supplierName) . ' 状态为 '
                    . ($supplierStatus !== '' ? $supplierStatus : 'blacklisted') . '，不具备报价资格'
            );
        }

        $status = strtolower(self::text($quote['status'] ?? ''));
        if ($status === '') {
            $status = 'submitted';
        }
        if (in_array($status, ['withdrawn', 'rejected', 'expired', 'cancelled', 'canceled', 'void'], true)) {
            $reasons[] = self::reason(self::CODE_QUOTE_STATUS_INVALID, self::SEVERITY_ERROR, 'status', '报价状态 ' . $status . ' 不可参与比价');
        } elseif (in_array($status, ['draft', 'pending'], true)) {
            $reasons[] = self::reason(self::CODE_QUOTE_DRAFT_STATUS, self::SEVERITY_WARNING, 'status', '报价状态为 ' . $status . '，尚未正式提交');
        }

        $deadline = $doc['deadline'] !== null ? self::parseDate($doc['deadline'], 'rfq.deadline') : null;
        $validUntil = self::parseOptionalDate(self::firstValue($quote, ['valid_until', 'expire_date', 'expires_at']), 'quote.valid_until');
        $expired = $validUntil !== null && $validUntil < $asOf;
        if ($expired) {
            $reasons[] = self::reason(self::CODE_QUOTE_EXPIRED, self::SEVERITY_ERROR, 'valid_until', '报价有效期至 ' . $validUntil->format('Y-m-d') . '，已过期');
        }

        $submittedAt = self::parseOptionalDate(
            self::firstValue($quote, ['submitted_at', 'submitted_date', 'submit_date', 'date']),
            'quote.submitted_at'
        );
        $late = $submittedAt !== null && $deadline !== null && $submittedAt > $deadline;
        if ($late) {
            $reasons[] = self::reason(
                self::CODE_QUOTE_LATE,
                (bool) $resolved['reject_late'] ? self::SEVERITY_ERROR : self::SEVERITY_WARNING,
                'submitted_at',
                '报价于 ' . $submittedAt->format('Y-m-d') . ' 提交，晚于截止日 ' . $deadline->format('Y-m-d')
            );
        }

        $quoteCurrency = strtoupper(self::text(self::firstValue($quote, ['currency', 'currency_code'])));
        if ($quoteCurrency === '') {
            $quoteCurrency = (string) $doc['currency'];
            $reasons[] = self::reason(self::CODE_CURRENCY_INVALID, self::SEVERITY_ERROR, 'currency', '报价缺少币种，无法与 RFQ 币种核对');
        } elseif (preg_match('/^[A-Z]{3,8}$/', $quoteCurrency) !== 1) {
            $reasons[] = self::reason(self::CODE_CURRENCY_INVALID, self::SEVERITY_ERROR, 'currency', '报价币种 ' . $quoteCurrency . ' 不是合法的 3-8 位币种代码');
        } elseif ($quoteCurrency !== $doc['currency']) {
            $reasons[] = self::reason(
                self::CODE_CURRENCY_MISMATCH,
                self::SEVERITY_ERROR,
                'currency',
                '报价币种 ' . $quoteCurrency . ' 与 RFQ 币种 ' . $doc['currency'] . ' 不一致，本引擎不做汇率折算'
            );
        }

        $taxRaw = self::firstValue($quote, ['tax_rate', 'vat_rate']);
        if ($taxRaw === null || trim(self::text($taxRaw)) === '') {
            $taxRate = (float) $resolved['default_tax_rate'];
            $reasons[] = self::reason(
                self::CODE_TAX_RATE_DEFAULTED,
                self::SEVERITY_INFO,
                'tax_rate',
                '报价未提供税率，按默认税率 ' . self::num($taxRate * 100.0) . '% 计算'
            );
        } else {
            $taxRate = self::parseRate($taxRaw, 'quote.tax_rate');
            if ($taxRate < 0.0 || $taxRate > 1.0) {
                $reasons[] = self::reason(
                    self::CODE_TAX_RATE_INVALID,
                    self::SEVERITY_ERROR,
                    'tax_rate',
                    '报价税率 ' . self::num($taxRate) . ' 非法，税率必须在 0-1 之间（或使用 "13%" 形式）'
                );
                $taxRate = max(0.0, min(1.0, $taxRate));
            }
        }

        $paymentRaw = self::firstValue($quote, ['payment_days', 'net_days', 'credit_days', 'payment_term_days', 'payment_terms']);
        $paymentDays = (int) $resolved['default_payment_days'];
        if ($paymentRaw !== null && trim(self::text($paymentRaw)) !== '') {
            $paymentDays = self::parsePaymentDays($paymentRaw, 'quote.payment_days');
            if ($paymentDays < 0 || $paymentDays > 3650) {
                $reasons[] = self::reason(self::CODE_PAYMENT_TERMS_INVALID, self::SEVERITY_ERROR, 'payment_days', '账期天数必须在 0-3650 之间');
                $paymentDays = max(0, min(3650, $paymentDays));
            }
        }

        $qualityRaw = self::firstValue($quote, ['quality_score', 'quality', 'rating']);
        $qualityScore = (float) $resolved['quote_quality_default'];
        if ($qualityRaw !== null && trim(self::text($qualityRaw)) !== '') {
            $qualityScore = self::toFloat($qualityRaw, 'quote.quality_score');
            if ($qualityScore < 0.0 || $qualityScore > 100.0) {
                $reasons[] = self::reason(self::CODE_QUALITY_INVALID, self::SEVERITY_ERROR, 'quality_score', '质量评分必须在 0-100 之间');
                $qualityScore = max(0.0, min(100.0, $qualityScore));
            }
        }

        $quoteMoqRaw = self::firstValue($quote, ['moq', 'min_order_qty', 'minimum_order_quantity']);
        $quoteMoq = $quoteMoqRaw === null ? 0.0 : self::toFloat($quoteMoqRaw, 'quote.moq');
        if ($quoteMoq < 0.0) {
            throw new InvalidArgumentException('quote.moq 不能为负数');
        }

        $quoteLeadRaw = self::firstValue($quote, ['lead_days', 'lead_time_days', 'delivery_days']);
        $quoteLead = $quoteLeadRaw === null ? 0 : self::toInt($quoteLeadRaw, 'quote.lead_days');
        if ($quoteLead < 0 || $quoteLead > $maxLead) {
            $reasons[] = self::reason(
                self::CODE_LEAD_TIME_INVALID,
                self::SEVERITY_ERROR,
                'lead_days',
                '报价交期 ' . $quoteLead . ' 天非法，必须在 0-' . $maxLead . ' 天之间'
            );
            $quoteLead = max(0, min($quoteLead, $maxLead));
        }

        $rfqByNo = [];
        $rfqByPart = [];
        foreach ($doc['lines'] as $rfqLine) {
            $rfqByNo[$rfqLine['line_no']] = $rfqLine;
            $rfqByPart[$rfqLine['material_part']] = $rfqLine;
        }

        $rawLines = self::normalizeLineInput($quote['lines'] ?? null, 'quote.lines');
        if ($rawLines === []) {
            $reasons[] = self::reason(self::CODE_LINE_MISSING, self::SEVERITY_ERROR, 'lines', '报价没有任何明细行');
        }

        $lineRows = [];
        $quotedNos = [];
        $unknown = [];
        $fullQuantityAll = true;
        $linePosition = 0;
        foreach ($rawLines as $rawLine) {
            $linePosition++;
            if (!is_array($rawLine)) {
                throw new InvalidArgumentException('报价第 ' . $linePosition . ' 行明细必须是数组');
            }

            $rawPart = self::text(self::firstValue($rawLine, ['material_part', 'part_no', 'part', 'material', 'sku', 'material_code']));
            $rawNo = self::firstValue($rawLine, ['line_no', 'line', 'rfq_line_no', 'demand_line_no']);
            $lineNo = $rawNo === null || trim(self::text($rawNo)) === ''
                ? null
                : self::toInt($rawNo, 'quote.lines[].line_no');

            $rfqLine = null;
            if ($lineNo !== null && isset($rfqByNo[$lineNo])) {
                $rfqLine = $rfqByNo[$lineNo];
            } elseif ($rawPart !== '' && isset($rfqByPart[$rawPart])) {
                $rfqLine = $rfqByPart[$rawPart];
            }
            if ($rfqLine === null) {
                $label = $rawPart !== '' ? $rawPart : ('#' . (string) ($lineNo ?? $linePosition));
                $unknown[] = $label;
                $reasons[] = self::reason(
                    self::CODE_LINE_UNKNOWN,
                    self::SEVERITY_ERROR,
                    'lines',
                    '报价行 ' . $label . ' 在 RFQ 中不存在',
                    0.0,
                    $quoteCode,
                    $lineNo
                );
                continue;
            }

            $matchedNo = (int) $rfqLine['line_no'];
            if (isset($quotedNos[$matchedNo])) {
                $reasons[] = self::reason(
                    self::CODE_LINE_DUPLICATE,
                    self::SEVERITY_ERROR,
                    'lines',
                    'RFQ 行 ' . $matchedNo . ' 出现多行报价',
                    0.0,
                    $quoteCode,
                    $matchedNo
                );
                continue;
            }

            $priceRaw = self::firstValue($rawLine, ['unit_price', 'price', 'unit_price_tax_excl']);
            if ($priceRaw === null) {
                throw new InvalidArgumentException('报价第 ' . $linePosition . ' 行缺少 unit_price');
            }
            $unitPrice = self::toFloat($priceRaw, 'quote.lines[].unit_price');
            if ($unitPrice <= 0.0) {
                throw new InvalidArgumentException('quote.lines[].unit_price 必须大于 0');
            }

            $supplyRaw = self::firstValue($rawLine, ['quantity', 'qty', 'quoted_quantity']);
            $supplyQty = $supplyRaw === null ? (float) $rfqLine['quantity'] : self::toFloat($supplyRaw, 'quote.lines[].quantity');
            if ($supplyQty <= 0.0) {
                throw new InvalidArgumentException('quote.lines[].quantity 必须大于 0');
            }

            $moqRaw = self::firstValue($rawLine, ['moq', 'min_order_qty']);
            $moq = $moqRaw === null ? $quoteMoq : self::toFloat($moqRaw, 'quote.lines[].moq');
            if ($moq < 0.0) {
                throw new InvalidArgumentException('quote.lines[].moq 不能为负数');
            }

            $leadRaw = self::firstValue($rawLine, ['lead_days', 'lead_time_days', 'delivery_days']);
            $leadDays = $leadRaw === null ? $quoteLead : self::toInt($leadRaw, 'quote.lines[].lead_days');
            if ($leadDays < 0 || $leadDays > $maxLead) {
                $reasons[] = self::reason(
                    self::CODE_LEAD_TIME_INVALID,
                    self::SEVERITY_ERROR,
                    'lead_days',
                    'RFQ 行 ' . $matchedNo . ' 交期 ' . $leadDays . ' 天非法，必须在 0-' . $maxLead . ' 天之间',
                    0.0,
                    $quoteCode,
                    $matchedNo
                );
            }
            $leadSafe = max(0, min($leadDays, $maxLead));

            $demandQty = (float) $rfqLine['quantity'];
            $awardQty = $demandQty;
            if ($moq > 0.0 && $demandQty + $tolerance < $moq) {
                if ((string) $resolved['moq_policy'] === 'round_up') {
                    $awardQty = $moq;
                    $reasons[] = self::reason(
                        self::CODE_MOQ_ROUNDED_UP,
                        self::SEVERITY_WARNING,
                        'moq',
                        'RFQ 行 ' . $matchedNo . ' 需求 ' . self::num($demandQty) . ' 低于 MOQ ' . self::num($moq)
                            . '，按 MOQ 上调采购量并重算金额',
                        $this->money($moq - $demandQty),
                        $quoteCode,
                        $matchedNo
                    );
                } else {
                    $reasons[] = self::reason(
                        self::CODE_MOQ_VIOLATION,
                        self::SEVERITY_ERROR,
                        'moq',
                        'RFQ 行 ' . $matchedNo . ' 需求 ' . self::num($demandQty) . ' 低于报价 MOQ ' . self::num($moq),
                        0.0,
                        $quoteCode,
                        $matchedNo
                    );
                }
            }

            if ($supplyQty + $tolerance < $demandQty) {
                $fullQuantityAll = false;
                $shortQty = $this->money($demandQty - $supplyQty);
                if ((bool) $resolved['allow_partial_quantity']) {
                    $awardQty = min($awardQty, $supplyQty);
                    $reasons[] = self::reason(
                        self::CODE_QTY_SHORT,
                        self::SEVERITY_WARNING,
                        'quantity',
                        'RFQ 行 ' . $matchedNo . ' 报价可供量 ' . self::num($supplyQty) . ' 少于需求 ' . self::num($demandQty)
                            . '，按可供量授标，缺口 ' . self::num($shortQty),
                        $shortQty,
                        $quoteCode,
                        $matchedNo
                    );
                } else {
                    $reasons[] = self::reason(
                        self::CODE_QTY_SHORT,
                        self::SEVERITY_ERROR,
                        'quantity',
                        'RFQ 行 ' . $matchedNo . ' 报价可供量 ' . self::num($supplyQty) . ' 少于需求 ' . self::num($demandQty),
                        $shortQty,
                        $quoteCode,
                        $matchedNo
                    );
                }
            }

            $promised = $asOf->modify('+' . $leadSafe . ' days');
            $needDate = $rfqLine['need_date'] !== null ? self::parseDate($rfqLine['need_date'], 'rfq.lines[].need_date') : null;
            $onTime = $needDate === null || $promised <= $needDate;
            if (!$onTime) {
                $reasons[] = self::reason(
                    self::CODE_LEAD_TIME_EXCEEDED,
                    (bool) $resolved['strict_lead_time'] ? self::SEVERITY_ERROR : self::SEVERITY_WARNING,
                    'lead_days',
                    'RFQ 行 ' . $matchedNo . ' 交期 ' . $leadSafe . ' 天，预计 ' . $promised->format('Y-m-d')
                        . ' 到货，晚于需求日 ' . $needDate->format('Y-m-d'),
                    0.0,
                    $quoteCode,
                    $matchedNo
                );
            }

            $lineAmount = $this->money($awardQty * $unitPrice);
            $quotedNos[$matchedNo] = true;
            $lineRows[] = [
                'line_no' => (int) $rfqLine['line_no'],
                'material_part' => $rfqLine['material_part'],
                'material_name' => $rfqLine['material_name'],
                'demand_quantity' => $demandQty,
                'supply_quantity' => $supplyQty,
                'award_quantity' => $awardQty,
                'moq' => $moq,
                'unit_price' => $unitPrice,
                'line_amount' => $lineAmount,
                'lead_days' => $leadSafe,
                'promised_date' => $promised->format('Y-m-d'),
                'need_date' => $rfqLine['need_date'],
                'on_time' => $onTime,
                'full_quantity' => $supplyQty + $tolerance >= $demandQty,
            ];
        }

        $missing = [];
        foreach ($doc['lines'] as $rfqLine) {
            if (isset($quotedNos[$rfqLine['line_no']])) {
                continue;
            }
            $missing[] = [
                'line_no' => (int) $rfqLine['line_no'],
                'material_part' => $rfqLine['material_part'],
                'quantity' => $rfqLine['quantity'],
            ];
            $reasons[] = self::reason(
                self::CODE_LINE_MISSING,
                (bool) $resolved['require_all_lines'] ? self::SEVERITY_ERROR : self::SEVERITY_WARNING,
                'lines',
                '报价缺少 RFQ 行 ' . $rfqLine['line_no'] . '（' . $rfqLine['material_part'] . '）',
                0.0,
                $quoteCode,
                (int) $rfqLine['line_no']
            );
        }

        $subtotal = 0.0;
        $leadMax = 0;
        foreach ($lineRows as $lineRow) {
            $subtotal += (float) $lineRow['line_amount'];
            $leadMax = max($leadMax, (int) $lineRow['lead_days']);
        }
        $subtotal = $this->money($subtotal);
        $taxAmount = $this->money($subtotal * $taxRate);
        $total = $this->money($subtotal + $taxAmount);

        $declaredTaxRaw = self::firstValue($quote, ['tax_amount', 'vat_amount']);
        $declaredTaxAmount = $declaredTaxRaw === null ? null : self::toFloat($declaredTaxRaw, 'quote.tax_amount');
        if ($declaredTaxAmount !== null && abs($declaredTaxAmount - $taxAmount) > $tolerance) {
            $reasons[] = self::reason(
                self::CODE_TAX_AMOUNT_MISMATCH,
                (bool) $resolved['strict_totals'] ? self::SEVERITY_ERROR : self::SEVERITY_WARNING,
                'tax_amount',
                '报价声明税额 ' . self::num($declaredTaxAmount) . ' 与按税率计算税额 ' . self::num($taxAmount) . ' 不一致',
                $this->money($declaredTaxAmount - $taxAmount),
                $quoteCode
            );
        }

        $declaredTotalRaw = self::firstValue($quote, ['total_amount', 'declared_total', 'total', 'amount']);
        $declaredTotal = $declaredTotalRaw === null ? null : self::toFloat($declaredTotalRaw, 'quote.total_amount');
        if ($declaredTotal !== null && abs($declaredTotal - $total) > $tolerance) {
            $reasons[] = self::reason(
                self::CODE_TOTAL_MISMATCH,
                (bool) $resolved['strict_totals'] ? self::SEVERITY_ERROR : self::SEVERITY_WARNING,
                'total_amount',
                '报价声明总额 ' . self::num($declaredTotal) . ' 与计算总额 ' . self::num($total) . ' 不一致',
                $this->money($declaredTotal - $total),
                $quoteCode
            );
        }

        $expected = count($doc['lines']);
        $coversAll = $expected > 0 && count($quotedNos) === $expected && $missing === [];
        $valid = true;
        foreach ($reasons as $reason) {
            if ($reason['severity'] === self::SEVERITY_ERROR) {
                $valid = false;
                break;
            }
        }

        $reasons = self::sortReasons($reasons);
        $errorCodes = [];
        $warningCodes = [];
        foreach ($reasons as $reason) {
            if ($reason['severity'] === self::SEVERITY_ERROR) {
                $errorCodes[] = $reason['code'];
            } elseif ($reason['severity'] === self::SEVERITY_WARNING) {
                $warningCodes[] = $reason['code'];
            }
        }

        return [
            'position' => $position,
            'quote_code' => $quoteCode,
            'supplier_key' => $supplierCode !== '' ? $supplierCode : 'quote:' . $quoteCode,
            'supplier_code' => $supplierCode,
            'supplier_name' => $supplierName,
            'currency' => $quoteCurrency,
            'status' => $status,
            'valid' => $valid,
            'invited' => $invited,
            'late' => $late,
            'expired' => $expired,
            'as_of' => $asOf->format('Y-m-d'),
            'deadline' => $doc['deadline'],
            'submitted_at' => $submittedAt === null ? null : $submittedAt->format('Y-m-d'),
            'valid_until' => $validUntil === null ? null : $validUntil->format('Y-m-d'),
            'tax_rate' => $taxRate,
            'payment_days' => $paymentDays,
            'quality_score' => $qualityScore,
            'lines' => $lineRows,
            'line_count' => count($lineRows),
            'expected_line_count' => $expected,
            'unknown_lines' => $unknown,
            'missing_lines' => $missing,
            'covers_all_lines' => $coversAll,
            'full_coverage' => $coversAll && $fullQuantityAll,
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'total' => $total,
            'declared_total' => $declaredTotal,
            'declared_tax_amount' => $declaredTaxAmount,
            'lead_days_max' => $leadMax,
            'superseded' => false,
            'superseded_by' => null,
            'reasons' => $reasons,
            'summary' => self::summarize($reasons),
            'error_codes' => $errorCodes,
            'warning_codes' => $warningCodes,
        ];
    }

    // ================================================================ 内部：评分

    /**
     * @param array<string, mixed> $model
     * @return array<string, mixed>
     */
    private function supplierRow(array $model): array
    {
        $reasonCodes = [];
        foreach ($model['reasons'] as $reason) {
            $reasonCodes[] = $reason['code'];
        }

        return [
            'supplier_key' => $this->supplierKey($model),
            'supplier_code' => $model['supplier_code'],
            'supplier_name' => $model['supplier_name'],
            'quote_code' => $model['quote_code'],
            'valid' => (bool) $model['valid'],
            'superseded' => (bool) $model['superseded'],
            'status' => (bool) $model['superseded']
                ? 'superseded'
                : ((bool) $model['valid'] ? 'qualified' : 'disqualified'),
            'evaluated_total' => $model['subtotal'],
            'tax_amount' => $model['tax_amount'],
            'total' => $model['total'],
            'lead_days_max' => $model['lead_days_max'],
            'payment_days' => $model['payment_days'],
            'quality_score' => $model['quality_score'],
            'covers_all_lines' => (bool) $model['covers_all_lines'],
            'line_count' => $model['line_count'],
            'composite_score' => 0.0,
            'price_score' => 0.0,
            'lead_score' => 0.0,
            'terms_score' => 0.0,
            'rank' => null,
            'reason_codes' => $reasonCodes,
            'reasons' => (bool) $model['valid'] ? [] : $model['reasons'],
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, float> $weights
     * @return list<array<string, mixed>>
     */
    private function applySupplierScores(array $rows, array $weights): array
    {
        $eligible = [];
        foreach ($rows as $index => $row) {
            if ((bool) $row['valid'] && !(bool) $row['superseded']) {
                $eligible[] = $index;
            }
        }
        if ($eligible === []) {
            return $rows;
        }

        $covering = [];
        foreach ($eligible as $index) {
            if ((bool) $rows[$index]['covers_all_lines']) {
                $covering[] = $index;
            }
        }
        $basis = $covering !== [] ? $covering : $eligible;

        $minTotal = null;
        foreach ($basis as $index) {
            $total = (float) $rows[$index]['evaluated_total'];
            $minTotal = $minTotal === null ? $total : min($minTotal, $total);
        }
        $minTotal = $minTotal ?? 0.0;

        $leads = [];
        $termDays = [];
        foreach ($eligible as $index) {
            $leads[] = (float) $rows[$index]['lead_days_max'];
            $termDays[] = (float) $rows[$index]['payment_days'];
        }
        $minLead = min($leads);
        $maxLead = max($leads);
        $minDays = min($termDays);
        $maxDays = max($termDays);

        $weightSum = array_sum($weights);
        if ($weightSum <= 0.0) {
            $weightSum = 1.0;
        }

        foreach ($eligible as $index) {
            $total = (float) $rows[$index]['evaluated_total'];
            $priceScore = $total > 0.0 ? min(100.0, 100.0 * $minTotal / $total) : 0.0;

            $lead = (float) $rows[$index]['lead_days_max'];
            $leadScore = ($maxLead - $minLead) > 0.000001
                ? 100.0 * ($maxLead - $lead) / ($maxLead - $minLead)
                : 100.0;

            $days = (float) $rows[$index]['payment_days'];
            $termsScore = ($maxDays - $minDays) > 0.000001
                ? 100.0 * ($days - $minDays) / ($maxDays - $minDays)
                : 100.0;

            $quality = max(0.0, min(100.0, (float) $rows[$index]['quality_score']));
            $composite = (
                $weights['price'] * $priceScore
                + $weights['lead_time'] * $leadScore
                + $weights['payment_terms'] * $termsScore
                + $weights['quality'] * $quality
            ) / $weightSum;

            $rows[$index]['price_score'] = round($priceScore, 2);
            $rows[$index]['lead_score'] = round($leadScore, 2);
            $rows[$index]['terms_score'] = round($termsScore, 2);
            $rows[$index]['composite_score'] = round($composite, 2);
        }

        usort($eligible, function (int $left, int $right) use ($rows): int {
            $a = $rows[$left];
            $b = $rows[$right];
            if ($a['composite_score'] !== $b['composite_score']) {
                return $a['composite_score'] > $b['composite_score'] ? -1 : 1;
            }
            if ($a['evaluated_total'] !== $b['evaluated_total']) {
                return $a['evaluated_total'] < $b['evaluated_total'] ? -1 : 1;
            }
            if ($a['lead_days_max'] !== $b['lead_days_max']) {
                return $a['lead_days_max'] < $b['lead_days_max'] ? -1 : 1;
            }

            return $a['supplier_key'] <=> $b['supplier_key'];
        });

        $ranked = [];
        foreach ($eligible as $rank => $index) {
            $row = $rows[$index];
            $row['rank'] = $rank + 1;
            $ranked[] = $row;
        }

        $rest = [];
        foreach ($rows as $index => $row) {
            if (!in_array($index, $eligible, true)) {
                $row['rank'] = null;
                $rest[] = $row;
            }
        }

        return array_merge($ranked, $rest);
    }

    /**
     * @param list<array<string, mixed>> $refs
     * @param array<string, float> $weights
     * @return list<array<string, mixed>>
     */
    private function applyLineScores(array $refs, array $weights): array
    {
        if ($refs === []) {
            return [];
        }

        $amounts = [];
        $leads = [];
        $termDays = [];
        foreach ($refs as $ref) {
            $amounts[] = (float) $ref['line_amount'];
            $leads[] = (float) $ref['lead_days'];
            $termDays[] = (float) $ref['payment_days'];
        }
        $minAmount = min($amounts);
        $minLead = min($leads);
        $maxLead = max($leads);
        $minDays = min($termDays);
        $maxDays = max($termDays);

        $weightSum = array_sum($weights);
        if ($weightSum <= 0.0) {
            $weightSum = 1.0;
        }

        foreach ($refs as $index => $ref) {
            $amount = (float) $ref['line_amount'];
            $priceScore = $amount > 0.0 ? min(100.0, 100.0 * $minAmount / $amount) : 0.0;

            $lead = (float) $ref['lead_days'];
            $leadScore = ($maxLead - $minLead) > 0.000001
                ? 100.0 * ($maxLead - $lead) / ($maxLead - $minLead)
                : 100.0;

            $days = (float) $ref['payment_days'];
            $termsScore = ($maxDays - $minDays) > 0.000001
                ? 100.0 * ($days - $minDays) / ($maxDays - $minDays)
                : 100.0;

            $quality = max(0.0, min(100.0, (float) $ref['quality_score']));
            $composite = (
                $weights['price'] * $priceScore
                + $weights['lead_time'] * $leadScore
                + $weights['payment_terms'] * $termsScore
                + $weights['quality'] * $quality
            ) / $weightSum;

            $refs[$index]['price_score'] = round($priceScore, 2);
            $refs[$index]['lead_score'] = round($leadScore, 2);
            $refs[$index]['terms_score'] = round($termsScore, 2);
            $refs[$index]['line_score'] = round($composite, 2);
        }

        usort($refs, fn (array $a, array $b): int => $this->compareLineRefs($a, $b));
        foreach ($refs as $index => $ref) {
            $refs[$index]['rank'] = $index + 1;
        }

        return $refs;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private function compareLineRefs(array $a, array $b): int
    {
        if ($a['line_score'] !== $b['line_score']) {
            return $a['line_score'] > $b['line_score'] ? -1 : 1;
        }
        if ($a['line_amount'] !== $b['line_amount']) {
            return $a['line_amount'] < $b['line_amount'] ? -1 : 1;
        }
        if ($a['lead_days'] !== $b['lead_days']) {
            return $a['lead_days'] < $b['lead_days'] ? -1 : 1;
        }

        return $a['supplier_key'] <=> $b['supplier_key'];
    }

    // ================================================================ 内部：授标方案

    /**
     * @param list<array<string, mixed>> $models
     * @param array<string, array<string, mixed>> $rowByKey
     * @return list<array<string, mixed>>
     */
    private function sortModelsByRank(array $models, array $rowByKey): array
    {
        usort($models, function (array $a, array $b) use ($rowByKey): int {
            $keyA = $this->supplierKey($a);
            $keyB = $this->supplierKey($b);
            $rankA = $rowByKey[$keyA]['rank'] ?? PHP_INT_MAX;
            $rankB = $rowByKey[$keyB]['rank'] ?? PHP_INT_MAX;
            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            return $keyA <=> $keyB;
        });

        return $models;
    }

    /**
     * @param array<string, mixed> $doc
     * @param list<array<string, mixed>> $validModels
     * @param array<string, array<string, mixed>> $rowByKey
     * @return array<string, mixed>|null
     */
    private function planSingle(array $doc, array $validModels, array $rowByKey): ?array
    {
        $ordered = $this->sortModelsByRank($validModels, $rowByKey);
        foreach ($ordered as $model) {
            if (!(bool) $model['covers_all_lines']) {
                continue;
            }
            $key = $this->supplierKey($model);
            $row = $rowByKey[$key] ?? null;
            if ($row === null || $row['rank'] === null) {
                continue;
            }
            $assignments = [];
            $complete = true;
            foreach ($doc['lines'] as $rfqLine) {
                $line = $this->findModelLine($model, $rfqLine['line_no']);
                if ($line === null) {
                    $complete = false;
                    break;
                }
                $assignments[] = ['rfq_line' => $rfqLine, 'line' => $line];
            }
            if (!$complete || $assignments === []) {
                continue;
            }
            $entry = $this->composeAward($model, $row, $assignments, false);

            return [
                'awards' => [$entry],
                'line_awards' => $this->lineAwardsFromModel($model, $assignments),
                'uncovered' => [],
                'complete' => true,
                'keys' => [$key],
                'supplier_count' => 1,
                'total' => (float) $entry['total'],
                'assignments' => [$key => $assignments],
            ];
        }

        return null;
    }

    /**
     * 行级拆单：先按综合得分选种子供应商，再补齐未覆盖行，逐行按行得分授标。
     *
     * @param array<string, mixed> $doc
     * @param array<string, mixed> $comparison
     * @param list<array<string, mixed>> $validModels
     * @param array<string, array<string, mixed>> $rowByKey
     * @param array<string, mixed> $resolved
     * @return array<string, mixed>
     */
    private function planSplit(array $doc, array $comparison, array $validModels, array $rowByKey, array $resolved): array
    {
        $cap = (int) $resolved['max_suppliers'];
        $eligible = $this->sortModelsByRank($validModels, $rowByKey);

        $selected = [];
        foreach ($eligible as $model) {
            if (count($selected) >= $cap) {
                break;
            }
            $selected[$this->supplierKey($model)] = $model;
        }

        // 未覆盖行补齐：优先选择能覆盖最多未覆盖行的报价；受拆单上限约束。
        $guard = 0;
        while (true) {
            $guard++;
            if ($guard > 100) {
                break;
            }
            $uncoveredLines = [];
            foreach ($doc['lines'] as $rfqLine) {
                $covered = false;
                foreach ($selected as $model) {
                    if ($this->findModelLine($model, $rfqLine['line_no']) !== null) {
                        $covered = true;
                        break;
                    }
                }
                if (!$covered) {
                    $uncoveredLines[] = $rfqLine;
                }
            }
            if ($uncoveredLines === []) {
                break;
            }

            $candidate = null;
            $bestCover = 0;
            foreach ($eligible as $model) {
                $key = $this->supplierKey($model);
                if (isset($selected[$key])) {
                    continue;
                }
                $cover = 0;
                foreach ($uncoveredLines as $rfqLine) {
                    if ($this->findModelLine($model, $rfqLine['line_no']) !== null) {
                        $cover++;
                    }
                }
                if ($cover > $bestCover) {
                    $bestCover = $cover;
                    $candidate = $model;
                }
            }
            if ($candidate === null) {
                break;
            }
            if (count($selected) >= $cap && (bool) $resolved['hard_supplier_cap']) {
                break;
            }
            $selected[$this->supplierKey($candidate)] = $candidate;
        }

        $refIndex = [];
        foreach ($comparison['lines'] as $lineRow) {
            foreach ($lineRow['quotes'] as $ref) {
                $refIndex[$lineRow['line_no']][$ref['supplier_key']] = $ref;
            }
        }

        $assignments = [];
        $lineAwards = [];
        foreach ($doc['lines'] as $rfqLine) {
            $bestRef = null;
            $bestKey = null;
            foreach ($selected as $key => $model) {
                $ref = $refIndex[$rfqLine['line_no']][$key] ?? null;
                if ($ref === null) {
                    continue;
                }
                if ($bestRef === null || $this->compareLineRefs($ref, $bestRef) < 0) {
                    $bestRef = $ref;
                    $bestKey = $key;
                }
            }
            if ($bestRef === null || $bestKey === null) {
                continue;
            }
            $model = $selected[$bestKey];
            $line = $this->findModelLine($model, $rfqLine['line_no']);
            if ($line === null) {
                continue;
            }
            $assignments[$bestKey][] = ['rfq_line' => $rfqLine, 'line' => $line];
            $lineAwards[(int) $rfqLine['line_no']] = [
                'line_no' => (int) $rfqLine['line_no'],
                'supplier_key' => $bestKey,
                'supplier_code' => $model['supplier_code'],
                'unit_price' => $line['unit_price'],
                'line_amount' => $line['line_amount'],
                'lead_days' => $line['lead_days'],
                'payment_days' => $model['payment_days'],
            ];
        }

        $awards = [];
        $keys = [];
        $orderedKeys = array_keys($selected);
        foreach ($orderedKeys as $key) {
            if (!isset($assignments[$key]) || $assignments[$key] === []) {
                continue;
            }
            $model = $selected[$key];
            $row = $rowByKey[$key] ?? null;
            if ($row === null) {
                continue;
            }
            $awards[] = $this->composeAward($model, $row, $assignments[$key], true);
            $keys[] = $key;
        }

        $uncovered = [];
        foreach ($doc['lines'] as $rfqLine) {
            if (!isset($lineAwards[(int) $rfqLine['line_no']])) {
                $uncovered[] = $rfqLine;
            }
        }

        $total = 0.0;
        foreach ($awards as $award) {
            $total += (float) $award['total'];
        }

        return [
            'awards' => $awards,
            'line_awards' => $lineAwards,
            'uncovered' => $uncovered,
            'complete' => $uncovered === [],
            'keys' => $keys,
            'supplier_count' => count($awards),
            'total' => $this->money($total),
            'assignments' => $assignments,
        ];
    }

    /**
     * 最佳努力方案：取综合排名最高的有效报价，能覆盖多少行就授多少行。
     *
     * @param array<string, mixed> $doc
     * @param list<array<string, mixed>> $validModels
     * @param array<string, array<string, mixed>> $rowByKey
     * @return array<string, mixed>|null
     */
    private function planBestModel(array $doc, array $validModels, array $rowByKey): ?array
    {
        $ordered = $this->sortModelsByRank($validModels, $rowByKey);
        $model = $ordered[0] ?? null;
        if ($model === null) {
            return null;
        }
        $key = $this->supplierKey($model);
        $row = $rowByKey[$key] ?? null;
        if ($row === null) {
            return null;
        }

        $assignments = [];
        $lineAwards = [];
        foreach ($doc['lines'] as $rfqLine) {
            $line = $this->findModelLine($model, $rfqLine['line_no']);
            if ($line === null) {
                continue;
            }
            $assignments[] = ['rfq_line' => $rfqLine, 'line' => $line];
            $lineAwards[(int) $rfqLine['line_no']] = [
                'line_no' => (int) $rfqLine['line_no'],
                'supplier_key' => $key,
                'supplier_code' => $model['supplier_code'],
                'unit_price' => $line['unit_price'],
                'line_amount' => $line['line_amount'],
                'lead_days' => $line['lead_days'],
                'payment_days' => $model['payment_days'],
            ];
        }
        if ($assignments === []) {
            return null;
        }

        $uncovered = [];
        foreach ($doc['lines'] as $rfqLine) {
            if (!isset($lineAwards[(int) $rfqLine['line_no']])) {
                $uncovered[] = $rfqLine;
            }
        }

        $entry = $this->composeAward($model, $row, $assignments, true);

        return [
            'awards' => [$entry],
            'line_awards' => $lineAwards,
            'uncovered' => $uncovered,
            'complete' => $uncovered === [],
            'keys' => [$key],
            'supplier_count' => 1,
            'total' => (float) $entry['total'],
            'assignments' => [$key => $assignments],
        ];
    }

    /**
     * @param array<string, mixed> $model
     * @param array<string, mixed> $row
     * @param list<array{rfq_line:array<string,mixed>,line:array<string,mixed>}> $assignments
     * @return array<string, mixed>
     */
    private function composeAward(array $model, array $row, array $assignments, bool $partial): array
    {
        $lines = [];
        $subtotal = 0.0;
        $leadMax = 0;
        foreach ($assignments as $pair) {
            $line = $pair['line'];
            $lines[] = [
                'line_no' => (int) $line['line_no'],
                'material_part' => $line['material_part'],
                'material_name' => $line['material_name'],
                'quantity' => $line['award_quantity'],
                'unit_price' => $line['unit_price'],
                'line_amount' => $line['line_amount'],
                'lead_days' => $line['lead_days'],
                'moq' => $line['moq'],
                'need_date' => $line['need_date'],
                'promised_date' => $line['promised_date'],
            ];
            $subtotal += (float) $line['line_amount'];
            $leadMax = max($leadMax, (int) $line['lead_days']);
        }
        $subtotal = $this->money($subtotal);
        $taxRate = (float) $model['tax_rate'];
        $taxAmount = $this->money($subtotal * $taxRate);
        $total = $this->money($subtotal + $taxAmount);

        return [
            'supplier_key' => $this->supplierKey($model),
            'supplier_code' => $model['supplier_code'],
            'supplier_name' => $model['supplier_name'],
            'quote_code' => $model['quote_code'],
            'currency' => $model['currency'],
            'lines' => $lines,
            'line_count' => count($lines),
            'subtotal' => $subtotal,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'total' => $total,
            'lead_days_max' => $leadMax,
            'payment_days' => $model['payment_days'],
            'composite_score' => $row['composite_score'] ?? null,
            'rank' => $row['rank'] ?? null,
            'partial' => $partial,
        ];
    }

    /**
     * @param array<string, mixed> $model
     * @param list<array{rfq_line:array<string,mixed>,line:array<string,mixed>}> $assignments
     * @return array<int, array<string, mixed>>
     */
    private function lineAwardsFromModel(array $model, array $assignments): array
    {
        $key = $this->supplierKey($model);
        $map = [];
        foreach ($assignments as $pair) {
            $line = $pair['line'];
            $map[(int) $line['line_no']] = [
                'line_no' => (int) $line['line_no'],
                'supplier_key' => $key,
                'supplier_code' => $model['supplier_code'],
                'unit_price' => $line['unit_price'],
                'line_amount' => $line['line_amount'],
                'lead_days' => $line['lead_days'],
                'payment_days' => $model['payment_days'],
            ];
        }

        return $map;
    }

    /**
     * @param list<array<string, mixed>> $awards
     * @param array<string, mixed> $doc
     * @return array<string, mixed>
     */
    private function buildTotals(array $awards, array $doc, ?float $singleTotal): array
    {
        $subtotal = 0.0;
        $taxAmount = 0.0;
        $total = 0.0;
        $lineCount = 0;
        foreach ($awards as $award) {
            $subtotal += (float) $award['subtotal'];
            $taxAmount += (float) $award['tax_amount'];
            $total += (float) $award['total'];
            $lineCount += (int) $award['line_count'];
        }
        $subtotal = $this->money($subtotal);
        $taxAmount = $this->money($taxAmount);
        $total = $this->money($total);

        $budgetTotal = 0.0;
        $budgetComplete = true;
        foreach ($doc['lines'] as $line) {
            if ($line['budget_amount'] === null) {
                $budgetComplete = false;
                continue;
            }
            $budgetTotal += (float) $line['budget_amount'];
        }
        $budgetAmount = $budgetComplete ? $this->money($budgetTotal) : null;

        return [
            'currency' => $doc['currency'],
            'supplier_count' => count($awards),
            'line_count' => $lineCount,
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'total' => $total,
            'budget_amount' => $budgetAmount,
            'savings_vs_budget' => $budgetAmount === null ? null : $this->money($budgetAmount - $subtotal),
            'single_best_total' => $singleTotal === null ? null : $this->money($singleTotal),
            'savings_vs_single' => $singleTotal === null ? null : $this->money($singleTotal - $total),
        ];
    }

    /**
     * @param list<array<string, mixed>> $models
     * @param array<string, bool> $awardKeys
     * @param array<string, mixed> $comparison
     * @param array<int, array<string, mixed>> $lineAwards
     * @param array<string, mixed> $resolved
     * @return list<array<string, mixed>>
     */
    private function buildNotAwarded(array $models, array $awardKeys, array $comparison, array $lineAwards, string $mode, array $resolved): array
    {
        $bestLineSupplier = [];
        foreach ($comparison['lines'] as $lineRow) {
            if (isset($lineRow['quotes'][0])) {
                $bestLineSupplier[(int) $lineRow['line_no']] = $lineRow['quotes'][0]['supplier_key'];
            }
        }

        $awardedLineNos = array_keys($lineAwards);
        $rows = [];
        foreach ($models as $model) {
            $key = $this->supplierKey($model);
            if (isset($awardKeys[$key])) {
                continue;
            }

            if ((bool) $model['superseded']) {
                $rows[] = [
                    'supplier_key' => $key,
                    'supplier_code' => $model['supplier_code'],
                    'supplier_name' => $model['supplier_name'],
                    'quote_code' => $model['quote_code'],
                    'status' => 'superseded',
                    'reason_code' => self::CODE_QUOTE_DUPLICATE,
                    'message' => '存在更新版本报价 ' . (string) ($model['superseded_by'] ?? '') . '，本版本不参与授标',
                    'lost_lines' => $awardedLineNos,
                    'won_lines' => [],
                    'score' => null,
                    'evaluated_total' => $model['subtotal'],
                    'validation_reason_codes' => [],
                ];
                continue;
            }

            if (!(bool) $model['valid']) {
                $firstError = null;
                foreach ($model['reasons'] as $reason) {
                    if ($reason['severity'] === self::SEVERITY_ERROR) {
                        $firstError = $reason;
                        break;
                    }
                }
                $errorCodes = [];
                foreach ($model['reasons'] as $reason) {
                    if ($reason['severity'] === self::SEVERITY_ERROR) {
                        $errorCodes[] = $reason['code'];
                    }
                }
                $rows[] = [
                    'supplier_key' => $key,
                    'supplier_code' => $model['supplier_code'],
                    'supplier_name' => $model['supplier_name'],
                    'quote_code' => $model['quote_code'],
                    'status' => 'disqualified',
                    'reason_code' => $firstError['code'] ?? self::CODE_NOT_SELECTED_DISQUALIFIED,
                    'message' => $firstError['message'] ?? '报价未通过校验',
                    'lost_lines' => $awardedLineNos,
                    'won_lines' => [],
                    'score' => null,
                    'evaluated_total' => $model['subtotal'],
                    'validation_reason_codes' => $errorCodes,
                ];
                continue;
            }

            $row = null;
            foreach ($comparison['suppliers'] as $supplierRow) {
                if ($supplierRow['supplier_key'] === $key) {
                    $row = $supplierRow;
                    break;
                }
            }

            $wouldWin = [];
            foreach ($bestLineSupplier as $lineNo => $bestKey) {
                if ($bestKey === $key) {
                    $wouldWin[] = $lineNo;
                }
            }

            if ($mode === self::MODE_SINGLE || $mode === self::MODE_NONE) {
                $delta = '';
                if ($row !== null && $row['composite_score'] !== null) {
                    $delta = '（综合得分 ' . self::num((float) $row['composite_score']) . '）';
                }
                $reasonCode = self::CODE_NOT_SELECTED_SCORE;
                $message = '综合得分低于中标供应商' . $delta;
            } elseif ($wouldWin !== []) {
                $reasonCode = self::CODE_NOT_SELECTED_CAP;
                $message = '受最多 ' . (int) $resolved['max_suppliers'] . ' 家供应商拆单上限限制，未纳入本次授标；其报价在行 '
                    . implode(',', $wouldWin) . ' 更具优势';
            } else {
                $reasonCode = self::CODE_NOT_SELECTED_LINES;
                $message = '未在任何行取得最高行得分，本次未授标';
            }

            $rows[] = [
                'supplier_key' => $key,
                'supplier_code' => $model['supplier_code'],
                'supplier_name' => $model['supplier_name'],
                'quote_code' => $model['quote_code'],
                'status' => 'not_selected',
                'reason_code' => $reasonCode,
                'message' => $message,
                'lost_lines' => $awardedLineNos,
                'won_lines' => [],
                'score' => $row['composite_score'] ?? null,
                'evaluated_total' => $model['subtotal'],
                'validation_reason_codes' => [],
            ];
        }

        return $rows;
    }

    // ================================================================ 内部：通用

    /**
     * @param array<string, mixed> $model
     */
    private function supplierKey(array $model): string
    {
        $code = (string) ($model['supplier_code'] ?? '');

        return $code !== '' ? $code : 'quote:' . (string) ($model['quote_code'] ?? '');
    }

    /**
     * @param array<string, mixed> $model
     * @return array<string, mixed>|null
     */
    private function findModelLine(array $model, int $lineNo): ?array
    {
        foreach ($model['lines'] as $line) {
            if ((int) $line['line_no'] === $lineNo) {
                return $line;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function money(float $value): float
    {
        return round($value, $this->scale);
    }

    private function ratio(float $value): float
    {
        return round($value, 4);
    }

    private static function num(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $keys
     */
    private static function firstValue(array $row, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row) && self::hasValue($row[$key])) {
                return $row[$key];
            }
        }

        return null;
    }

    private static function hasValue(mixed $value): bool
    {
        if ($value === null) {
            return false;
        }
        if (is_string($value)) {
            return trim($value) !== '';
        }

        return true;
    }

    private static function text(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_array($value) || is_object($value)) {
            throw new InvalidArgumentException('期望标量文本，收到数组或对象');
        }

        return trim((string) $value);
    }

    private static function toFloat(mixed $value, string $field): float
    {
        if (is_int($value) || is_float($value)) {
            $number = (float) $value;
        } else {
            $text = self::text($value);
            if ($text === '' || !is_numeric($text)) {
                throw new InvalidArgumentException($field . ' 必须是数字');
            }
            $number = (float) $text;
        }
        if (is_nan($number) || is_infinite($number)) {
            throw new InvalidArgumentException($field . ' 必须是有限数字');
        }

        return $number;
    }

    private static function toInt(mixed $value, string $field): int
    {
        $number = self::toFloat($value, $field);
        if (abs($number - round($number)) > 0.000001) {
            throw new InvalidArgumentException($field . ' 必须是整数');
        }

        return (int) round($number);
    }

    private static function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return $value !== 0;
        }
        $text = strtolower(self::text($value));

        return !in_array($text, ['', '0', 'false', 'no', 'off', 'n'], true);
    }

    private static function parseRate(mixed $value, string $field): float
    {
        $text = self::text($value);
        if (str_ends_with($text, '%')) {
            $number = self::toFloat(substr($text, 0, -1), $field);

            return $number / 100.0;
        }

        return self::toFloat($text, $field);
    }

    private static function parsePaymentDays(mixed $value, string $field): int
    {
        $text = strtolower(self::text($value));
        if ($text === '') {
            return 0;
        }
        $aliases = [
            'prepay' => 0,
            'prepaid' => 0,
            'advance' => 0,
            'cod' => 0,
            'cash' => 0,
            'cash_on_delivery' => 0,
            '预付' => 0,
            '款到发货' => 0,
            '货到付款' => 0,
        ];
        if (isset($aliases[$text])) {
            return $aliases[$text];
        }
        if (preg_match('/(\d+)/', $text, $matches) === 1) {
            return (int) $matches[1];
        }

        return self::toInt($value, $field);
    }

    private static function parseDate(mixed $value, string $field): DateTimeImmutable
    {
        $text = self::text($value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T].*)?$/', $text, $matches) !== 1) {
            throw new InvalidArgumentException($field . ' 必须是 YYYY-MM-DD 日期');
        }
        $normalized = $matches[1] . '-' . $matches[2] . '-' . $matches[3];
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $normalized);
        if ($date === false || $date->format('Y-m-d') !== $normalized) {
            throw new InvalidArgumentException($field . ' 不是合法日期：' . $text);
        }

        return $date;
    }

    private static function parseOptionalDate(mixed $value, string $field): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }
        $text = self::text($value);
        if ($text === '') {
            return null;
        }

        return self::parseDate($text, $field);
    }

    /**
     * @return array<string, mixed>
     */
    private static function reason(
        string $code,
        string $severity,
        string $field,
        string $message,
        float $amount = 0.0,
        ?string $ref = null,
        ?int $lineNo = null
    ): array {
        return [
            'code' => $code,
            'severity' => $severity,
            'field' => $field,
            'message' => $message,
            'amount' => $amount,
            'ref' => $ref,
            'line_no' => $lineNo,
        ];
    }

    /**
     * @param list<array<string, mixed>> $reasons
     * @return list<array<string, mixed>>
     */
    private static function sortReasons(array $reasons): array
    {
        $indexed = [];
        foreach ($reasons as $index => $reason) {
            $indexed[] = [self::SEVERITY_RANK[$reason['severity']] ?? 9, $index, $reason];
        }
        usort($indexed, static fn (array $a, array $b): int => ($a[0] <=> $b[0]) ?: ($a[1] <=> $b[1]));

        return array_map(static fn (array $row): array => $row[2], $indexed);
    }

    /**
     * @param list<array<string, mixed>> $reasons
     * @return array{total:int,errors:int,warnings:int,infos:int,codes:list<string>}
     */
    private static function summarize(array $reasons): array
    {
        $counts = [
            self::SEVERITY_ERROR => 0,
            self::SEVERITY_WARNING => 0,
            self::SEVERITY_INFO => 0,
        ];
        $codes = [];
        foreach ($reasons as $reason) {
            $severity = $reason['severity'] ?? self::SEVERITY_INFO;
            $counts[$severity] = ($counts[$severity] ?? 0) + 1;
            $code = (string) ($reason['code'] ?? '');
            if ($code !== '' && !in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }

        return [
            'total' => count($reasons),
            'errors' => $counts[self::SEVERITY_ERROR],
            'warnings' => $counts[self::SEVERITY_WARNING],
            'infos' => $counts[self::SEVERITY_INFO],
            'codes' => $codes,
        ];
    }
}

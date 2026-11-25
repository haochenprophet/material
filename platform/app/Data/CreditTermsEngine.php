<?php
declare(strict_types=1);

/**
 * 信用 / 账期 / AR 账龄领域引擎（CreditTermsEngine）。
 *
 * 设计约束：
 * 1. 纯数组输入输出：不访问 PDO/MySQL、不执行 SQL、不读写文件、不调用外部服务；
 * 2. PHP 8.4 + declare(strict_types=1)，无 Composer 依赖；
 * 3. 输入契约错误（金额非数字、日期非法、未知账期、额度为负、分期参数非法）抛
 *    InvalidArgumentException；业务结论（超额、逾期、冻结建议、下单拒绝）不抛异常，
 *    返回结构化结果 + reasons，便于直接展示给业务/风控；
 * 4. 金额按 scale（默认 2 位小数）四舍五入，比较带 tolerance（默认 0.01），
 *    用于吸收 DECIMAL 汇总 / 浮点误差；比率统一 round 到 4 位。
 *
 * 覆盖范围：
 * - 客户信用额度、已用额度、可用额度、超额判定、下单决策；
 * - 账期（预付 / 货到付款 / net 30·60·90 / 月结），到期日计算；
 * - AR 账龄分桶（0-30 / 31-60 / 61-90 / 90+）；
 * - 逾期判定、风险等级、信用冻结/解冻建议；
 * - 分期 / 账期计划与到期日计算。
 *
 * 商业语义、与 sales_order / settlement / sc_enterprise_metric 的映射边界、
 * 风控规则见 material/platform/docs/CREDIT-TERMS-SYSTEM.md。
 */
final class CreditTermsEngine
{
    // ---------------------------------------------------------------- 账期代码

    public const TERM_PREPAY = 'prepay';
    public const TERM_COD = 'cod';
    public const TERM_NET_30 = 'net_30';
    public const TERM_NET_60 = 'net_60';
    public const TERM_NET_90 = 'net_90';
    public const TERM_MONTHLY_0 = 'monthly_0';
    public const TERM_MONTHLY_30 = 'monthly_30';
    public const TERM_MONTHLY_60 = 'monthly_60';
    public const TERM_MONTHLY_90 = 'monthly_90';

    // ---------------------------------------------------------------- 风险等级

    public const RISK_LOW = 'low';
    public const RISK_MEDIUM = 'medium';
    public const RISK_HIGH = 'high';
    public const RISK_CRITICAL = 'critical';

    // ---------------------------------------------------------------- 下单结论

    public const DECISION_ALLOW = 'allow';
    public const DECISION_ALLOW_WITH_APPROVAL = 'allow_with_approval';
    public const DECISION_REJECT = 'reject';

    // ---------------------------------------------------------------- 信用动作

    public const ACTION_NONE = 'none';
    public const ACTION_WATCH = 'watch';
    public const ACTION_FREEZE_SUGGESTED = 'freeze_suggested';
    public const ACTION_UNFREEZE_SUGGESTED = 'unfreeze_suggested';
    public const ACTION_KEEP_FROZEN = 'keep_frozen';

    // ---------------------------------------------------------------- 严重级

    public const SEVERITY_INFO = 'info';
    public const SEVERITY_WARNING = 'warning';
    public const SEVERITY_CRITICAL = 'critical';

    // ---------------------------------------------------------------- 原因码

    public const CODE_LIMIT_MISSING = 'CREDIT_LIMIT_MISSING';
    public const CODE_OVER_LIMIT = 'CREDIT_OVER_LIMIT';
    public const CODE_NEAR_LIMIT = 'CREDIT_NEAR_LIMIT';
    public const CODE_ORDER_OVER_LIMIT = 'CREDIT_ORDER_OVER_LIMIT';
    public const CODE_ORDER_OVER_LIMIT_APPROVAL = 'CREDIT_ORDER_OVER_LIMIT_APPROVAL';
    public const CODE_ACCOUNT_FROZEN = 'CREDIT_ACCOUNT_FROZEN';
    public const CODE_TERMS_NO_CREDIT = 'TERMS_NO_CREDIT';
    public const CODE_TERMS_DEFAULTED = 'TERMS_DEFAULTED';
    public const CODE_AR_OVERDUE = 'AR_OVERDUE';
    public const CODE_AR_SEVERE_OVERDUE = 'AR_SEVERE_OVERDUE';
    public const CODE_AR_AGING_CONCENTRATION = 'AR_AGING_CONCENTRATION';
    public const CODE_INVOICE_OVERPAID = 'INVOICE_OVERPAID';
    public const CODE_INVOICE_STATUS_DRIFT = 'INVOICE_STATUS_DRIFT';
    public const CODE_INVOICE_CURRENCY_MISMATCH = 'INVOICE_CURRENCY_MISMATCH';
    public const CODE_INVOICE_DUE_BEFORE_ISSUE = 'INVOICE_DUE_BEFORE_ISSUE';
    public const CODE_FREEZE_SUGGESTED = 'CREDIT_FREEZE_SUGGESTED';
    public const CODE_UNFREEZE_SUGGESTED = 'CREDIT_UNFREEZE_SUGGESTED';
    public const CODE_KEEP_FROZEN = 'CREDIT_KEEP_FROZEN';
    public const CODE_WATCH = 'CREDIT_WATCH';
    public const CODE_METRIC_WEAK = 'METRIC_WEAK';

    // ---------------------------------------------------------------- 账龄分桶

    public const BUCKET_0_30 = '0-30';
    public const BUCKET_31_60 = '31-60';
    public const BUCKET_61_90 = '61-90';
    public const BUCKET_90_PLUS = '90+';

    /** @var list<string> */
    public const BUCKETS = [self::BUCKET_0_30, self::BUCKET_31_60, self::BUCKET_61_90, self::BUCKET_90_PLUS];

    /** 严重级排序权重：critical 在最前。 */
    private const SEVERITY_RANK = [
        self::SEVERITY_CRITICAL => 0,
        self::SEVERITY_WARNING => 1,
        self::SEVERITY_INFO => 2,
    ];

    /** 已结清 / 已关闭状态：有余额时视为账务数据漂移。 */
    private const CLOSED_STATUSES = [
        'paid' => true,
        'settled' => true,
        'closed' => true,
        'void' => true,
        'cancelled' => true,
        'canceled' => true,
        'written_off' => true,
    ];

    /** 作废 / 核销状态：不进入 AR 账龄，也不计入已用额度。 */
    private const EXCLUDED_STATUSES = [
        'void' => true,
        'cancelled' => true,
        'canceled' => true,
        'written_off' => true,
    ];

    /** 表示「客户已冻结」的客户状态。 */
    private const FROZEN_STATUSES = [
        'frozen' => true,
        'blocked' => true,
        'suspended' => true,
        'credit_hold' => true,
        'hold' => true,
    ];

    private const DEFAULT_OPTIONS = [
        'tolerance' => 0.01,
        'scale' => 2,
        'currency' => 'CNY',
        'as_of' => null,
        'default_terms' => self::TERM_NET_30,
        'watch_after_days' => 30,
        'freeze_after_days' => 90,
        'watch_utilization' => 0.80,
        'near_limit_utilization' => 0.90,
        'approval_over_ratio' => 0.10,
        'unfreeze_max_days' => 30,
        'unfreeze_max_utilization' => 0.80,
        'freeze_over_ratio' => 1.20,
        'concentration_ratio' => 0.10,
        'include_pending' => true,
    ];

    /** @var array<string, array{kind:string,label:string,credit_supported:bool,due_basis:string,net_days:?int,settlement_days:?int,description:string}> */
    private const TERM_SPECS = [
        self::TERM_PREPAY => [
            'kind' => 'prepay',
            'label' => '预付',
            'credit_supported' => false,
            'due_basis' => 'invoice_date',
            'net_days' => null,
            'settlement_days' => null,
            'description' => '款到发货，发票日即到期，不占用信用额度',
        ],
        self::TERM_COD => [
            'kind' => 'cod',
            'label' => '货到付款',
            'credit_supported' => false,
            'due_basis' => 'delivery_date',
            'net_days' => null,
            'settlement_days' => null,
            'description' => '货到付款，交付日即到期，不占用信用额度',
        ],
        self::TERM_NET_30 => [
            'kind' => 'net',
            'label' => '净 30 天',
            'credit_supported' => true,
            'due_basis' => 'invoice_date',
            'net_days' => 30,
            'settlement_days' => null,
            'description' => '发票开出后 30 天到期',
        ],
        self::TERM_NET_60 => [
            'kind' => 'net',
            'label' => '净 60 天',
            'credit_supported' => true,
            'due_basis' => 'invoice_date',
            'net_days' => 60,
            'settlement_days' => null,
            'description' => '发票开出后 60 天到期',
        ],
        self::TERM_NET_90 => [
            'kind' => 'net',
            'label' => '净 90 天',
            'credit_supported' => true,
            'due_basis' => 'invoice_date',
            'net_days' => 90,
            'settlement_days' => null,
            'description' => '发票开出后 90 天到期',
        ],
        self::TERM_MONTHLY_0 => [
            'kind' => 'monthly',
            'label' => '月结（月末付款）',
            'credit_supported' => true,
            'due_basis' => 'month_end',
            'net_days' => null,
            'settlement_days' => 0,
            'description' => '发票所在月份月末即到期',
        ],
        self::TERM_MONTHLY_30 => [
            'kind' => 'monthly',
            'label' => '月结 30 天',
            'credit_supported' => true,
            'due_basis' => 'month_end',
            'net_days' => null,
            'settlement_days' => 30,
            'description' => '发票所在月份月末后 30 天到期',
        ],
        self::TERM_MONTHLY_60 => [
            'kind' => 'monthly',
            'label' => '月结 60 天',
            'credit_supported' => true,
            'due_basis' => 'month_end',
            'net_days' => null,
            'settlement_days' => 60,
            'description' => '发票所在月份月末后 60 天到期',
        ],
        self::TERM_MONTHLY_90 => [
            'kind' => 'monthly',
            'label' => '月结 90 天',
            'credit_supported' => true,
            'due_basis' => 'month_end',
            'net_days' => null,
            'settlement_days' => 90,
            'description' => '发票所在月份月末后 90 天到期',
        ],
    ];

    /** @var array<string, string> 账期别名（已归一化）→ 规范代码 */
    private const TERM_ALIASES = [
        'prepay' => self::TERM_PREPAY,
        'prepaid' => self::TERM_PREPAY,
        'pre_pay' => self::TERM_PREPAY,
        'prepayment' => self::TERM_PREPAY,
        'cash_in_advance' => self::TERM_PREPAY,
        '预付' => self::TERM_PREPAY,
        '预付款' => self::TERM_PREPAY,
        '款到发货' => self::TERM_PREPAY,
        'cod' => self::TERM_COD,
        'cash_on_delivery' => self::TERM_COD,
        'collect_on_delivery' => self::TERM_COD,
        '货到付款' => self::TERM_COD,
        '到付' => self::TERM_COD,
        'net30' => self::TERM_NET_30,
        'net_30' => self::TERM_NET_30,
        'n30' => self::TERM_NET_30,
        'net60' => self::TERM_NET_60,
        'net_60' => self::TERM_NET_60,
        'n60' => self::TERM_NET_60,
        'net90' => self::TERM_NET_90,
        'net_90' => self::TERM_NET_90,
        'n90' => self::TERM_NET_90,
        'monthly' => self::TERM_MONTHLY_30,
        'monthly_30' => self::TERM_MONTHLY_30,
        'month_end' => self::TERM_MONTHLY_30,
        'month_end_30' => self::TERM_MONTHLY_30,
        'eom' => self::TERM_MONTHLY_30,
        'eom_30' => self::TERM_MONTHLY_30,
        '月结' => self::TERM_MONTHLY_30,
        '月结_30' => self::TERM_MONTHLY_30,
        '月结30' => self::TERM_MONTHLY_30,
        'monthly_0' => self::TERM_MONTHLY_0,
        'month_end_0' => self::TERM_MONTHLY_0,
        'eom_0' => self::TERM_MONTHLY_0,
        '月结_0' => self::TERM_MONTHLY_0,
        '月结0' => self::TERM_MONTHLY_0,
        'monthly_60' => self::TERM_MONTHLY_60,
        'month_end_60' => self::TERM_MONTHLY_60,
        'eom_60' => self::TERM_MONTHLY_60,
        '月结_60' => self::TERM_MONTHLY_60,
        '月结60' => self::TERM_MONTHLY_60,
        'monthly_90' => self::TERM_MONTHLY_90,
        'month_end_90' => self::TERM_MONTHLY_90,
        'eom_90' => self::TERM_MONTHLY_90,
        '月结_90' => self::TERM_MONTHLY_90,
        '月结90' => self::TERM_MONTHLY_90,
    ];

    private readonly array $options;

    private readonly float $tolerance;

    private readonly int $scale;

    /**
     * @param array<string, mixed> $options tolerance / scale / currency / as_of /
     *        default_terms / 风控阈值（见 docs/CREDIT-TERMS-SYSTEM.md）
     */
    public function __construct(array $options = [])
    {
        $resolved = array_replace(self::DEFAULT_OPTIONS, $options);

        $tolerance = self::toFloat($resolved['tolerance'], 'options.tolerance');
        if ($tolerance < 0.0) {
            throw new InvalidArgumentException('金额容差必须是非负数');
        }

        $scale = self::toInt($resolved['scale'], 'options.scale');
        if ($scale < 0 || $scale > 6) {
            throw new InvalidArgumentException('金额精度必须在 0-6 之间');
        }

        foreach (['watch_utilization', 'near_limit_utilization', 'approval_over_ratio', 'unfreeze_max_utilization', 'concentration_ratio'] as $key) {
            $value = self::toFloat($resolved[$key], 'options.' . $key);
            if ($value < 0.0 || $value > 1.0) {
                throw new InvalidArgumentException('options.' . $key . ' 必须在 0-1 之间');
            }
            $resolved[$key] = $value;
        }

        foreach (['watch_after_days', 'freeze_after_days', 'unfreeze_max_days'] as $key) {
            $value = self::toInt($resolved[$key], 'options.' . $key);
            if ($value < 0) {
                throw new InvalidArgumentException('options.' . $key . ' 必须是非负整数');
            }
            $resolved[$key] = $value;
        }

        $freezeOver = self::toFloat($resolved['freeze_over_ratio'], 'options.freeze_over_ratio');
        if ($freezeOver < 1.0) {
            throw new InvalidArgumentException('options.freeze_over_ratio 必须 >= 1');
        }
        $resolved['freeze_over_ratio'] = $freezeOver;

        $currency = strtoupper(trim((string) $resolved['currency']));
        if (preg_match('/^[A-Z]{3,8}$/', $currency) !== 1) {
            throw new InvalidArgumentException('options.currency 必须是 3-8 位字母币种代码');
        }
        $resolved['currency'] = $currency;

        $resolved['default_terms'] = self::canonicalTerm((string) $resolved['default_terms']);

        if ($resolved['as_of'] !== null) {
            self::parseDate(self::text($resolved['as_of']), 'options.as_of');
        }

        $resolved['include_pending'] = self::toBool($resolved['include_pending']);

        $this->options = $resolved;
        $this->tolerance = $tolerance;
        $this->scale = $scale;
    }

    public function tolerance(): float
    {
        return $this->tolerance;
    }

    /**
     * 账期描述（代码、类型、是否占用信用额度、到期基准）。
     *
     * @return array{code:string,kind:string,label:string,credit_supported:bool,due_basis:string,net_days:?int,settlement_days:?int,description:string}
     */
    public function terms(string $code): array
    {
        $canonical = self::canonicalTerm($code);
        $spec = self::TERM_SPECS[$canonical];

        return [
            'code' => $canonical,
            'kind' => $spec['kind'],
            'label' => $spec['label'],
            'credit_supported' => $spec['credit_supported'],
            'due_basis' => $spec['due_basis'],
            'net_days' => $spec['net_days'],
            'settlement_days' => $spec['settlement_days'],
            'description' => $spec['description'],
        ];
    }

    /**
     * 按账期计算到期日。
     *
     * 到期基准：
     * - prepay：发票日；
     * - cod：交付日（options.delivery_date），缺省取发票日；
     * - net_N：发票日 + N 天；
     * - monthly_N：发票所在月最后一天 + N 天；
     * 最后统一加 options.grace_days 宽限天数。
     *
     * @param array<string, mixed> $options delivery_date / grace_days / settlement_days
     */
    public function dueDate(string $code, string $invoiceDate, array $options = []): string
    {
        $canonical = self::canonicalTerm($code);
        $spec = self::TERM_SPECS[$canonical];
        $issue = self::parseDate($invoiceDate, 'invoice_date');

        $grace = 0;
        if (array_key_exists('grace_days', $options) && $options['grace_days'] !== null && $options['grace_days'] !== '') {
            $grace = self::toInt($options['grace_days'], 'grace_days');
            if ($grace < 0 || $grace > 3650) {
                throw new InvalidArgumentException('grace_days 必须在 0-3650 之间');
            }
        }

        $base = $issue;
        if ($spec['kind'] === 'cod') {
            $delivery = $options['delivery_date'] ?? null;
            if ($delivery !== null && trim(self::text($delivery)) !== '') {
                $base = self::parseDate(self::text($delivery), 'delivery_date');
            }
        }

        $due = match ($spec['kind']) {
            'prepay', 'cod' => $base,
            'net' => $base->modify('+' . self::intValue($spec['net_days']) . ' days'),
            'monthly' => $base->modify('last day of this month')
                ->modify('+' . self::monthlySettlementDays($spec, $options) . ' days'),
            default => throw new InvalidArgumentException('未知账期类型：' . $spec['kind']),
        };

        if ($grace > 0) {
            $due = $due->modify('+' . $grace . ' days');
        }

        return $due->format('Y-m-d');
    }

    /**
     * AR 账龄分桶（仅统计未结应收）。
     *
     * @param list<array<string, mixed>> $invoices
     * @param array<string, mixed> $options terms / default_terms / currency / terms_options
     * @return array<string, mixed>
     */
    public function aging(array $invoices, string $asOf, array $options = []): array
    {
        $resolved = $this->options($options);
        $asOfDate = self::parseDate($asOf, 'as_of');
        [$normalized, $reasons] = $this->normalizeInvoices($invoices, $asOfDate, $resolved);

        return $this->buildAging($normalized, $reasons, $asOfDate, $resolved);
    }

    /**
     * 逾期明细（仅未结且已过到期日的发票）。
     *
     * @param list<array<string, mixed>> $invoices
     * @return array{as_of:string,count:int,amount:float,max_days_past_due:int,has_overdue:bool,invoices:list<array<string,mixed>>}
     */
    public function overdue(array $invoices, string $asOf, array $options = []): array
    {
        $result = $this->aging($invoices, $asOf, $options);
        $rows = [];
        foreach ($result['invoices'] as $invoice) {
            if ($invoice['open'] && $invoice['overdue']) {
                $rows[] = $invoice;
            }
        }
        $amount = 0.0;
        foreach ($rows as $row) {
            $amount += (float) $row['outstanding'];
        }

        return [
            'as_of' => $result['as_of'],
            'count' => count($rows),
            'amount' => $this->money($amount),
            'max_days_past_due' => $result['max_days_past_due'],
            'has_overdue' => $rows !== [],
            'invoices' => $rows,
        ];
    }

    /**
     * 信用额度现状与下单决策。
     *
     * @param array<string, mixed> $customer
     * @param list<array<string, mixed>> $invoices
     * @param array<string, mixed> $options requested_amount / pending_exposure / terms / as_of / include_pending ...
     * @return array<string, mixed>
     */
    public function creditPosition(array $customer, array $invoices = [], array $options = []): array
    {
        $resolved = $this->options($options);
        $asOfDate = $this->resolveAsOf($resolved);
        [$normalized, $reasons] = $this->normalizeInvoices($invoices, $asOfDate, $resolved);
        $aging = $this->buildAging($normalized, $reasons, $asOfDate, $resolved);
        $normalizedCustomer = $this->normalizeCustomer($customer, $resolved);
        $termsResolution = $this->resolveTerms($normalizedCustomer, $resolved);

        return $this->buildCredit($normalizedCustomer, $aging, $termsResolution['terms'], $resolved);
    }

    /**
     * 风险等级 + 冻结/解冻建议。
     *
     * @param array<string, mixed> $customer
     * @param list<array<string, mixed>> $invoices
     * @param array<string, mixed> $options
     * @return array{risk:array<string,mixed>,credit_action:array<string,mixed>,reasons:list<array<string,mixed>>,summary:array<string,mixed>}
     */
    public function riskProfile(array $customer, array $invoices = [], array $options = []): array
    {
        $resolved = $this->options($options);
        $asOfDate = $this->resolveAsOf($resolved);
        [$normalized, $invoiceReasons] = $this->normalizeInvoices($invoices, $asOfDate, $resolved);
        $aging = $this->buildAging($normalized, $invoiceReasons, $asOfDate, $resolved);
        $normalizedCustomer = $this->normalizeCustomer($customer, $resolved);
        $termsResolution = $this->resolveTerms($normalizedCustomer, $resolved);
        $credit = $this->buildCredit($normalizedCustomer, $aging, $termsResolution['terms'], $resolved);
        $risk = $this->buildRisk($normalizedCustomer, $aging, $credit, $resolved);
        $action = $this->buildAction($normalizedCustomer, $aging, $credit, $resolved);

        $reasons = array_merge($aging['reasons'], $credit['reasons'], $risk['reasons'], $action['reasons']);
        if ($termsResolution['reason'] !== null) {
            $reasons[] = $termsResolution['reason'];
        }
        $reasons = $this->sortReasons($reasons);

        return [
            'risk' => [
                'level' => $risk['level'],
                'score' => $risk['score'],
                'signals' => $risk['signals'],
                'metrics' => $risk['metrics'],
            ],
            'credit_action' => $action,
            'reasons' => $reasons,
            'summary' => self::summarize($reasons),
        ];
    }

    /**
     * 一次完整评估：额度 + 账龄 + 逾期 + 风险 + 冻结建议 + 汇总原因。
     *
     * @param array<string, mixed> $customer
     * @param list<array<string, mixed>> $invoices
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function assess(array $customer, array $invoices = [], array $options = []): array
    {
        $resolved = $this->options($options);
        $asOfDate = $this->resolveAsOf($resolved);
        [$normalized, $invoiceReasons] = $this->normalizeInvoices($invoices, $asOfDate, $resolved);
        $aging = $this->buildAging($normalized, $invoiceReasons, $asOfDate, $resolved);
        $normalizedCustomer = $this->normalizeCustomer($customer, $resolved);
        $termsResolution = $this->resolveTerms($normalizedCustomer, $resolved);
        $credit = $this->buildCredit($normalizedCustomer, $aging, $termsResolution['terms'], $resolved);
        $risk = $this->buildRisk($normalizedCustomer, $aging, $credit, $resolved);
        $action = $this->buildAction($normalizedCustomer, $aging, $credit, $resolved);

        $reasons = array_merge($aging['reasons'], $credit['reasons'], $risk['reasons'], $action['reasons']);
        if ($termsResolution['reason'] !== null) {
            $reasons[] = $termsResolution['reason'];
        }
        $reasons = $this->sortReasons($reasons);

        return [
            'as_of' => $asOfDate->format('Y-m-d'),
            'currency' => (string) $resolved['currency'],
            'customer' => [
                'id' => $normalizedCustomer['id'],
                'name' => $normalizedCustomer['name'],
                'status' => $normalizedCustomer['status'],
                'frozen' => $normalizedCustomer['frozen'],
                'credit_limit' => $normalizedCustomer['limit'],
                'limit_missing' => $normalizedCustomer['limit_missing'],
                'terms_code' => $termsResolution['terms']['code'],
            ],
            'terms' => $termsResolution['terms'],
            'credit' => $credit,
            'aging' => $aging,
            'overdue' => [
                'count' => $aging['overdue_count'],
                'amount' => $aging['overdue_amount'],
                'max_days_past_due' => $aging['max_days_past_due'],
                'oldest_due_date' => $aging['oldest_due_date'],
                'has_overdue' => $aging['overdue_count'] > 0,
            ],
            'risk' => [
                'level' => $risk['level'],
                'score' => $risk['score'],
                'signals' => $risk['signals'],
                'metrics' => $risk['metrics'],
            ],
            'credit_action' => $action,
            'reasons' => $reasons,
            'summary' => self::summarize($reasons),
        ];
    }

    /**
     * 分期 / 账期计划：把总额拆成若干期并计算每期到期日。
     *
     * 支持：
     * - amounts：显式每期金额（合计必须等于 total）；
     * - ratios：每期比例（合计必须为 1）；
     * - installments：等额分期（默认 1 期），尾差放在最后一期；
     * 到期日支持 due_dates 显式给出，或 first_due + interval（monthly / days）推算；
     * monthly 对月末做夹取（如 1-31 → 2-28），避免 PHP “+1 month” 溢出。
     *
     * @param array<string, mixed> $plan
     * @return array<string, mixed>
     */
    public function installmentPlan(array $plan): array
    {
        if (!array_key_exists('total', $plan)) {
            throw new InvalidArgumentException('分期计划缺少 total');
        }
        $total = $this->money(self::toFloat($plan['total'], 'plan.total'));
        if ($total <= 0.0) {
            throw new InvalidArgumentException('分期总额必须大于 0');
        }

        $amounts = self::floatList($plan['amounts'] ?? null, 'plan.amounts');
        $ratios = self::floatList($plan['ratios'] ?? null, 'plan.ratios');
        $dueDatesInput = self::stringList($plan['due_dates'] ?? null, 'plan.due_dates');

        $count = null;
        if (array_key_exists('installments', $plan)) {
            $count = self::toInt($plan['installments'], 'plan.installments');
        } elseif (array_key_exists('count', $plan)) {
            $count = self::toInt($plan['count'], 'plan.count');
        }

        $method = 'equal';
        if ($amounts !== [] && $ratios !== []) {
            throw new InvalidArgumentException('amounts 与 ratios 不能同时提供');
        }
        if ($amounts !== []) {
            $method = 'explicit';
            if ($count !== null && $count !== count($amounts)) {
                throw new InvalidArgumentException('installments 与 amounts 数量不一致');
            }
            $count = count($amounts);
        } elseif ($ratios !== []) {
            $method = 'ratio';
            if ($count !== null && $count !== count($ratios)) {
                throw new InvalidArgumentException('installments 与 ratios 数量不一致');
            }
            $count = count($ratios);
        }

        if ($count === null) {
            $count = 1;
        }
        if ($count < 1 || $count > 60) {
            throw new InvalidArgumentException('分期数必须在 1-60 之间');
        }

        if ($dueDatesInput !== [] && count($dueDatesInput) !== $count) {
            throw new InvalidArgumentException('due_dates 数量与分期数不一致');
        }

        $sum = 0.0;
        if ($method === 'explicit') {
            foreach ($amounts as $index => $amount) {
                $value = $this->money($amount);
                if ($value <= 0.0) {
                    throw new InvalidArgumentException('第 ' . ($index + 1) . ' 期金额必须大于 0');
                }
                $sum += $value;
            }
            if (abs($sum - $total) > $this->tolerance) {
                throw new InvalidArgumentException('分期金额合计与 total 不一致');
            }
        } elseif ($method === 'ratio') {
            foreach ($ratios as $index => $ratio) {
                if ($ratio <= 0.0 || $ratio > 1.0) {
                    throw new InvalidArgumentException('第 ' . ($index + 1) . ' 期比例必须在 (0,1] 区间');
                }
                $sum += $ratio;
            }
            if (abs($sum - 1.0) > $this->tolerance) {
                throw new InvalidArgumentException('分期比例合计必须为 1');
            }
        }

        $interval = strtolower(trim(self::text($plan['interval'] ?? 'monthly')));
        if ($interval === '') {
            $interval = 'monthly';
        }
        if (!in_array($interval, ['monthly', 'days'], true)) {
            throw new InvalidArgumentException('interval 只支持 monthly 或 days');
        }

        $intervalDays = 30;
        if ($interval === 'days') {
            $intervalDays = self::toInt($plan['interval_days'] ?? 30, 'plan.interval_days');
            if ($intervalDays < 1 || $intervalDays > 366) {
                throw new InvalidArgumentException('interval_days 必须在 1-366 之间');
            }
        }

        if ($dueDatesInput !== []) {
            $dates = [];
            foreach ($dueDatesInput as $index => $date) {
                $dates[] = self::parseDate($date, 'plan.due_dates[' . $index . ']')->format('Y-m-d');
            }
        } else {
            $firstDueRaw = $plan['first_due'] ?? null;
            if ($firstDueRaw === null || trim(self::text($firstDueRaw)) === '') {
                throw new InvalidArgumentException('分期计划缺少 first_due');
            }
            $firstDue = self::parseDate(self::text($firstDueRaw), 'plan.first_due');
            $dates = [];
            for ($i = 0; $i < $count; $i++) {
                $dates[] = $interval === 'monthly'
                    ? self::addMonthsClamped($firstDue, $i)->format('Y-m-d')
                    : $firstDue->modify('+' . ($i * $intervalDays) . ' days')->format('Y-m-d');
            }
        }

        $rows = [];
        $allocated = 0.0;
        for ($i = 0; $i < $count; $i++) {
            $isLast = $i === $count - 1;
            if ($method === 'equal') {
                $amount = $isLast ? $this->money($total - $allocated) : $this->money($total / $count);
            } elseif ($method === 'explicit') {
                $amount = $this->money($amounts[$i]);
            } else {
                $amount = $isLast ? $this->money($total - $allocated) : $this->money($total * $ratios[$i]);
            }
            $allocated = $this->money($allocated + $amount);
            $rows[] = [
                'seq' => $i + 1,
                'due_date' => $dates[$i],
                'ratio' => $this->ratio($amount / $total),
                'amount' => $amount,
            ];
        }

        $summed = 0.0;
        foreach ($rows as $row) {
            $summed += (float) $row['amount'];
        }
        $summed = $this->money($summed);

        return [
            'total' => $total,
            'count' => $count,
            'method' => $method,
            'interval' => $interval,
            'interval_days' => $interval === 'days' ? $intervalDays : null,
            'first_due' => $rows[0]['due_date'],
            'last_due' => $rows[$count - 1]['due_date'],
            'installments' => $rows,
            'totals' => [
                'amount' => $summed,
                'difference' => $this->money($total - $summed),
                'matches_total' => abs($total - $summed) <= $this->tolerance,
            ],
            'reasons' => [],
        ];
    }

    // ================================================================ 内部实现

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function options(array $options): array
    {
        return array_replace($this->options, $options);
    }

    /**
     * @param array<string, mixed> $resolved
     */
    private function resolveAsOf(array $resolved): DateTimeImmutable
    {
        $asOf = $resolved['as_of'] ?? null;
        if ($asOf === null || trim(self::text($asOf)) === '') {
            return new DateTimeImmutable('today');
        }

        return self::parseDate(self::text($asOf), 'as_of');
    }

    /**
     * 归一化客户主数据（不访问数据库）。
     *
     * @param array<string, mixed> $customer
     * @param array<string, mixed> $resolved
     * @return array{id:string,name:string,status:string,frozen:bool,limit:float,limit_missing:bool,pending_exposure:float,requested_amount:float,terms_code:string,currency:string,metrics:?array}
     */
    private function normalizeCustomer(array $customer, array $resolved): array
    {
        $limitRaw = self::firstValue($customer, ['credit_limit', 'credit_line', 'limit', 'quota', 'credit_amount']);
        $limitMissing = $limitRaw === null;
        $limit = $limitMissing ? 0.0 : $this->money(self::toFloat($limitRaw, 'customer.credit_limit'));
        if ($limit < 0.0) {
            throw new InvalidArgumentException('信用额度不能为负数');
        }

        $status = strtolower(self::text(self::firstValue($customer, ['status', 'credit_status', 'state'])));
        if ($status === '') {
            $status = 'active';
        }

        $frozen = false;
        if (array_key_exists('frozen', $customer)) {
            $frozen = self::toBool($customer['frozen']);
        } elseif (array_key_exists('credit_frozen', $customer)) {
            $frozen = self::toBool($customer['credit_frozen']);
        } else {
            $frozen = isset(self::FROZEN_STATUSES[$status]);
        }

        $pendingRaw = $resolved['pending_exposure'] ?? self::firstValue($customer, ['pending_order_amount', 'pending_exposure', 'open_order_amount']);
        $pending = $pendingRaw === null ? 0.0 : $this->money(self::toFloat($pendingRaw, 'pending_exposure'));
        if ($pending < 0.0) {
            throw new InvalidArgumentException('在途订单占用额度不能为负数');
        }

        $requestedRaw = $resolved['requested_amount'] ?? self::firstValue($customer, ['requested_amount', 'new_order_amount', 'order_amount']);
        $requested = $requestedRaw === null ? 0.0 : $this->money(self::toFloat($requestedRaw, 'requested_amount'));
        if ($requested < 0.0) {
            throw new InvalidArgumentException('本次申请金额不能为负数');
        }

        $currency = strtoupper(self::text($resolved['currency'] ?? 'CNY'));
        if ($currency === '') {
            $currency = 'CNY';
        }

        $metrics = null;
        $metricsRaw = $resolved['metrics'] ?? $customer['metrics'] ?? null;
        if (is_array($metricsRaw) && $metricsRaw !== []) {
            $metrics = $metricsRaw;
        }

        return [
            'id' => self::text(self::firstValue($customer, ['customer_id', 'customer_no', 'org_id', 'id'])),
            'name' => self::text(self::firstValue($customer, ['name', 'customer_name', 'company_name'])),
            'status' => $status,
            'frozen' => $frozen,
            'limit' => $limit,
            'limit_missing' => $limitMissing,
            'pending_exposure' => $pending,
            'requested_amount' => $requested,
            'terms_code' => self::text(self::firstValue($customer, ['terms', 'terms_code', 'payment_terms', 'credit_terms'])),
            'currency' => $currency,
            'metrics' => $metrics,
        ];
    }

    /**
     * 解析客户账期：显式 options.terms > 客户 terms > 默认账期。
     *
     * @param array<string, mixed> $customer
     * @param array<string, mixed> $resolved
     * @return array{terms:array<string,mixed>,reason:?array<string,mixed>}
     */
    private function resolveTerms(array $customer, array $resolved): array
    {
        $explicit = trim(self::text($resolved['terms'] ?? ''));
        if ($explicit !== '') {
            return ['terms' => $this->terms($explicit), 'reason' => null];
        }
        if ($customer['terms_code'] !== '') {
            return ['terms' => $this->terms($customer['terms_code']), 'reason' => null];
        }

        $default = $this->terms((string) $resolved['default_terms']);

        return [
            'terms' => $default,
            'reason' => $this->reason(
                self::CODE_TERMS_DEFAULTED,
                self::SEVERITY_INFO,
                'terms',
                '客户未设置账期，按默认账期 ' . $default['code'] . '（' . $default['label'] . '）评估',
                0.0,
                null
            ),
        ];
    }

    /**
     * @param list<array<string, mixed>> $invoices
     * @param array<string, mixed> $resolved
     * @return array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}
     */
    private function normalizeInvoices(array $invoices, DateTimeImmutable $asOf, array $resolved): array
    {
        $rows = [];
        $reasons = [];
        $currency = (string) $resolved['currency'];
        $defaultTerms = (string) $resolved['default_terms'];

        foreach (array_values($invoices) as $index => $invoice) {
            $position = $index + 1;
            if (!is_array($invoice)) {
                throw new InvalidArgumentException('第 ' . $position . ' 条应收发票必须是数组');
            }

            $amountRaw = self::firstValue($invoice, ['amount', 'invoice_amount', 'total', 'payable_amount']);
            if ($amountRaw === null) {
                throw new InvalidArgumentException('第 ' . $position . ' 条应收发票缺少 amount');
            }
            $amount = $this->money(self::toFloat($amountRaw, 'invoice.amount'));
            if ($amount < 0.0) {
                throw new InvalidArgumentException('应收发票金额不能为负数');
            }

            $paidRaw = self::firstValue($invoice, ['paid_amount', 'paid', 'settled_amount', 'received_amount']);
            $paid = $paidRaw === null ? 0.0 : $this->money(self::toFloat($paidRaw, 'invoice.paid_amount'));
            if ($paid < 0.0) {
                throw new InvalidArgumentException('应收发票已收金额不能为负数');
            }

            $invoiceId = self::text(self::firstValue($invoice, ['invoice_id', 'invoice_no', 'id', 'ar_no']));
            $customerId = self::text(self::firstValue($invoice, ['customer_id', 'customer_no', 'org_id', 'buyer_org_id']));
            $status = strtolower(self::text(self::firstValue($invoice, ['status', 'invoice_status'])));
            if ($status === '') {
                $status = 'open';
            }
            $invoiceCurrency = strtoupper(self::text(self::firstValue($invoice, ['currency'])));
            if ($invoiceCurrency === '') {
                $invoiceCurrency = $currency;
            }

            $termsCode = self::text(self::firstValue($invoice, ['terms', 'terms_code', 'payment_terms', 'credit_terms']));
            if ($termsCode === '') {
                $termsCode = $defaultTerms;
            }

            $issuedRaw = self::firstValue($invoice, ['invoice_date', 'issued_at', 'created_at', 'date', 'billed_at']);
            $dueRaw = self::firstValue($invoice, ['due_date', 'payment_due_date', 'due_at']);

            $issued = $issuedRaw === null ? null : self::parseDate(self::text($issuedRaw), 'invoice_date');

            if ($dueRaw !== null) {
                $due = self::parseDate(self::text($dueRaw), 'due_date');
                $terms = $this->terms($termsCode);
            } else {
                if ($issued === null) {
                    throw new InvalidArgumentException('第 ' . $position . ' 条应收发票缺少 invoice_date 且未提供 due_date');
                }
                $terms = $this->terms($termsCode);
                $termsOptions = [];
                if (is_array($resolved['terms_options'] ?? null)) {
                    $termsOptions = $resolved['terms_options'];
                }
                foreach (['delivery_date', 'grace_days', 'settlement_days'] as $key) {
                    if (array_key_exists($key, $invoice)) {
                        $termsOptions[$key] = $invoice[$key];
                    }
                }
                $due = self::parseDate(
                    $this->dueDate($termsCode, $issued->format('Y-m-d'), $termsOptions),
                    'due_date'
                );
            }

            $outstanding = $this->money(max(0.0, $amount - $paid));
            $overpaid = $paid > $amount + $this->tolerance;
            $excluded = isset(self::EXCLUDED_STATUSES[$status]);
            $statusMismatch = isset(self::CLOSED_STATUSES[$status]) && !$excluded && $outstanding > $this->tolerance;
            $open = $outstanding > $this->tolerance && !$excluded;

            // DateTimeImmutable::diff()->days 是绝对值，必须先比较先后再取天数，
            // 否则「未到期」的发票会被误判为已逾期 N 天。
            $daysPastDue = $due < $asOf ? self::daysBetween($due, $asOf) : 0;
            $daysOutstanding = $issued === null ? null : ($issued <= $asOf ? self::daysBetween($issued, $asOf) : 0);

            if ($overpaid) {
                $reasons[] = $this->reason(
                    self::CODE_INVOICE_OVERPAID,
                    self::SEVERITY_WARNING,
                    'aging',
                    '发票 ' . self::label($invoiceId) . ' 累计收款超过应收金额 ' . self::amountText($paid - $amount) . '，请核对收款归属',
                    $paid - $amount,
                    $invoiceId
                );
            }
            if ($statusMismatch) {
                $reasons[] = $this->reason(
                    self::CODE_INVOICE_STATUS_DRIFT,
                    self::SEVERITY_WARNING,
                    'aging',
                    '发票 ' . self::label($invoiceId) . ' 状态为 ' . $status . ' 但仍有未结余额 ' . self::amountText($outstanding) . '，已按未结应收处理',
                    $outstanding,
                    $invoiceId
                );
            }
            if ($invoiceCurrency !== $currency) {
                $reasons[] = $this->reason(
                    self::CODE_INVOICE_CURRENCY_MISMATCH,
                    self::SEVERITY_WARNING,
                    'aging',
                    '发票 ' . self::label($invoiceId) . ' 币种 ' . $invoiceCurrency . ' 与评估币种 ' . $currency . ' 不一致，未做汇率换算，按同币种直接汇总',
                    $outstanding,
                    $invoiceId
                );
            }
            if ($issued !== null && $due < $issued) {
                $reasons[] = $this->reason(
                    self::CODE_INVOICE_DUE_BEFORE_ISSUE,
                    self::SEVERITY_WARNING,
                    'aging',
                    '发票 ' . self::label($invoiceId) . ' 到期日 ' . $due->format('Y-m-d') . ' 早于开票日，请核对账期数据',
                    0.0,
                    $invoiceId
                );
            }

            $rows[] = [
                'invoice_id' => $invoiceId,
                'customer_id' => $customerId,
                'currency' => $invoiceCurrency,
                'amount' => $amount,
                'paid_amount' => $paid,
                'outstanding' => $outstanding,
                'invoice_date' => $issued?->format('Y-m-d'),
                'due_date' => $due->format('Y-m-d'),
                'terms_code' => $terms['code'],
                'status' => $status,
                'open' => $open,
                'excluded' => $excluded,
                'overdue' => $open && $daysPastDue > 0,
                'overpaid' => $overpaid,
                'status_mismatch' => $statusMismatch,
                'days_past_due' => $daysPastDue,
                'days_outstanding' => $daysOutstanding,
                'bucket' => $excluded ? null : self::bucketFor($daysPastDue),
            ];
        }

        usort(
            $rows,
            static fn (array $a, array $b): int => [$a['due_date'], $a['invoice_id']] <=> [$b['due_date'], $b['invoice_id']]
        );

        return [$rows, $reasons];
    }

    /**
     * @param list<array<string, mixed>> $invoices
     * @param list<array<string, mixed>> $reasons
     * @param array<string, mixed> $resolved
     * @return array<string, mixed>
     */
    private function buildAging(array $invoices, array $reasons, DateTimeImmutable $asOf, array $resolved): array
    {
        $buckets = [];
        foreach (self::BUCKETS as $bucket) {
            $buckets[$bucket] = ['bucket' => $bucket, 'amount' => 0.0, 'count' => 0, 'share' => 0.0];
        }

        $total = 0.0;
        $overdueAmount = 0.0;
        $overdueCount = 0;
        $openCount = 0;
        $closedCount = 0;
        $excludedCount = 0;
        $maxDaysPastDue = 0;
        $notDue = 0.0;
        $dueToday = 0.0;
        $weighted = 0.0;
        $oldest = null;
        $asOfString = $asOf->format('Y-m-d');

        foreach ($invoices as $invoice) {
            if (!$invoice['open']) {
                if ($invoice['excluded']) {
                    $excludedCount++;
                } else {
                    $closedCount++;
                }
                continue;
            }

            $openCount++;
            $amount = (float) $invoice['outstanding'];
            $total += $amount;
            $bucket = (string) $invoice['bucket'];
            $buckets[$bucket]['amount'] += $amount;
            $buckets[$bucket]['count']++;

            if ($invoice['overdue']) {
                $overdueAmount += $amount;
                $overdueCount++;
                $maxDaysPastDue = max($maxDaysPastDue, (int) $invoice['days_past_due']);
            }

            if ((int) $invoice['days_past_due'] === 0) {
                $notDue += $amount;
                if ($invoice['due_date'] === $asOfString) {
                    $dueToday += $amount;
                }
            }

            $weighted += $amount * (int) $invoice['days_past_due'];

            if ($oldest === null || $invoice['due_date'] < $oldest) {
                $oldest = $invoice['due_date'];
            }
        }

        foreach (self::BUCKETS as $bucket) {
            $buckets[$bucket]['amount'] = $this->money($buckets[$bucket]['amount']);
            $buckets[$bucket]['share'] = $total > 0.0 ? $this->ratio($buckets[$bucket]['amount'] / $total) : 0.0;
        }

        return [
            'as_of' => $asOfString,
            'currency' => (string) $resolved['currency'],
            'buckets' => $buckets,
            'total_outstanding' => $this->money($total),
            'overdue_amount' => $this->money($overdueAmount),
            'overdue_count' => $overdueCount,
            'not_due_amount' => $this->money($notDue),
            'due_today_amount' => $this->money($dueToday),
            'open_count' => $openCount,
            'closed_count' => $closedCount,
            'excluded_count' => $excludedCount,
            'max_days_past_due' => $maxDaysPastDue,
            'weighted_avg_days_past_due' => $total > 0.0 ? round($weighted / $total, 2) : 0.0,
            'oldest_due_date' => $oldest,
            'invoices' => $invoices,
            'reasons' => $reasons,
            'summary' => self::summarize($reasons),
        ];
    }

    /**
     * @param array<string, mixed> $customer
     * @param array<string, mixed> $aging
     * @param array<string, mixed> $terms
     * @param array<string, mixed> $resolved
     * @return array<string, mixed>
     */
    private function buildCredit(array $customer, array $aging, array $terms, array $resolved): array
    {
        $reasons = [];
        $tolerance = $this->tolerance;
        $limit = (float) $customer['limit'];

        if ($customer['limit_missing']) {
            $reasons[] = $this->reason(
                self::CODE_LIMIT_MISSING,
                self::SEVERITY_WARNING,
                'credit',
                '客户未维护信用额度，按 0 处理，任何赊销下单都会触发额度校验',
                0.0,
                null
            );
        }

        $arOutstanding = (float) $aging['total_outstanding'];
        $pending = (bool) $resolved['include_pending'] ? (float) $customer['pending_exposure'] : 0.0;
        $used = $this->money($arOutstanding + $pending);
        $rawAvailable = $this->money($limit - $used);
        $available = max(0.0, $rawAvailable);
        $utilization = $limit > 0.0
            ? $this->ratio($used / $limit)
            : ($used > $tolerance ? 1.0 : 0.0);

        $overLimit = $used > $limit + $tolerance;
        $overLimitAmount = $overLimit ? $this->money($used - $limit) : 0.0;

        $requested = (float) $customer['requested_amount'];
        $projectedUsed = $this->money($used + $requested);
        $projectedAvailable = max(0.0, $this->money($limit - $projectedUsed));
        $projectedOverLimit = $projectedUsed > $limit + $tolerance;
        $projectedOverAmount = $projectedOverLimit ? $this->money($projectedUsed - $limit) : 0.0;
        $projectedUtilization = $limit > 0.0
            ? $this->ratio($projectedUsed / $limit)
            : ($projectedUsed > $tolerance ? 1.0 : 0.0);

        $frozen = (bool) $customer['frozen'];
        $termsSupported = (bool) $terms['credit_supported'];
        $nearLimitUtilization = (float) $resolved['near_limit_utilization'];
        $nearLimit = !$overLimit && $utilization >= $nearLimitUtilization;

        if ($frozen) {
            $decision = self::DECISION_REJECT;
            $reasons[] = $this->reason(
                self::CODE_ACCOUNT_FROZEN,
                self::SEVERITY_CRITICAL,
                'credit',
                '信用账户已冻结，禁止新增赊销订单，请先完成解冻审批',
                $used,
                null
            );
        } elseif (!$termsSupported) {
            $decision = self::DECISION_ALLOW;
            $reasons[] = $this->reason(
                self::CODE_TERMS_NO_CREDIT,
                self::SEVERITY_INFO,
                'credit',
                '账期 ' . $terms['code'] . '（' . $terms['label'] . '）不占用信用额度，按' . $terms['label'] . '流程结算',
                0.0,
                null
            );
        } elseif ($overLimit) {
            $decision = self::DECISION_REJECT;
        } elseif (!$projectedOverLimit) {
            $decision = $nearLimit ? self::DECISION_ALLOW_WITH_APPROVAL : self::DECISION_ALLOW;
        } else {
            $approvalCap = $limit * (float) $resolved['approval_over_ratio'];
            if ($limit > 0.0 && $projectedOverAmount <= $approvalCap + $tolerance) {
                $decision = self::DECISION_ALLOW_WITH_APPROVAL;
                $reasons[] = $this->reason(
                    self::CODE_ORDER_OVER_LIMIT_APPROVAL,
                    self::SEVERITY_WARNING,
                    'credit',
                    '本次申请 ' . self::amountText($requested) . ' 后预计超额 ' . self::amountText($projectedOverAmount)
                        . '，未超过额度 ' . self::percentText((float) $resolved['approval_over_ratio']) . ' 的审批容差，转人工审批',
                    $projectedOverAmount,
                    null
                );
            } else {
                $decision = self::DECISION_REJECT;
                $reasons[] = $this->reason(
                    self::CODE_ORDER_OVER_LIMIT,
                    self::SEVERITY_CRITICAL,
                    'credit',
                    '本次申请 ' . self::amountText($requested) . ' 后预计超额 ' . self::amountText($projectedOverAmount)
                        . '，超过审批容差，拒绝赊销下单',
                    $projectedOverAmount,
                    null
                );
            }
        }

        if ($overLimit) {
            $reasons[] = $this->reason(
                self::CODE_OVER_LIMIT,
                self::SEVERITY_CRITICAL,
                'credit',
                '已用额度 ' . self::amountText($used) . ' 超过信用额度 ' . self::amountText($limit)
                    . '，超额 ' . self::amountText($overLimitAmount),
                $overLimitAmount,
                null
            );
        } elseif ($nearLimit) {
            $reasons[] = $this->reason(
                self::CODE_NEAR_LIMIT,
                self::SEVERITY_WARNING,
                'credit',
                '信用额度使用率 ' . self::percentText($utilization) . ' 已达到审批线 '
                    . self::percentText($nearLimitUtilization) . '，新增赊销需审批',
                $available,
                null
            );
        }

        return [
            'terms_code' => $terms['code'],
            'terms_credit_supported' => $termsSupported,
            'limit' => $limit,
            'limit_missing' => (bool) $customer['limit_missing'],
            'ar_outstanding' => $arOutstanding,
            'pending_exposure' => $pending,
            'used' => $used,
            'available' => $this->money($available),
            'raw_available' => $rawAvailable,
            'requested' => $requested,
            'projected_used' => $projectedUsed,
            'projected_available' => $this->money($projectedAvailable),
            'utilization' => $utilization,
            'projected_utilization' => $projectedUtilization,
            'over_limit' => $overLimit,
            'over_limit_amount' => $overLimitAmount,
            'projected_over_limit' => $projectedOverLimit,
            'projected_over_limit_amount' => $projectedOverAmount,
            'frozen' => $frozen,
            'can_place_order' => $decision !== self::DECISION_REJECT,
            'decision' => $decision,
            'reasons' => $reasons,
        ];
    }

    /**
     * @param array<string, mixed> $customer
     * @param array<string, mixed> $aging
     * @param array<string, mixed> $credit
     * @param array<string, mixed> $resolved
     * @return array{level:string,score:int,signals:list<array<string,mixed>>,metrics:?array<string,mixed>,reasons:list<array<string,mixed>>}
     */
    private function buildRisk(array $customer, array $aging, array $credit, array $resolved): array
    {
        $score = 0;
        $signals = [];
        $reasons = [];

        $utilization = (float) $credit['utilization'];
        if ($credit['over_limit']) {
            $score += 30;
            $signals[] = self::signal('OVER_LIMIT', 30, '已用额度超过信用额度');
        }
        if ($utilization >= 1.2) {
            $score += 15;
            $signals[] = self::signal('UTILIZATION_CRITICAL', 15, '额度使用率 >= 120%');
        } elseif ($utilization >= 1.0) {
            $score += 10;
            $signals[] = self::signal('UTILIZATION_FULL', 10, '额度使用率 >= 100%');
        } elseif ($utilization >= 0.9) {
            $score += 6;
            $signals[] = self::signal('UTILIZATION_HIGH', 6, '额度使用率 >= 90%');
        } elseif ($utilization >= 0.75) {
            $score += 4;
            $signals[] = self::signal('UTILIZATION_ELEVATED', 4, '额度使用率 >= 75%');
        } elseif ($utilization >= 0.5) {
            $score += 2;
            $signals[] = self::signal('UTILIZATION_HALF', 2, '额度使用率 >= 50%');
        }

        $maxDaysPastDue = (int) $aging['max_days_past_due'];
        if ($maxDaysPastDue >= 90) {
            $score += 35;
            $signals[] = self::signal('OVERDUE_90', 35, '最长逾期 >= 90 天');
        } elseif ($maxDaysPastDue >= 60) {
            $score += 25;
            $signals[] = self::signal('OVERDUE_60', 25, '最长逾期 >= 60 天');
        } elseif ($maxDaysPastDue >= 30) {
            $score += 15;
            $signals[] = self::signal('OVERDUE_30', 15, '最长逾期 >= 30 天');
        } elseif ($maxDaysPastDue >= 1) {
            $score += 5;
            $signals[] = self::signal('OVERDUE_ANY', 5, '存在逾期（< 30 天）');
        }

        $totalOutstanding = (float) $aging['total_outstanding'];
        $overdueShare = $totalOutstanding > 0.0 ? (float) $aging['overdue_amount'] / $totalOutstanding : 0.0;
        if ($overdueShare >= 0.5) {
            $score += 12;
            $signals[] = self::signal('OVERDUE_SHARE_HIGH', 12, '逾期金额占比 >= 50%');
        } elseif ($overdueShare >= 0.25) {
            $score += 6;
            $signals[] = self::signal('OVERDUE_SHARE_MEDIUM', 6, '逾期金额占比 >= 25%');
        } elseif ($overdueShare > 0.0) {
            $score += 2;
            $signals[] = self::signal('OVERDUE_SHARE_LOW', 2, '逾期金额占比 > 0');
        }

        if ($customer['frozen']) {
            $score += 8;
            $signals[] = self::signal('ACCOUNT_FROZEN', 8, '账户当前处于冻结状态');
        }

        $statusDrift = 0;
        foreach ($aging['invoices'] as $invoice) {
            if ($invoice['status_mismatch']) {
                $statusDrift++;
            }
        }
        if ($statusDrift > 0) {
            $score += 3;
            $signals[] = self::signal('STATUS_DRIFT', 3, '存在 ' . $statusDrift . ' 张「已结清状态但仍有余额」的发票');
        }

        $metricsBlock = null;
        $metricPenalty = 0;
        $metricsInput = $customer['metrics'];
        if (is_array($metricsInput) && $metricsInput !== []) {
            $responseRate = self::optionalFloat($metricsInput['response_rate'] ?? null, 'metrics.response_rate');
            $deliveryScore = self::optionalFloat($metricsInput['delivery_score'] ?? null, 'metrics.delivery_score');
            $qualityScore = self::optionalFloat($metricsInput['quality_score'] ?? null, 'metrics.quality_score');
            $gmv = self::optionalFloat($metricsInput['gmv'] ?? null, 'metrics.gmv');
            $orderCount = self::optionalFloat($metricsInput['order_count'] ?? null, 'metrics.order_count');

            $weak = [];
            if ($responseRate !== null && $responseRate < 70.0) {
                $metricPenalty += 4;
                $weak[] = 'RESPONSE_RATE_LOW';
                $reasons[] = $this->reason(
                    self::CODE_METRIC_WEAK,
                    self::SEVERITY_WARNING,
                    'metrics',
                    '企业响应率 ' . round($responseRate, 2) . '% 低于 70%，作为风险加项',
                    0.0,
                    null
                );
            }
            if ($deliveryScore !== null && $deliveryScore < 3.5) {
                $metricPenalty += 4;
                $weak[] = 'DELIVERY_SCORE_LOW';
                $reasons[] = $this->reason(
                    self::CODE_METRIC_WEAK,
                    self::SEVERITY_WARNING,
                    'metrics',
                    '企业交付评分 ' . round($deliveryScore, 2) . ' 低于 3.5（5 分制），作为风险加项',
                    0.0,
                    null
                );
            }
            if ($qualityScore !== null && $qualityScore < 3.5) {
                $metricPenalty += 4;
                $weak[] = 'QUALITY_SCORE_LOW';
                $reasons[] = $this->reason(
                    self::CODE_METRIC_WEAK,
                    self::SEVERITY_WARNING,
                    'metrics',
                    '企业质量评分 ' . round($qualityScore, 2) . ' 低于 3.5（5 分制），作为风险加项',
                    0.0,
                    null
                );
            }

            $metricsBlock = [
                'metric_date' => self::text($metricsInput['metric_date'] ?? ''),
                'gmv' => $gmv,
                'order_count' => $orderCount,
                'response_rate' => $responseRate,
                'delivery_score' => $deliveryScore,
                'quality_score' => $qualityScore,
                'weak_signals' => $weak,
            ];
        }
        $score += min(8, $metricPenalty);

        $freezeAfter = (int) $resolved['freeze_after_days'];
        if ($maxDaysPastDue >= $freezeAfter) {
            $reasons[] = $this->reason(
                self::CODE_AR_SEVERE_OVERDUE,
                self::SEVERITY_CRITICAL,
                'risk',
                '最长逾期 ' . $maxDaysPastDue . ' 天，已达到严重逾期阈值 ' . $freezeAfter . ' 天',
                (float) $aging['overdue_amount'],
                null
            );
        } elseif ($aging['overdue_count'] > 0) {
            $reasons[] = $this->reason(
                self::CODE_AR_OVERDUE,
                self::SEVERITY_WARNING,
                'risk',
                '存在 ' . $aging['overdue_count'] . ' 张逾期发票，逾期金额 ' . self::amountText((float) $aging['overdue_amount'])
                    . '，最长逾期 ' . $maxDaysPastDue . ' 天',
                (float) $aging['overdue_amount'],
                null
            );
        }

        $concentration = (float) $aging['buckets'][self::BUCKET_90_PLUS]['share'];
        $concentrationAmount = (float) $aging['buckets'][self::BUCKET_90_PLUS]['amount'];
        if ($concentrationAmount > 0.0 && $concentration >= (float) $resolved['concentration_ratio']) {
            $reasons[] = $this->reason(
                self::CODE_AR_AGING_CONCENTRATION,
                self::SEVERITY_WARNING,
                'risk',
                '90+ 天账龄占未结应收 ' . self::percentText($concentration) . '，超过集中度阈值 '
                    . self::percentText((float) $resolved['concentration_ratio']),
                $concentrationAmount,
                null
            );
        }

        $score = min(100, $score);
        $level = match (true) {
            $score >= 65 => self::RISK_CRITICAL,
            $score >= 40 => self::RISK_HIGH,
            $score >= 15 => self::RISK_MEDIUM,
            default => self::RISK_LOW,
        };

        return [
            'level' => $level,
            'score' => $score,
            'signals' => $signals,
            'metrics' => $metricsBlock,
            'reasons' => $reasons,
        ];
    }

    /**
     * @param array<string, mixed> $customer
     * @param array<string, mixed> $aging
     * @param array<string, mixed> $credit
     * @param array<string, mixed> $resolved
     * @return array{action:string,frozen_now:bool,suggest_freeze:bool,suggest_unfreeze:bool,reasons:list<array<string,mixed>>}
     */
    private function buildAction(array $customer, array $aging, array $credit, array $resolved): array
    {
        $frozen = (bool) $customer['frozen'];
        $maxDaysPastDue = (int) $aging['max_days_past_due'];
        $utilization = (float) $credit['utilization'];
        $overLimit = (bool) $credit['over_limit'];
        $totalOutstanding = (float) $aging['total_outstanding'];
        $overdueShare = $totalOutstanding > 0.0 ? (float) $aging['overdue_amount'] / $totalOutstanding : 0.0;

        $freezeAfter = (int) $resolved['freeze_after_days'];
        $watchAfter = (int) $resolved['watch_after_days'];
        $freezeOverRatio = (float) $resolved['freeze_over_ratio'];
        $watchUtilization = (float) $resolved['watch_utilization'];
        $unfreezeMaxDays = (int) $resolved['unfreeze_max_days'];
        $unfreezeMaxUtilization = (float) $resolved['unfreeze_max_utilization'];

        $action = self::ACTION_NONE;
        $suggestFreeze = false;
        $suggestUnfreeze = false;
        $reasons = [];

        if ($frozen) {
            $eligible = $maxDaysPastDue <= $unfreezeMaxDays
                && !$overLimit
                && $utilization <= $unfreezeMaxUtilization;
            if ($eligible) {
                $action = self::ACTION_UNFREEZE_SUGGESTED;
                $suggestUnfreeze = true;
                $reasons[] = $this->reason(
                    self::CODE_UNFREEZE_SUGGESTED,
                    self::SEVERITY_WARNING,
                    'risk',
                    '客户已冻结，但逾期 ' . $maxDaysPastDue . ' 天（<= ' . $unfreezeMaxDays . ' 天）、未超额、使用率 '
                        . self::percentText($utilization) . '（<= ' . self::percentText($unfreezeMaxUtilization)
                        . '），建议提交解冻审批',
                    (float) $credit['used'],
                    null
                );
            } else {
                $action = self::ACTION_KEEP_FROZEN;
                $causes = [];
                if ($maxDaysPastDue > $unfreezeMaxDays) {
                    $causes[] = '逾期 ' . $maxDaysPastDue . ' 天超过解冻上限 ' . $unfreezeMaxDays . ' 天';
                }
                if ($overLimit) {
                    $causes[] = '仍处于超额状态';
                }
                if ($utilization > $unfreezeMaxUtilization) {
                    $causes[] = '额度使用率 ' . self::percentText($utilization) . ' 超过解冻上限 '
                        . self::percentText($unfreezeMaxUtilization);
                }
                $reasons[] = $this->reason(
                    self::CODE_KEEP_FROZEN,
                    self::SEVERITY_WARNING,
                    'risk',
                    '保持冻结：' . implode('；', $causes),
                    (float) $credit['used'],
                    null
                );
            }
        } else {
            $freeze = $maxDaysPastDue >= $freezeAfter
                || ($overLimit && $utilization >= $freezeOverRatio)
                || ($overdueShare >= 0.5 && $maxDaysPastDue >= 60);
            if ($freeze) {
                $action = self::ACTION_FREEZE_SUGGESTED;
                $suggestFreeze = true;
                $causes = [];
                if ($maxDaysPastDue >= $freezeAfter) {
                    $causes[] = '最长逾期 ' . $maxDaysPastDue . ' 天 >= 冻结阈值 ' . $freezeAfter . ' 天';
                }
                if ($overLimit && $utilization >= $freezeOverRatio) {
                    $causes[] = '超额且使用率 ' . self::percentText($utilization) . ' >= ' . self::percentText($freezeOverRatio);
                }
                if ($overdueShare >= 0.5 && $maxDaysPastDue >= 60) {
                    $causes[] = '逾期金额占比 ' . self::percentText($overdueShare) . ' 且最长逾期 '
                        . $maxDaysPastDue . ' 天';
                }
                $reasons[] = $this->reason(
                    self::CODE_FREEZE_SUGGESTED,
                    self::SEVERITY_CRITICAL,
                    'risk',
                    '建议冻结信用：' . implode('；', $causes),
                    (float) $aging['overdue_amount'],
                    null
                );
            } elseif ($maxDaysPastDue >= $watchAfter || $overLimit || $utilization >= $watchUtilization) {
                $action = self::ACTION_WATCH;
                $causes = [];
                if ($maxDaysPastDue >= $watchAfter) {
                    $causes[] = '最长逾期 ' . $maxDaysPastDue . ' 天 >= 观察阈值 ' . $watchAfter . ' 天';
                }
                if ($overLimit) {
                    $causes[] = '已超出信用额度';
                }
                if ($utilization >= $watchUtilization) {
                    $causes[] = '额度使用率 ' . self::percentText($utilization) . ' >= '
                        . self::percentText($watchUtilization);
                }
                $reasons[] = $this->reason(
                    self::CODE_WATCH,
                    self::SEVERITY_WARNING,
                    'risk',
                    '列入信用观察：' . implode('；', $causes),
                    (float) $credit['used'],
                    null
                );
            }
        }

        return [
            'action' => $action,
            'frozen_now' => $frozen,
            'suggest_freeze' => $suggestFreeze,
            'suggest_unfreeze' => $suggestUnfreeze,
            'reasons' => $reasons,
        ];
    }

    /**
     * @param list<array<string, mixed>> $reasons
     * @return list<array<string, mixed>>
     */
    private function sortReasons(array $reasons): array
    {
        $unique = [];
        foreach ($reasons as $reason) {
            $key = (string) $reason['code'] . '|' . (string) ($reason['invoice_id'] ?? '') . '|'
                . (string) ($reason['scope'] ?? '') . '|' . (string) $reason['message'];
            if (isset($unique[$key])) {
                continue;
            }
            $unique[$key] = $reason;
        }

        $sorted = array_values($unique);
        usort($sorted, static function (array $a, array $b): int {
            $rankA = self::SEVERITY_RANK[$a['severity']] ?? 9;
            $rankB = self::SEVERITY_RANK[$b['severity']] ?? 9;
            return [$rankA, (string) $a['scope'], (string) $a['code']]
                <=> [$rankB, (string) $b['scope'], (string) $b['code']];
        });

        return $sorted;
    }

    /**
     * @param list<array<string, mixed>> $reasons
     * @return array{ok:bool,critical:int,warning:int,info:int}
     */
    private static function summarize(array $reasons): array
    {
        $critical = 0;
        $warning = 0;
        $info = 0;
        foreach ($reasons as $reason) {
            match ($reason['severity']) {
                self::SEVERITY_CRITICAL => $critical++,
                self::SEVERITY_WARNING => $warning++,
                default => $info++,
            };
        }

        return [
            'ok' => $critical === 0 && $warning === 0,
            'critical' => $critical,
            'warning' => $warning,
            'info' => $info,
        ];
    }

    /**
     * @return array{code:string,severity:string,scope:string,invoice_id:?string,amount:?float,message:string}
     */
    private function reason(
        string $code,
        string $severity,
        string $scope,
        string $message,
        ?float $amount = null,
        ?string $invoiceId = null
    ): array {
        return [
            'code' => $code,
            'severity' => $severity,
            'scope' => $scope,
            'invoice_id' => $invoiceId,
            'amount' => $amount === null ? null : $this->money($amount),
            'message' => $message,
        ];
    }

    /**
     * @return array{code:string,weight:int,detail:string}
     */
    private static function signal(string $code, int $weight, string $detail): array
    {
        return ['code' => $code, 'weight' => $weight, 'detail' => $detail];
    }

    private function money(float $value): float
    {
        $rounded = round($value, $this->scale);

        return $rounded === 0.0 ? 0.0 : $rounded;
    }

    private function ratio(float $value): float
    {
        return round($value, 4);
    }

    private static function bucketFor(int $daysPastDue): string
    {
        if ($daysPastDue <= 30) {
            return self::BUCKET_0_30;
        }
        if ($daysPastDue <= 60) {
            return self::BUCKET_31_60;
        }
        if ($daysPastDue <= 90) {
            return self::BUCKET_61_90;
        }

        return self::BUCKET_90_PLUS;
    }

    /**
     * 账期代码归一化：支持大小写、空格、连字符、下划线与中文别名。
     */
    private static function canonicalTerm(string $code): string
    {
        $normalized = strtolower(trim($code));
        $normalized = (string) preg_replace('/[\s\-]+/u', '_', $normalized);
        $normalized = (string) preg_replace('/_+/', '_', $normalized);

        if (isset(self::TERM_ALIASES[$normalized])) {
            return self::TERM_ALIASES[$normalized];
        }

        throw new InvalidArgumentException('未知账期代码：' . $code);
    }

    /**
     * @param array{kind:string,label:string,credit_supported:bool,due_basis:string,net_days:?int,settlement_days:?int,description:string} $spec
     * @param array<string, mixed> $options
     */
    private static function monthlySettlementDays(array $spec, array $options): int
    {
        $days = $spec['settlement_days'] ?? 0;
        if (array_key_exists('settlement_days', $options) && $options['settlement_days'] !== null && $options['settlement_days'] !== '') {
            $days = self::toInt($options['settlement_days'], 'settlement_days');
        }
        if (!is_int($days) || $days < 0 || $days > 366) {
            throw new InvalidArgumentException('月结天数必须在 0-366 之间');
        }

        return $days;
    }

    private static function parseDate(string $value, string $field): DateTimeImmutable
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T]\d{2}:\d{2}(?::\d{2})?)?$/', $value, $matches) !== 1) {
            throw new InvalidArgumentException($field . ' 必须是 YYYY-MM-DD 格式的日期：' . $value);
        }
        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];
        if (!checkdate($month, $day, $year)) {
            throw new InvalidArgumentException($field . ' 不是合法日期：' . $value);
        }

        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }

    private static function daysBetween(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return (int) $from->diff($to)->days;
    }

    /**
     * 加月份并夹取到目标月月末（1-31 + 1 月 → 2-28/2-29），避免“+1 month”溢出。
     */
    private static function addMonthsClamped(DateTimeImmutable $date, int $months): DateTimeImmutable
    {
        $day = (int) $date->format('j');
        $target = $date->modify('first day of this month')->modify('+' . $months . ' months');
        $lastDay = (int) $target->format('t');

        return $target->setDate(
            (int) $target->format('Y'),
            (int) $target->format('n'),
            min($day, $lastDay)
        );
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $keys
     */
    private static function firstValue(array $row, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row) && $row[$key] !== null && $row[$key] !== '') {
                return $row[$key];
            }
        }

        return null;
    }

    private static function text(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return '';
    }

    private static function toFloat(mixed $value, string $field): float
    {
        if (is_int($value) || is_float($value)) {
            $number = (float) $value;
        } elseif (is_string($value) && is_numeric(trim($value))) {
            $number = (float) trim($value);
        } else {
            throw new InvalidArgumentException($field . ' 必须是数字');
        }
        if (!is_finite($number)) {
            throw new InvalidArgumentException($field . ' 必须是有限数字');
        }

        return $number;
    }

    private static function optionalFloat(mixed $value, string $field): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return self::toFloat($value, $field);
    }

    private static function toInt(mixed $value, string $field): int
    {
        $number = self::toFloat($value, $field);
        if (floor($number) !== $number) {
            throw new InvalidArgumentException($field . ' 必须是整数');
        }

        return (int) $number;
    }

    private static function intValue(?int $value): int
    {
        if ($value === null) {
            throw new InvalidArgumentException('账期缺少天数配置');
        }

        return $value;
    }

    private static function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return $value != 0;
        }
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            return in_array($normalized, ['1', 'true', 'yes', 'y', 'on', 'frozen', 'blocked'], true);
        }

        return false;
    }

    /**
     * @return list<float>
     */
    private static function floatList(mixed $value, string $field): array
    {
        if ($value === null || $value === []) {
            return [];
        }
        if (!is_array($value)) {
            throw new InvalidArgumentException($field . ' 必须是数组');
        }
        $out = [];
        foreach (array_values($value) as $index => $item) {
            $out[] = self::toFloat($item, $field . '[' . $index . ']');
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $value, string $field): array
    {
        if ($value === null || $value === []) {
            return [];
        }
        if (!is_array($value)) {
            throw new InvalidArgumentException($field . ' 必须是数组');
        }
        $out = [];
        foreach (array_values($value) as $index => $item) {
            $text = self::text($item);
            if ($text === '') {
                throw new InvalidArgumentException($field . '[' . $index . '] 不能为空');
            }
            $out[] = $text;
        }

        return $out;
    }

    private static function label(string $invoiceId): string
    {
        return $invoiceId === '' ? '(无编号)' : $invoiceId;
    }

    private static function amountText(float $amount): string
    {
        return number_format($amount, 2) . ' 元';
    }

    private static function percentText(float $ratio): string
    {
        return round($ratio * 100, 2) . '%';
    }
}

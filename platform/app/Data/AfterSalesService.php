<?php
declare(strict_types=1);

/**
 * 履约 / 售后 / RMA 领域服务（PHP 8.4，无 Composer，纯数组输入输出）。
 *
 * 只读：不注入数据库连接、不执行 SQL、不访问网络、不修改订单 / 退款 / 结算 / 库存。
 * 对外输出售后单快照、RMA 状态、金额测算、库存影响建议与 SLA 判定；
 * 落库与跨域联动由调用方按 docs/AFTER-SALES-SYSTEM.md 第 7 节事务边界执行。
 *
 * 支持四类售后：
 *   return   退货退款（需寄回）
 *   exchange 换货 / 补发（reship=true 时为补发，不要求寄回）
 *   repair   维修（可维修完成或转退款）
 *   refund   仅退款（不寄回）
 *
 * RMA 状态机（严格按单向前进，跳级抛 DomainException）：
 *   requested → approved → received → inspected → resolved → closed
 *   requested → rejected → closed
 *   inspected → closed（质检后直接关闭，必须给出 reason_code）
 *
 * 资格校验（时间窗 / 订单状态 / 数量）：
 *   - 时间窗按售后类型从 delivered_at（回退 completed_at / paid_at / created_at）起算；
 *   - 订单状态按类型白名单判定（退货/换货/维修要求已收货，仅退款允许未收货）；
 *   - 数量不能超过订单购买量，也不能超过扣除“仍在占用额度”的历史售后单后的剩余量；
 *     被拒绝（rejected）或未审批即关闭（closed 且无 approved_at）的售后单会释放额度。
 *
 * 金额口径（全部可配置，单位元，内部按分取整）：
 *   gross        = Σ 单价 × 申请数量
 *   depreciation = gross × 日均折旧率 × 持有天数（仅寄回 + 买家责任，封顶 max 折旧率）
 *   restocking   = gross × 重新上架费率（仅寄回 + 买家责任）
 *   shipping     = 运费扣减（deduct_shipping=true 且买家责任时可选）
 *   refund       = max(0, gross - depreciation - restocking - shipping)，
 *                  仅退货/退款类型产生现金退款；若提供 paid_amount 则退款不超过实付金额。
 *
 * SLA（可配置小时数）：
 *   requested 24h 受理 / approved 168h 收货 / received 48h 质检 / inspected 24h 解决 /
 *   resolved 72h 关闭 / rejected 24h 关闭；promised deadline = 进入状态时间 + 对应小时数。
 *   on_track / at_risk（剩余时间进入 risk_ratio 风险窗）/ breached；closed 按各阶段是否按期退出判定 met/breached。
 *
 * 用法：
 *   $service = new AfterSalesService(['now' => '2026-11-25 12:00:00']);
 *   $result  = $service->submit([
 *       'order' => ['order_id' => 'SO-1001', 'status' => 'completed',
 *                   'delivered_at' => '2026-11-20 10:00:00', 'paid_amount' => 562,
 *                   'items' => [['sku' => 'MAT-A', 'quantity' => 3, 'unit_price' => 100]]],
 *       'type' => 'return',
 *       'items' => [['sku' => 'MAT-A', 'quantity' => 2]],
 *       'reason_code' => 'no_longer_needed',
 *   ]);
 *   if ($result['accepted']) {
 *       $service->approve($result['rma_no']);
 *       $service->receive($result['rma_no']);
 *       $service->inspect($result['rma_no'], ['result' => 'failed', 'disposition' => 'quarantine']);
 *       $service->resolve($result['rma_no'], ['resolution' => 'refund']);
 *       $service->close($result['rma_no']);
 *   }
 */
final class AfterSalesService
{
    public const TYPE_RETURN = 'return';
    public const TYPE_EXCHANGE = 'exchange';
    public const TYPE_REPAIR = 'repair';
    public const TYPE_REFUND = 'refund';

    public const STATUS_REQUESTED = 'requested';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_INSPECTED = 'inspected';
    public const STATUS_RESOLVED = 'resolved';
    public const STATUS_CLOSED = 'closed';

    public const SLA_ON_TRACK = 'on_track';
    public const SLA_AT_RISK = 'at_risk';
    public const SLA_BREACHED = 'breached';
    public const SLA_MET = 'met';
    public const SLA_CLOSED = 'closed';
    public const SLA_NO_SLA = 'no_sla';

    private const DEFAULT_WAREHOUSE = 'DEFAULT';
    private const MAX_CLOCK_SKEW_SECONDS = 300;
    private const MAX_WINDOW_DAYS = 365;
    private const MAX_SLA_HOURS = 8760;

    /** @var array<string, string> 售后类型 → 中文标签 */
    private const TYPES = [
        self::TYPE_RETURN => '退货',
        self::TYPE_EXCHANGE => '换货/补发',
        self::TYPE_REPAIR => '维修',
        self::TYPE_REFUND => '仅退款',
    ];

    /** @var array<int, string> 状态机顺序 */
    private const STATUSES = [
        self::STATUS_REQUESTED,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_RECEIVED,
        self::STATUS_INSPECTED,
        self::STATUS_RESOLVED,
        self::STATUS_CLOSED,
    ];

    /** @var array<string, string> */
    private const STATUS_LABELS = [
        self::STATUS_REQUESTED => '已申请',
        self::STATUS_APPROVED => '已审批',
        self::STATUS_REJECTED => '已拒绝',
        self::STATUS_RECEIVED => '已收货',
        self::STATUS_INSPECTED => '已质检',
        self::STATUS_RESOLVED => '已解决',
        self::STATUS_CLOSED => '已关闭',
    ];

    /** @var array<string, array<int, string>> */
    private const TRANSITIONS = [
        self::STATUS_REQUESTED => [self::STATUS_APPROVED, self::STATUS_REJECTED],
        self::STATUS_APPROVED => [self::STATUS_RECEIVED],
        self::STATUS_REJECTED => [self::STATUS_CLOSED],
        self::STATUS_RECEIVED => [self::STATUS_INSPECTED],
        self::STATUS_INSPECTED => [self::STATUS_RESOLVED, self::STATUS_CLOSED],
        self::STATUS_RESOLVED => [self::STATUS_CLOSED],
        self::STATUS_CLOSED => [],
    ];

    /** @var array<string, string> 售后原因 → 中文标签 */
    private const REASON_LABELS = [
        'defective' => '质量问题',
        'damaged' => '运输破损',
        'wrong_item' => '错发/漏发',
        'not_as_described' => '与描述不符',
        'missing_parts' => '缺件',
        'no_longer_needed' => '不想要了',
        'size_mismatch' => '规格不符',
        'other' => '其他',
    ];

    /** @var array<string, true> 默认由买家承担责任、需要折旧/上架费的原因 */
    private const DEFAULT_BUYER_FAULT_REASONS = [
        'no_longer_needed' => true,
        'size_mismatch' => true,
    ];

    /** @var array<string, array<int, string>> 售后类型 → 允许的解决方式 */
    private const RESOLUTIONS = [
        self::TYPE_RETURN => ['refund'],
        self::TYPE_REFUND => ['refund'],
        self::TYPE_EXCHANGE => ['replacement'],
        self::TYPE_REPAIR => ['repaired', 'refund'],
    ];

    /** @var array<string, string> */
    private const RESOLUTION_LABELS = [
        'refund' => '退款',
        'replacement' => '换货/补发',
        'repaired' => '维修完成',
    ];

    /** @var array<string, string> */
    private const INSPECTION_RESULTS = [
        'passed' => '质检通过',
        'failed' => '质检不通过',
        'partial' => '部分合格',
    ];

    /** @var array<string, string> 质检处置 → 库存去向 */
    private const DISPOSITIONS = [
        'restock' => '重新上架',
        'quarantine' => '隔离待检',
        'scrap' => '报废复核',
        'repair' => '维修入库',
    ];

    /** @var array<int, string> 平台订单状态（sales_order.status + StateMachine 兼容项） */
    private const ALLOWED_ORDER_STATUSES = [
        'pending_payment',
        'paid',
        'allocating',
        'shipped',
        'received',
        'completed',
        'cancelled',
        'after_sales',
        'refunded',
    ];

    /** @var array<string, int> 默认时间窗（天） */
    private const DEFAULT_WINDOWS = [
        self::TYPE_RETURN => 7,
        self::TYPE_EXCHANGE => 15,
        self::TYPE_REPAIR => 30,
        self::TYPE_REFUND => 7,
    ];

    /** @var array<string, array<int, string>> 默认可申请售后的订单状态 */
    private const DEFAULT_ORDER_STATUSES = [
        self::TYPE_RETURN => ['received', 'completed', 'after_sales'],
        self::TYPE_EXCHANGE => ['received', 'completed', 'after_sales'],
        self::TYPE_REPAIR => ['received', 'completed', 'after_sales'],
        self::TYPE_REFUND => ['paid', 'allocating', 'shipped', 'received', 'completed', 'after_sales'],
    ];

    /** @var array<string, int> 默认各阶段 SLA 小时数 */
    private const DEFAULT_SLA_HOURS = [
        self::STATUS_REQUESTED => 24,
        self::STATUS_APPROVED => 168,
        self::STATUS_REJECTED => 24,
        self::STATUS_RECEIVED => 48,
        self::STATUS_INSPECTED => 24,
        self::STATUS_RESOLVED => 72,
    ];

    /** @var array<string, string> 库存建议动作 */
    private const ACTIONS = [
        self::TYPE_RETURN => 'inbound_to_stock',
        self::TYPE_EXCHANGE => 'replacement',
        self::TYPE_REPAIR => 'repair_flow',
        self::TYPE_REFUND => 'refund_only',
    ];

    private DateTimeZone $tz;

    private ?DateTimeImmutable $now;

    private float $restockingFeeRate;

    private float $depreciationRatePerDay;

    private float $depreciationMaxRate;

    private bool $deductShipping;

    private float $riskRatio;

    /** @var array<string, int> */
    private array $windows;

    /** @var array<string, array<int, string>> */
    private array $orderStatuses;

    /** @var array<string, int> */
    private array $slaHours;

    /** @var array<string, true> */
    private array $buyerFaultReasons;

    /** @var array<string, array<string, mixed>> */
    private array $rmas = [];

    /** @var array<string, int> */
    private array $sequences = [];

    /**
     * @param array<string, mixed> $options {
     *     now?: string|DateTimeInterface,               固定时钟（测试/回放），缺省取当前时间
     *     restocking_fee_rate?: float,                 重新上架费率，0–1，默认 0.10
     *     depreciation_rate_per_day?: float,           日均折旧率，0–1，默认 0.005（0.5%/天）
     *     depreciation_max_rate?: float,              折旧封顶率，0–1，默认 0.30
     *     deduct_shipping?: bool,                      买家责任时扣减运费，默认 false
     *     risk_ratio?: float,                          风险窗比例，0.01–0.9，默认 0.2
     *     windows?: array<string,int>,                 按类型的售后时间窗天数
     *     order_statuses?: array<string,list<string>>, 按类型的可申请订单状态
     *     sla_hours?: array<string,int>,               各状态 SLA 小时数
     *     buyer_fault_reasons?: list<string>,          买家责任原因
     * }
     */
    public function __construct(array $options = [])
    {
        $this->tz = new DateTimeZone('Asia/Shanghai');
        $this->now = null;
        if (isset($options['now'])) {
            $this->now = $this->parseTime($options['now'], 'now');
        }

        $this->restockingFeeRate = $this->rate($options['restocking_fee_rate'] ?? 0.10, 'restocking_fee_rate');
        $this->depreciationRatePerDay = $this->rate($options['depreciation_rate_per_day'] ?? 0.005, 'depreciation_rate_per_day');
        $this->depreciationMaxRate = $this->rate($options['depreciation_max_rate'] ?? 0.30, 'depreciation_max_rate');
        $this->deductShipping = (bool) ($options['deduct_shipping'] ?? false);

        $riskRatio = (float) ($options['risk_ratio'] ?? 0.2);
        if (!is_finite($riskRatio) || $riskRatio < 0.01 || $riskRatio > 0.9) {
            throw new InvalidArgumentException('risk_ratio 必须在 0.01–0.9 之间');
        }
        $this->riskRatio = $riskRatio;

        $this->windows = self::DEFAULT_WINDOWS;
        foreach ((array) ($options['windows'] ?? []) as $type => $days) {
            $type = strtolower(trim((string) $type));
            if (!isset(self::TYPES[$type])) {
                throw new InvalidArgumentException('未知售后类型时间窗：' . $type);
            }
            $days = (int) $days;
            if ($days < 1 || $days > self::MAX_WINDOW_DAYS) {
                throw new InvalidArgumentException('售后时间窗必须在 1–' . self::MAX_WINDOW_DAYS . ' 天：' . $type);
            }
            $this->windows[$type] = $days;
        }

        $this->orderStatuses = self::DEFAULT_ORDER_STATUSES;
        foreach ((array) ($options['order_statuses'] ?? []) as $type => $statuses) {
            $type = strtolower(trim((string) $type));
            if (!isset(self::TYPES[$type])) {
                throw new InvalidArgumentException('未知售后类型订单状态配置：' . $type);
            }
            if (!is_array($statuses) || $statuses === []) {
                throw new InvalidArgumentException('order_statuses[' . $type . '] 必须是非空数组');
            }
            $normalized = [];
            foreach ($statuses as $status) {
                $status = strtolower(trim((string) $status));
                if (!in_array($status, self::ALLOWED_ORDER_STATUSES, true)) {
                    throw new InvalidArgumentException('未知订单状态：' . $status);
                }
                $normalized[] = $status;
            }
            $this->orderStatuses[$type] = array_values(array_unique($normalized));
        }

        $this->slaHours = self::DEFAULT_SLA_HOURS;
        foreach ((array) ($options['sla_hours'] ?? []) as $status => $hours) {
            $status = strtolower(trim((string) $status));
            if (!isset(self::STATUS_LABELS[$status]) || $status === self::STATUS_CLOSED) {
                throw new InvalidArgumentException('未知 SLA 状态：' . $status);
            }
            $hours = (int) $hours;
            if ($hours < 1 || $hours > self::MAX_SLA_HOURS) {
                throw new InvalidArgumentException('SLA 小时数必须在 1–' . self::MAX_SLA_HOURS . '：' . $status);
            }
            $this->slaHours[$status] = $hours;
        }

        $this->buyerFaultReasons = self::DEFAULT_BUYER_FAULT_REASONS;
        if (array_key_exists('buyer_fault_reasons', $options)) {
            $reasons = [];
            foreach ((array) $options['buyer_fault_reasons'] as $reason) {
                $reason = strtolower(trim((string) $reason));
                if (!isset(self::REASON_LABELS[$reason])) {
                    throw new InvalidArgumentException('未知售后原因：' . $reason);
                }
                $reasons[$reason] = true;
            }
            $this->buyerFaultReasons = $reasons;
        }
    }

    // ---------------------------------------------------------------------
    // 静态契约
    // ---------------------------------------------------------------------

    /** @return array<int, string> */
    public static function types(): array
    {
        return array_keys(self::TYPES);
    }

    /** @return array<string, string> */
    public static function typeLabels(): array
    {
        return self::TYPES;
    }

    /** @return array<int, string> */
    public static function statuses(): array
    {
        return self::STATUSES;
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return self::STATUS_LABELS;
    }

    /** @return array<int, string> */
    public static function reasonCodes(): array
    {
        return array_keys(self::REASON_LABELS);
    }

    /** @return array<string, string> */
    public static function reasonLabels(): array
    {
        return self::REASON_LABELS;
    }

    /** @return array<int, string> */
    public static function resolutions(string $type): array
    {
        return self::RESOLUTIONS[self::assertType($type)] ?? [];
    }

    public static function isTerminal(string $status): bool
    {
        return $status === self::STATUS_CLOSED;
    }

    /** @return array<int, string> */
    public static function allowedTransitions(string $status): array
    {
        return self::TRANSITIONS[$status] ?? [];
    }

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    // ---------------------------------------------------------------------
    // 售后申请与资格校验
    // ---------------------------------------------------------------------

    /**
     * 提交售后申请。资格不通过时返回 accepted=false（不落任何状态），
     * 通过时创建 requested 状态的 RMA 并返回快照、预估金额与库存建议。
     *
     * @param array<string, mixed> $data order / type / items / reason_code 必填，
     *        可选 rma_no、reship、requested_at、actor、note
     * @return array<string, mixed>
     */
    public function submit(array $data): array
    {
        $orderInput = $data['order'] ?? null;
        if (!is_array($orderInput)) {
            throw new InvalidArgumentException('缺少订单快照 order');
        }
        $normalized = $this->normalizeOrder($orderInput);
        $type = self::assertType($data['type'] ?? null);
        $reason = self::assertReason($data['reason_code'] ?? 'other');
        $reship = (bool) ($data['reship'] ?? false);
        if ($reship && $type !== self::TYPE_EXCHANGE) {
            throw new InvalidArgumentException('只有换货支持补发模式 reship');
        }

        $requestedAt = array_key_exists('requested_at', $data) && $data['requested_at'] !== null && $data['requested_at'] !== ''
            ? $this->parseTime($data['requested_at'], 'requested_at')
            : $this->now();
        if ($requestedAt->getTimestamp() > $this->now()->getTimestamp() + self::MAX_CLOCK_SKEW_SECONDS) {
            throw new InvalidArgumentException('申请时间不能晚于当前时间 5 分钟以上');
        }

        $evaluation = $this->evaluateNormalized($normalized, [
            'type' => $type,
            'reason_code' => $reason,
            'items' => $data['items'] ?? [],
        ], $requestedAt);

        if ($evaluation['eligible'] !== true) {
            return [
                'accepted' => false,
                'rma_no' => null,
                'rma' => null,
                'quote' => null,
                'inventory' => null,
                'rejections' => $evaluation['rejections'],
                'checks' => $evaluation['checks'],
                'evaluation' => $evaluation,
                'evaluated_at' => $evaluation['evaluated_at'],
            ];
        }

        $providedNo = trim((string) ($data['rma_no'] ?? ''));
        if ($providedNo !== '') {
            $rmaNo = $this->assertRmaNo($providedNo);
            if ($this->has($rmaNo)) {
                throw new DomainException('售后单号已存在：' . $rmaNo);
            }
        } else {
            $rmaNo = $this->nextRmaNo($requestedAt);
        }

        $items = $evaluation['items'];
        $grossCents = 0;
        $quantityTotal = 0;
        foreach ($items as $item) {
            $grossCents += (int) round((float) $item['line_amount'] * 100);
            $quantityTotal += (int) $item['quantity'];
        }

        $actor = trim((string) ($data['actor'] ?? 'buyer')) ?: 'buyer';
        $note = trim((string) ($data['note'] ?? ''));
        $deliveredAt = $evaluation['delivered_at'] ?? $evaluation['completed_at'];
        $requiresReturn = $reship ? false : (bool) $evaluation['requires_return'];

        $rma = [
            'rma_no' => $rmaNo,
            'type' => $type,
            'type_label' => self::TYPES[$type],
            'mode' => $reship ? 'reship' : ($type === self::TYPE_EXCHANGE ? 'exchange' : 'standard'),
            'status' => self::STATUS_REQUESTED,
            'status_label' => self::STATUS_LABELS[self::STATUS_REQUESTED],
            'order_id' => $normalized['order_id'],
            'order_status' => $normalized['status'],
            'buyer_id' => $normalized['buyer_id'],
            'seller_id' => $normalized['seller_id'],
            'warehouse_id' => $normalized['warehouse_id'] !== '' ? $normalized['warehouse_id'] : self::DEFAULT_WAREHOUSE,
            'reason_code' => $reason,
            'reason_label' => self::REASON_LABELS[$reason],
            'buyer_fault' => (bool) $evaluation['buyer_fault'],
            'requires_return' => $requiresReturn,
            'reship' => $reship,
            'requested_at' => $this->iso($requestedAt),
            'delivered_at' => $deliveredAt,
            'paid_at' => $evaluation['paid_at'],
            'completed_at' => $evaluation['completed_at'],
            'paid_amount' => $evaluation['paid_amount'],
            'shipping_paid' => $evaluation['shipping'],
            'currency' => $normalized['currency'],
            'items' => $items,
            'quantity_total' => $quantityTotal,
            'gross_amount' => self::money($grossCents),
            'decision' => null,
            'resolution' => null,
            'resolution_label' => null,
            'rejection' => null,
            'inspection' => null,
            'receipt' => null,
            'refund' => null,
            'quote' => null,
            'approved_at' => null,
            'rejected_at' => null,
            'received_at' => null,
            'inspected_at' => null,
            'resolved_at' => null,
            'closed_at' => null,
            'closed_within_sla' => null,
            'closed_sla_due_at' => null,
            'status_entered_at' => $this->iso($requestedAt),
            'created_at' => $this->iso($requestedAt),
            'updated_at' => $this->iso($requestedAt),
            'window' => $evaluation['window'],
            'checks' => $evaluation['checks'],
            'sla' => null,
            'sla_history' => [],
            'history' => [],
            'meta' => [
                'source' => 'AfterSalesService',
                'evaluated_at' => $evaluation['evaluated_at'],
                'policy' => [
                    'restocking_fee_rate' => $this->restockingFeeRate,
                    'depreciation_rate_per_day' => $this->depreciationRatePerDay,
                    'depreciation_max_rate' => $this->depreciationMaxRate,
                ],
            ],
        ];

        $this->startStage($rma, self::STATUS_REQUESTED, $requestedAt);
        $rma['history'][] = $this->historyRow($rma, null, self::STATUS_REQUESTED, $requestedAt, $actor, $note, $reason);

        $quote = $this->quote([
            'type' => $type,
            'reason_code' => $reason,
            'items' => array_map(
                static fn (array $item): array => [
                    'sku' => $item['sku'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                ],
                $items
            ),
            'requested_at' => $this->iso($requestedAt),
            'delivered_at' => $deliveredAt,
            'paid_amount' => $evaluation['paid_amount'],
            'shipping_paid' => $evaluation['shipping'],
            'requires_return' => $requiresReturn,
        ]);
        $rma['quote'] = $quote;

        $this->rmas[$rmaNo] = $rma;
        $snapshot = $this->rmas[$rmaNo];

        return [
            'accepted' => true,
            'rma_no' => $rmaNo,
            'rma' => $snapshot,
            'quote' => $quote,
            'inventory' => $this->buildInventoryAdvice($snapshot, [], []),
            'rejections' => [],
            'checks' => $evaluation['checks'],
            'evaluation' => $evaluation,
            'evaluated_at' => $evaluation['evaluated_at'],
        ];
    }

    /**
     * 纯资格校验（不创建售后单，不改变状态）。
     *
     * @param array<string, mixed> $order   订单快照（order_id / status / items 必填）
     * @param array<string, mixed> $request type / items / reason_code
     * @return array<string, mixed> eligible、checks、rejections、window 等结构化结果
     */
    public function evaluate(array $order, array $request, DateTimeInterface|string|null $at = null): array
    {
        return $this->evaluateNormalized($this->normalizeOrder($order), $request, $at);
    }

    // ---------------------------------------------------------------------
    // RMA 状态流转
    // ---------------------------------------------------------------------

    public function approve(string $rmaNo, array $data = []): array
    {
        return $this->transition($rmaNo, self::STATUS_APPROVED, $data);
    }

    public function reject(string $rmaNo, array $data = []): array
    {
        return $this->transition($rmaNo, self::STATUS_REJECTED, $data);
    }

    public function receive(string $rmaNo, array $data = []): array
    {
        return $this->transition($rmaNo, self::STATUS_RECEIVED, $data);
    }

    public function inspect(string $rmaNo, array $data = []): array
    {
        return $this->transition($rmaNo, self::STATUS_INSPECTED, $data);
    }

    public function resolve(string $rmaNo, array $data = []): array
    {
        return $this->transition($rmaNo, self::STATUS_RESOLVED, $data);
    }

    public function close(string $rmaNo, array $data = []): array
    {
        return $this->transition($rmaNo, self::STATUS_CLOSED, $data);
    }

    /**
     * 通用状态流转。所有状态只能通过这里变更，跳级 / 终态后流转直接抛异常。
     *
     * @param array<string, mixed> $data at / actor / note / reason_code / result /
     *        disposition / fault / received_items / resolution / operator / inspector
     * @return array<string, mixed> 更新后的售后单快照
     */
    public function transition(string $rmaNo, string $to, array $data = []): array
    {
        if (!isset($this->rmas[$rmaNo])) {
            throw new DomainException('售后单不存在：' . $rmaNo);
        }
        if (!isset(self::STATUS_LABELS[$to])) {
            throw new InvalidArgumentException('未知售后状态：' . $to);
        }

        $rma = &$this->rmas[$rmaNo];
        $from = (string) $rma['status'];
        if ($from === self::STATUS_CLOSED) {
            throw new DomainException('售后单已关闭，不能再次流转：' . $rmaNo);
        }
        if (!in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
            throw new DomainException('非法状态流转：after_sales ' . $from . ' → ' . $to);
        }

        $at = $this->transitionAt($data, $rma);
        $actor = trim((string) ($data['actor'] ?? 'system')) ?: 'system';
        $note = trim((string) ($data['note'] ?? ''));
        $reasonCode = trim((string) ($data['reason_code'] ?? ''));
        $extra = [];

        if ($to === self::STATUS_REJECTED) {
            if ($reasonCode === '') {
                throw new InvalidArgumentException('拒绝售后必须提供 reason_code');
            }
            $extra['rejection'] = [
                'reason_code' => $reasonCode,
                'reason_label' => self::REASON_LABELS[$reasonCode] ?? $reasonCode,
                'note' => $note,
                'at' => $this->iso($at),
            ];
        }

        if ($to === self::STATUS_RECEIVED) {
            $extra['receipt'] = [
                'received_at' => $this->iso($at),
                'items' => $this->normalizeReceivedItems($rma, $data['received_items'] ?? null),
                'operator' => trim((string) ($data['operator'] ?? $actor)),
                'note' => $note,
            ];
        }

        if ($to === self::STATUS_INSPECTED) {
            $result = strtolower(trim((string) ($data['result'] ?? 'passed')));
            if (!isset(self::INSPECTION_RESULTS[$result])) {
                throw new InvalidArgumentException('质检结果非法：' . $result . '（可选 passed / failed / partial）');
            }
            $disposition = strtolower(trim((string) ($data['disposition'] ?? '')));
            if ($disposition === '') {
                $disposition = $rma['type'] === self::TYPE_REPAIR
                    ? 'repair'
                    : ($result === 'passed' ? 'restock' : 'quarantine');
            }
            if (!isset(self::DISPOSITIONS[$disposition])) {
                throw new InvalidArgumentException('质检处置方式非法：' . $disposition);
            }
            $fault = strtolower(trim((string) ($data['fault'] ?? 'unknown')));
            if (!in_array($fault, ['merchant', 'buyer', 'unknown'], true)) {
                throw new InvalidArgumentException('责任归属非法：' . $fault . '（可选 merchant / buyer / unknown）');
            }
            $extra['inspection'] = [
                'result' => $result,
                'result_label' => self::INSPECTION_RESULTS[$result],
                'disposition' => $disposition,
                'disposition_label' => self::DISPOSITIONS[$disposition],
                'fault' => $fault,
                'note' => $note,
                'inspector' => trim((string) ($data['inspector'] ?? $actor)),
                'inspected_at' => $this->iso($at),
            ];
        }

        if ($to === self::STATUS_RESOLVED) {
            $resolution = strtolower(trim((string) ($data['resolution'] ?? '')));
            $allowed = self::RESOLUTIONS[$rma['type']] ?? [];
            if (!in_array($resolution, $allowed, true)) {
                throw new InvalidArgumentException(
                    '解决方式非法：' . ($resolution === '' ? '(空)' : $resolution)
                    . '（' . $rma['type'] . ' 允许 ' . implode(' / ', $allowed) . '）'
                );
            }
            $extra['resolution'] = $resolution;
            $extra['resolution_label'] = self::RESOLUTION_LABELS[$resolution] ?? $resolution;
        }

        if ($to === self::STATUS_CLOSED) {
            if ($from === self::STATUS_INSPECTED && $rma['resolution'] === null && $reasonCode === '') {
                throw new InvalidArgumentException('质检后直接关闭必须提供 reason_code');
            }
            if ($reasonCode !== '') {
                $extra['close_reason_code'] = $reasonCode;
                $extra['close_note'] = $note;
            }
        }

        $previousDue = $rma['sla']['due_at'] ?? null;
        $this->exitStage($rma, $at);

        $rma['status'] = $to;
        $rma['status_label'] = self::STATUS_LABELS[$to];
        $rma['status_entered_at'] = $this->iso($at);
        $rma['updated_at'] = $this->iso($at);

        $stampKey = match ($to) {
            self::STATUS_APPROVED => 'approved_at',
            self::STATUS_REJECTED => 'rejected_at',
            self::STATUS_RECEIVED => 'received_at',
            self::STATUS_INSPECTED => 'inspected_at',
            self::STATUS_RESOLVED => 'resolved_at',
            self::STATUS_CLOSED => 'closed_at',
            default => null,
        };
        if ($stampKey !== null) {
            $rma[$stampKey] = $this->iso($at);
        }
        foreach ($extra as $key => $value) {
            $rma[$key] = $value;
        }

        if ($to === self::STATUS_APPROVED) {
            $rma['decision'] = 'approved';
        }
        if ($to === self::STATUS_REJECTED) {
            $rma['decision'] = 'rejected';
        }
        if ($to === self::STATUS_RESOLVED) {
            $rma['fulfillment'] = $this->buildFulfillmentMeta($rma);
            if (($rma['resolution'] ?? '') === 'refund') {
                $fault = null;
                if (isset($rma['inspection']['fault']) && in_array($rma['inspection']['fault'], ['merchant', 'buyer'], true)) {
                    $fault = $rma['inspection']['fault'];
                }
                $rma['refund'] = $this->buildRefundQuote($rma, $fault);
                $rma['refund_amount'] = $rma['refund']['refund_amount'];
            }
        }

        if ($to === self::STATUS_CLOSED) {
            $rma['closed_sla_due_at'] = $previousDue;
            $rma['closed_within_sla'] = $this->computeClosedWithinSla($rma);
            $rma['sla'] = [
                'stage' => self::STATUS_CLOSED,
                'stage_label' => self::STATUS_LABELS[self::STATUS_CLOSED],
                'entered_at' => $this->iso($at),
                'due_at' => null,
                'sla_hours' => null,
                'exited_at' => $this->iso($at),
                'within_sla' => null,
            ];
        } else {
            $this->startStage($rma, $to, $at);
        }

        $history = $this->historyRow($rma, $from, $to, $at, $actor, $note, $reasonCode);
        $history['sla_due_at'] = $rma['sla']['due_at'] ?? null;
        $rma['history'][] = $history;

        return $rma;
    }

    // ---------------------------------------------------------------------
    // 金额测算
    // ---------------------------------------------------------------------

    /**
     * 纯金额测算：不依赖已存在的售后单。
     *
     * @param array<string, mixed> $data type / reason_code / items 必填，
     *        可选 requested_at、delivered_at、paid_amount、shipping_paid、
     *        requires_return、fault（merchant|buyer|unknown）
     * @return array<string, mixed>
     */
    public function quote(array $data): array
    {
        $type = self::assertType($data['type'] ?? null);
        $reason = self::assertReason($data['reason_code'] ?? 'other');
        $items = $data['items'] ?? null;
        if (!is_array($items) || $items === []) {
            throw new InvalidArgumentException('计价明细 items 不能为空');
        }

        $lines = [];
        $grossCents = 0;
        foreach (array_values($items) as $index => $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException('计价明细第 ' . ($index + 1) . ' 行必须是数组');
            }
            $quantity = self::positiveInt($row['quantity'] ?? $row['qty'] ?? null);
            if ($quantity === null) {
                throw new InvalidArgumentException('计价明细数量必须是正整数');
            }
            $unitCents = self::amountCents($row['unit_price'] ?? $row['price'] ?? null, '计价明细单价');
            $lineCents = $unitCents * $quantity;
            $grossCents += $lineCents;
            $lines[] = [
                'sku' => trim((string) ($row['sku'] ?? $row['material_part'] ?? '')),
                'quantity' => $quantity,
                'unit_price' => self::money($unitCents),
                'line_amount' => self::money($lineCents),
            ];
        }

        $fault = $data['fault'] ?? null;
        if ($fault !== null) {
            $fault = strtolower(trim((string) $fault));
            if (!in_array($fault, ['merchant', 'buyer', 'unknown'], true)) {
                throw new InvalidArgumentException('责任归属非法：' . $fault);
            }
        }
        $buyerFault = match ($fault) {
            'buyer' => true,
            'merchant' => false,
            'unknown' => false,
            default => isset($this->buyerFaultReasons[$reason]),
        };

        $requiresReturn = array_key_exists('requires_return', $data)
            ? (bool) $data['requires_return']
            : $this->requiresReturn($type);

        $requestedAt = array_key_exists('requested_at', $data) && $data['requested_at'] !== null && $data['requested_at'] !== ''
            ? $this->parseTime($data['requested_at'], 'requested_at')
            : $this->now();
        $deliveredAt = array_key_exists('delivered_at', $data) && $data['delivered_at'] !== null && $data['delivered_at'] !== ''
            ? $this->parseTime($data['delivered_at'], 'delivered_at')
            : null;

        $depreciationDays = 0;
        $depreciationRate = 0.0;
        if ($requiresReturn && $buyerFault && $deliveredAt !== null && $requestedAt > $deliveredAt) {
            $depreciationDays = (int) $deliveredAt->diff($requestedAt)->days;
            $depreciationRate = min(
                $this->depreciationMaxRate,
                $this->depreciationRatePerDay * $depreciationDays
            );
        }
        $depreciationCents = self::applyRate($grossCents, $depreciationRate);
        $restockingCents = ($requiresReturn && $buyerFault)
            ? self::applyRate($grossCents, $this->restockingFeeRate)
            : 0;

        $shippingCents = 0;
        if (array_key_exists('shipping_paid', $data) && $data['shipping_paid'] !== null && $data['shipping_paid'] !== '') {
            $shippingCents = self::amountCents($data['shipping_paid'], 'shipping_paid');
        }
        $shippingDeductionCents = ($this->deductShipping && $buyerFault) ? $shippingCents : 0;

        $netCents = max(0, $grossCents - $depreciationCents - $restockingCents - $shippingDeductionCents);
        $refundApplicable = in_array($type, [self::TYPE_RETURN, self::TYPE_REFUND], true);
        $refundCents = $refundApplicable ? $netCents : 0;

        $paidCents = null;
        $cappedByPaid = false;
        if (array_key_exists('paid_amount', $data) && $data['paid_amount'] !== null && $data['paid_amount'] !== '') {
            $paidCents = self::amountCents($data['paid_amount'], 'paid_amount');
            if ($refundCents > $paidCents) {
                $refundCents = $paidCents;
                $cappedByPaid = true;
            }
        }

        return [
            'type' => $type,
            'type_label' => self::TYPES[$type],
            'reason_code' => $reason,
            'reason_label' => self::REASON_LABELS[$reason],
            'buyer_fault' => $buyerFault,
            'requires_return' => $requiresReturn,
            'currency' => 'CNY',
            'gross_amount' => self::money($grossCents),
            'depreciation_days' => $depreciationDays,
            'depreciation_rate' => round($depreciationRate, 4),
            'depreciation_amount' => self::money($depreciationCents),
            'restocking_fee_rate' => $this->restockingFeeRate,
            'restocking_fee' => self::money($restockingCents),
            'shipping_paid' => self::money($shippingCents),
            'shipping_deduction' => self::money($shippingDeductionCents),
            'net_amount' => self::money($netCents),
            'refund_amount' => self::money($refundCents),
            'refund_applicable' => $refundApplicable,
            'refund_capped_by_paid' => $cappedByPaid,
            'paid_amount' => $paidCents === null ? null : self::money($paidCents),
            'computed_at' => $this->iso($this->now()),
            'lines' => $lines,
            'policy' => [
                'restocking_fee_rate' => $this->restockingFeeRate,
                'depreciation_rate_per_day' => $this->depreciationRatePerDay,
                'depreciation_max_rate' => $this->depreciationMaxRate,
                'deduct_shipping' => $this->deductShipping,
            ],
        ];
    }

    /**
     * 基于已存在的售后单计算退款金额（含质检责任覆盖）。
     *
     * @param array<string, mixed> $overrides fault=merchant|buyer|unknown
     * @return array<string, mixed>
     */
    public function refundQuote(string $rmaNo, array $overrides = []): array
    {
        $rma = $this->mustFind($rmaNo);
        $fault = null;
        if (isset($overrides['fault']) && in_array((string) $overrides['fault'], ['merchant', 'buyer', 'unknown'], true)) {
            $fault = (string) $overrides['fault'];
        } elseif (isset($rma['inspection']['fault']) && in_array($rma['inspection']['fault'], ['merchant', 'buyer'], true)) {
            $fault = (string) $rma['inspection']['fault'];
        }
        return $this->buildRefundQuote($rma, $fault);
    }

    // ---------------------------------------------------------------------
    // 换货 / 补发与库存影响建议
    // ---------------------------------------------------------------------

    /**
     * 输出库存影响建议。只建议、不执行：executed=false，每条 movement 也是 suggested。
     *
     * @param array<int, array<string, mixed>|float|int> $inventory 库存快照，两种写法：
     *        [['sku'=>'MAT-A','warehouse_id'=>'WH-SH-01','quantity'=>5], ...] 或 ['MAT-A'=>5]
     * @param array<string, mixed> $options warehouse_id / disposition
     * @return array<string, mixed>
     */
    public function inventoryAdvice(string $rmaNo, array $inventory = [], array $options = []): array
    {
        return $this->buildInventoryAdvice($this->mustFind($rmaNo), $inventory, $options);
    }

    // ---------------------------------------------------------------------
    // SLA 与超时
    // ---------------------------------------------------------------------

    /**
     * 判定售后单当前 SLA 状态。
     *
     * @return array<string, mixed>
     */
    public function sla(string $rmaNo, DateTimeInterface|string|null $now = null): array
    {
        $rma = $this->mustFind($rmaNo);
        $at = $now !== null ? $this->parseTime($now, 'now') : $this->now();
        $status = (string) $rma['status'];
        $stage = (string) ($rma['sla']['stage'] ?? $status);

        $result = [
            'rma_no' => $rmaNo,
            'type' => $rma['type'],
            'type_label' => self::TYPES[$rma['type']],
            'status' => $status,
            'status_label' => self::STATUS_LABELS[$status],
            'stage' => $stage,
            'stage_label' => self::STATUS_LABELS[$stage] ?? $stage,
            'evaluated_at' => $this->iso($at),
            'stage_entered_at' => $rma['sla']['entered_at'] ?? $rma['status_entered_at'],
            'due_at' => $rma['sla']['due_at'] ?? null,
            'sla_hours' => $rma['sla']['sla_hours'] ?? null,
            'remaining_minutes' => null,
            'overdue_minutes' => 0,
            'delay_minutes' => 0,
            'is_overdue' => false,
            'sla_status' => self::SLA_CLOSED,
            'on_time' => null,
            'closed_at' => $rma['closed_at'] ?? null,
            'closed_within_sla' => $rma['closed_within_sla'] ?? null,
            'risk_ratio' => $this->riskRatio,
            'history' => $rma['sla_history'],
        ];

        if ($status === self::STATUS_CLOSED) {
            return $this->closedSla($rma, $result);
        }

        $dueIso = $rma['sla']['due_at'] ?? null;
        if ($dueIso === null) {
            $result['sla_status'] = self::SLA_NO_SLA;
            return $result;
        }

        $due = $this->parseTime($dueIso, 'due_at');
        $remainingSeconds = $due->getTimestamp() - $at->getTimestamp();
        $remainingMinutes = (int) round($remainingSeconds / 60);
        $isOverdue = $remainingSeconds < 0;
        $slaStatus = $isOverdue ? self::SLA_BREACHED : self::SLA_ON_TRACK;
        $riskWindowMinutes = null;

        if (!$isOverdue && $this->riskRatio > 0.0) {
            $hours = $rma['sla']['sla_hours'];
            if ($hours !== null) {
                $riskWindowMinutes = (int) round($hours * 60 * $this->riskRatio);
                if ($remainingMinutes <= $riskWindowMinutes) {
                    $slaStatus = self::SLA_AT_RISK;
                }
            }
        }

        $result['remaining_minutes'] = $remainingMinutes;
        $result['overdue_minutes'] = $isOverdue ? max(0, -$remainingMinutes) : 0;
        $result['delay_minutes'] = $isOverdue ? max(0, -$remainingMinutes) : 0;
        $result['is_overdue'] = $isOverdue;
        $result['sla_status'] = $slaStatus;
        $result['risk_window_minutes'] = $riskWindowMinutes;

        return $result;
    }

    /**
     * 当前已超时（未关闭）的售后单列表。
     *
     * @return array{as_of:string,count:int,items:list<array<string,mixed>>}
     */
    public function overdue(DateTimeInterface|string|null $now = null): array
    {
        $at = $now !== null ? $this->parseTime($now, 'now') : $this->now();
        $items = [];
        foreach (array_keys($this->rmas) as $rmaNo) {
            $sla = $this->sla($rmaNo, $at);
            if ($sla['is_overdue'] === true) {
                $items[] = [
                    'rma_no' => $rmaNo,
                    'type' => $sla['type'],
                    'type_label' => $sla['type_label'],
                    'status' => $sla['status'],
                    'status_label' => $sla['status_label'],
                    'stage' => $sla['stage'],
                    'stage_label' => $sla['stage_label'],
                    'due_at' => $sla['due_at'],
                    'overdue_minutes' => $sla['overdue_minutes'],
                    'sla_status' => $sla['sla_status'],
                ];
            }
        }
        return [
            'as_of' => $this->iso($at),
            'count' => count($items),
            'items' => $items,
        ];
    }

    /**
     * SLA 汇总（可按类型）。
     *
     * @return array<string, mixed>
     */
    public function slaStats(DateTimeInterface|string|null $now = null): array
    {
        $at = $now !== null ? $this->parseTime($now, 'now') : $this->now();
        $stats = [
            'as_of' => $this->iso($at),
            'total' => 0,
            'active' => 0,
            'closed' => 0,
            self::SLA_ON_TRACK => 0,
            self::SLA_AT_RISK => 0,
            self::SLA_BREACHED => 0,
            self::SLA_MET => 0,
            'overdue' => 0,
            'by_type' => [],
        ];

        foreach (array_keys($this->rmas) as $rmaNo) {
            $rma = $this->rmas[$rmaNo];
            $sla = $this->sla($rmaNo, $at);
            $stats['total']++;
            if ($rma['status'] === self::STATUS_CLOSED) {
                $stats['closed']++;
            } else {
                $stats['active']++;
            }
            if (isset($stats[$sla['sla_status']])) {
                $stats[$sla['sla_status']]++;
            }
            if ($sla['is_overdue'] === true) {
                $stats['overdue']++;
            }

            $type = (string) $rma['type'];
            if (!isset($stats['by_type'][$type])) {
                $stats['by_type'][$type] = [
                    'total' => 0,
                    'active' => 0,
                    self::SLA_BREACHED => 0,
                    'overdue' => 0,
                ];
            }
            $stats['by_type'][$type]['total']++;
            if ($rma['status'] !== self::STATUS_CLOSED) {
                $stats['by_type'][$type]['active']++;
            }
            if ($sla['sla_status'] === self::SLA_BREACHED) {
                $stats['by_type'][$type][self::SLA_BREACHED]++;
            }
            if ($sla['is_overdue'] === true) {
                $stats['by_type'][$type]['overdue']++;
            }
        }

        return $stats;
    }

    // ---------------------------------------------------------------------
    // 查询 / 报告 / 纯数组快照
    // ---------------------------------------------------------------------

    /** @return array<string, mixed>|null */
    public function find(string $rmaNo): ?array
    {
        return $this->rmas[$rmaNo] ?? null;
    }

    public function has(string $rmaNo): bool
    {
        return isset($this->rmas[$rmaNo]);
    }

    public function count(): int
    {
        return count($this->rmas);
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return array_values($this->rmas);
    }

    /**
     * 组合报告：售后单 + 最新退款测算 + 库存建议 + SLA。
     *
     * @return array<string, mixed>
     */
    public function report(string $rmaNo, DateTimeInterface|string|null $now = null): array
    {
        $rma = $this->mustFind($rmaNo);
        return [
            'rma' => $rma,
            'quote' => $this->refundQuote($rmaNo),
            'inventory_advice' => $this->inventoryAdvice($rmaNo),
            'sla' => $this->sla($rmaNo, $now),
            'history' => $rma['history'],
            'sla_history' => $rma['sla_history'],
        ];
    }

    /** @return array<string, mixed> */
    public function exportState(): array
    {
        return [
            'version' => 1,
            'rmas' => array_values($this->rmas),
            'sequences' => $this->sequences,
            'exported_at' => $this->iso($this->now()),
        ];
    }

    /** @param array<string, mixed> $state */
    public function importState(array $state): void
    {
        $rmas = $state['rmas'] ?? [];
        if (!is_array($rmas)) {
            throw new InvalidArgumentException('快照 rmas 必须是数组');
        }
        $restored = [];
        foreach ($rmas as $rma) {
            if (!is_array($rma) || !isset($rma['rma_no']) || !is_string($rma['rma_no']) || $rma['rma_no'] === '') {
                throw new InvalidArgumentException('快照中的售后单必须包含 rma_no');
            }
            $restored[$rma['rma_no']] = $rma;
        }
        $sequences = $state['sequences'] ?? [];
        if (!is_array($sequences)) {
            throw new InvalidArgumentException('快照 sequences 必须是数组');
        }
        $normalizedSequences = [];
        foreach ($sequences as $day => $value) {
            $normalizedSequences[(string) $day] = (int) $value;
        }
        $this->rmas = $restored;
        $this->sequences = $normalizedSequences;
    }

    // ---------------------------------------------------------------------
    // 资格校验内部实现
    // ---------------------------------------------------------------------

    /**
     * @param array<string, mixed> $normalized
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     */
    private function evaluateNormalized(array $normalized, array $request, DateTimeInterface|string|null $at): array
    {
        $type = self::assertType($request['type'] ?? null);
        $reason = self::assertReason($request['reason_code'] ?? 'other');
        $evaluatedAt = $at === null ? $this->now() : $this->parseTime($at, 'evaluated_at');
        $orderId = (string) $normalized['order_id'];
        $checks = [];
        $rejections = [];

        // 1) 订单状态
        $allowed = $this->orderStatuses[$type];
        $orderStatus = (string) $normalized['status'];
        $statusOk = $orderStatus !== '' && in_array($orderStatus, $allowed, true);
        $statusMessage = $statusOk
            ? '订单状态 ' . $orderStatus . ' 可申请' . self::TYPES[$type]
            : ($orderStatus === ''
                ? '订单快照缺少 status'
                : '订单状态 ' . $orderStatus . ' 不可申请' . self::TYPES[$type]);
        $checks[] = [
            'check' => 'order_status',
            'ok' => $statusOk,
            'code' => $statusOk ? null : 'ORDER_STATUS_NOT_ELIGIBLE',
            'message' => $statusMessage,
            'detail' => ['status' => $orderStatus, 'allowed' => $allowed],
        ];
        if (!$statusOk) {
            $rejections[] = [
                'code' => 'ORDER_STATUS_NOT_ELIGIBLE',
                'check' => 'order_status',
                'message' => $statusMessage,
                'detail' => ['status' => $orderStatus, 'allowed' => $allowed],
            ];
        }

        // 2) 时间窗
        $windowDays = $this->windows[$type];
        $window = [
            'basis' => null,
            'from' => null,
            'days' => $windowDays,
            'deadline_at' => null,
            'remaining_seconds' => null,
            'expired' => false,
        ];
        $basis = null;
        $basisKey = null;
        $candidates = [
            'delivered_at' => $normalized['delivered_at'],
            'completed_at' => $normalized['completed_at'],
            'paid_at' => $normalized['paid_at'],
            'created_at' => $normalized['created_at'],
        ];
        foreach ($candidates as $key => $value) {
            if ($value instanceof DateTimeImmutable) {
                $basis = $value;
                $basisKey = $key;
                break;
            }
        }

        $windowOk = false;
        if ($basis === null) {
            $message = '缺少可用于计算售后时间窗的订单时间（delivered_at / completed_at / paid_at / created_at）';
            $checks[] = [
                'check' => 'return_window',
                'ok' => false,
                'code' => 'WINDOW_BASIS_MISSING',
                'message' => $message,
                'detail' => ['days' => $windowDays],
            ];
            $rejections[] = [
                'code' => 'WINDOW_BASIS_MISSING',
                'check' => 'return_window',
                'message' => $message,
                'detail' => ['days' => $windowDays],
            ];
        } else {
            $deadline = $basis->modify('+' . $windowDays . ' days');
            $remainingSeconds = $deadline->getTimestamp() - $evaluatedAt->getTimestamp();
            $expired = $remainingSeconds < 0;
            $window = [
                'basis' => $basisKey,
                'from' => $this->iso($basis),
                'days' => $windowDays,
                'deadline_at' => $this->iso($deadline),
                'remaining_seconds' => $remainingSeconds,
                'expired' => $expired,
            ];
            $windowOk = !$expired;
            $message = $expired
                ? '已超过' . self::TYPES[$type] . '时间窗（' . $windowDays . ' 天，截止 ' . $this->iso($deadline) . '）'
                : '在' . self::TYPES[$type] . '时间窗内（截止 ' . $this->iso($deadline) . '）';
            $checks[] = [
                'check' => 'return_window',
                'ok' => $windowOk,
                'code' => $expired ? 'RETURN_WINDOW_EXPIRED' : null,
                'message' => $message,
                'detail' => [
                    'basis' => $basisKey,
                    'from' => $this->iso($basis),
                    'days' => $windowDays,
                    'deadline_at' => $this->iso($deadline),
                ],
            ];
            if ($expired) {
                $rejections[] = [
                    'code' => 'RETURN_WINDOW_EXPIRED',
                    'check' => 'return_window',
                    'message' => $message,
                    'detail' => [
                        'basis' => $basisKey,
                        'from' => $this->iso($basis),
                        'days' => $windowDays,
                        'deadline_at' => $this->iso($deadline),
                    ],
                ];
            }
        }

        // 3) 明细与数量
        $items = [];
        $itemChecks = [];
        $itemsOk = false;
        $requestItems = $request['items'] ?? [];
        if (!is_array($requestItems) || $requestItems === []) {
            $checks[] = [
                'check' => 'items',
                'ok' => false,
                'code' => 'ITEMS_REQUIRED',
                'message' => '售后明细 items 不能为空',
                'detail' => ['items' => []],
            ];
            $rejections[] = [
                'code' => 'ITEMS_REQUIRED',
                'check' => 'items',
                'message' => '售后明细 items 不能为空',
                'detail' => [],
            ];
        } else {
            $merged = [];
            foreach (array_values($requestItems) as $index => $row) {
                if (!is_array($row)) {
                    throw new InvalidArgumentException('售后明细第 ' . ($index + 1) . ' 行必须是数组');
                }
                $sku = trim((string) ($row['sku'] ?? $row['material_part'] ?? ''));
                if ($sku === '') {
                    $itemChecks[] = [
                        'sku' => '',
                        'check' => 'sku',
                        'ok' => false,
                        'code' => 'ITEM_SKU_REQUIRED',
                        'message' => '售后明细缺少 sku',
                        'detail' => [],
                    ];
                    continue;
                }
                $quantity = self::positiveInt($row['quantity'] ?? $row['qty'] ?? null);
                if ($quantity === null) {
                    $itemChecks[] = [
                        'sku' => $sku,
                        'check' => 'quantity',
                        'ok' => false,
                        'code' => 'ITEM_QUANTITY_INVALID',
                        'message' => '数量必须是正整数：' . $sku,
                        'detail' => ['sku' => $sku],
                    ];
                    continue;
                }
                $merged[$sku] = ($merged[$sku] ?? 0) + $quantity;
            }

            foreach ($merged as $sku => $quantity) {
                if (!isset($normalized['items'][$sku])) {
                    $itemChecks[] = [
                        'sku' => $sku,
                        'check' => 'item',
                        'ok' => false,
                        'code' => 'ITEM_NOT_IN_ORDER',
                        'message' => '物料不在订单内：' . $sku,
                        'detail' => ['sku' => $sku],
                    ];
                    continue;
                }
                $purchased = (int) $normalized['items'][$sku]['quantity'];
                if ($quantity > $purchased) {
                    $itemChecks[] = [
                        'sku' => $sku,
                        'check' => 'quantity',
                        'ok' => false,
                        'code' => 'QUANTITY_EXCEEDS_PURCHASED',
                        'message' => '申请数量超过订单购买量：' . $sku,
                        'detail' => ['sku' => $sku, 'requested' => $quantity, 'purchased' => $purchased],
                    ];
                    continue;
                }
                $consumed = $this->consumedQuantity($orderId, $sku);
                $remaining = $purchased - $consumed;
                if ($quantity > $remaining) {
                    $itemChecks[] = [
                        'sku' => $sku,
                        'check' => 'quantity',
                        'ok' => false,
                        'code' => 'QUANTITY_EXCEEDS_REMAINING',
                        'message' => '申请数量超过剩余可售后数量：' . $sku,
                        'detail' => [
                            'sku' => $sku,
                            'requested' => $quantity,
                            'purchased' => $purchased,
                            'consumed' => $consumed,
                            'remaining' => $remaining,
                        ],
                    ];
                    continue;
                }

                $unitCents = (int) $normalized['items'][$sku]['unit_price_cents'];
                $items[] = [
                    'sku' => $sku,
                    'name' => (string) $normalized['items'][$sku]['name'],
                    'quantity' => $quantity,
                    'unit_price' => self::money($unitCents),
                    'line_amount' => self::money($unitCents * $quantity),
                ];
                $itemChecks[] = [
                    'sku' => $sku,
                    'check' => 'quantity',
                    'ok' => true,
                    'code' => null,
                    'message' => '数量可申请',
                    'detail' => [
                        'sku' => $sku,
                        'requested' => $quantity,
                        'purchased' => $purchased,
                        'consumed' => $consumed,
                        'remaining' => $remaining,
                    ],
                ];
            }

            $failed = array_values(array_filter(
                $itemChecks,
                static fn (array $check): bool => $check['ok'] === false
            ));
            $itemsOk = $failed === [] && $items !== [];
            $first = $failed[0] ?? null;
            $checks[] = [
                'check' => 'items',
                'ok' => $itemsOk,
                'code' => $first['code'] ?? null,
                'message' => $itemsOk ? '售后明细校验通过' : (string) ($first['message'] ?? '售后明细为空'),
                'detail' => ['items' => $itemChecks],
            ];
            foreach ($failed as $itemCheck) {
                $rejections[] = [
                    'code' => $itemCheck['code'],
                    'check' => 'items',
                    'sku' => $itemCheck['sku'] !== '' ? $itemCheck['sku'] : null,
                    'message' => $itemCheck['message'],
                    'detail' => $itemCheck['detail'],
                ];
            }
        }

        return [
            'eligible' => $statusOk && $windowOk && $itemsOk,
            'order_id' => $orderId,
            'order_status' => $orderStatus,
            'type' => $type,
            'type_label' => self::TYPES[$type],
            'reason_code' => $reason,
            'reason_label' => self::REASON_LABELS[$reason],
            'buyer_fault' => isset($this->buyerFaultReasons[$reason]),
            'requires_return' => $this->requiresReturn($type),
            'evaluated_at' => $this->iso($evaluatedAt),
            'window' => $window,
            'checks' => $checks,
            'rejections' => $rejections,
            'items' => $items,
            'currency' => (string) $normalized['currency'],
            'buyer_id' => (string) $normalized['buyer_id'],
            'seller_id' => (string) $normalized['seller_id'],
            'warehouse_id' => (string) $normalized['warehouse_id'],
            'delivered_at' => $normalized['delivered_at'] instanceof DateTimeImmutable
                ? $this->iso($normalized['delivered_at'])
                : null,
            'paid_at' => $normalized['paid_at'] instanceof DateTimeImmutable
                ? $this->iso($normalized['paid_at'])
                : null,
            'completed_at' => $normalized['completed_at'] instanceof DateTimeImmutable
                ? $this->iso($normalized['completed_at'])
                : null,
            'created_at' => $normalized['created_at'] instanceof DateTimeImmutable
                ? $this->iso($normalized['created_at'])
                : null,
            'paid_amount' => $normalized['paid_amount_cents'] === null
                ? null
                : self::money((int) $normalized['paid_amount_cents']),
            'shipping' => self::money((int) $normalized['shipping_cents']),
        ];
    }

    /**
     * 已占用额度：非 rejected，且不是“未审批即关闭”的历史售后单。
     *
     * @return int
     */
    private function consumedQuantity(string $orderId, string $sku): int
    {
        $consumed = 0;
        foreach ($this->rmas as $rma) {
            if ((string) $rma['order_id'] !== $orderId) {
                continue;
            }
            if ($rma['status'] === self::STATUS_REJECTED) {
                continue;
            }
            if ($rma['status'] === self::STATUS_CLOSED && empty($rma['approved_at'])) {
                continue;
            }
            foreach ($rma['items'] as $item) {
                if ((string) $item['sku'] === $sku) {
                    $consumed += (int) $item['quantity'];
                }
            }
        }
        return $consumed;
    }

    // ---------------------------------------------------------------------
    // 金额 / 库存 / SLA 内部实现
    // ---------------------------------------------------------------------

    /**
     * @param array<string, mixed> $rma
     * @return array<string, mixed>
     */
    private function buildRefundQuote(array $rma, ?string $fault): array
    {
        $items = [];
        foreach ($rma['items'] as $item) {
            $items[] = [
                'sku' => $item['sku'],
                'quantity' => (int) $item['quantity'],
                'unit_price' => (float) $item['unit_price'],
            ];
        }

        $data = [
            'type' => $rma['type'],
            'reason_code' => $rma['reason_code'],
            'items' => $items,
            'requested_at' => $rma['requested_at'],
            'delivered_at' => $rma['delivered_at'],
            'requires_return' => (bool) $rma['requires_return'],
        ];
        if ($rma['paid_amount'] !== null) {
            $data['paid_amount'] = (float) $rma['paid_amount'];
        }
        if ((float) ($rma['shipping_paid'] ?? 0) > 0.0) {
            $data['shipping_paid'] = (float) $rma['shipping_paid'];
        }
        if ($fault === 'merchant' || $fault === 'buyer') {
            $data['fault'] = $fault;
        }

        return $this->quote($data);
    }

    /**
     * @param array<string, mixed> $rma
     * @return array<string, mixed>
     */
    private function buildFulfillmentMeta(array $rma): array
    {
        return [
            'action' => $rma['type'] === self::TYPE_EXCHANGE && !empty($rma['reship']) ? 'reship' : self::ACTIONS[$rma['type']],
            'quantity_total' => (int) $rma['quantity_total'],
            'warehouse_id' => $rma['warehouse_id'],
            'requires_inventory_change' => (bool) $rma['requires_return'] || $rma['type'] === self::TYPE_EXCHANGE,
            'executed' => false,
        ];
    }

    /**
     * @param array<string, mixed> $rma
     * @param array<int, array<string, mixed>|float|int> $inventory
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function buildInventoryAdvice(array $rma, array $inventory, array $options): array
    {
        $rows = $this->normalizeInventory($inventory);
        $type = (string) $rma['type'];
        $status = (string) $rma['status'];
        $targetWarehouse = trim((string) ($options['warehouse_id'] ?? $rma['warehouse_id'] ?? ''))
            ?: self::DEFAULT_WAREHOUSE;

        $disposition = null;
        if (isset($options['disposition'])) {
            $disposition = strtolower(trim((string) $options['disposition']));
        } elseif (isset($rma['inspection']['disposition'])) {
            $disposition = (string) $rma['inspection']['disposition'];
        } elseif ($type === self::TYPE_REPAIR) {
            $disposition = 'repair';
        } else {
            $disposition = 'pending_inspection';
        }
        if ($disposition !== 'pending_inspection' && !isset(self::DISPOSITIONS[$disposition])) {
            throw new InvalidArgumentException('未知库存处置方式：' . $disposition);
        }

        $movements = [];
        $shortages = [];
        $transfers = [];
        $recommendations = [];

        $inboundTarget = match ($disposition) {
            'restock' => 'available',
            'quarantine' => 'quarantine',
            'scrap' => 'scrap_review',
            'repair' => 'repair_queue',
            default => 'quarantine',
        };

        $requiresReturn = (bool) $rma['requires_return'];
        $plannedInbound = $requiresReturn && !($type === self::TYPE_EXCHANGE && !empty($rma['reship']));

        if ($plannedInbound) {
            foreach ($rma['items'] as $item) {
                $movements[] = [
                    'kind' => 'inbound',
                    'purpose' => $type === self::TYPE_REPAIR ? 'repair_intake' : 'customer_return',
                    'sku' => $item['sku'],
                    'quantity' => (int) $item['quantity'],
                    'warehouse_id' => $targetWarehouse,
                    'stock_target' => $inboundTarget,
                    'reason' => '售后逆向收货（' . self::STATUS_LABELS[$status] . '）',
                    'suggested' => true,
                    'executed' => false,
                    'requires_inventory_service' => true,
                ];
            }
            $recommendations[] = match ($inboundTarget) {
                'available' => [
                    'code' => 'RESTOCK_RETURN',
                    'severity' => 'info',
                    'message' => '收货质检通过后建议重新上架，执行时写入 sc_inventory_txn(return) 并更新批次状态',
                ],
                'quarantine' => [
                    'code' => 'QUARANTINE_RETURN',
                    'severity' => 'warning',
                    'message' => '收货后建议进入隔离仓，待质检结论再决定上架 / 报废',
                ],
                'scrap_review' => [
                    'code' => 'SCRAP_REVIEW',
                    'severity' => 'warning',
                    'message' => '建议走报废复核；报废通过后更新批次状态为 scrapped，不做物理删除',
                ],
                'repair_queue' => [
                    'code' => 'REPAIR_INTAKE',
                    'severity' => 'info',
                    'message' => '建议进入维修队列，维修完成后再出库返回买家',
                ],
                default => [
                    'code' => 'INSPECTION_REQUIRED',
                    'severity' => 'warning',
                    'message' => '尚未质检，收货后建议先隔离待检',
                ],
            };
        }

        $outboundPurposes = [];
        if ($type === self::TYPE_EXCHANGE) {
            $outboundPurposes[] = !empty($rma['reship']) ? 'reship' : 'replacement';
            $recommendations[] = !empty($rma['reship'])
                ? [
                    'code' => 'CREATE_RESHIP_SHIPMENT',
                    'severity' => 'info',
                    'message' => '补发建议：由库存域按 sku + 仓生成补发出库，不要求买家寄回',
                ]
                : [
                    'code' => 'CREATE_REPLACEMENT_SHIPMENT',
                    'severity' => 'info',
                    'message' => '换货建议：逆向收货与换货出库分别生成单据，出库前校验可用库存',
                ];
        } elseif (
            $type === self::TYPE_REPAIR
            && ($rma['resolution'] ?? null) === 'repaired'
            && in_array($status, [self::STATUS_RESOLVED, self::STATUS_CLOSED], true)
        ) {
            $outboundPurposes[] = 'repair_return';
            $recommendations[] = [
                'code' => 'REPAIR_COMPLETED_RETURN',
                'severity' => 'info',
                'message' => '维修完成，建议生成返修件出库并回写维修记录',
            ];
        }

        $outboundItems = [];
        foreach ($outboundPurposes as $purpose) {
            foreach ($rma['items'] as $item) {
                $movement = [
                    'kind' => 'outbound',
                    'purpose' => $purpose,
                    'sku' => $item['sku'],
                    'quantity' => (int) $item['quantity'],
                    'warehouse_id' => $targetWarehouse,
                    'reason' => $purpose === 'reship' ? '补发出库' : ($purpose === 'repair_return' ? '维修完成返库' : '换货出库'),
                    'suggested' => true,
                    'executed' => false,
                    'requires_inventory_service' => true,
                ];
                $movements[] = $movement;
                $outboundItems[] = ['sku' => $item['sku'], 'quantity' => (int) $item['quantity']];
            }
        }

        if (!$requiresReturn && $type === self::TYPE_REFUND) {
            $recommendations[] = [
                'code' => 'NO_INVENTORY_MOVEMENT',
                'severity' => 'info',
                'message' => '仅退款不产生逆向收货，库存无变更；退款由财务 / 支付域处理',
            ];
        }

        if ($outboundItems !== []) {
            if ($rows === []) {
                $recommendations[] = [
                    'code' => 'INVENTORY_CHECK_REQUIRED',
                    'severity' => 'info',
                    'message' => '未提供库存快照：执行前需在库存域按 sku + 仓校验可用量',
                ];
            } else {
                $availableBySku = [];
                $availableBySkuWarehouse = [];
                foreach ($rows as $row) {
                    $sku = $row['sku'];
                    $availableBySku[$sku] = ($availableBySku[$sku] ?? 0.0) + $row['quantity'];
                    $availableBySkuWarehouse[$sku][$row['warehouse_id']] = ($availableBySkuWarehouse[$sku][$row['warehouse_id']] ?? 0.0) + $row['quantity'];
                }

                foreach ($outboundItems as $need) {
                    $sku = $need['sku'];
                    $quantity = (float) $need['quantity'];
                    $available = (float) ($availableBySku[$sku] ?? 0.0);
                    if ($available < $quantity) {
                        $shortages[] = [
                            'sku' => $sku,
                            'warehouse_id' => $targetWarehouse,
                            'required' => $quantity,
                            'available' => round($available, 4),
                            'shortage' => round($quantity - $available, 4),
                        ];
                        $recommendations[] = [
                            'code' => 'CREATE_PURCHASE_ORDER',
                            'severity' => 'warning',
                            'message' => '换货 / 补发库存不足，建议创建采购或调拨需求；本模块不执行采购',
                        ];
                        continue;
                    }

                    $atTarget = (float) ($availableBySkuWarehouse[$sku][$targetWarehouse] ?? 0.0);
                    if ($atTarget < $quantity) {
                        $candidates = $availableBySkuWarehouse[$sku];
                        unset($candidates[$targetWarehouse]);
                        arsort($candidates);
                        $fromWarehouse = array_key_first($candidates);
                        if ($fromWarehouse !== null) {
                            $transferQuantity = min($quantity - $atTarget, (float) $candidates[$fromWarehouse]);
                            $transfers[] = [
                                'sku' => $sku,
                                'from_warehouse' => $fromWarehouse,
                                'to_warehouse' => $targetWarehouse,
                                'quantity' => round($transferQuantity, 4),
                            ];
                            $recommendations[] = [
                                'code' => 'CREATE_WAREHOUSE_TRANSFER',
                                'severity' => 'info',
                                'message' => '目标仓不足但其他仓有货，建议先仓间调拨；调拨由仓储域独立单据执行',
                            ];
                        }
                    }
                }
            }
        }

        $recommendations[] = [
            'code' => 'EXECUTE_IN_INVENTORY_TRANSACTION',
            'severity' => 'info',
            'message' => '所有库存动作仅为建议，必须由库存域在数据库事务内带行锁执行，本模块不写库',
        ];

        $unique = [];
        foreach ($recommendations as $recommendation) {
            $unique[$recommendation['code']] = $recommendation;
        }

        return [
            'rma_no' => $rma['rma_no'],
            'type' => $type,
            'type_label' => self::TYPES[$type],
            'status' => $status,
            'status_label' => self::STATUS_LABELS[$status],
            'mode' => !empty($rma['reship']) ? 'reship' : 'standard',
            'action' => $type === self::TYPE_EXCHANGE && !empty($rma['reship']) ? 'reship' : self::ACTIONS[$type],
            'requires_return' => $requiresReturn,
            'warehouse_id' => $targetWarehouse,
            'disposition' => $disposition,
            'disposition_label' => $disposition === 'pending_inspection'
                ? '待质检'
                : self::DISPOSITIONS[$disposition],
            'dry_run' => true,
            'executed' => false,
            'requires_inventory_service' => true,
            'movements' => $movements,
            'shortages' => $shortages,
            'transfer_suggestions' => $transfers,
            'recommendations' => array_values($unique),
            'inventory_rows_used' => count($rows),
            'generated_at' => $this->iso($this->now()),
        ];
    }

    /**
     * @param array<int, array<string, mixed>|float|int> $inventory
     * @return list<array{sku:string, warehouse_id:string, quantity:float}>
     */
    private function normalizeInventory(array $inventory): array
    {
        $rows = [];
        foreach ($inventory as $key => $row) {
            if (is_array($row)) {
                $sku = trim((string) ($row['sku'] ?? $row['material_part'] ?? (is_string($key) ? $key : '')));
                if ($sku === '') {
                    throw new InvalidArgumentException('库存快照行缺少 sku');
                }
                $warehouse = trim((string) ($row['warehouse_id'] ?? $row['warehouse'] ?? self::DEFAULT_WAREHOUSE));
                if ($warehouse === '') {
                    $warehouse = self::DEFAULT_WAREHOUSE;
                }
                $quantity = $row['quantity'] ?? $row['qty'] ?? 0;
                if (!is_numeric($quantity) || (float) $quantity < 0) {
                    throw new InvalidArgumentException('库存数量必须是非负数字：' . $sku);
                }
                $rows[] = [
                    'sku' => $sku,
                    'warehouse_id' => $warehouse,
                    'quantity' => (float) $quantity,
                ];
                continue;
            }
            if (is_string($key) && is_numeric($row)) {
                if ((float) $row < 0) {
                    throw new InvalidArgumentException('库存数量必须是非负数字：' . $key);
                }
                $rows[] = [
                    'sku' => trim($key),
                    'warehouse_id' => self::DEFAULT_WAREHOUSE,
                    'quantity' => (float) $row,
                ];
                continue;
            }
            throw new InvalidArgumentException('库存快照必须是数组行或 sku => 数量');
        }
        return $rows;
    }

    /**
     * @param array<string, mixed> $rma
     * @return array<string, mixed>
     */
    private function closedSla(array $rma, array $result): array
    {
        if ($rma['sla_history'] === []) {
            $result['sla_status'] = self::SLA_CLOSED;
            $result['on_time'] = null;
            return $result;
        }

        $met = true;
        $maxDelay = 0;
        $breachedStages = [];
        foreach ($rma['sla_history'] as $stageRow) {
            if (($stageRow['within_sla'] ?? null) !== false) {
                continue;
            }
            $met = false;
            $due = $this->parseTime($stageRow['due_at'], 'due_at');
            $exited = $this->parseTime($stageRow['exited_at'], 'exited_at');
            $delay = (int) round(($exited->getTimestamp() - $due->getTimestamp()) / 60);
            $maxDelay = max($maxDelay, $delay);
            $breachedStages[] = [
                'stage' => $stageRow['stage'],
                'stage_label' => $stageRow['stage_label'],
                'due_at' => $stageRow['due_at'],
                'exited_at' => $stageRow['exited_at'],
                'delay_minutes' => $delay,
            ];
        }

        $result['sla_status'] = $met ? self::SLA_MET : self::SLA_BREACHED;
        $result['on_time'] = $met;
        $result['delay_minutes'] = $maxDelay;
        $result['overdue_minutes'] = $maxDelay;
        $result['breached_stages'] = $breachedStages;
        $result['due_at'] = $rma['closed_sla_due_at'] ?? null;
        if ($result['due_at'] !== null && $rma['closed_at'] !== null) {
            $due = $this->parseTime($result['due_at'], 'due_at');
            $closed = $this->parseTime($rma['closed_at'], 'closed_at');
            $result['remaining_minutes'] = (int) round(($due->getTimestamp() - $closed->getTimestamp()) / 60);
        }
        $result['is_overdue'] = false;
        return $result;
    }

    /**
     * @param array<string, mixed> $rma
     */
    private function startStage(array &$rma, string $stage, DateTimeImmutable $at): void
    {
        $due = $this->stageDue($at, $stage);
        $row = [
            'stage' => $stage,
            'stage_label' => self::STATUS_LABELS[$stage] ?? $stage,
            'entered_at' => $this->iso($at),
            'due_at' => $due !== null ? $this->iso($due) : null,
            'sla_hours' => $this->slaHours[$stage] ?? null,
            'exited_at' => null,
            'within_sla' => null,
        ];
        $rma['sla'] = $row;
        $rma['sla_history'][] = $row;
    }

    /**
     * @param array<string, mixed> $rma
     */
    private function exitStage(array &$rma, DateTimeImmutable $at): void
    {
        $index = count($rma['sla_history']) - 1;
        if ($index < 0) {
            return;
        }
        $rma['sla_history'][$index]['exited_at'] = $this->iso($at);
        $dueIso = $rma['sla_history'][$index]['due_at'];
        if ($dueIso !== null) {
            $due = $this->parseTime($dueIso, 'due_at');
            $rma['sla_history'][$index]['within_sla'] = $at <= $due;
        }
    }

    /**
     * @param array<string, mixed> $rma
     */
    private function computeClosedWithinSla(array $rma): ?bool
    {
        $seen = false;
        foreach ($rma['sla_history'] as $stageRow) {
            if (($stageRow['within_sla'] ?? null) === false) {
                return false;
            }
            if (($stageRow['within_sla'] ?? null) === true) {
                $seen = true;
            }
        }
        return $seen ? true : null;
    }

    private function stageDue(DateTimeImmutable $at, string $stage): ?DateTimeImmutable
    {
        $hours = $this->slaHours[$stage] ?? null;
        if ($hours === null) {
            return null;
        }
        return $at->modify('+' . $hours . ' hours');
    }

    // ---------------------------------------------------------------------
    // 基础工具
    // ---------------------------------------------------------------------

    private function now(): DateTimeImmutable
    {
        return $this->now ?? new DateTimeImmutable('now', $this->tz);
    }

    private function iso(DateTimeImmutable $at): string
    {
        return $at->format('c');
    }

    private function parseTime(mixed $value, string $field): DateTimeImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)->setTimezone($this->tz);
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException($field . ' 必须是时间字符串或 DateTimeInterface');
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            throw new InvalidArgumentException($field . ' 不能为空');
        }
        try {
            $parsed = new DateTimeImmutable($trimmed, $this->tz);
        } catch (Throwable) {
            throw new InvalidArgumentException($field . ' 时间格式非法：' . $trimmed);
        }
        return $parsed->setTimezone($this->tz);
    }

    /**
     * @param array<string, mixed> $order
     * @return array<string, mixed>
     */
    private function normalizeOrder(array $order): array
    {
        $orderId = trim((string) ($order['order_id'] ?? $order['order_no'] ?? ''));
        if ($orderId === '') {
            throw new InvalidArgumentException('订单快照缺少 order_id');
        }
        $status = strtolower(trim((string) ($order['status'] ?? '')));
        $currency = strtoupper(trim((string) ($order['currency'] ?? 'CNY')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('币种非法：' . $currency);
        }

        $rawItems = $order['items'] ?? null;
        if (!is_array($rawItems) || $rawItems === []) {
            throw new InvalidArgumentException('订单快照缺少 items 明细');
        }
        $catalog = [];
        foreach (array_values($rawItems) as $index => $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException('订单明细第 ' . ($index + 1) . ' 行必须是数组');
            }
            $sku = trim((string) ($row['sku'] ?? $row['material_part'] ?? ''));
            if ($sku === '') {
                throw new InvalidArgumentException('订单明细缺少 sku');
            }
            if (isset($catalog[$sku])) {
                throw new InvalidArgumentException('订单明细 sku 重复：' . $sku);
            }
            $quantity = self::positiveInt($row['quantity'] ?? $row['qty'] ?? null);
            if ($quantity === null) {
                throw new InvalidArgumentException('订单明细数量必须是正整数：' . $sku);
            }
            $unitCents = self::amountCents($row['unit_price'] ?? $row['price'] ?? null, '订单明细单价(' . $sku . ')');
            $catalog[$sku] = [
                'sku' => $sku,
                'name' => trim((string) ($row['name'] ?? $row['material_name'] ?? '')),
                'quantity' => $quantity,
                'unit_price_cents' => $unitCents,
                'unit_price' => self::money($unitCents),
            ];
        }

        $paidCents = null;
        if (array_key_exists('paid_amount', $order) && $order['paid_amount'] !== null && $order['paid_amount'] !== '') {
            $paidCents = self::amountCents($order['paid_amount'], 'paid_amount');
        }
        $shippingCents = 0;
        if (array_key_exists('shipping', $order) && $order['shipping'] !== null && $order['shipping'] !== '') {
            $shippingCents = self::amountCents($order['shipping'], 'shipping');
        }

        return [
            'order_id' => $orderId,
            'status' => $status,
            'currency' => $currency,
            'buyer_id' => trim((string) ($order['buyer_id'] ?? '')),
            'seller_id' => trim((string) ($order['seller_id'] ?? '')),
            'warehouse_id' => trim((string) ($order['warehouse_id'] ?? '')),
            'delivered_at' => $this->optionalTime($order, 'delivered_at', 'delivered_at'),
            'completed_at' => $this->optionalTime($order, 'completed_at', 'completed_at'),
            'paid_at' => $this->optionalTime($order, 'paid_at', 'paid_at'),
            'created_at' => $this->optionalTime($order, 'created_at', 'created_at'),
            'paid_amount_cents' => $paidCents,
            'shipping_cents' => $shippingCents,
            'items' => $catalog,
        ];
    }

    private function optionalTime(array $data, string $key, string $field): ?DateTimeImmutable
    {
        $value = $data[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        return $this->parseTime($value, $field);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $rma
     */
    private function transitionAt(array $data, array $rma): DateTimeImmutable
    {
        $at = array_key_exists('at', $data) && $data['at'] !== null && $data['at'] !== ''
            ? $this->parseTime($data['at'], 'at')
            : $this->now();
        if ($at->getTimestamp() > $this->now()->getTimestamp() + self::MAX_CLOCK_SKEW_SECONDS) {
            throw new InvalidArgumentException('流转时间不能晚于当前时间 5 分钟以上');
        }
        $entered = $this->parseTime($rma['status_entered_at'], 'status_entered_at');
        if ($at->getTimestamp() < $entered->getTimestamp()) {
            throw new InvalidArgumentException('流转时间不能早于当前状态进入时间');
        }
        return $at;
    }

    /**
     * @param array<string, mixed> $rma
     * @return list<array{sku:string, quantity:int}>
     */
    private function normalizeReceivedItems(array $rma, mixed $receivedItems): array
    {
        $requested = [];
        foreach ($rma['items'] as $item) {
            $requested[(string) $item['sku']] = (int) $item['quantity'];
        }

        if ($receivedItems === null) {
            $rows = [];
            foreach ($rma['items'] as $item) {
                $rows[] = ['sku' => (string) $item['sku'], 'quantity' => (int) $item['quantity']];
            }
            return $rows;
        }
        if (!is_array($receivedItems) || $receivedItems === []) {
            throw new InvalidArgumentException('received_items 必须是非空数组');
        }

        $rows = [];
        $seen = [];
        foreach (array_values($receivedItems) as $index => $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException('收货明细第 ' . ($index + 1) . ' 行必须是数组');
            }
            $sku = trim((string) ($row['sku'] ?? $row['material_part'] ?? ''));
            if (!isset($requested[$sku])) {
                throw new InvalidArgumentException('收货明细 sku 不在售后单内：' . $sku);
            }
            if (isset($seen[$sku])) {
                throw new InvalidArgumentException('收货明细 sku 重复：' . $sku);
            }
            $quantity = self::positiveInt($row['quantity'] ?? $row['qty'] ?? null);
            if ($quantity === null) {
                throw new InvalidArgumentException('收货数量必须是正整数：' . $sku);
            }
            if ($quantity > $requested[$sku]) {
                throw new InvalidArgumentException('收货数量不能超过申请数量：' . $sku);
            }
            $seen[$sku] = true;
            $rows[] = ['sku' => $sku, 'quantity' => $quantity];
        }
        return $rows;
    }

    /**
     * @param array<string, mixed> $rma
     * @return array<string, mixed>
     */
    private function historyRow(
        array $rma,
        ?string $from,
        string $to,
        DateTimeImmutable $at,
        string $actor,
        string $note,
        string $reasonCode
    ): array {
        return [
            'seq' => count($rma['history']) + 1,
            'from' => $from,
            'to' => $to,
            'status' => $to,
            'label' => self::STATUS_LABELS[$to],
            'at' => $this->iso($at),
            'actor' => $actor,
            'note' => $note,
            'reason_code' => $reasonCode !== '' ? $reasonCode : null,
            'sla_due_at' => $rma['sla']['due_at'] ?? null,
        ];
    }

    private function requiresReturn(string $type): bool
    {
        return $type !== self::TYPE_REFUND;
    }

    /** @return array<string, mixed> */
    private function mustFind(string $rmaNo): array
    {
        if (!isset($this->rmas[$rmaNo])) {
            throw new DomainException('售后单不存在：' . $rmaNo);
        }
        return $this->rmas[$rmaNo];
    }

    private function nextRmaNo(DateTimeImmutable $at): string
    {
        $day = $at->format('Ymd');
        $this->sequences[$day] = ($this->sequences[$day] ?? 0) + 1;
        return 'RMA-' . $day . '-' . str_pad((string) $this->sequences[$day], 4, '0', STR_PAD_LEFT);
    }

    private function assertRmaNo(string $rmaNo): string
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{2,39}$/', $rmaNo) !== 1) {
            throw new InvalidArgumentException('售后单号格式非法：' . $rmaNo);
        }
        return $rmaNo;
    }

    private static function assertType(mixed $type): string
    {
        $value = strtolower(trim((string) $type));
        if (!isset(self::TYPES[$value])) {
            throw new InvalidArgumentException(
                '未知售后类型：' . ($value === '' ? '(空)' : $value)
                . '（可选 ' . implode(' / ', array_keys(self::TYPES)) . '）'
            );
        }
        return $value;
    }

    private static function assertReason(mixed $reason): string
    {
        $value = strtolower(trim((string) $reason));
        if (!isset(self::REASON_LABELS[$value])) {
            throw new InvalidArgumentException(
                '未知售后原因：' . ($value === '' ? '(空)' : $value)
                . '（可选 ' . implode(' / ', array_keys(self::REASON_LABELS)) . '）'
            );
        }
        return $value;
    }

    private static function positiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_float($value)) {
            if (!is_finite($value) || $value <= 0 || floor($value) !== $value) {
                return null;
            }
            return (int) $value;
        }
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '' || preg_match('/^[0-9]+$/', $trimmed) !== 1) {
                return null;
            }
            $int = (int) $trimmed;
            return $int > 0 ? $int : null;
        }
        return null;
    }

    private static function amountCents(mixed $value, string $field): int
    {
        if (is_int($value)) {
            if ($value < 0) {
                throw new InvalidArgumentException($field . ' 不能为负数');
            }
            return $value * 100;
        }
        if (!is_float($value) && !is_string($value)) {
            throw new InvalidArgumentException($field . ' 必须是数字');
        }
        if (!is_numeric($value)) {
            throw new InvalidArgumentException($field . ' 必须是数字');
        }
        $number = (float) $value;
        if (!is_finite($number) || $number < 0.0) {
            throw new InvalidArgumentException($field . ' 必须是非负有限数');
        }
        return (int) round($number * 100);
    }

    private static function applyRate(int $cents, float $rate): int
    {
        if ($cents <= 0 || $rate <= 0.0) {
            return 0;
        }
        return (int) round($cents * $rate);
    }

    private static function money(int $cents): float
    {
        return round($cents / 100, 2);
    }

    private function rate(mixed $value, string $field): float
    {
        if (!is_float($value) && !is_int($value) && !(is_string($value) && is_numeric($value))) {
            throw new InvalidArgumentException($field . ' 必须是数字');
        }
        $rate = (float) $value;
        if (!is_finite($rate) || $rate < 0.0 || $rate > 1.0) {
            throw new InvalidArgumentException($field . ' 必须在 0–1 之间');
        }
        return $rate;
    }
}

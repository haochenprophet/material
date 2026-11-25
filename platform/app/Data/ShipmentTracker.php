<?php
declare(strict_types=1);

/**
 * 物流运单 / 轨迹 / SLA 领域类（内存实现，纯数组输入输出）。
 *
 * 边界：
 * - 不接真实承运商、不调用任何外部 API、不写数据库、不执行删除；
 * - 只接收承运商 / 仓库 / 系统推送的标准化轨迹事件（真实接入时由未来的
 *   CarrierAdapter 负责拉取、验签、字段映射后再调用本类）；
 * - 订单、库存、退换货决策属于各自上下文，本类只保存引用（order_id /
 *   warehouse_id / return_of），不反向修改订单或售后状态。
 *
 * 状态机（异常 / 退回 / 取消 / 丢失分支）：
 *   created → picked_up → in_transit → out_for_delivery → delivered
 *   created/picked_up/in_transit/out_for_delivery → exception
 *   exception → in_transit（恢复运输）| returned | lost
 *   in_transit/out_for_delivery → returned（退回）
 *   created → cancelled
 *
 * SLA 口径：
 *   promised_at 默认 = created_at + 承运商 sla_hours（或服务等级小时数）；
 *   已签收按实际签收时间判定，未签收按当前时间 + 剩余里程占比推算预计送达；
 *   只对 delivered 运单计算准时率，returned / cancelled / lost 标记 closed。
 *
 * 用法：
 *   $tracker = new ShipmentTracker();
 *   $tracker->createShipment(['tracking_no' => 'SF1234567890', 'carrier' => 'SF']);
 *   $tracker->appendEvent('SF1234567890', ['status' => 'picked_up']);
 *   $tracker->sla('SF1234567890');
 */
final class ShipmentTracker
{
    /** 运单号通用校验：字母/数字开头，允许连字符，长度 6–40。 */
    private const TRACKING_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9-]{5,39}$/';

    /** 承运商无关的服务等级默认小时数；承运商档案可覆盖。 */
    private const SERVICE_LEVELS = [
        'same_day' => 12,
        'next_day' => 24,
        'express' => 36,
    ];

    /** 默认承运商档案。sla_hours 为标准服务承诺小时数。 */
    private const DEFAULT_CARRIERS = [
        'SF' => ['name' => '顺丰速运', 'sla_hours' => 48],
        'JD' => ['name' => '京东物流', 'sla_hours' => 48],
        'ZTO' => ['name' => '中通快递', 'sla_hours' => 72],
        'YTO' => ['name' => '圆通速递', 'sla_hours' => 72],
        'YUNDA' => ['name' => '韵达快递', 'sla_hours' => 72],
        'STO' => ['name' => '申通快递', 'sla_hours' => 72],
        'EMS' => ['name' => '中国邮政EMS', 'sla_hours' => 96],
        'DBY' => ['name' => '德邦快递', 'sla_hours' => 96],
    ];

    /** @var array<string, array<int, string>> */
    private const TRANSITIONS = [
        'created' => ['picked_up', 'exception', 'cancelled'],
        'picked_up' => ['in_transit', 'returned', 'exception'],
        'in_transit' => ['out_for_delivery', 'returned', 'exception'],
        'out_for_delivery' => ['delivered', 'returned', 'exception'],
        'exception' => ['in_transit', 'returned', 'lost'],
        'delivered' => [],
        'returned' => [],
        'cancelled' => [],
        'lost' => [],
    ];

    /** @var array<string, string> */
    private const STATUS_LABELS = [
        'created' => '已创建',
        'picked_up' => '已揽收',
        'in_transit' => '运输中',
        'out_for_delivery' => '派送中',
        'delivered' => '已签收',
        'exception' => '异常',
        'returned' => '已退回',
        'cancelled' => '已取消',
        'lost' => '已丢失',
    ];

    /** 允许同状态重复扫描（多次中转扫描 / 异常处理更新）的状态。 */
    private const REPEATABLE_STATUSES = ['in_transit', 'exception'];

    /** 必须提供 reason_code 的状态。 */
    private const REASON_REQUIRED_STATUSES = ['exception', 'returned', 'lost'];

    /** @var array<int, string> */
    private const EVENT_SOURCES = ['carrier', 'warehouse', 'system', 'manual', 'adapter'];

    /**
     * 各状态下剩余运输里程占 SLA 的比例，仅用于“预计送达时间”推算。
     *
     * @var array<string, float>
     */
    private const REMAINING_FRACTION = [
        'created' => 1.0,
        'picked_up' => 0.85,
        'in_transit' => 0.5,
        'out_for_delivery' => 0.15,
        'exception' => 0.6,
    ];

    /** @var array<string, array{name:string, sla_hours:int, service_levels:array<string, int>}> */
    private array $carriers = [];

    /** @var array<string, array<string, mixed>> */
    private array $shipments = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $events = [];

    /** @var Closure():DateTimeImmutable */
    private Closure $clock;

    private DateTimeZone $tz;

    private int $dwellHours;

    private int $exceptionDwellHours;

    private float $riskRatio;

    /**
     * @param callable():DateTimeInterface|null $clock   可注入固定时钟，便于测试
     * @param array<string, mixed>              $options dwell_hours / exception_dwell_hours / risk_ratio / carriers
     */
    public function __construct(?callable $clock = null, array $options = [])
    {
        $this->tz = new DateTimeZone('Asia/Shanghai');
        $this->clock = $clock !== null
            ? Closure::fromCallable($clock)
            : static fn (): DateTimeImmutable => new DateTimeImmutable('now', new DateTimeZone('Asia/Shanghai'));
        $this->dwellHours = max(1, (int) ($options['dwell_hours'] ?? 24));
        $this->exceptionDwellHours = max(1, (int) ($options['exception_dwell_hours'] ?? 12));
        $this->riskRatio = min(0.9, max(0.01, (float) ($options['risk_ratio'] ?? 0.2)));

        foreach (self::DEFAULT_CARRIERS as $code => $profile) {
            $this->registerCarrier($code, $profile);
        }
        foreach ((array) ($options['carriers'] ?? []) as $code => $profile) {
            $this->registerCarrier((string) $code, (array) $profile);
        }
    }

    /**
     * 注册 / 覆盖承运商档案。多承运商靠这一步扩展，不需要改状态机。
     *
     * @param array{name?:string, sla_hours?:int, service_levels?:array<string,int>} $profile
     */
    public function registerCarrier(string $code, array $profile): void
    {
        $code = strtoupper(trim($code));
        if (preg_match('/^[A-Z][A-Z0-9]{1,9}$/', $code) !== 1) {
            throw new InvalidArgumentException('承运商代码非法：' . $code);
        }
        $name = trim((string) ($profile['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('承运商名称不能为空：' . $code);
        }
        $slaHours = (int) ($profile['sla_hours'] ?? 0);
        if ($slaHours < 1 || $slaHours > 720) {
            throw new InvalidArgumentException('承运商 SLA 小时数必须在 1–720：' . $code);
        }
        $levels = [];
        foreach ((array) ($profile['service_levels'] ?? []) as $level => $hours) {
            $level = strtolower(trim((string) $level));
            $hours = (int) $hours;
            if (preg_match('/^[a-z][a-z0-9_]{1,19}$/', $level) !== 1) {
                throw new InvalidArgumentException('服务等级代码非法：' . $level);
            }
            if ($hours < 1 || $hours > 720) {
                throw new InvalidArgumentException('服务等级小时数必须在 1–720：' . $level);
            }
            $levels[$level] = $hours;
        }
        $this->carriers[$code] = ['name' => $name, 'sla_hours' => $slaHours, 'service_levels' => $levels];
    }

    /** @return array<string, array{name:string, sla_hours:int, service_levels:array<string, int>}> */
    public function carriers(): array
    {
        return $this->carriers;
    }

    /**
     * 创建运单（内存）。运单号全局唯一；多承运商之间也不允许重复。
     *
     * @param array<string, mixed> $data tracking_no / carrier 必填，其余可选：
     *        direction=forward|return、return_of、order_id、warehouse_id、service_level、
     *        sla_hours、promised_at、created_at、recipient、items、weight_kg、reference
     * @return array<string, mixed> 运单快照
     */
    public function createShipment(array $data): array
    {
        $trackingNo = trim((string) ($data['tracking_no'] ?? ''));
        $carrier = strtoupper(trim((string) ($data['carrier'] ?? '')));
        if ($trackingNo === '') {
            throw new InvalidArgumentException('运单号不能为空');
        }
        if (preg_match(self::TRACKING_PATTERN, $trackingNo) !== 1) {
            throw new InvalidArgumentException('运单号格式非法：' . $trackingNo);
        }
        if ($carrier === '' || !isset($this->carriers[$carrier])) {
            throw new InvalidArgumentException('未注册的承运商：' . ($carrier === '' ? '(空)' : $carrier));
        }
        if (isset($this->shipments[$trackingNo])) {
            throw new DomainException('运单号已存在：' . $trackingNo);
        }

        $now = $this->resolveNow();
        $createdAt = isset($data['created_at']) ? $this->parseTime($data['created_at'], 'created_at') : $now;
        if ($createdAt->getTimestamp() > $now->getTimestamp() + 300) {
            throw new InvalidArgumentException('created_at 不能晚于当前时间');
        }

        $direction = strtolower(trim((string) ($data['direction'] ?? 'forward')));
        if (!in_array($direction, ['forward', 'return'], true)) {
            throw new InvalidArgumentException('direction 必须是 forward 或 return');
        }
        $returnOf = trim((string) ($data['return_of'] ?? ''));
        if ($direction === 'return') {
            if ($returnOf === '') {
                throw new InvalidArgumentException('退回运单必须提供 return_of');
            }
            if (!isset($this->shipments[$returnOf])) {
                throw new InvalidArgumentException('return_of 引用运单不存在：' . $returnOf);
            }
            if ($this->shipments[$returnOf]['direction'] !== 'forward') {
                throw new InvalidArgumentException('return_of 必须引用正向运单：' . $returnOf);
            }
        } elseif ($returnOf !== '') {
            throw new InvalidArgumentException('正向运单不能设置 return_of');
        }

        $serviceLevel = strtolower(trim((string) ($data['service_level'] ?? 'standard')));
        if ($serviceLevel === '') {
            $serviceLevel = 'standard';
        }
        if ($serviceLevel !== 'standard'
            && !isset(self::SERVICE_LEVELS[$serviceLevel])
            && !isset($this->carriers[$carrier]['service_levels'][$serviceLevel])) {
            throw new InvalidArgumentException('未知服务等级：' . $serviceLevel);
        }
        $slaHours = $serviceLevel === 'standard'
            ? $this->carriers[$carrier]['sla_hours']
            : ($this->carriers[$carrier]['service_levels'][$serviceLevel] ?? self::SERVICE_LEVELS[$serviceLevel]);
        if (isset($data['sla_hours'])) {
            $slaHours = (int) $data['sla_hours'];
            if ($slaHours < 1 || $slaHours > 720) {
                throw new InvalidArgumentException('sla_hours 必须在 1–720 之间');
            }
        }

        $promisedAt = isset($data['promised_at'])
            ? $this->parseTime($data['promised_at'], 'promised_at')
            : $createdAt->modify('+' . $slaHours . ' hours');
        if ($promisedAt->getTimestamp() <= $createdAt->getTimestamp()) {
            throw new InvalidArgumentException('promised_at 必须晚于 created_at');
        }

        $weight = $data['weight_kg'] ?? null;
        if ($weight !== null) {
            if (!is_numeric($weight) || (float) $weight < 0) {
                throw new InvalidArgumentException('weight_kg 必须是非负数');
            }
            $weight = (float) $weight;
        }

        $warehouseId = $this->optionalString($data['warehouse_id'] ?? null);
        $createdIso = $createdAt->format('c');
        $this->shipments[$trackingNo] = [
            'tracking_no' => $trackingNo,
            'carrier' => $carrier,
            'carrier_name' => $this->carriers[$carrier]['name'],
            'direction' => $direction,
            'status' => 'created',
            'service_level' => $serviceLevel,
            'sla_hours' => $slaHours,
            'created_at' => $createdIso,
            'promised_at' => $promisedAt->format('c'),
            'updated_at' => $createdIso,
            'delivered_at' => null,
            'order_id' => $this->optionalString($data['order_id'] ?? null),
            'warehouse_id' => $warehouseId,
            'return_of' => $direction === 'return' ? $returnOf : null,
            'reference' => $this->optionalString($data['reference'] ?? null),
            'recipient' => (array) ($data['recipient'] ?? []),
            'items' => array_values((array) ($data['items'] ?? [])),
            'weight_kg' => $weight,
        ];
        $this->events[$trackingNo] = [[
            'seq' => 1,
            'status' => 'created',
            'occurred_at' => $createdIso,
            'location' => $warehouseId,
            'description' => '运单已创建',
            'source' => 'system',
            'operator' => null,
            'reason_code' => null,
            'carrier' => $carrier,
            'payload' => [],
        ]];

        return $this->snapshot($trackingNo);
    }

    /**
     * 追加轨迹事件。非法跳转、时间倒流、重复事件、终态追加都会抛异常。
     *
     * @param array<string, mixed> $event status 必填，occurred_at / location / description /
     *        source / operator / reason_code / carrier / payload 可选
     * @return array<string, mixed> 含 from_status / status / event / event_count
     */
    public function appendEvent(string $trackingNo, array $event): array
    {
        $trackingNo = trim($trackingNo);
        if (!isset($this->shipments[$trackingNo])) {
            throw new InvalidArgumentException('运单不存在：' . $trackingNo);
        }
        $to = strtolower(trim((string) ($event['status'] ?? '')));
        if ($to === '') {
            throw new InvalidArgumentException('轨迹事件必须包含 status');
        }
        if (!isset(self::STATUS_LABELS[$to])) {
            throw new InvalidArgumentException('未知运单状态：' . $to);
        }
        $shipment = $this->shipments[$trackingNo];
        $from = (string) $shipment['status'];
        if (self::isTerminal($from)) {
            throw new DomainException('运单已处于终态，不能追加轨迹：' . $from);
        }
        if (!self::canTransition($from, $to)) {
            throw new DomainException('非法运单状态跳转：' . $from . ' → ' . $to);
        }

        $now = $this->resolveNow();
        $occurredAt = isset($event['occurred_at'])
            ? $this->parseTime($event['occurred_at'], 'occurred_at')
            : $now;
        if ($occurredAt->getTimestamp() > $now->getTimestamp() + 300) {
            throw new InvalidArgumentException('轨迹时间不能晚于当前时间');
        }
        $events = $this->events[$trackingNo];
        $last = $events[count($events) - 1];
        if ($occurredAt->getTimestamp() < (new DateTimeImmutable($last['occurred_at']))->getTimestamp()) {
            throw new InvalidArgumentException('轨迹时间不能早于上一条事件');
        }

        $carrier = strtoupper(trim((string) ($event['carrier'] ?? $shipment['carrier'])));
        if ($carrier !== $shipment['carrier']) {
            throw new InvalidArgumentException('事件承运商与运单不一致：' . $carrier . ' ≠ ' . $shipment['carrier']);
        }
        $source = strtolower(trim((string) ($event['source'] ?? 'carrier')));
        if (!in_array($source, self::EVENT_SOURCES, true)) {
            throw new InvalidArgumentException('未知事件来源：' . $source);
        }
        $reasonCode = trim((string) ($event['reason_code'] ?? ''));
        if (in_array($to, self::REASON_REQUIRED_STATUSES, true) && $reasonCode === '') {
            throw new InvalidArgumentException($to . ' 事件必须提供 reason_code');
        }
        $location = trim((string) ($event['location'] ?? ''));
        $description = trim((string) ($event['description'] ?? ''));
        if ($description === '') {
            $description = self::STATUS_LABELS[$to];
        }
        $payload = $event['payload'] ?? [];
        if (!is_array($payload)) {
            throw new InvalidArgumentException('payload 必须是数组');
        }
        $occurredIso = $occurredAt->format('c');
        if ($last['status'] === $to
            && $last['occurred_at'] === $occurredIso
            && $last['location'] === $location
            && $last['description'] === $description) {
            throw new DomainException('重复轨迹事件：' . $to . ' @ ' . $occurredIso);
        }

        $record = [
            'seq' => count($events) + 1,
            'status' => $to,
            'occurred_at' => $occurredIso,
            'location' => $location,
            'description' => $description,
            'source' => $source,
            'operator' => $this->optionalString($event['operator'] ?? null),
            'reason_code' => $reasonCode !== '' ? $reasonCode : null,
            'carrier' => $carrier,
            'payload' => $payload,
        ];
        $this->events[$trackingNo][] = $record;
        $this->shipments[$trackingNo]['status'] = $to;
        $this->shipments[$trackingNo]['updated_at'] = $occurredIso;
        if ($to === 'delivered') {
            $this->shipments[$trackingNo]['delivered_at'] = $occurredIso;
        }

        return [
            'tracking_no' => $trackingNo,
            'from_status' => $from,
            'status' => $to,
            'status_label' => self::STATUS_LABELS[$to],
            'event' => $record,
            'event_count' => $record['seq'],
        ];
    }

    /** @return array<string, mixed>|null 运单快照（不含轨迹明细） */
    public function find(string $trackingNo): ?array
    {
        $trackingNo = trim($trackingNo);
        return isset($this->shipments[$trackingNo]) ? $this->snapshot($trackingNo) : null;
    }

    public function has(string $trackingNo): bool
    {
        return isset($this->shipments[trim($trackingNo)]);
    }

    public function count(): int
    {
        return count($this->shipments);
    }

    /**
     * 结构化时间线（按事件时间顺序，seq 为追加顺序）。
     *
     * @return array<string, mixed>
     */
    public function timeline(string $trackingNo): array
    {
        $trackingNo = trim($trackingNo);
        if (!isset($this->events[$trackingNo])) {
            throw new InvalidArgumentException('运单不存在：' . $trackingNo);
        }
        $shipment = $this->shipments[$trackingNo];
        $timeline = [];
        $prevTs = null;
        foreach ($this->events[$trackingNo] as $event) {
            $ts = (new DateTimeImmutable($event['occurred_at']))->getTimestamp();
            $timeline[] = $event + [
                'label' => self::STATUS_LABELS[$event['status']] ?? $event['status'],
                'elapsed_hours_from_prev' => $prevTs === null ? 0.0 : round(($ts - $prevTs) / 3600, 2),
            ];
            $prevTs = $ts;
        }
        $count = count($timeline);

        return [
            'tracking_no' => $trackingNo,
            'carrier' => $shipment['carrier'],
            'carrier_name' => $shipment['carrier_name'],
            'direction' => $shipment['direction'],
            'status' => $shipment['status'],
            'status_label' => self::STATUS_LABELS[$shipment['status']],
            'event_count' => $count,
            'first_at' => $count > 0 ? $timeline[0]['occurred_at'] : null,
            'last_at' => $count > 0 ? $timeline[$count - 1]['occurred_at'] : null,
            'events' => $timeline,
        ];
    }

    /**
     * 结构化 SLA 结果。
     *
     * sla_status 口径：
     *   met       已签收且实际签收 ≤ 承诺；
     *   breached  已签收但超时，或未签收且当前时间已超过承诺（预计超时）；
     *   at_risk   未超时，但已进入承诺窗口最后 risk_ratio 比例；
     *   on_track  未超时且不在风险窗口；
     *   closed    returned / cancelled / lost，不计入准时率分母。
     *
     * @param DateTimeInterface|string|null $now 评估时点，默认取注入时钟
     * @return array<string, mixed>
     */
    public function sla(string $trackingNo, DateTimeInterface|string|null $now = null): array
    {
        $trackingNo = trim($trackingNo);
        if (!isset($this->shipments[$trackingNo])) {
            throw new InvalidArgumentException('运单不存在：' . $trackingNo);
        }
        $shipment = $this->shipments[$trackingNo];
        $at = $this->resolveNow($now);
        $atTs = $at->getTimestamp();
        $events = $this->events[$trackingNo];
        $lastEvent = $events[count($events) - 1];
        $lastAtTs = (new DateTimeImmutable($lastEvent['occurred_at']))->getTimestamp();
        $createdTs = (new DateTimeImmutable($shipment['created_at']))->getTimestamp();
        $promisedTs = (new DateTimeImmutable($shipment['promised_at']))->getTimestamp();
        $deliveredTs = $shipment['delivered_at'] !== null
            ? (new DateTimeImmutable($shipment['delivered_at']))->getTimestamp()
            : null;
        $status = (string) $shipment['status'];
        $closed = in_array($status, ['returned', 'cancelled', 'lost'], true);
        $windowSeconds = max(0, $promisedTs - $createdTs);
        $riskFromTs = $promisedTs - (int) round($windowSeconds * $this->riskRatio);
        $anomalies = $this->anomalies($trackingNo, $at);

        if ($deliveredTs !== null) {
            $late = $deliveredTs > $promisedTs;
            $slaStatus = $late ? 'breached' : 'met';
            $onTime = !$late;
            $isOverdue = $late;
            $delayMinutes = $late ? (int) round(($deliveredTs - $promisedTs) / 60) : 0;
            $basis = 'actual';
            $estimatedTs = $deliveredTs;
            $projectedDelay = false;
        } elseif ($closed) {
            $slaStatus = 'closed';
            $onTime = null;
            $isOverdue = false;
            $delayMinutes = 0;
            $basis = 'none';
            $estimatedTs = null;
            $projectedDelay = false;
        } else {
            $isOverdue = $atTs > $promisedTs;
            $slaStatus = $isOverdue ? 'breached' : ($atTs >= $riskFromTs ? 'at_risk' : 'on_track');
            $onTime = null;
            $delayMinutes = $isOverdue ? (int) round(($atTs - $promisedTs) / 60) : 0;
            $basis = 'projected';
            $projectedDelay = $isOverdue;
            $referenceTs = max($atTs, $lastAtTs);
            $fraction = self::REMAINING_FRACTION[$status] ?? 0.5;
            $remainingSeconds = (int) round($shipment['sla_hours'] * $fraction * 3600);
            $estimatedTs = $referenceTs + $remainingSeconds;
        }
        $remainingMinutes = (int) round(($promisedTs - $atTs) / 60);
        $estimatedAt = $estimatedTs !== null
            ? (new DateTimeImmutable('@' . $estimatedTs))->setTimezone($this->tz)
            : null;

        return [
            'tracking_no' => $trackingNo,
            'carrier' => $shipment['carrier'],
            'carrier_name' => $shipment['carrier_name'],
            'direction' => $shipment['direction'],
            'status' => $status,
            'status_label' => self::STATUS_LABELS[$status],
            'order_id' => $shipment['order_id'],
            'warehouse_id' => $shipment['warehouse_id'],
            'service_level' => $shipment['service_level'],
            'sla_hours' => $shipment['sla_hours'],
            'created_at' => $shipment['created_at'],
            'promised_at' => $shipment['promised_at'],
            'last_event_at' => $lastEvent['occurred_at'],
            'evaluated_at' => $at->format('c'),
            'delivered_at' => $shipment['delivered_at'],
            'estimated_delivery_at' => $estimatedAt?->format('c'),
            'basis' => $basis,
            'sla_status' => $slaStatus,
            'on_time' => $onTime,
            'is_overdue' => $isOverdue,
            'delay_minutes' => $delayMinutes,
            'projected_delay' => $projectedDelay,
            'remaining_minutes' => $remainingMinutes,
            'sla_window_minutes' => (int) round($windowSeconds / 60),
            'anomaly_count' => $anomalies['count'],
            'anomalies' => $anomalies['items'],
        ];
    }

    /**
     * 异常停留检测。
     *
     * - exception_dwell：相邻事件间 exception 停留超过 exception_dwell_hours；
     * - exception_open：当前仍处于 exception 且停留超过阈值；
     * - same_status_dwell：同一状态、不同扫描点停留超过 dwell_hours；
     * - no_scan：未终态且距上一条轨迹超过 dwell_hours。
     *
     * @return array<string, mixed>
     */
    public function anomalies(string $trackingNo, DateTimeInterface|string|null $now = null): array
    {
        $trackingNo = trim($trackingNo);
        if (!isset($this->events[$trackingNo])) {
            throw new InvalidArgumentException('运单不存在：' . $trackingNo);
        }
        $at = $this->resolveNow($now);
        $atTs = $at->getTimestamp();
        $events = $this->events[$trackingNo];
        $items = [];
        $eventCount = count($events);
        for ($i = 1; $i < $eventCount; $i++) {
            $prev = $events[$i - 1];
            $current = $events[$i];
            $gapHours = round(((new DateTimeImmutable($current['occurred_at']))->getTimestamp()
                - (new DateTimeImmutable($prev['occurred_at']))->getTimestamp()) / 3600, 2);
            if ($prev['status'] === 'exception' && $gapHours > $this->exceptionDwellHours) {
                $items[] = [
                    'type' => 'exception_dwell',
                    'severity' => 'critical',
                    'status' => 'exception',
                    'from_at' => $prev['occurred_at'],
                    'to_at' => $current['occurred_at'],
                    'hours' => $gapHours,
                    'threshold_hours' => $this->exceptionDwellHours,
                    'location' => $prev['location'],
                    'message' => '异常状态停留 ' . $gapHours . ' 小时（阈值 ' . $this->exceptionDwellHours . ' 小时）',
                ];
            } elseif ($prev['status'] === $current['status'] && $gapHours > $this->dwellHours) {
                $items[] = [
                    'type' => 'same_status_dwell',
                    'severity' => 'warning',
                    'status' => $prev['status'],
                    'from_at' => $prev['occurred_at'],
                    'to_at' => $current['occurred_at'],
                    'hours' => $gapHours,
                    'threshold_hours' => $this->dwellHours,
                    'location' => $current['location'],
                    'message' => self::STATUS_LABELS[$prev['status']] . ' 停留 ' . $gapHours . ' 小时（阈值 ' . $this->dwellHours . ' 小时）',
                ];
            }
        }
        $last = $events[$eventCount - 1];
        $idleHours = round(max(0, $atTs - (new DateTimeImmutable($last['occurred_at']))->getTimestamp()) / 3600, 2);
        if ($last['status'] === 'exception' && $idleHours > $this->exceptionDwellHours) {
            $items[] = [
                'type' => 'exception_open',
                'severity' => 'critical',
                'status' => 'exception',
                'from_at' => $last['occurred_at'],
                'to_at' => $at->format('c'),
                'hours' => $idleHours,
                'threshold_hours' => $this->exceptionDwellHours,
                'location' => $last['location'],
                'message' => '异常未关闭，已停留 ' . $idleHours . ' 小时（阈值 ' . $this->exceptionDwellHours . ' 小时）',
            ];
        } elseif (!self::isTerminal($last['status']) && $idleHours > $this->dwellHours) {
            $items[] = [
                'type' => 'no_scan',
                'severity' => 'warning',
                'status' => $last['status'],
                'from_at' => $last['occurred_at'],
                'to_at' => $at->format('c'),
                'hours' => $idleHours,
                'threshold_hours' => $this->dwellHours,
                'location' => $last['location'],
                'message' => '超过 ' . $idleHours . ' 小时无新轨迹（阈值 ' . $this->dwellHours . ' 小时）',
            ];
        }

        return [
            'tracking_no' => $trackingNo,
            'thresholds' => [
                'same_status_dwell_hours' => $this->dwellHours,
                'exception_dwell_hours' => $this->exceptionDwellHours,
            ],
            'count' => count($items),
            'items' => $items,
        ];
    }

    /**
     * 组合报告：运单快照 + 结构化时间线 + SLA 结果。
     *
     * @return array<string, mixed>
     */
    public function report(string $trackingNo, DateTimeInterface|string|null $now = null): array
    {
        return [
            'shipment' => $this->snapshot(trim($trackingNo)),
            'timeline' => $this->timeline($trackingNo),
            'sla' => $this->sla($trackingNo, $now),
        ];
    }

    /**
     * 多承运商 SLA 汇总。准时率分母仅含 delivered，不含 returned / cancelled / lost。
     *
     * @return array<string, array<string, mixed>>
     */
    public function carrierStats(DateTimeInterface|string|null $now = null): array
    {
        $stats = [];
        foreach ($this->shipments as $trackingNo => $shipment) {
            $code = (string) $shipment['carrier'];
            if (!isset($stats[$code])) {
                $stats[$code] = [
                    'carrier' => $code,
                    'carrier_name' => $shipment['carrier_name'],
                    'total' => 0,
                    'open' => 0,
                    'delivered' => 0,
                    'on_time' => 0,
                    'late' => 0,
                    'closed_other' => 0,
                    'at_risk' => 0,
                    'overdue_open' => 0,
                    'delivery_hours_sum' => 0.0,
                    'avg_delivery_hours' => null,
                    'on_time_rate' => null,
                ];
            }
            $sla = $this->sla($trackingNo, $now);
            $stats[$code]['total']++;
            if ($sla['delivered_at'] !== null) {
                $stats[$code]['delivered']++;
                $stats[$code]['delivery_hours_sum'] += ((new DateTimeImmutable((string) $sla['delivered_at']))->getTimestamp()
                    - (new DateTimeImmutable((string) $shipment['created_at']))->getTimestamp()) / 3600;
                if ($sla['on_time'] === true) {
                    $stats[$code]['on_time']++;
                } else {
                    $stats[$code]['late']++;
                }
            } elseif ($sla['sla_status'] === 'closed') {
                $stats[$code]['closed_other']++;
            } else {
                $stats[$code]['open']++;
                if ($sla['sla_status'] === 'at_risk') {
                    $stats[$code]['at_risk']++;
                }
                if ($sla['is_overdue']) {
                    $stats[$code]['overdue_open']++;
                }
            }
        }
        foreach ($stats as $code => $row) {
            $delivered = (int) $row['delivered'];
            $stats[$code]['avg_delivery_hours'] = $delivered > 0
                ? round($row['delivery_hours_sum'] / $delivered, 1)
                : null;
            $stats[$code]['on_time_rate'] = $delivered > 0
                ? round($row['on_time'] / $delivered, 4)
                : null;
            unset($stats[$code]['delivery_hours_sum']);
        }
        ksort($stats);

        return $stats;
    }

    /** @return array<int, string> */
    public static function statuses(): array
    {
        return array_keys(self::STATUS_LABELS);
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return self::STATUS_LABELS;
    }

    public static function isTerminal(string $status): bool
    {
        return isset(self::TRANSITIONS[$status]) && self::TRANSITIONS[$status] === [];
    }

    /**
     * @return array<int, string> 允许的下一状态（不含同状态重复扫描）
     */
    public static function allowedTransitions(string $status): array
    {
        return self::TRANSITIONS[$status] ?? [];
    }

    public static function canTransition(string $from, string $to): bool
    {
        if (!isset(self::TRANSITIONS[$from]) || !isset(self::STATUS_LABELS[$to])) {
            return false;
        }
        if ($from === $to) {
            return in_array($from, self::REPEATABLE_STATUSES, true);
        }

        return in_array($to, self::TRANSITIONS[$from], true);
    }

    /**
     * 导出内存状态，调用方可自行持久化（如 SQLite 内存/文件表）。
     *
     * @return array<string, mixed>
     */
    public function exportState(): array
    {
        return [
            'carriers' => $this->carriers,
            'shipments' => $this->shipments,
            'events' => $this->events,
        ];
    }

    /**
     * 从 exportState() 快照恢复，用于纯数组持久化或测试夹具。
     *
     * @param array<string, mixed> $state
     */
    public function importState(array $state): void
    {
        if (!isset($state['shipments'], $state['events']) || !is_array($state['shipments']) || !is_array($state['events'])) {
            throw new InvalidArgumentException('快照必须包含 shipments / events 数组');
        }
        $shipments = [];
        foreach ($state['shipments'] as $trackingNo => $shipment) {
            if (!is_string($trackingNo) || !is_array($shipment) || !isset($shipment['status'], $shipment['carrier'])) {
                throw new InvalidArgumentException('快照中的运单结构非法');
            }
            if (!isset(self::STATUS_LABELS[(string) $shipment['status']])) {
                throw new InvalidArgumentException('快照中的运单状态非法：' . (string) $shipment['status']);
            }
            $shipments[$trackingNo] = $shipment;
        }
        $events = [];
        foreach ($state['events'] as $trackingNo => $list) {
            if (!is_string($trackingNo) || !is_array($list) || $list === []) {
                throw new InvalidArgumentException('快照中的轨迹结构非法');
            }
            $events[$trackingNo] = array_values($list);
        }
        foreach ($shipments as $trackingNo => $shipment) {
            if (!isset($events[$trackingNo])) {
                throw new InvalidArgumentException('运单缺少轨迹：' . $trackingNo);
            }
        }
        if (isset($state['carriers']) && is_array($state['carriers'])) {
            foreach ($state['carriers'] as $code => $profile) {
                $this->registerCarrier((string) $code, (array) $profile);
            }
        }
        $this->shipments = $shipments;
        $this->events = $events;
    }

    /** @return array<string, mixed> */
    private function snapshot(string $trackingNo): array
    {
        $shipment = $this->shipments[$trackingNo];

        return $shipment + [
            'status_label' => self::STATUS_LABELS[$shipment['status']],
            'event_count' => count($this->events[$trackingNo]),
            'is_terminal' => self::isTerminal($shipment['status']),
        ];
    }

    private function resolveNow(DateTimeInterface|string|null $now = null): DateTimeImmutable
    {
        if ($now === null) {
            $now = ($this->clock)();
        }

        return $this->parseTime($now, 'now');
    }

    private function parseTime(mixed $value, string $field): DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value->setTimezone($this->tz);
        }
        if ($value instanceof DateTimeInterface) {
            return (new DateTimeImmutable('@' . $value->getTimestamp()))->setTimezone($this->tz);
        }
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException($field . ' 必须是时间字符串或 DateTimeInterface');
        }
        try {
            $parsed = new DateTimeImmutable(trim($value), $this->tz);
        } catch (Exception) {
            throw new InvalidArgumentException($field . ' 时间格式非法：' . $value);
        }

        return $parsed->setTimezone($this->tz);
    }

    private function optionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}

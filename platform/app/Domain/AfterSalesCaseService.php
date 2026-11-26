<?php
declare(strict_types=1);

/**
 * 售后工单领域服务（M05 售后）：受理 → 审核 → 通过/拒绝 → 退款 → 关闭，或撤销售后。
 *
 * - 状态机由 TRANSITIONS 声明，非法流转抛 ProcurementException::conflict（409）；
 * - 创建以 case_no / dedupe_key 幂等；列表/详情/事件/汇总走 PdoAfterSalesCaseRepository；
 * - 退款金额不得超过申请金额；退款、关闭、撤销都追加 dedupe_key 幂等事件；
 * - 外部通知（退款通知、商家通知）一律 dry-run，不发起网络请求；
 * - 不删除数据：拒绝/关闭只改状态；仓储异常不会带 SQL 泄漏。
 */
final class AfterSalesCaseService
{
    public const STATUSES = ['pending', 'reviewing', 'approved', 'rejected', 'refunded', 'closed', 'cancelled'];
    public const STATUS_LABELS = [
        'pending' => '待受理',
        'reviewing' => '处理中',
        'approved' => '已通过',
        'rejected' => '已拒绝',
        'refunded' => '已退款',
        'closed' => '已关闭',
        'cancelled' => '已撤销',
    ];
    public const TYPES = ['return', 'refund', 'exchange', 'repair'];
    public const TYPE_LABELS = [
        'return' => '退货退款',
        'refund' => '仅退款',
        'exchange' => '换货补发',
        'repair' => '维修',
    ];
    public const PRIORITIES = ['normal', 'high', 'urgent'];
    public const PRIORITY_LABELS = ['normal' => '普通', 'high' => '较高', 'urgent' => '紧急'];
    public const REASONS = ['quality_issue', 'wrong_item', 'damaged', 'not_as_described', 'late_delivery', 'other'];
    public const REASON_LABELS = [
        'quality_issue' => '质量问题',
        'wrong_item' => '发错货',
        'damaged' => '运输破损',
        'not_as_described' => '与描述不符',
        'late_delivery' => '延迟交付',
        'other' => '其他',
    ];
    public const EVENT_TYPES = ['created', 'reviewed', 'approved', 'rejected', 'refunded', 'closed', 'cancelled'];
    public const ACTIONS = [
        'review' => ['target' => 'reviewing', 'event' => 'reviewed', 'label' => '受理审核', 'stamp' => 'reviewed'],
        'approve' => ['target' => 'approved', 'event' => 'approved', 'label' => '审核通过', 'stamp' => 'approved'],
        'reject' => ['target' => 'rejected', 'event' => 'rejected', 'label' => '拒绝售后', 'stamp' => 'rejected'],
        'refund' => ['target' => 'refunded', 'event' => 'refunded', 'label' => '确认退款', 'stamp' => 'refunded'],
        'close' => ['target' => 'closed', 'event' => 'closed', 'label' => '关闭工单', 'stamp' => 'closed'],
        'withdraw' => ['target' => 'cancelled', 'event' => 'cancelled', 'label' => '撤销申请', 'stamp' => 'cancelled'],
    ];
    public const TRANSITIONS = [
        'pending' => ['reviewing', 'rejected', 'cancelled'],
        'reviewing' => ['approved', 'rejected', 'cancelled'],
        'approved' => ['refunded', 'closed'],
        'rejected' => ['closed'],
        'refunded' => ['closed'],
        'closed' => [],
        'cancelled' => [],
    ];
    public const ERROR_CODES = [
        'invalid_request' => 422,
        'procurement_not_found' => 404,
        'procurement_conflict' => 409,
        'procurement_unavailable' => 503,
    ];
    public const FILTERS = ['all', 'pending', 'reviewing', 'approved', 'rejected', 'refunded', 'closed', 'cancelled'];
    public const PAGE_SIZE = 20;

    public function __construct(private readonly ?PdoAfterSalesCaseRepository $repository = null)
    {
    }

    /**
     * 创建售后工单（case_no / dedupe_key 幂等）。
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function create(array $input): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('售后仓储不可用');
        }
        $dedupe = trim((string) ($input['dedupe_key'] ?? ''));
        $caseNo = strtoupper(trim((string) ($input['case_no'] ?? '')));
        if ($caseNo === '') {
            $seed = $dedupe !== '' ? $dedupe : ((string) ($input['order_no'] ?? '') . '|' . (string) ($input['amount'] ?? ''));
            $caseNo = 'AS-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', $seed), 0, 6));
        }
        $payload = [
            'case_no' => $caseNo,
            'order_no' => (string) ($input['order_no'] ?? ''),
            'buyer_id' => (int) ($input['buyer_id'] ?? 0),
            'seller_code' => (string) ($input['seller_code'] ?? ''),
            'seller_name' => (string) ($input['seller_name'] ?? ''),
            'type' => (string) ($input['type'] ?? 'refund'),
            'reason_code' => (string) ($input['reason_code'] ?? 'other'),
            'reason' => (string) ($input['reason'] ?? ''),
            'priority' => (string) ($input['priority'] ?? 'normal'),
            'qty' => $input['qty'] ?? 1,
            'amount' => $input['amount'] ?? 0,
            'currency' => (string) ($input['currency'] ?? 'CNY'),
            'status' => 'pending',
            'dedupe_key' => $dedupe !== '' ? $dedupe : null,
        ];
        try {
            $result = $this->repository->createCase($payload);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('售后工单写入失败');
        }
        $event = $result['created']
            ? $this->appendEvent($result['case_no'], 'created', '', 'pending', '售后工单已创建', (string) ($input['actor'] ?? 'system'))
            : null;
        return [
            'created' => $result['created'],
            'duplicate' => $result['duplicate'],
            'case' => $this->decorate($result['row']),
            'event' => $event,
            'available_actions' => self::availableActions($result['row']),
        ];
    }

    /** @param array<string,mixed> $input @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeCreate(array $input): array
    {
        try {
            return self::success($this->create($input));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('售后工单创建失败'));
        }
    }

    /**
     * 状态流转：review / approve / reject / refund / close / withdraw。
     *
     * @param array{refund_amount?:float|string|null} $options
     * @return array<string,mixed>
     */
    public function transition(string $caseNo, string $action, string $actor = 'system', array $options = []): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('售后仓储不可用');
        }
        $action = strtolower(trim($action));
        if (!isset(self::ACTIONS[$action])) {
            throw ProcurementException::invalid('未知操作：' . $action);
        }
        $current = $this->findOrFail($caseNo);
        $target = self::ACTIONS[$action]['target'];
        $from = (string) $current['status'];
        $allowed = self::TRANSITIONS[$from] ?? [];
        if (!in_array($target, $allowed, true)) {
            throw ProcurementException::conflict('状态 ' . self::label($from) . ' 不允许执行「' . self::ACTIONS[$action]['label'] . '」');
        }
        $change = [
            'from_status' => $from,
            'to_status' => $target,
            'stamp' => self::ACTIONS[$action]['stamp'],
        ];
        if ($action === 'refund') {
            $refundAmount = $options['refund_amount'] ?? null;
            if ($refundAmount === null || trim((string) $refundAmount) === '') {
                $refundAmount = (float) $current['amount'];
            }
            $refundAmount = round((float) $refundAmount, 2);
            if (!is_finite($refundAmount) || $refundAmount <= 0.0) {
                throw ProcurementException::invalid('退款金额必须大于 0');
            }
            if ($refundAmount > (float) $current['amount'] + 0.001) {
                throw ProcurementException::invalid('退款金额不能超过申请金额');
            }
            $change['refund_amount'] = $refundAmount;
        }
        try {
            $updated = $this->repository->updateStatus($caseNo, $change);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (ProcurementException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw str_contains($e->getMessage(), '冲突')
                ? ProcurementException::conflict($e->getMessage())
                : ProcurementException::unavailable('售后状态更新失败');
        }
        $event = $this->appendEvent(
            $caseNo,
            self::ACTIONS[$action]['event'],
            $from,
            $target,
            self::ACTIONS[$action]['label'] . '：' . self::label($from) . ' → ' . self::label($target),
            $actor,
            $caseNo . ':' . $target . ':' . (int) ($updated['version'] ?? 1)
        );
        return [
            'changed' => true,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $target,
            'case' => $this->decorate($updated),
            'event' => $event,
            'available_actions' => self::availableActions($updated),
            'notify_preview' => $this->notify($caseNo, $target),
        ];
    }

    /** @param array{refund_amount?:float|string|null} $options @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeTransition(string $caseNo, string $action, string $actor = 'system', array $options = []): array
    {
        try {
            return self::success($this->transition($caseNo, $action, $actor, $options));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('售后状态流转失败'));
        }
    }

    /**
     * 售后工单列表 + 汇总（游标分页，供 API/页面共用）。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function list(array $filters = [], ?string $cursor = null, int $limit = PdoAfterSalesCaseRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return $this->demoList($filters, $cursor, $limit);
        }
        try {
            $page = $this->repository->listCases($filters, $cursor, $limit);
            $summary = $this->repository->summary();
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('售后列表不可用');
        }
        $items = [];
        foreach ($page['items'] as $row) {
            $items[] = $this->decorate($row);
        }
        return [
            'items' => $items,
            'count' => count($items),
            'next_cursor' => $page['next_cursor'],
            'has_more' => is_string($page['next_cursor']) && $page['next_cursor'] !== '',
            'limit' => $page['limit'],
            'cursor_applied' => $page['cursor_applied'],
            'summary' => $summary,
            'kpis' => self::kpis($summary),
            'source' => 'repository',
            'generated_at' => date('c'),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeList(array $filters = [], ?string $cursor = null, int $limit = PdoAfterSalesCaseRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->list($filters, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('售后列表不可用'));
        }
    }

    /**
     * 售后工单详情 + 事件时间线。
     *
     * @return array<string,mixed>
     */
    public function detail(string $caseNo): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('售后仓储不可用');
        }
        $row = $this->findOrFail($caseNo);
        try {
            $events = $this->repository->listEvents($row['case_no'], null, 20);
        } catch (Throwable) {
            $events = ['items' => [], 'next_cursor' => null, 'limit' => 20];
        }
        return [
            'case' => $this->decorate($row),
            'events' => $events['items'],
            'event_count' => count($events['items']),
            'next_cursor' => $events['next_cursor'],
            'available_actions' => self::availableActions($row),
            'notify_preview' => $this->notify($row['case_no'], (string) $row['status']),
            'source' => 'repository',
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeDetail(string $caseNo): array
    {
        try {
            return self::success($this->detail($caseNo));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('售后详情不可用'));
        }
    }

    /**
     * 售后事件时间线（游标分页）。
     *
     * @return array<string,mixed>
     */
    public function events(string $caseNo, ?string $cursor = null, int $limit = PdoAfterSalesCaseRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return ['case_no' => strtoupper(trim($caseNo)), 'items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'limit' => $limit, 'source' => 'demo'];
        }
        $row = $this->findOrFail($caseNo);
        try {
            $page = $this->repository->listEvents($row['case_no'], $cursor, $limit);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('售后事件不可用');
        }
        return [
            'case_no' => $row['case_no'],
            'items' => $page['items'],
            'count' => count($page['items']),
            'next_cursor' => $page['next_cursor'],
            'has_more' => is_string($page['next_cursor']) && $page['next_cursor'] !== '',
            'limit' => $page['limit'],
            'cursor_applied' => $page['cursor_applied'],
            'source' => 'repository',
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeEvents(string $caseNo, ?string $cursor = null, int $limit = PdoAfterSalesCaseRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->events($caseNo, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('售后事件不可用'));
        }
    }

    /** @return array<string,mixed> */
    public function summary(): array
    {
        if ($this->repository === null) {
            $demo = $this->demoList([], null, 20);
            return ['summary' => $demo['summary'], 'kpis' => $demo['kpis'], 'source' => 'demo', 'generated_at' => date('c')];
        }
        try {
            $summary = $this->repository->summary();
        } catch (Throwable) {
            throw ProcurementException::unavailable('售后汇总不可用');
        }
        return ['summary' => $summary, 'kpis' => self::kpis($summary), 'by_status' => self::statusBreakdown($summary), 'source' => 'repository', 'generated_at' => date('c')];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeSummary(): array
    {
        try {
            return self::success($this->summary());
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('售后汇总不可用'));
        }
    }

    /**
     * 外部通知 dry-run：只返回待发送内容，不发起网络请求、不写外部系统。
     *
     * @return array{dry_run:bool,sent:bool,channel:string,case_no:string,event:string,template:string,notice:string}
     */
    public function notify(string $caseNo, string $event): array
    {
        $caseNo = strtoupper(trim($caseNo));
        $event = strtolower(trim($event));
        return [
            'dry_run' => true,
            'sent' => false,
            'channel' => 'seller_portal',
            'case_no' => $caseNo,
            'event' => $event,
            'template' => 'after_sales_' . ($event === '' ? 'status' : $event),
            'notice' => '售后通知为 dry-run：不向商家/渠道发送任何真实请求',
        ];
    }

    /**
     * 无数据库演示列表。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function demoList(array $filters = [], ?string $cursor = null, int $limit = self::PAGE_SIZE): array
    {
        $now = time();
        $rows = [
            $this->demoRow('AS-20261126-0001', 'SO-20261126-0001', '深圳华芯电子', 'refund', 'quality_issue', 298.0, 'pending', 'high', $now - 3600),
            $this->demoRow('AS-20261126-0002', 'SO-20261126-0002', '东莞恒达元件', 'return', 'damaged', 544.0, 'reviewing', 'normal', $now - 7200),
            $this->demoRow('AS-20261125-0003', 'SO-20261125-0003', '苏州精密制造', 'exchange', 'wrong_item', 1560.0, 'approved', 'urgent', $now - 86400),
            $this->demoRow('AS-20261124-0004', 'SO-20261124-0004', '佛山陶瓷科技', 'repair', 'quality_issue', 89.0, 'refunded', 'normal', $now - 172800),
        ];
        $items = [];
        foreach ($rows as $row) {
            $status = (string) ($filters['status'] ?? '');
            if ($status !== '' && $status !== 'all' && $row['status'] !== $status) {
                continue;
            }
            $items[] = $this->decorate($row);
        }
        $summary = self::summaryFromRows($rows);
        return [
            'items' => array_slice($items, 0, max(1, min(100, $limit))),
            'count' => count($items),
            'next_cursor' => null,
            'has_more' => false,
            'limit' => $limit,
            'cursor_applied' => false,
            'summary' => $summary,
            'kpis' => self::kpis($summary),
            'source' => 'demo',
            'notice' => '演示数据：数据库未配置，展示样例售后工单',
            'generated_at' => date('c'),
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function decorate(array $row): array
    {
        $status = (string) ($row['status'] ?? 'pending');
        $type = (string) ($row['type'] ?? 'refund');
        $actions = self::availableActions($row);
        $row['status_label'] = self::label($status);
        $row['type_label'] = self::TYPE_LABELS[$type] ?? $type;
        $row['priority_label'] = self::PRIORITY_LABELS[(string) ($row['priority'] ?? 'normal')] ?? (string) ($row['priority'] ?? '');
        $row['reason_label'] = self::REASON_LABELS[(string) ($row['reason_code'] ?? 'other')] ?? (string) ($row['reason_code'] ?? '');
        $row['amount_display'] = '¥' . number_format((float) ($row['amount'] ?? 0), 2);
        $row['refunded_display'] = '¥' . number_format((float) ($row['refund_amount'] ?? 0), 2);
        $row['detail_url'] = '/buyer/after-sales?case_no=' . rawurlencode((string) ($row['case_no'] ?? ''));
        $row['available_actions'] = [];
        foreach ($actions as $action => $meta) {
            $row['available_actions'][$action] = $meta;
        }
        return $row;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,array{target:string,event:string,label:string,stamp:string}>
     */
    public static function availableActions(array $row): array
    {
        $status = (string) ($row['status'] ?? '');
        $out = [];
        $allowed = self::TRANSITIONS[$status] ?? [];
        foreach (self::ACTIONS as $action => $meta) {
            if (in_array($meta['target'], $allowed, true)) {
                $out[$action] = $meta;
            }
        }
        return $out;
    }

    public static function label(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? $status;
    }

    /** @return array<string,string> */
    public static function statusLabels(): array
    {
        return self::STATUS_LABELS;
    }

    /** @return array<string,string> */
    public static function typeLabels(): array
    {
        return self::TYPE_LABELS;
    }

    /** @return array<string,string> */
    public static function priorityLabels(): array
    {
        return self::PRIORITY_LABELS;
    }

    /** @return array<string,string> */
    public static function reasonLabels(): array
    {
        return self::REASON_LABELS;
    }

    /** @return array<string,array<int,string>> */
    public static function transitions(): array
    {
        return self::TRANSITIONS;
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '创建以 case_no / dedupe_key 幂等：重复创建返回既有工单，不产生重复行',
            '状态机 pending → reviewing → approved → refunded → closed，rejected/cancelled 也可关闭',
            '退款金额必须大于 0 且不超过申请金额；非法金额 422',
            '受理/审核/退款/关闭写 reviewed_at/approved_at/rejected_at/refunded_at/closed_at 并追加幂等事件',
            '列表 keyset 游标 + status/type/priority/order_no/seller_code/关键词过滤，limit 1–100',
            '外部通知一律 dry-run；不删除售后工单与事件，保留策略 5 年',
        ];
    }

    /** @return array<string,int> */
    public static function errorCodes(): array
    {
        return self::ERROR_CODES;
    }

    /**
     * @param array<string,mixed> $summary
     * @return array<int,array{key:string,label:string,value:string,hint:string}>
     */
    public static function kpis(array $summary): array
    {
        $byStatus = (array) ($summary['by_status'] ?? []);
        return [
            ['key' => 'total', 'label' => '售后工单', 'value' => number_format((int) ($summary['total'] ?? 0)), 'hint' => '全部状态'],
            ['key' => 'pending', 'label' => '待受理', 'value' => number_format((int) ($byStatus['pending'] ?? 0)), 'hint' => '待处理'],
            ['key' => 'amount', 'label' => '申请金额', 'value' => '¥' . number_format((float) ($summary['amount_total'] ?? 0), 2), 'hint' => '含处理中'],
            ['key' => 'refunded', 'label' => '已退款', 'value' => '¥' . number_format((float) ($summary['refunded_total'] ?? 0), 2), 'hint' => '退款口径'],
            ['key' => 'open', 'label' => '未结金额', 'value' => '¥' . number_format((float) ($summary['open_total'] ?? 0), 2), 'hint' => '待受理/处理中/已通过'],
        ];
    }

    /** @return array<string,int> */
    public static function statusBreakdown(array $summary): array
    {
        $byStatus = (array) ($summary['by_status'] ?? []);
        $out = [];
        foreach (self::STATUSES as $status) {
            $out[$status] = (int) ($byStatus[$status] ?? 0);
        }
        return $out;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<string,mixed>
     */
    private static function summaryFromRows(array $rows): array
    {
        $byStatus = array_fill_keys(self::STATUSES, 0);
        $byType = array_fill_keys(self::TYPES, 0);
        $amountTotal = 0.0;
        $refundedTotal = 0.0;
        $openTotal = 0.0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $status = (string) ($row['status'] ?? '');
            $type = (string) ($row['type'] ?? '');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status]++;
            }
            if (array_key_exists($type, $byType)) {
                $byType[$type]++;
            }
            $amountTotal += (float) ($row['amount'] ?? 0);
            $refundedTotal += (float) ($row['refund_amount'] ?? 0);
            if (in_array($status, ['pending', 'reviewing', 'approved'], true)) {
                $openTotal += (float) ($row['amount'] ?? 0);
            }
        }
        return [
            'total' => count($rows),
            'by_status' => $byStatus,
            'by_type' => $byType,
            'amount_total' => round($amountTotal, 2),
            'refunded_total' => round($refundedTotal, 2),
            'open_total' => round($openTotal, 2),
        ];
    }

    private function appendEvent(string $caseNo, string $type, string $from, string $to, string $message, string $actor, ?string $dedupeKey = null): array
    {
        if ($this->repository === null) {
            return ['created' => false, 'duplicate' => false, 'row' => []];
        }
        try {
            return $this->repository->appendEvent([
                'case_no' => $caseNo,
                'event_type' => $type,
                'from_status' => $from,
                'to_status' => $to,
                'message' => $message,
                'actor' => $actor,
                'dedupe_key' => $dedupeKey,
            ]);
        } catch (Throwable) {
            return ['created' => false, 'duplicate' => false, 'row' => []];
        }
    }

    /** @return array<string,mixed> */
    private function findOrFail(string $caseNo): array
    {
        $normalized = strtoupper(trim($caseNo));
        if ($normalized === '') {
            throw ProcurementException::invalid('售后工单编号不能为空');
        }
        try {
            $row = $this->repository?->findCase($normalized);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('售后工单读取失败');
        }
        if ($row === null) {
            throw ProcurementException::notFound('售后工单不存在：' . $normalized);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function demoRow(string $caseNo, string $orderNo, string $sellerName, string $type, string $reasonCode, float $amount, string $status, string $priority, int $createdTs): array
    {
        $stamps = [
            'reviewed_at' => in_array($status, ['reviewing', 'approved', 'rejected', 'refunded', 'closed'], true) ? date('Y-m-d H:i:s', $createdTs + 600) : null,
            'approved_at' => in_array($status, ['approved', 'refunded'], true) ? date('Y-m-d H:i:s', $createdTs + 1200) : null,
            'rejected_at' => $status === 'rejected' ? date('Y-m-d H:i:s', $createdTs + 1200) : null,
            'refunded_at' => $status === 'refunded' ? date('Y-m-d H:i:s', $createdTs + 1800) : null,
            'closed_at' => $status === 'closed' ? date('Y-m-d H:i:s', $createdTs + 2400) : null,
            'cancelled_at' => $status === 'cancelled' ? date('Y-m-d H:i:s', $createdTs + 600) : null,
        ];
        return [
            'id' => abs(crc32($caseNo)) % 100000,
            'case_no' => $caseNo,
            'order_no' => $orderNo,
            'buyer_id' => 7,
            'seller_code' => 'S' . (abs(crc32($sellerName)) % 9 + 1),
            'seller_name' => $sellerName,
            'type' => $type,
            'reason_code' => $reasonCode,
            'reason' => '演示售后：' . (self::REASON_LABELS[$reasonCode] ?? $reasonCode),
            'status' => $status,
            'priority' => $priority,
            'qty' => 2,
            'amount' => $amount,
            'refund_amount' => $status === 'refunded' ? $amount : 0.0,
            'currency' => 'CNY',
            'dedupe_key' => null,
            'version' => 2,
            'created_at' => date('Y-m-d H:i:s', $createdTs),
            'updated_at' => date('Y-m-d H:i:s', $createdTs + 3600),
        ] + $stamps;
    }

    /** @param array<string,mixed> $data @return array{ok:bool,data:array<string,mixed>,error:null} */
    private static function success(array $data): array
    {
        return ['ok' => true, 'data' => $data, 'error' => null];
    }

    /** @return array{ok:bool,data:null,error:array<string,mixed>} */
    private static function failure(ProcurementException $e): array
    {
        return ['ok' => false, 'data' => null, 'error' => ['code' => $e->errorCode, 'message' => $e->getMessage(), 'status' => $e->status]];
    }
}

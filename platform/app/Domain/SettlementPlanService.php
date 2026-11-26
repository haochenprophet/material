<?php
declare(strict_types=1);

/**
 * 结算分账领域服务（M05 结算分账）：结算计划 → 提交复核 → 复核通过 → 放款，或取消。
 *
 * - 金额口径：seller_net = gross − commission − qc − logistics − refund（仓储再次校验净额非负）；
 * - 状态机由 TRANSITIONS 声明，非法流转抛 ProcurementException::conflict（409）；
 * - 创建以 plan_no / dedupe_key 幂等；列表/详情/事件/汇总走 PdoSettlementPlanRepository；
 * - 不删除数据：取消只改状态并追加事件；仓储异常不会带 SQL 泄漏。
 */
final class SettlementPlanService
{
    public const STATUSES = ['draft', 'pending_review', 'approved', 'released', 'cancelled'];
    public const STATUS_LABELS = [
        'draft' => '草稿',
        'pending_review' => '待复核',
        'approved' => '已复核',
        'released' => '已放款',
        'cancelled' => '已取消',
    ];
    public const EVENT_TYPES = ['created', 'submitted', 'approved', 'released', 'cancelled'];
    public const ACTIONS = [
        'submit' => ['target' => 'pending_review', 'event' => 'submitted', 'label' => '提交复核', 'stamp' => 'submitted'],
        'approve' => ['target' => 'approved', 'event' => 'approved', 'label' => '复核通过', 'stamp' => 'approved'],
        'release' => ['target' => 'released', 'event' => 'released', 'label' => '确认放款', 'stamp' => 'released'],
        'cancel' => ['target' => 'cancelled', 'event' => 'cancelled', 'label' => '取消结算', 'stamp' => 'cancelled'],
    ];
    public const TRANSITIONS = [
        'draft' => ['pending_review', 'cancelled'],
        'pending_review' => ['approved', 'cancelled'],
        'approved' => ['released'],
        'released' => [],
        'cancelled' => [],
    ];
    public const ERROR_CODES = [
        'invalid_request' => 422,
        'procurement_not_found' => 404,
        'procurement_conflict' => 409,
        'procurement_unavailable' => 503,
    ];
    public const DEFAULT_COMMISSION_RATE = 0.05;
    public const FILTERS = ['all', 'draft', 'pending_review', 'approved', 'released', 'cancelled'];
    public const PAGE_SIZE = 20;

    public function __construct(private readonly ?PdoSettlementPlanRepository $repository = null)
    {
    }

    /**
     * 创建结算计划（plan_no / dedupe_key 幂等）。
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function create(array $input): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('结算仓储不可用');
        }
        $dedupe = trim((string) ($input['dedupe_key'] ?? ''));
        $planNo = strtoupper(trim((string) ($input['plan_no'] ?? '')));
        if ($planNo === '') {
            $seed = $dedupe !== '' ? $dedupe : ((string) ($input['order_no'] ?? '') . '|' . (string) ($input['gross_amount'] ?? ''));
            $planNo = 'STL-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', $seed), 0, 6));
        }
        $gross = (float) ($input['gross_amount'] ?? 0);
        $commission = isset($input['commission_amount'])
            ? (float) $input['commission_amount']
            : round($gross * self::DEFAULT_COMMISSION_RATE, 2);
        $payload = [
            'plan_no' => $planNo,
            'order_no' => (string) ($input['order_no'] ?? ''),
            'seller_code' => (string) ($input['seller_code'] ?? ''),
            'seller_name' => (string) ($input['seller_name'] ?? ''),
            'gross_amount' => $input['gross_amount'] ?? 0,
            'commission_amount' => $commission,
            'qc_amount' => $input['qc_amount'] ?? 0,
            'logistics_amount' => $input['logistics_amount'] ?? 0,
            'refund_amount' => $input['refund_amount'] ?? 0,
            'currency' => (string) ($input['currency'] ?? 'CNY'),
            'status' => 'draft',
            'cycle' => (string) ($input['cycle'] ?? 'T+1'),
            'dedupe_key' => $dedupe !== '' ? $dedupe : null,
        ];
        try {
            $result = $this->repository->createPlan($payload);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('结算计划写入失败');
        }
        $event = $result['created']
            ? $this->appendEvent($result['plan_no'], 'created', '', 'draft', '结算计划已创建', (string) ($input['actor'] ?? 'system'))
            : null;
        return [
            'created' => $result['created'],
            'duplicate' => $result['duplicate'],
            'plan' => $this->decorate($result['row']),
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
            return self::failure(ProcurementException::unavailable('结算计划创建失败'));
        }
    }

    /**
     * 状态流转：submit / approve / release / cancel。
     *
     * @return array<string,mixed>
     */
    public function transition(string $planNo, string $action, string $actor = 'system'): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('结算仓储不可用');
        }
        $action = strtolower(trim($action));
        if (!isset(self::ACTIONS[$action])) {
            throw ProcurementException::invalid('未知操作：' . $action);
        }
        $current = $this->findOrFail($planNo);
        $target = self::ACTIONS[$action]['target'];
        $from = (string) $current['status'];
        $allowed = self::TRANSITIONS[$from] ?? [];
        if (!in_array($target, $allowed, true)) {
            throw ProcurementException::conflict('状态 ' . self::label($from) . ' 不允许执行「' . self::ACTIONS[$action]['label'] . '」');
        }
        try {
            $updated = $this->repository->updateStatus($planNo, [
                'from_status' => $from,
                'to_status' => $target,
                'stamp' => self::ACTIONS[$action]['stamp'],
            ]);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (ProcurementException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw str_contains($e->getMessage(), '冲突')
                ? ProcurementException::conflict($e->getMessage())
                : ProcurementException::unavailable('结算状态更新失败');
        }
        $event = $this->appendEvent(
            $planNo,
            self::ACTIONS[$action]['event'],
            $from,
            $target,
            self::ACTIONS[$action]['label'] . '：' . self::label($from) . ' → ' . self::label($target),
            $actor,
            $planNo . ':' . $target . ':' . (int) ($updated['version'] ?? 1)
        );
        return [
            'changed' => true,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $target,
            'plan' => $this->decorate($updated),
            'event' => $event,
            'available_actions' => self::availableActions($updated),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeTransition(string $planNo, string $action, string $actor = 'system'): array
    {
        try {
            return self::success($this->transition($planNo, $action, $actor));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('结算状态流转失败'));
        }
    }

    /**
     * 结算计划列表 + 汇总（游标分页，供 API/后续页面共用）。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function list(array $filters = [], ?string $cursor = null, int $limit = PdoSettlementPlanRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return $this->demoList($filters, $cursor, $limit);
        }
        try {
            $page = $this->repository->listPlans($filters, $cursor, $limit);
            $summary = $this->repository->summary();
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('结算列表不可用');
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
    public function safeList(array $filters = [], ?string $cursor = null, int $limit = PdoSettlementPlanRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->list($filters, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('结算列表不可用'));
        }
    }

    /**
     * 结算计划详情 + 事件时间线。
     *
     * @return array<string,mixed>
     */
    public function detail(string $planNo): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('结算仓储不可用');
        }
        $row = $this->findOrFail($planNo);
        try {
            $events = $this->repository->listEvents($row['plan_no'], null, 20);
        } catch (Throwable) {
            $events = ['items' => [], 'next_cursor' => null, 'limit' => 20];
        }
        return [
            'plan' => $this->decorate($row),
            'events' => $events['items'],
            'event_count' => count($events['items']),
            'next_cursor' => $events['next_cursor'],
            'available_actions' => self::availableActions($row),
            'source' => 'repository',
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeDetail(string $planNo): array
    {
        try {
            return self::success($this->detail($planNo));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('结算详情不可用'));
        }
    }

    /**
     * 结算事件时间线（游标分页）。
     *
     * @return array<string,mixed>
     */
    public function events(string $planNo, ?string $cursor = null, int $limit = PdoSettlementPlanRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return ['plan_no' => strtoupper(trim($planNo)), 'items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'limit' => $limit, 'source' => 'demo'];
        }
        $row = $this->findOrFail($planNo);
        try {
            $page = $this->repository->listEvents($row['plan_no'], $cursor, $limit);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('结算事件不可用');
        }
        return [
            'plan_no' => $row['plan_no'],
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
    public function safeEvents(string $planNo, ?string $cursor = null, int $limit = PdoSettlementPlanRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->events($planNo, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('结算事件不可用'));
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
            throw ProcurementException::unavailable('结算汇总不可用');
        }
        return ['summary' => $summary, 'kpis' => self::kpis($summary), 'source' => 'repository', 'generated_at' => date('c')];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeSummary(): array
    {
        try {
            return self::success($this->summary());
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('结算汇总不可用'));
        }
    }

    /**
     * 对账视图：按周期与状态聚合，供财务复核与页面使用。
     *
     * @return array<string,mixed>
     */
    public function reconciliation(): array
    {
        if ($this->repository === null) {
            $demo = $this->demoList([], null, 20);
            return [
                'by_cycle' => $demo['summary']['by_cycle'] ?? ['T+1' => 0, 'T+7' => 0, 'T+30' => 0],
                'by_status' => $demo['summary']['by_status'] ?? [],
                'gross_total' => (float) ($demo['summary']['gross_total'] ?? 0),
                'net_total' => (float) ($demo['summary']['net_total'] ?? 0),
                'released_total' => (float) ($demo['summary']['released_total'] ?? 0),
                'source' => 'demo',
                'generated_at' => date('c'),
            ];
        }
        try {
            $summary = $this->repository->summary();
        } catch (Throwable) {
            throw ProcurementException::unavailable('结算对账不可用');
        }
        return [
            'by_cycle' => (array) ($summary['by_cycle'] ?? []),
            'by_status' => self::statusBreakdown($summary),
            'gross_total' => (float) ($summary['gross_total'] ?? 0),
            'net_total' => (float) ($summary['net_total'] ?? 0),
            'released_total' => (float) ($summary['released_total'] ?? 0),
            'source' => 'repository',
            'generated_at' => date('c'),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeReconciliation(): array
    {
        try {
            return self::success($this->reconciliation());
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('结算对账不可用'));
        }
    }

    /**
     * 放款通知 dry-run：只返回待发送内容，不发起网络请求。
     *
     * @return array{dry_run:bool,sent:bool,channel:string,plan_no:string,event:string,template:string,notice:string}
     */
    public function notify(string $planNo, string $event): array
    {
        $planNo = strtoupper(trim($planNo));
        $event = strtolower(trim($event));
        return [
            'dry_run' => true,
            'sent' => false,
            'channel' => 'seller_portal',
            'plan_no' => $planNo,
            'event' => $event,
            'template' => 'settlement_' . ($event === '' ? 'status' : $event),
            'notice' => '放款通知为 dry-run：不向卖家或渠道发送任何真实请求',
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
            $this->demoRow('STL-20261126-0001', 'SO-20261126-0001', '深圳华芯电子', 728.85, 36.44, 298.0, 'released', 'T+1', $now - 3600),
            $this->demoRow('STL-20261126-0002', 'SO-20261126-0002', '东莞恒达元件', 5440.0, 272.0, 5168.0, 'pending_review', 'T+7', $now - 7200),
            $this->demoRow('STL-20261125-0003', 'SO-20261125-0003', '苏州精密制造', 34200.0, 1710.0, 32490.0, 'draft', 'T+30', $now - 86400),
        ];
        $items = [];
        foreach ($rows as $row) {
            if ($row === null) {
                continue;
            }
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
            'notice' => '演示数据：数据库未配置，展示样例结算计划',
            'generated_at' => date('c'),
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function decorate(array $row): array
    {
        $status = (string) ($row['status'] ?? 'draft');
        $actions = self::availableActions($row);
        $row['status_label'] = self::label($status);
        $row['gross_display'] = '¥' . number_format((float) ($row['gross_amount'] ?? 0), 2);
        $row['commission_display'] = '¥' . number_format((float) ($row['commission_amount'] ?? 0), 2);
        $row['net_display'] = '¥' . number_format((float) ($row['seller_net'] ?? 0), 2);
        $row['detail_url'] = '/finance/settlements?plan_no=' . rawurlencode((string) ($row['plan_no'] ?? ''));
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

    /** @return array<string,array<int,string>> */
    public static function transitions(): array
    {
        return self::TRANSITIONS;
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '创建以 plan_no / dedupe_key 幂等：重复创建返回既有计划，不产生重复行',
            '金额公式 seller_net = gross − commission − qc − logistics − refund，净额不得为负',
            '状态机 draft → pending_review → approved → released，取消为终态',
            '复核通过/放款写 approved_at/released_at 并追加 dedupe_key 幂等事件',
            '列表 keyset 游标 + status/cycle/order_no/seller_code/关键词过滤，limit 1–100',
            '不删除结算计划与事件；保留策略 10 年（财务审计），任何 DELETE 需人工确认',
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
            ['key' => 'total', 'label' => '结算单数', 'value' => number_format((int) ($summary['total'] ?? 0)), 'hint' => '全部状态'],
            ['key' => 'pending', 'label' => '待复核', 'value' => number_format((int) ($byStatus['pending_review'] ?? 0)), 'hint' => '等待财务'],
            ['key' => 'gross', 'label' => '结算总额', 'value' => '¥' . number_format((float) ($summary['gross_total'] ?? 0), 2), 'hint' => '含扣减前'],
            ['key' => 'net', 'label' => '卖家净额', 'value' => '¥' . number_format((float) ($summary['net_total'] ?? 0), 2), 'hint' => '扣减后'],
            ['key' => 'released', 'label' => '已放款', 'value' => '¥' . number_format((float) ($summary['released_total'] ?? 0), 2), 'hint' => '净额口径'],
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
        $byCycle = array_fill_keys(PdoSettlementPlanRepository::CYCLES, 0);
        $grossTotal = 0.0;
        $netTotal = 0.0;
        $releasedTotal = 0.0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $status = (string) ($row['status'] ?? '');
            $cycle = (string) ($row['cycle'] ?? '');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status]++;
            }
            if (array_key_exists($cycle, $byCycle)) {
                $byCycle[$cycle]++;
            }
            $grossTotal += (float) ($row['gross_amount'] ?? 0);
            $netTotal += (float) ($row['seller_net'] ?? 0);
            if ($status === 'released') {
                $releasedTotal += (float) ($row['seller_net'] ?? 0);
            }
        }
        return [
            'total' => count($rows),
            'by_status' => $byStatus,
            'by_cycle' => $byCycle,
            'gross_total' => round($grossTotal, 2),
            'net_total' => round($netTotal, 2),
            'released_total' => round($releasedTotal, 2),
        ];
    }

    private function appendEvent(string $planNo, string $type, string $from, string $to, string $message, string $actor, ?string $dedupeKey = null): array
    {
        if ($this->repository === null) {
            return ['created' => false, 'duplicate' => false, 'row' => []];
        }
        try {
            return $this->repository->appendEvent([
                'plan_no' => $planNo,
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
    private function findOrFail(string $planNo): array
    {
        $normalized = strtoupper(trim($planNo));
        if ($normalized === '') {
            throw ProcurementException::invalid('结算计划编号不能为空');
        }
        try {
            $row = $this->repository?->findPlan($normalized);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('结算计划读取失败');
        }
        if ($row === null) {
            throw ProcurementException::notFound('结算计划不存在：' . $normalized);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function demoRow(string $planNo, string $orderNo, string $sellerName, float $gross, float $commission, float $net, string $status, string $cycle, int $createdTs): array
    {
        $stamps = [
            'submitted_at' => in_array($status, ['pending_review', 'approved', 'released'], true) ? date('Y-m-d H:i:s', $createdTs + 600) : null,
            'approved_at' => in_array($status, ['approved', 'released'], true) ? date('Y-m-d H:i:s', $createdTs + 1200) : null,
            'released_at' => $status === 'released' ? date('Y-m-d H:i:s', $createdTs + 1800) : null,
            'cancelled_at' => $status === 'cancelled' ? date('Y-m-d H:i:s', $createdTs + 600) : null,
        ];
        return [
            'id' => abs(crc32($planNo)) % 100000,
            'plan_no' => $planNo,
            'order_no' => $orderNo,
            'seller_code' => 'S' . (abs(crc32($sellerName)) % 9 + 1),
            'seller_name' => $sellerName,
            'gross_amount' => $gross,
            'commission_amount' => $commission,
            'qc_amount' => 0.0,
            'logistics_amount' => 0.0,
            'refund_amount' => 0.0,
            'seller_net' => $net,
            'currency' => 'CNY',
            'status' => $status,
            'cycle' => $cycle,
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

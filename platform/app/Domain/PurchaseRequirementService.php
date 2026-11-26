<?php
declare(strict_types=1);

/**
 * 采购需求领域服务（M05 F01）：需求创建 → 提交 → 审批 → 寻源 → 授标 → 关闭/取消。
 *
 * 约束：
 * - 领域层不拼 SQL：所有持久化经 PdoPurchaseRequirementRepository，仓储/PDO 异常统一转
 *   ProcurementException（invalid_request 422 / procurement_not_found 404 /
 *   procurement_conflict 409 / procurement_unavailable 503），页面只处理 code/message；
 * - 状态流转由 TRANSITIONS 状态机校验，非法流转 409，未知状态 422；
 * - 每次流转都写幂等事件（req_no + 目标状态 + 版本），重复提交不产生第二次变更；
 * - 不删除任何需求数据（取消 = 状态变更），删除需人工确认。
 */
final class PurchaseRequirementService
{
    public const STATUSES = ['draft', 'submitted', 'approved', 'sourcing', 'awarded', 'closed', 'cancelled'];
    public const STATUS_LABELS = [
        'draft' => '草稿',
        'submitted' => '待审批',
        'approved' => '已批准',
        'sourcing' => '寻源中',
        'awarded' => '已授标',
        'closed' => '已关闭',
        'cancelled' => '已取消',
    ];
    public const EVENT_TYPES = ['created', 'submitted', 'approved', 'sourcing_started', 'awarded', 'closed', 'cancelled'];
    public const ACTIONS = [
        'submit' => ['label' => '提交审批', 'target' => 'submitted', 'event' => 'submitted'],
        'approve' => ['label' => '批准', 'target' => 'approved', 'event' => 'approved'],
        'start_sourcing' => ['label' => '开始寻源', 'target' => 'sourcing', 'event' => 'sourcing_started'],
        'award' => ['label' => '确认授标', 'target' => 'awarded', 'event' => 'awarded'],
        'close' => ['label' => '关闭需求', 'target' => 'closed', 'event' => 'closed'],
        'cancel' => ['label' => '取消需求', 'target' => 'cancelled', 'event' => 'cancelled'],
    ];

    /** 合法状态迁移（from => [to...]） */
    public const TRANSITIONS = [
        'draft' => ['submitted', 'cancelled'],
        'submitted' => ['approved', 'cancelled'],
        'approved' => ['sourcing', 'cancelled'],
        'sourcing' => ['awarded', 'cancelled'],
        'awarded' => ['closed', 'cancelled'],
        'closed' => [],
        'cancelled' => [],
    ];

    public const ERROR_CODES = [
        'invalid_request' => 422,
        'procurement_not_found' => 404,
        'procurement_conflict' => 409,
        'procurement_unavailable' => 503,
    ];

    public const EXPORT_COLUMNS = ['需求编号', '标题', '类目', '数量', '单位', '目标单价', '币种', '优先级', '状态', '截止日期'];

    public function __construct(private readonly ?PdoPurchaseRequirementRepository $repository = null)
    {
    }

    /**
     * 创建采购需求（req_no / dedupe_key 幂等）。
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function create(array $input): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('采购需求仓储不可用');
        }
        $dedupe = trim((string) ($input['dedupe_key'] ?? ''));
        $reqNo = strtoupper(trim((string) ($input['req_no'] ?? '')));
        if ($reqNo === '') {
            $seed = $dedupe !== '' ? $dedupe : ((string) ($input['title'] ?? '') . '|' . (string) ($input['qty'] ?? ''));
            $reqNo = 'PR-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', $seed), 0, 6));
        }
        $payload = [
            'req_no' => $reqNo,
            'buyer_id' => (int) ($input['buyer_id'] ?? 0),
            'title' => (string) ($input['title'] ?? ''),
            'category' => (string) ($input['category'] ?? ''),
            'qty' => $input['qty'] ?? 0,
            'unit' => (string) ($input['unit'] ?? '件'),
            'target_price' => $input['target_price'] ?? 0,
            'currency' => (string) ($input['currency'] ?? 'CNY'),
            'priority' => (string) ($input['priority'] ?? 'normal'),
            'status' => 'draft',
            'deadline' => $input['deadline'] ?? null,
            'need_date' => $input['need_date'] ?? null,
            'owner' => (string) ($input['owner'] ?? ''),
            'note' => (string) ($input['note'] ?? ''),
            'dedupe_key' => $dedupe !== '' ? $dedupe : null,
        ];
        try {
            $result = $this->repository->createRequirement($payload);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('采购需求写入失败');
        }
        if ($result['created']) {
            $event = $this->appendEvent($result['req_no'], 'created', '', 'draft', '需求已创建', (string) ($input['actor'] ?? 'system'));
        } else {
            $event = null;
        }
        return [
            'created' => $result['created'],
            'duplicate' => $result['duplicate'],
            'requirement' => $result['row'],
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
            return self::failure(ProcurementException::unavailable('采购需求创建失败'));
        }
    }

    /**
     * 状态流转：submit / approve / start_sourcing / award / close / cancel。
     *
     * @return array<string,mixed>
     */
    public function transition(string $reqNo, string $action, string $actor = 'system'): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('采购需求仓储不可用');
        }
        $action = strtolower(trim($action));
        if (!isset(self::ACTIONS[$action])) {
            throw ProcurementException::invalid('未知操作：' . $action);
        }
        $current = $this->findOrFail($reqNo);
        $target = self::ACTIONS[$action]['target'];
        $from = (string) $current['status'];
        $allowed = self::TRANSITIONS[$from] ?? [];
        if (!in_array($target, $allowed, true)) {
            throw ProcurementException::conflict('状态 ' . self::label($from) . ' 不允许执行「' . self::ACTIONS[$action]['label'] . '」');
        }
        $flags = [
            'from_status' => $from,
            'to_status' => $target,
            'submitted' => $target === 'submitted',
            'decided' => in_array($target, ['approved', 'cancelled'], true),
            'closed' => in_array($target, ['closed', 'cancelled'], true),
        ];
        try {
            $updated = $this->repository->updateStatus($reqNo, $flags);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (ProcurementException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw str_contains($e->getMessage(), '冲突')
                ? ProcurementException::conflict($e->getMessage())
                : ProcurementException::unavailable('采购需求状态更新失败');
        }
        $event = $this->appendEvent(
            $reqNo,
            self::ACTIONS[$action]['event'],
            $from,
            $target,
            self::ACTIONS[$action]['label'] . '：' . self::label($from) . ' → ' . self::label($target),
            $actor,
            $reqNo . ':' . $target . ':' . (int) ($updated['version'] ?? 1)
        );
        return [
            'changed' => true,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $target,
            'requirement' => $updated,
            'event' => $event,
            'available_actions' => self::availableActions($updated),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeTransition(string $reqNo, string $action, string $actor = 'system'): array
    {
        try {
            return self::success($this->transition($reqNo, $action, $actor));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('采购需求状态流转失败'));
        }
    }

    /**
     * 需求列表 + 汇总（游标分页，供页面/API 共用）。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function list(array $filters = [], ?string $cursor = null, int $limit = PdoPurchaseRequirementRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return $this->demoList($filters, $cursor, $limit);
        }
        try {
            $page = $this->repository->listRequirements($filters, $cursor, $limit);
            $summary = $this->repository->summary($filters);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('采购需求列表不可用');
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
    public function safeList(array $filters = [], ?string $cursor = null, int $limit = PdoPurchaseRequirementRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->list($filters, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('采购需求列表不可用'));
        }
    }

    /**
     * 需求详情 + 事件时间线。
     *
     * @return array<string,mixed>
     */
    public function detail(string $reqNo): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('采购需求仓储不可用');
        }
        $row = $this->findOrFail($reqNo);
        try {
            $events = $this->repository->listEvents($row['req_no'], null, 20);
        } catch (Throwable) {
            $events = ['items' => [], 'next_cursor' => null, 'limit' => 20];
        }
        return [
            'requirement' => $this->decorate($row),
            'events' => $events['items'],
            'event_count' => count($events['items']),
            'next_cursor' => $events['next_cursor'],
            'available_actions' => self::availableActions($row),
            'source' => 'repository',
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeDetail(string $reqNo): array
    {
        try {
            return self::success($this->detail($reqNo));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('采购需求详情不可用'));
        }
    }

    /**
     * 需求事件时间线（游标分页，供审计/API 使用）。
     *
     * @return array<string,mixed>
     */
    public function events(string $reqNo, ?string $cursor = null, int $limit = PdoPurchaseRequirementRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return ['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'limit' => $limit, 'source' => 'demo'];
        }
        $row = $this->findOrFail($reqNo);
        try {
            $page = $this->repository->listEvents($row['req_no'], $cursor, $limit);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('采购需求事件不可用');
        }
        return [
            'req_no' => $row['req_no'],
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
    public function safeEvents(string $reqNo, ?string $cursor = null, int $limit = PdoPurchaseRequirementRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->events($reqNo, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('采购需求事件不可用'));
        }
    }

    /** @return array<string,mixed> */
    public function summary(array $filters = []): array
    {
        if ($this->repository === null) {
            $demo = $this->demoList($filters, null, 20);
            return ['summary' => $demo['summary'], 'kpis' => $demo['kpis'], 'source' => 'demo', 'generated_at' => date('c')];
        }
        try {
            $summary = $this->repository->summary($filters);
        } catch (Throwable) {
            throw ProcurementException::unavailable('采购需求汇总不可用');
        }
        return [
            'summary' => $summary,
            'kpis' => self::kpis($summary),
            'status_breakdown' => self::statusBreakdown($summary),
            'source' => 'repository',
            'generated_at' => date('c'),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeSummary(array $filters = []): array
    {
        try {
            return self::success($this->summary($filters));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('采购需求汇总不可用'));
        }
    }

    /** @return array<string,mixed> */
    public function dashboard(array $filters = [], ?string $cursor = null, int $limit = 20): array
    {
        if ($this->repository === null) {
            return $this->demoList($filters, $cursor, $limit);
        }
        $list = $this->list($filters, $cursor, $limit);
        $list['status_breakdown'] = self::statusBreakdown($list['summary']);
        return $list;
    }

    /** 无数据库/演示数据：结构完整，便于页面与交互验收。 */
    public function demoList(array $filters = [], ?string $cursor = null, int $limit = 20): array
    {
        $now = time();
        $rows = [
            $this->demoRow('PR-20261126-0001', '0603 电阻 100kΩ ±1%', '被动元件', 50000, '个', 0.012, 'high', 'sourcing', date('Y-m-d', $now + 86400 * 5), '王工', 3),
            $this->demoRow('PR-20261126-0002', 'TE 连接器 5-1734248-1', '连接器', 800, '个', 6.8, 'urgent', 'submitted', date('Y-m-d', $now + 86400 * 2), '李工', 2),
            $this->demoRow('PR-20261125-0003', '铝板 6061-T6 2mm', '结构件', 1200, 'kg', 28.5, 'normal', 'approved', date('Y-m-d', $now + 86400 * 9), '赵工', 2),
            $this->demoRow('PR-20261124-0004', 'TVS 二极管 SMAJ5.0A', '分立器件', 20000, '个', 0.32, 'low', 'draft', date('Y-m-d', $now - 86400), '周工', 1),
            $this->demoRow('PR-20261120-0005', 'STM32G071CBT6', '芯片', 3000, '个', 12.4, 'high', 'awarded', date('Y-m-d', $now + 86400 * 14), '孙工', 4),
        ];
        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($status !== '' && in_array($status, self::STATUSES, true)) {
            $rows = array_values(array_filter($rows, static fn (array $r): bool => $r['status'] === $status));
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $rows = array_values(array_filter($rows, static fn (array $r): bool => str_contains($r['title'], $q) || str_contains($r['req_no'], $q)));
        }
        $limit = max(1, min(PdoPurchaseRequirementRepository::MAX_LIMIT, $limit));
        $slice = array_slice($rows, 0, $limit);
        $summary = ['total' => count($rows), 'by_status' => array_fill_keys(self::STATUSES, 0), 'by_priority' => array_fill_keys(PdoPurchaseRequirementRepository::PRIORITIES, 0), 'qty_total' => 0.0, 'budget_total' => 0.0, 'overdue' => 0];
        $today = date('Y-m-d');
        foreach ($rows as $row) {
            $summary['by_status'][$row['status']]++;
            $summary['by_priority'][$row['priority']]++;
            $summary['qty_total'] += $row['qty'];
            $summary['budget_total'] += $row['budget_amount'];
            if (!in_array($row['status'], ['closed', 'cancelled'], true) && $row['deadline'] !== '' && $row['deadline'] < $today) {
                $summary['overdue']++;
            }
        }
        $summary['qty_total'] = round($summary['qty_total'], 4);
        $summary['budget_total'] = round($summary['budget_total'], 2);
        $items = array_map(fn (array $row): array => $this->decorate($row), $slice);
        return [
            'items' => $items,
            'count' => count($items),
            'next_cursor' => null,
            'has_more' => false,
            'limit' => $limit,
            'cursor_applied' => false,
            'summary' => $summary,
            'kpis' => self::kpis($summary),
            'status_breakdown' => self::statusBreakdown($summary),
            'source' => 'demo',
            'notice' => '演示数据：数据库未配置，展示样例需求',
            'generated_at' => date('c'),
        ];
    }

    /** @param array<string,mixed> $row @return array<string,int> */
    public static function availableActions(array $row): array
    {
        $from = (string) ($row['status'] ?? 'draft');
        $out = [];
        foreach (self::ACTIONS as $action => $meta) {
            if (in_array($meta['target'], self::TRANSITIONS[$from] ?? [], true)) {
                $out[$action] = $meta['label'];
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

    /** @return array<int,array{from:string,to:string}> */
    public static function transitions(): array
    {
        $out = [];
        foreach (self::TRANSITIONS as $from => $targets) {
            foreach ($targets as $to) {
                $out[] = ['from' => $from, 'to' => $to];
            }
        }
        return $out;
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '需求编号 PR-YYYYMMDD-XXXX 全局唯一；dedupe_key 幂等，重复创建返回 200 同一单',
            '状态机：draft → submitted → approved → sourcing → awarded → closed；任意非终态可 cancelled',
            '非法流转返回 409 procurement_conflict，缺少/非法字段返回 422 invalid_request',
            '列表使用 keyset 游标（禁止 LIMIT OFFSET），limit 1–100，支持 status/priority/buyer_id/q',
            '领域层不拼 SQL、不泄漏 SQL；仓储异常统一转 procurement_unavailable 503',
            '不删除任何需求行：取消 = 状态变更，删除需人工确认（docs/DATABASE-DELETE-POLICY.md）',
        ];
    }

    /** @return array<string,int> */
    public static function errorCodes(): array
    {
        return self::ERROR_CODES;
    }

    /**
     * KPI：总数 / 待处理 / 逾期 / 预算合计。
     *
     * @param array<string,mixed> $summary
     * @return array<int,array{key:string,label:string,value:string,hint:string}>
     */
    public static function kpis(array $summary): array
    {
        $byStatus = (array) ($summary['by_status'] ?? []);
        $pending = (int) ($byStatus['draft'] ?? 0) + (int) ($byStatus['submitted'] ?? 0) + (int) ($byStatus['approved'] ?? 0);
        return [
            ['key' => 'total', 'label' => '需求总数', 'value' => number_format((int) ($summary['total'] ?? 0)), 'hint' => '全部状态'],
            ['key' => 'pending', 'label' => '待处理', 'value' => number_format($pending), 'hint' => '草稿/待审批/已批准'],
            ['key' => 'overdue', 'label' => '逾期未关', 'value' => number_format((int) ($summary['overdue'] ?? 0)), 'hint' => '截止日已过仍开启'],
            ['key' => 'budget', 'label' => '预算合计', 'value' => '¥' . number_format((float) ($summary['budget_total'] ?? 0), 2), 'hint' => '数量 × 目标单价'],
        ];
    }

    /**
     * @param array<string,mixed> $summary
     * @return array<int,array{status:string,label:string,count:int}>
     */
    public static function statusBreakdown(array $summary): array
    {
        $byStatus = (array) ($summary['by_status'] ?? []);
        $out = [];
        foreach (self::STATUSES as $status) {
            $out[] = ['status' => $status, 'label' => self::label($status), 'count' => (int) ($byStatus[$status] ?? 0)];
        }
        return $out;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function decorate(array $row): array
    {
        $row['status_label'] = self::label((string) $row['status']);
        $row['priority_label'] = match ((string) $row['priority']) {
            'urgent' => '紧急',
            'high' => '高',
            'low' => '低',
            default => '普通',
        };
        $row['available_actions'] = self::availableActions($row);
        $row['detail_url'] = '/buyer/requirements?req_no=' . rawurlencode((string) $row['req_no']);
        $row['budget_display'] = '¥' . number_format((float) ($row['budget_amount'] ?? 0), 2);
        $row['qty_display'] = rtrim(rtrim(number_format((float) $row['qty'], 4, '.', ''), '0'), '.');
        $row['deadline_display'] = (string) ($row['deadline'] !== '' ? $row['deadline'] : '—');
        $row['overdue'] = !in_array((string) $row['status'], ['closed', 'cancelled'], true)
            && (string) $row['deadline'] !== ''
            && (string) $row['deadline'] < date('Y-m-d');
        return $row;
    }

    /** @return array<string,mixed> */
    private function findOrFail(string $reqNo): array
    {
        try {
            $row = $this->repository?->findRequirement($reqNo);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('采购需求读取失败');
        }
        if ($row === null) {
            throw ProcurementException::notFound('采购需求不存在：' . strtoupper(trim($reqNo)));
        }
        return $row;
    }

    /** @return array{id:int,created:bool,duplicate:bool,row:array<string,mixed>} */
    private function appendEvent(string $reqNo, string $type, string $from, string $to, string $message, string $actor, ?string $dedupeKey = null): array
    {
        if ($this->repository === null) {
            return ['id' => 0, 'created' => false, 'duplicate' => false, 'row' => []];
        }
        try {
            return $this->repository->appendEvent([
                'req_no' => $reqNo,
                'event_type' => $type,
                'from_status' => $from,
                'to_status' => $to,
                'message' => $message,
                'actor' => $actor,
                'dedupe_key' => $dedupeKey,
            ]);
        } catch (Throwable) {
            // 事件写入失败不影响主状态流转，但需要留下可见提示
            return ['id' => 0, 'created' => false, 'duplicate' => false, 'row' => ['message' => '事件写入失败']];
        }
    }

    /** @return array<string,mixed> */
    private function demoRow(string $reqNo, string $title, string $category, float $qty, string $unit, float $targetPrice, string $priority, string $status, string $deadline, string $owner, int $version): array
    {
        $created = date('Y-m-d H:i:s', time() - (int) ($version * 3600));
        return [
            'id' => $version,
            'req_no' => $reqNo,
            'buyer_id' => 1,
            'title' => $title,
            'category' => $category,
            'qty' => $qty,
            'unit' => $unit,
            'target_price' => $targetPrice,
            'budget_amount' => round($qty * $targetPrice, 2),
            'currency' => 'CNY',
            'priority' => $priority,
            'status' => $status,
            'deadline' => $deadline,
            'need_date' => $deadline,
            'owner' => $owner,
            'note' => '',
            'dedupe_key' => null,
            'version' => $version,
            'created_at' => $created,
            'updated_at' => $created,
            'submitted_at' => $status === 'draft' ? null : $created,
            'decided_at' => null,
            'closed_at' => null,
        ];
    }

    /** @param array<string,mixed> $data @return array{ok:bool,data:array<string,mixed>,error:null} */
    private static function success(array $data): array
    {
        return ['ok' => true, 'data' => $data, 'error' => null];
    }

    /** @return array{ok:bool,data:null,error:array<string,mixed>} */
    private static function failure(ProcurementException $e): array
    {
        return [
            'ok' => false,
            'data' => null,
            'error' => ['code' => $e->errorCode, 'message' => $e->getMessage(), 'status' => $e->status],
        ];
    }
}

<?php
declare(strict_types=1);

/**
 * 信用与账期领域服务（M05 信用与账期）：开户 → 提额/调额 → 冻结/解冻 → 逾期 → 还款 → 关闭。
 *
 * - 额度口径：available = credit_limit − used_amount；额度低于已用额度直接 422；
 * - 状态机由 TRANSITIONS 声明，非法流转抛 ProcurementException::conflict（409）；
 * - 开户以 account_no / dedupe_key 幂等；列表/详情/事件/汇总/账龄走 PdoCreditAccountRepository；
 * - 不删除数据：关闭只改状态并追加事件；仓储异常不会带 SQL 泄漏。
 */
final class CreditAccountService
{
    public const STATUSES = ['active', 'overdue', 'frozen', 'closed'];
    public const STATUS_LABELS = [
        'active' => '正常',
        'overdue' => '逾期',
        'frozen' => '冻结',
        'closed' => '已关闭',
    ];
    public const RISK_LEVELS = ['low', 'medium', 'high'];
    public const RISK_LABELS = ['low' => '低风险', 'medium' => '中风险', 'high' => '高风险'];
    public const EVENT_TYPES = ['opened', 'adjusted', 'frozen', 'unfrozen', 'overdue', 'repaid', 'closed'];
    public const ACTIONS = [
        'freeze' => ['target' => 'frozen', 'event' => 'frozen', 'label' => '冻结账户', 'stamp' => 'frozen'],
        'unfreeze' => ['target' => 'active', 'event' => 'unfrozen', 'label' => '解除冻结', 'stamp' => 'opened'],
        'mark_overdue' => ['target' => 'overdue', 'event' => 'overdue', 'label' => '标记逾期', 'stamp' => 'overdue'],
        'repay' => ['target' => 'active', 'event' => 'repaid', 'label' => '登记还款', 'stamp' => 'last_repay'],
        'close' => ['target' => 'closed', 'event' => 'closed', 'label' => '关闭账户', 'stamp' => 'closed'],
    ];
    public const TRANSITIONS = [
        'active' => ['overdue', 'frozen', 'closed'],
        'overdue' => ['active', 'frozen', 'closed'],
        'frozen' => ['active', 'closed'],
        'closed' => [],
    ];
    public const ERROR_CODES = [
        'invalid_request' => 422,
        'procurement_not_found' => 404,
        'procurement_conflict' => 409,
        'procurement_unavailable' => 503,
    ];
    public const FILTERS = ['all', 'active', 'overdue', 'frozen', 'closed'];
    public const PAGE_SIZE = 20;

    public function __construct(private readonly ?PdoCreditAccountRepository $repository = null)
    {
    }

    /**
     * 开户（account_no / dedupe_key 幂等）。
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function open(array $input): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('信用仓储不可用');
        }
        $dedupe = trim((string) ($input['dedupe_key'] ?? ''));
        $accountNo = strtoupper(trim((string) ($input['account_no'] ?? '')));
        if ($accountNo === '') {
            $seed = $dedupe !== '' ? $dedupe : ((string) ($input['buyer_id'] ?? '') . '|' . (string) ($input['credit_limit'] ?? ''));
            $accountNo = 'CR-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', $seed), 0, 6));
        }
        $payload = [
            'account_no' => $accountNo,
            'buyer_id' => (int) ($input['buyer_id'] ?? 0),
            'buyer_name' => (string) ($input['buyer_name'] ?? ''),
            'org_name' => (string) ($input['org_name'] ?? ''),
            'credit_limit' => $input['credit_limit'] ?? 0,
            'used_amount' => $input['used_amount'] ?? 0,
            'due_days' => $input['due_days'] ?? 30,
            'risk_level' => (string) ($input['risk_level'] ?? 'low'),
            'score' => $input['score'] ?? 600,
            'currency' => (string) ($input['currency'] ?? 'CNY'),
            'status' => 'active',
            'dedupe_key' => $dedupe !== '' ? $dedupe : null,
        ];
        try {
            $result = $this->repository->openAccount($payload);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('信用账户写入失败');
        }
        $event = $result['created']
            ? $this->appendEvent($result['account_no'], 'opened', 0.0, '', 'active', '信用账户已开通', (string) ($input['actor'] ?? 'system'))
            : null;
        return [
            'created' => $result['created'],
            'duplicate' => $result['duplicate'],
            'account' => $this->decorate($result['row']),
            'event' => $event,
            'available_actions' => self::availableActions($result['row']),
        ];
    }

    /** @param array<string,mixed> $input @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeOpen(array $input): array
    {
        try {
            return self::success($this->open($input));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('信用账户创建失败'));
        }
    }

    /**
     * 状态流转：freeze / unfreeze / mark_overdue / repay / close。
     *
     * @param array{amount?:float|string|null} $options
     * @return array<string,mixed>
     */
    public function transition(string $accountNo, string $action, string $actor = 'system', array $options = []): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('信用仓储不可用');
        }
        $action = strtolower(trim($action));
        if (!isset(self::ACTIONS[$action])) {
            throw ProcurementException::invalid('未知操作：' . $action);
        }
        $current = $this->findOrFail($accountNo);
        $from = (string) $current['status'];
        if ($action === 'repay') {
            return $this->repay($accountNo, $options['amount'] ?? null, $actor);
        }
        $target = self::ACTIONS[$action]['target'];
        $allowed = self::TRANSITIONS[$from] ?? [];
        if (!in_array($target, $allowed, true)) {
            throw ProcurementException::conflict('状态 ' . self::label($from) . ' 不允许执行「' . self::ACTIONS[$action]['label'] . '」');
        }
        try {
            $updated = $this->repository->updateStatus($accountNo, [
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
                : ProcurementException::unavailable('信用状态更新失败');
        }
        $event = $this->appendEvent(
            $accountNo,
            self::ACTIONS[$action]['event'],
            0.0,
            $from,
            $target,
            self::ACTIONS[$action]['label'] . '：' . self::label($from) . ' → ' . self::label($target),
            $actor,
            $accountNo . ':' . $target . ':' . (int) ($updated['version'] ?? 1)
        );
        return [
            'changed' => true,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $target,
            'account' => $this->decorate($updated),
            'event' => $event,
            'available_actions' => self::availableActions($updated),
        ];
    }

    /** @param array{amount?:float|string|null} $options @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeTransition(string $accountNo, string $action, string $actor = 'system', array $options = []): array
    {
        try {
            return self::success($this->transition($accountNo, $action, $actor, $options));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('信用状态流转失败'));
        }
    }

    /**
     * 登记还款：减少已用额度；逾期账户还清自动恢复正常。
     *
     * @return array<string,mixed>
     */
    public function repay(string $accountNo, float|string|null $amount, string $actor = 'system'): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('信用仓储不可用');
        }
        $current = $this->findOrFail($accountNo);
        $from = (string) $current['status'];
        if ($from === 'closed') {
            throw ProcurementException::conflict('已关闭账户不能还款');
        }
        if ($from === 'frozen') {
            throw ProcurementException::conflict('冻结账户不能登记还款，请先解冻');
        }
        $value = $amount === null ? null : trim((string) $amount);
        if ($value === null || $value === '') {
            throw ProcurementException::invalid('还款金额不能为空');
        }
        $value = round((float) $value, 2);
        if (!is_finite($value) || $value <= 0.0) {
            throw ProcurementException::invalid('还款金额必须大于 0');
        }
        try {
            $updated = $this->repository->recordRepayment($accountNo, $value);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (ProcurementException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw str_contains($e->getMessage(), '冲突')
                ? ProcurementException::conflict($e->getMessage())
                : ProcurementException::unavailable('还款登记失败');
        }
        $to = (string) $updated['status'];
        $event = $this->appendEvent(
            $accountNo,
            'repaid',
            $value,
            $from,
            $to,
            '登记还款 ¥' . number_format($value, 2) . '：已用额度 ¥' . number_format((float) $updated['used_amount'], 2),
            $actor,
            $accountNo . ':repaid:' . (int) ($updated['version'] ?? 1)
        );
        return [
            'changed' => true,
            'action' => 'repay',
            'from_status' => $from,
            'to_status' => $to,
            'amount' => $value,
            'account' => $this->decorate($updated),
            'event' => $event,
            'available_actions' => self::availableActions($updated),
        ];
    }

    /**
     * 调整授信额度。
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function adjustLimit(string $accountNo, array $input, string $actor = 'system'): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('信用仓储不可用');
        }
        $current = $this->findOrFail($accountNo);
        if ((string) $current['status'] === 'closed') {
            throw ProcurementException::conflict('已关闭账户不能调整额度');
        }
        $limit = $input['credit_limit'] ?? null;
        if ($limit === null || trim((string) $limit) === '') {
            throw ProcurementException::invalid('新的授信额度不能为空');
        }
        try {
            $updated = $this->repository->adjustLimit($accountNo, (float) $limit);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (ProcurementException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw str_contains($e->getMessage(), '冲突')
                ? ProcurementException::conflict($e->getMessage())
                : ProcurementException::unavailable('授信额度调整失败');
        }
        $event = $this->appendEvent(
            $accountNo,
            'adjusted',
            (float) $updated['credit_limit'],
            (string) $current['status'],
            (string) $updated['status'],
            '授信额度调整为 ¥' . number_format((float) $updated['credit_limit'], 2),
            $actor,
            $accountNo . ':adjusted:' . (int) ($updated['version'] ?? 1)
        );
        return [
            'changed' => true,
            'action' => 'adjust_limit',
            'account' => $this->decorate($updated),
            'event' => $event,
            'available_actions' => self::availableActions($updated),
        ];
    }

    /** @param array<string,mixed> $input @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeAdjustLimit(string $accountNo, array $input, string $actor = 'system'): array
    {
        try {
            return self::success($this->adjustLimit($accountNo, $input, $actor));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('授信额度调整失败'));
        }
    }

    /**
     * 信用账户列表 + 汇总（游标分页，供 API/页面共用）。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function list(array $filters = [], ?string $cursor = null, int $limit = PdoCreditAccountRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return $this->demoList($filters, $cursor, $limit);
        }
        try {
            $page = $this->repository->listAccounts($filters, $cursor, $limit);
            $summary = $this->repository->summary();
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('信用列表不可用');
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
    public function safeList(array $filters = [], ?string $cursor = null, int $limit = PdoCreditAccountRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->list($filters, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('信用列表不可用'));
        }
    }

    /**
     * 信用账户详情 + 事件时间线。
     *
     * @return array<string,mixed>
     */
    public function detail(string $accountNo): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('信用仓储不可用');
        }
        $row = $this->findOrFail($accountNo);
        try {
            $events = $this->repository->listEvents($row['account_no'], null, 20);
        } catch (Throwable) {
            $events = ['items' => [], 'next_cursor' => null, 'limit' => 20];
        }
        return [
            'account' => $this->decorate($row),
            'events' => $events['items'],
            'event_count' => count($events['items']),
            'next_cursor' => $events['next_cursor'],
            'available_actions' => self::availableActions($row),
            'source' => 'repository',
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeDetail(string $accountNo): array
    {
        try {
            return self::success($this->detail($accountNo));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('信用详情不可用'));
        }
    }

    /**
     * 信用事件时间线（游标分页）。
     *
     * @return array<string,mixed>
     */
    public function events(string $accountNo, ?string $cursor = null, int $limit = PdoCreditAccountRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return ['account_no' => strtoupper(trim($accountNo)), 'items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'limit' => $limit, 'source' => 'demo'];
        }
        $row = $this->findOrFail($accountNo);
        try {
            $page = $this->repository->listEvents($row['account_no'], $cursor, $limit);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('信用事件不可用');
        }
        return [
            'account_no' => $row['account_no'],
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
    public function safeEvents(string $accountNo, ?string $cursor = null, int $limit = PdoCreditAccountRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->events($accountNo, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('信用事件不可用'));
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
            throw ProcurementException::unavailable('信用汇总不可用');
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
            return self::failure(ProcurementException::unavailable('信用汇总不可用'));
        }
    }

    /** @return array<string,mixed> */
    public function aging(): array
    {
        if ($this->repository === null) {
            return self::agingFromRows($this->demoRows());
        }
        try {
            $aging = $this->repository->aging();
        } catch (Throwable) {
            throw ProcurementException::unavailable('账龄分析不可用');
        }
        return $aging + ['source' => 'repository', 'generated_at' => date('c')];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeAging(): array
    {
        try {
            return self::success($this->aging());
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('账龄分析不可用'));
        }
    }

    /**
     * 无数据库演示列表。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function demoList(array $filters = [], ?string $cursor = null, int $limit = self::PAGE_SIZE): array
    {
        $rows = $this->demoRows();
        $items = [];
        foreach ($rows as $row) {
            $status = (string) ($filters['status'] ?? '');
            if ($status !== '' && $status !== 'all' && $row['status'] !== $status) {
                continue;
            }
            $risk = (string) ($filters['risk_level'] ?? '');
            if ($risk !== '' && $row['risk_level'] !== $risk) {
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
            'notice' => '演示数据：数据库未配置，展示样例信用账户',
            'generated_at' => date('c'),
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function decorate(array $row): array
    {
        $status = (string) ($row['status'] ?? 'active');
        $risk = (string) ($row['risk_level'] ?? 'low');
        $actions = self::availableActions($row);
        $row['status_label'] = self::label($status);
        $row['risk_label'] = self::RISK_LABELS[$risk] ?? $risk;
        $row['limit_display'] = '¥' . number_format((float) ($row['credit_limit'] ?? 0), 2);
        $row['used_display'] = '¥' . number_format((float) ($row['used_amount'] ?? 0), 2);
        $row['available_display'] = '¥' . number_format((float) ($row['available_amount'] ?? 0), 2);
        $row['detail_url'] = '/finance/credit?account_no=' . rawurlencode((string) ($row['account_no'] ?? ''));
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
        if (in_array($status, ['active', 'overdue'], true) && (float) ($row['used_amount'] ?? 0) > 0.0001 && !isset($out['repay'])) {
            $out['repay'] = self::ACTIONS['repay'];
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
    public static function riskLabels(): array
    {
        return self::RISK_LABELS;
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
            '开户以 account_no / dedupe_key 幂等：重复创建返回既有账户，不产生重复行',
            '额度口径 available = credit_limit − used_amount；调额不得低于已用额度',
            '状态机 active ↔ overdue / frozen → active，关闭为终态；非法流转 409',
            '还款登记减少已用额度；逾期账户还清后自动恢复 active',
            '列表 keyset 游标 + status/risk_level/buyer_id/关键词过滤，limit 1–100',
            '不删除信用账户与事件；保留策略 10 年（金融审计），任何 DELETE 需人工确认',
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
            ['key' => 'total', 'label' => '信用账户', 'value' => number_format((int) ($summary['total'] ?? 0)), 'hint' => '全部状态'],
            ['key' => 'overdue', 'label' => '逾期账户', 'value' => number_format((int) ($byStatus['overdue'] ?? 0)), 'hint' => '需催收'],
            ['key' => 'limit', 'label' => '授信总额', 'value' => '¥' . number_format((float) ($summary['limit_total'] ?? 0), 2), 'hint' => '额度口径'],
            ['key' => 'used', 'label' => '已用额度', 'value' => '¥' . number_format((float) ($summary['used_total'] ?? 0), 2), 'hint' => '占用中'],
            ['key' => 'available', 'label' => '可用额度', 'value' => '¥' . number_format((float) ($summary['available_total'] ?? 0), 2), 'hint' => '可下单'],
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
    public static function summaryFromRows(array $rows): array
    {
        $byStatus = array_fill_keys(self::STATUSES, 0);
        $byRisk = array_fill_keys(self::RISK_LEVELS, 0);
        $limitTotal = 0.0;
        $usedTotal = 0.0;
        $overdueTotal = 0.0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $status = (string) ($row['status'] ?? '');
            $risk = (string) ($row['risk_level'] ?? '');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status]++;
            }
            if (array_key_exists($risk, $byRisk)) {
                $byRisk[$risk]++;
            }
            $limitTotal += (float) ($row['credit_limit'] ?? 0);
            $usedTotal += (float) ($row['used_amount'] ?? 0);
            if ($status === 'overdue') {
                $overdueTotal += (float) ($row['used_amount'] ?? 0);
            }
        }
        return [
            'total' => count($rows),
            'by_status' => $byStatus,
            'by_risk' => $byRisk,
            'limit_total' => round($limitTotal, 2),
            'used_total' => round($usedTotal, 2),
            'available_total' => round($limitTotal - $usedTotal, 2),
            'overdue_total' => round($overdueTotal, 2),
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<string,mixed>
     */
    private static function agingFromRows(array $rows): array
    {
        $buckets = [
            '0-30' => ['label' => '0-30 天', 'accounts' => 0, 'used' => 0.0],
            '31-60' => ['label' => '31-60 天', 'accounts' => 0, 'used' => 0.0],
            '61-90' => ['label' => '61-90 天', 'accounts' => 0, 'used' => 0.0],
            '90+' => ['label' => '90 天以上', 'accounts' => 0, 'used' => 0.0],
        ];
        $total = 0;
        $usedTotal = 0.0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $days = (int) ($row['due_days'] ?? 0);
            $used = (float) ($row['used_amount'] ?? 0);
            $key = $days <= 30 ? '0-30' : ($days <= 60 ? '31-60' : ($days <= 90 ? '61-90' : '90+'));
            $buckets[$key]['accounts']++;
            $buckets[$key]['used'] = round($buckets[$key]['used'] + $used, 2);
            $total++;
            $usedTotal += $used;
        }
        return ['buckets' => $buckets, 'total_accounts' => $total, 'used_total' => round($usedTotal, 2), 'source' => 'demo', 'generated_at' => date('c')];
    }

    private function appendEvent(string $accountNo, string $type, float $amount, string $from, string $to, string $message, string $actor, ?string $dedupeKey = null): array
    {
        if ($this->repository === null) {
            return ['created' => false, 'duplicate' => false, 'row' => []];
        }
        try {
            return $this->repository->appendEvent([
                'account_no' => $accountNo,
                'event_type' => $type,
                'amount' => $amount,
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
    private function findOrFail(string $accountNo): array
    {
        $normalized = strtoupper(trim($accountNo));
        if ($normalized === '') {
            throw ProcurementException::invalid('信用账户编号不能为空');
        }
        try {
            $row = $this->repository?->findAccount($normalized);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('信用账户读取失败');
        }
        if ($row === null) {
            throw ProcurementException::notFound('信用账户不存在：' . $normalized);
        }
        return $row;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function demoRows(): array
    {
        $now = time();
        return [
            $this->demoRow('CR-20261126-0001', '深圳华芯电子', '深圳华芯电子有限公司', 200000.0, 68000.0, 45, 'active', 'low', 782, $now - 86400 * 30),
            $this->demoRow('CR-20261126-0002', '东莞恒达元件', '东莞恒达元件制造有限公司', 120000.0, 118000.0, 60, 'overdue', 'high', 512, $now - 86400 * 90),
            $this->demoRow('CR-20261126-0003', '苏州精密制造', '苏州精密制造股份有限公司', 500000.0, 90000.0, 90, 'frozen', 'medium', 641, $now - 86400 * 150),
            $this->demoRow('CR-20261125-0004', '佛山陶瓷科技', '佛山陶瓷科技有限公司', 80000.0, 0.0, 30, 'closed', 'low', 705, $now - 86400 * 400),
        ];
    }

    /** @return array<string,mixed> */
    private function demoRow(string $accountNo, string $buyerName, string $orgName, float $limit, float $used, int $dueDays, string $status, string $risk, int $score, int $createdTs): array
    {
        return [
            'id' => abs(crc32($accountNo)) % 100000,
            'account_no' => $accountNo,
            'buyer_id' => 7,
            'buyer_name' => $buyerName,
            'org_name' => $orgName,
            'credit_limit' => $limit,
            'used_amount' => $used,
            'available_amount' => round(max(0.0, $limit - $used), 2),
            'due_days' => $dueDays,
            'status' => $status,
            'risk_level' => $risk,
            'score' => $score,
            'currency' => 'CNY',
            'dedupe_key' => null,
            'version' => 2,
            'created_at' => date('Y-m-d H:i:s', $createdTs),
            'updated_at' => date('Y-m-d H:i:s', $createdTs + 3600),
            'opened_at' => date('Y-m-d H:i:s', $createdTs),
            'frozen_at' => $status === 'frozen' ? date('Y-m-d H:i:s', $createdTs + 7200) : null,
            'overdue_at' => $status === 'overdue' ? date('Y-m-d H:i:s', $createdTs + 7200) : null,
            'closed_at' => $status === 'closed' ? date('Y-m-d H:i:s', $createdTs + 7200) : null,
            'last_repay_at' => null,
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
        return ['ok' => false, 'data' => null, 'error' => ['code' => $e->errorCode, 'message' => $e->getMessage(), 'status' => $e->status]];
    }
}

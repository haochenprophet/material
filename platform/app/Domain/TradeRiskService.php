<?php
declare(strict_types=1);

/**
 * 交易风控领域服务（M05/M06 交易风控）：评估 → 人工复核 → 放行/拦截 → 关闭。
 *
 * - 风险分 = 基础分 10 + 命中规则权重之和（封顶 100）；决策 allow(<40) / review(40-69) / block(>=70)；
 * - 默认规则：大额 5 万、特大额 20 万、API/线下渠道、以及「特大额 + API」叠加；
 * - 评估以 event_no / dedupe_key 幂等；规则可启停（只改状态，不删除）；
 * - 状态机 open → reviewing → released / blocked → closed；非法流转 409；
 * - 命中拦截时外部黑名单通知一律 dry-run；仓储异常不会带 SQL 泄漏。
 */
final class TradeRiskService
{
    public const STATUSES = ['open', 'reviewing', 'released', 'blocked', 'closed'];
    public const STATUS_LABELS = [
        'open' => '待复核',
        'reviewing' => '复核中',
        'released' => '已放行',
        'blocked' => '已拦截',
        'closed' => '已关闭',
    ];
    public const DECISIONS = ['allow', 'review', 'block'];
    public const DECISION_LABELS = ['allow' => '放行', 'review' => '人工复核', 'block' => '拦截'];
    public const RISK_LEVELS = ['low', 'medium', 'high'];
    public const RISK_LABELS = ['low' => '低风险', 'medium' => '中风险', 'high' => '高风险'];
    public const CHANNELS = ['web', 'app', 'api', 'offline'];
    public const CHANNEL_LABELS = ['web' => '网页', 'app' => 'App', 'api' => 'API', 'offline' => '线下'];
    public const ACTIONS = [
        'review' => ['target' => 'reviewing', 'label' => '进入复核', 'stamp' => 'reviewed'],
        'release' => ['target' => 'released', 'label' => '放行', 'stamp' => 'released'],
        'block' => ['target' => 'blocked', 'label' => '拦截', 'stamp' => 'blocked'],
        'close' => ['target' => 'closed', 'label' => '关闭', 'stamp' => 'closed'],
    ];
    public const TRANSITIONS = [
        'open' => ['reviewing', 'released', 'blocked', 'closed'],
        'reviewing' => ['released', 'blocked', 'closed'],
        'released' => ['closed'],
        'blocked' => ['closed'],
        'closed' => [],
    ];
    public const ERROR_CODES = [
        'invalid_request' => 422,
        'procurement_not_found' => 404,
        'procurement_conflict' => 409,
        'procurement_unavailable' => 503,
    ];
    public const FILTERS = ['all', 'open', 'reviewing', 'released', 'blocked', 'closed'];
    public const PAGE_SIZE = 20;
    public const BASE_SCORE = 10;
    public const REVIEW_THRESHOLD = 40;
    public const BLOCK_THRESHOLD = 70;

    public function __construct(private readonly ?PdoTradeRiskRepository $repository = null)
    {
    }

    /**
     * 命中规则（默认规则集，DB 中的启停状态生效）。
     *
     * @return array<int,array{rule_key:string,name:string,threshold:float,weight:int,status:string,description:string}>
     */
    public static function defaultRules(): array
    {
        return [
            ['rule_key' => 'amount_extreme', 'name' => '特大额交易', 'threshold' => 200000.0, 'weight' => 55, 'status' => 'active', 'description' => '单笔金额 ≥ 20 万元'],
            ['rule_key' => 'amount_high', 'name' => '大额交易', 'threshold' => 50000.0, 'weight' => 30, 'status' => 'active', 'description' => '单笔金额 ≥ 5 万元'],
            ['rule_key' => 'channel_api', 'name' => '开放 API 渠道', 'threshold' => 0.0, 'weight' => 10, 'status' => 'active', 'description' => 'API/线下等非会话渠道'],
            ['rule_key' => 'extreme_api', 'name' => '特大额 API', 'threshold' => 200000.0, 'weight' => 10, 'status' => 'active', 'description' => '特大额 + API 渠道叠加'],
        ];
    }

    /**
     * 风控评估：风险分、决策、命中规则；event_no / dedupe_key 幂等。
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function evaluate(array $input): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('风控仓储不可用');
        }
        $dedupe = trim((string) ($input['dedupe_key'] ?? ''));
        $eventNo = strtoupper(trim((string) ($input['event_no'] ?? '')));
        if ($eventNo === '') {
            $seed = $dedupe !== '' ? $dedupe : ((string) ($input['order_no'] ?? '') . '|' . (string) ($input['amount'] ?? '') . '|' . (string) ($input['channel'] ?? ''));
            $eventNo = 'RK-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', $seed), 0, 6));
        }
        $amount = (float) ($input['amount'] ?? 0);
        if (!is_finite($amount) || $amount <= 0.0 || $amount > PdoTradeRiskRepository::MAX_AMOUNT) {
            throw ProcurementException::invalid('交易金额必须大于 0 且不超过 ' . PdoTradeRiskRepository::MAX_AMOUNT);
        }
        $channel = strtolower(trim((string) ($input['channel'] ?? 'web')));
        if (!in_array($channel, self::CHANNELS, true)) {
            throw ProcurementException::invalid('交易渠道非法（web/app/api/offline）');
        }
        $orderNo = strtoupper(trim((string) ($input['order_no'] ?? '')));
        if ($orderNo !== '' && preg_match(PdoTradeRiskRepository::ORDER_NO_PATTERN, $orderNo) !== 1) {
            throw ProcurementException::invalid('订单编号格式非法');
        }
        $rules = $this->activeRules();
        [$score, $hits] = self::score($amount, $channel, $rules);
        $decision = $score >= self::BLOCK_THRESHOLD ? 'block' : ($score >= self::REVIEW_THRESHOLD ? 'review' : 'allow');
        $risk = $score >= self::BLOCK_THRESHOLD ? 'high' : ($score >= self::REVIEW_THRESHOLD ? 'medium' : 'low');
        $status = $decision === 'block' ? 'blocked' : ($decision === 'allow' ? 'released' : 'open');
        $hitLabels = [];
        foreach ($hits as $key) {
            $hitLabels[] = $key;
        }
        $reason = $hitLabels === [] ? '未命中风险规则' : '命中规则：' . implode(' / ', $hitLabels);
        try {
            $result = $this->repository->createEvent([
                'event_no' => $eventNo,
                'order_no' => $orderNo,
                'buyer_id' => (int) ($input['buyer_id'] ?? 0),
                'buyer_name' => (string) ($input['buyer_name'] ?? ''),
                'channel' => $channel,
                'amount' => $amount,
                'score' => $score,
                'risk_level' => $risk,
                'decision' => $decision,
                'status' => $status,
                'rule_hits' => implode(',', $hitLabels),
                'reason' => $reason,
                'dedupe_key' => $dedupe !== '' ? $dedupe : null,
            ]);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('风控评估写入失败');
        }
        return [
            'created' => $result['created'],
            'duplicate' => $result['duplicate'],
            'event' => $this->decorate($result['row']),
            'score' => $score,
            'decision' => $decision,
            'decision_label' => self::DECISION_LABELS[$decision],
            'risk_level' => $risk,
            'hit_rules' => $hits,
            'available_actions' => self::availableActions(array_merge($result['row'], ['status' => $status])),
            'notify_preview' => $decision === 'block' ? $this->notify($eventNo, 'blocked') : null,
        ];
    }

    /** @param array<string,mixed> $input @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeEvaluate(array $input): array
    {
        try {
            return self::success($this->evaluate($input));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('风控评估失败'));
        }
    }

    /**
     * 状态流转：review / release / block / close。
     *
     * @return array<string,mixed>
     */
    public function transition(string $eventNo, string $action, string $actor = 'system'): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('风控仓储不可用');
        }
        $action = strtolower(trim($action));
        if (!isset(self::ACTIONS[$action])) {
            throw ProcurementException::invalid('未知操作：' . $action);
        }
        $current = $this->findOrFail($eventNo);
        $target = self::ACTIONS[$action]['target'];
        $from = (string) $current['status'];
        $allowed = self::TRANSITIONS[$from] ?? [];
        if (!in_array($target, $allowed, true)) {
            throw ProcurementException::conflict('状态 ' . self::label($from) . ' 不允许执行「' . self::ACTIONS[$action]['label'] . '」');
        }
        try {
            $updated = $this->repository->updateStatus($eventNo, [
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
                : ProcurementException::unavailable('风控状态更新失败');
        }
        return [
            'changed' => true,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $target,
            'event' => $this->decorate($updated),
            'actor' => $actor,
            'available_actions' => self::availableActions($updated),
            'notify_preview' => $target === 'blocked' ? $this->notify($eventNo, 'blocked') : null,
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeTransition(string $eventNo, string $action, string $actor = 'system'): array
    {
        try {
            return self::success($this->transition($eventNo, $action, $actor));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('风控状态流转失败'));
        }
    }

    /**
     * 风控事件列表 + 汇总。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function list(array $filters = [], ?string $cursor = null, int $limit = PdoTradeRiskRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return $this->demoList($filters, $cursor, $limit);
        }
        try {
            $page = $this->repository->listEvents($filters, $cursor, $limit);
            $summary = $this->repository->summary();
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('风控列表不可用');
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
    public function safeList(array $filters = [], ?string $cursor = null, int $limit = PdoTradeRiskRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->list($filters, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('风控列表不可用'));
        }
    }

    /**
     * 风控事件详情 + 规则命中明细。
     *
     * @return array<string,mixed>
     */
    public function detail(string $eventNo): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('风控仓储不可用');
        }
        $row = $this->findOrFail($eventNo);
        return [
            'event' => $this->decorate($row),
            'rule_hits' => array_values(array_filter(explode(',', (string) $row['rule_hits']))),
            'available_actions' => self::availableActions($row),
            'notify_preview' => (string) $row['decision'] === 'block' ? $this->notify($row['event_no'], 'blocked') : null,
            'source' => 'repository',
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeDetail(string $eventNo): array
    {
        try {
            return self::success($this->detail($eventNo));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('风控详情不可用'));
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
            throw ProcurementException::unavailable('风控汇总不可用');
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
            return self::failure(ProcurementException::unavailable('风控汇总不可用'));
        }
    }

    /**
     * 规则列表（DB 规则为空/不可用时回退默认规则）。
     *
     * @return array<string,mixed>
     */
    public function ruleList(): array
    {
        $rows = [];
        if ($this->repository !== null) {
            try {
                $rows = $this->repository->listRules();
            } catch (Throwable) {
                $rows = [];
            }
        }
        $source = $rows === [] ? 'default' : 'repository';
        if ($rows === []) {
            $rows = self::defaultRules();
        }
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'rule_key' => (string) ($row['rule_key'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'threshold' => (float) ($row['threshold'] ?? 0),
                'weight' => (int) ($row['weight'] ?? 0),
                'status' => (string) ($row['status'] ?? 'active'),
                'status_label' => (($row['status'] ?? 'active') === 'active') ? '启用' : '停用',
                'description' => (string) ($row['description'] ?? ''),
            ];
        }
        return ['items' => $items, 'count' => count($items), 'source' => $source, 'generated_at' => date('c')];
    }

    /** @return array<string,mixed> */
    public function safeRules(): array
    {
        try {
            return self::success($this->ruleList());
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('风控规则不可用'));
        }
    }

    /**
     * 启用/停用规则（只改状态，不删除）。
     *
     * @return array<string,mixed>
     */
    public function toggleRule(string $ruleKey, ?bool $enabled = null, string $actor = 'system'): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('风控仓储不可用');
        }
        $current = $this->repository->findRule($ruleKey);
        if ($current === null) {
            throw ProcurementException::notFound('规则不存在：' . $ruleKey);
        }
        $status = $enabled === null ? ((string) $current['status'] === 'active' ? 'disabled' : 'active') : ($enabled ? 'active' : 'disabled');
        try {
            $updated = $this->repository->setRuleStatus($ruleKey, $status);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('规则状态更新失败');
        }
        return [
            'changed' => true,
            'rule' => [
                'rule_key' => (string) $updated['rule_key'],
                'name' => (string) $updated['name'],
                'status' => (string) $updated['status'],
                'status_label' => (string) $updated['status'] === 'active' ? '启用' : '停用',
                'weight' => (int) $updated['weight'],
            ],
            'actor' => $actor,
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeToggleRule(string $ruleKey, ?bool $enabled = null, string $actor = 'system'): array
    {
        try {
            return self::success($this->toggleRule($ruleKey, $enabled, $actor));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('规则状态更新失败'));
        }
    }

    /**
     * 外部黑名单通知 dry-run：不发起网络请求。
     *
     * @return array{dry_run:bool,sent:bool,channel:string,event_no:string,event:string,template:string,notice:string}
     */
    public function notify(string $eventNo, string $event): array
    {
        return [
            'dry_run' => true,
            'sent' => false,
            'channel' => 'risk_blacklist',
            'event_no' => strtoupper(trim($eventNo)),
            'event' => strtolower(trim($event)),
            'template' => 'risk_' . strtolower(trim($event)),
            'notice' => '风控黑名单通知为 dry-run：不向任何外部风控系统发送真实请求',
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
            $this->demoRow('RK-20261126-0001', 'SO-20261126-0001', '深圳华芯电子', 'api', 268000.0, 90, 'high', 'block', 'blocked', 'amount_extreme,extreme_api', $now - 3600),
            $this->demoRow('RK-20261126-0002', 'SO-20261126-0002', '东莞恒达元件', 'web', 68000.0, 40, 'medium', 'review', 'open', 'amount_high', $now - 7200),
            $this->demoRow('RK-20261125-0003', 'SO-20261125-0003', '苏州精密制造', 'app', 12000.0, 10, 'low', 'allow', 'released', '', $now - 86400),
            $this->demoRow('RK-20261124-0004', 'SO-20261124-0004', '佛山陶瓷科技', 'offline', 52000.0, 40, 'medium', 'review', 'reviewing', 'amount_high,channel_api', $now - 172800),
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
            'notice' => '演示数据：数据库未配置，展示样例风控事件',
            'generated_at' => date('c'),
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function decorate(array $row): array
    {
        $status = (string) ($row['status'] ?? 'open');
        $decision = (string) ($row['decision'] ?? 'allow');
        $risk = (string) ($row['risk_level'] ?? 'low');
        $actions = self::availableActions($row);
        $row['status_label'] = self::label($status);
        $row['decision_label'] = self::DECISION_LABELS[$decision] ?? $decision;
        $row['risk_label'] = self::RISK_LABELS[$risk] ?? $risk;
        $row['channel_label'] = self::CHANNEL_LABELS[(string) ($row['channel'] ?? 'web')] ?? (string) ($row['channel'] ?? '');
        $row['amount_display'] = '¥' . number_format((float) ($row['amount'] ?? 0), 2);
        $row['detail_url'] = '/admin/risk-control?event_no=' . rawurlencode((string) ($row['event_no'] ?? ''));
        $row['available_actions'] = [];
        foreach ($actions as $action => $meta) {
            $row['available_actions'][$action] = $meta;
        }
        return $row;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,array{target:string,label:string,stamp:string}>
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
    public static function decisionLabels(): array
    {
        return self::DECISION_LABELS;
    }

    /** @return array<string,string> */
    public static function riskLabels(): array
    {
        return self::RISK_LABELS;
    }

    /** @return array<string,string> */
    public static function channelLabels(): array
    {
        return self::CHANNEL_LABELS;
    }

    /** @return array<string,array<int,string>> */
    public static function transitions(): array
    {
        return self::TRANSITIONS;
    }

    /**
     * 静态评分：返回 [score, hitRuleKeys]。
     *
     * @param array<int,array<string,mixed>> $rules
     * @return array{0:int,1:array<int,string>}
     */
    public static function score(float $amount, string $channel, array $rules): array
    {
        $score = self::BASE_SCORE;
        $hits = [];
        foreach ($rules as $rule) {
            if ((string) ($rule['status'] ?? 'active') !== 'active') {
                continue;
            }
            $key = (string) ($rule['rule_key'] ?? '');
            $threshold = (float) ($rule['threshold'] ?? 0);
            $weight = max(0, (int) ($rule['weight'] ?? 0));
            $hit = false;
            if ($key === 'channel_api' && in_array($channel, ['api', 'offline'], true)) {
                $hit = true;
            } elseif ($key === 'extreme_api' && $amount >= $threshold && $channel === 'api') {
                $hit = true;
            } elseif ($threshold > 0.0 && $amount >= $threshold) {
                $hit = true;
            }
            if ($hit) {
                $score += $weight;
                $hits[] = $key;
            }
        }
        return [min(100, $score), $hits];
    }

    /** @return array<int,array<string,mixed>> */
    private function activeRules(): array
    {
        if ($this->repository === null) {
            return self::defaultRules();
        }
        try {
            $rows = $this->repository->listRules();
        } catch (Throwable) {
            $rows = [];
        }
        return $rows === [] ? self::defaultRules() : $rows;
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '评估以 event_no / dedupe_key 幂等：重复评估返回既有事件，不产生重复行',
            '风险分 = 基础分 10 + 命中规则权重（封顶 100）；allow<40 / review 40-69 / block≥70',
            '默认规则：大额 5 万、特大额 20 万、API/线下渠道、特大额 API 叠加；规则可启停不删除',
            '状态机 open → reviewing → released/blocked → closed，非法流转 409 procurement_conflict',
            '拦截时外部黑名单通知一律 dry-run，只在 notify_preview 返回待发送内容',
            '不删除风控事件与规则；保留策略 5 年，任何清理需人工确认',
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
            ['key' => 'total', 'label' => '风控事件', 'value' => number_format((int) ($summary['total'] ?? 0)), 'hint' => '全部状态'],
            ['key' => 'open', 'label' => '待复核', 'value' => number_format((int) ($byStatus['open'] ?? 0)), 'hint' => '需人工'],
            ['key' => 'blocked', 'label' => '已拦截', 'value' => number_format((int) ($byStatus['blocked'] ?? 0)), 'hint' => '决策=拦截'],
            ['key' => 'blocked_amount', 'label' => '拦截金额', 'value' => '¥' . number_format((float) ($summary['blocked_amount'] ?? 0), 2), 'hint' => '拦截口径'],
            ['key' => 'review_amount', 'label' => '复核金额', 'value' => '¥' . number_format((float) ($summary['review_amount'] ?? 0), 2), 'hint' => '人工复核'],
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
        $byDecision = array_fill_keys(self::DECISIONS, 0);
        $byRisk = array_fill_keys(self::RISK_LEVELS, 0);
        $amountTotal = 0.0;
        $blockedAmount = 0.0;
        $reviewAmount = 0.0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $status = (string) ($row['status'] ?? '');
            $decision = (string) ($row['decision'] ?? '');
            $risk = (string) ($row['risk_level'] ?? '');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status]++;
            }
            if (array_key_exists($decision, $byDecision)) {
                $byDecision[$decision]++;
            }
            if (array_key_exists($risk, $byRisk)) {
                $byRisk[$risk]++;
            }
            $amount = (float) ($row['amount'] ?? 0);
            $amountTotal += $amount;
            if ($decision === 'block') {
                $blockedAmount += $amount;
            }
            if ($decision === 'review') {
                $reviewAmount += $amount;
            }
        }
        return [
            'total' => count($rows),
            'by_status' => $byStatus,
            'by_decision' => $byDecision,
            'by_risk' => $byRisk,
            'amount_total' => round($amountTotal, 2),
            'blocked_amount' => round($blockedAmount, 2),
            'review_amount' => round($reviewAmount, 2),
        ];
    }

    /** @return array<string,mixed> */
    private function findOrFail(string $eventNo): array
    {
        $normalized = strtoupper(trim($eventNo));
        if ($normalized === '') {
            throw ProcurementException::invalid('风控事件编号不能为空');
        }
        try {
            $row = $this->repository?->findEventByNo($normalized);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('风控事件读取失败');
        }
        if ($row === null) {
            throw ProcurementException::notFound('风控事件不存在：' . $normalized);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private function demoRow(string $eventNo, string $orderNo, string $buyerName, string $channel, float $amount, int $score, string $risk, string $decision, string $status, string $ruleHits, int $createdTs): array
    {
        return [
            'id' => abs(crc32($eventNo)) % 100000,
            'event_no' => $eventNo,
            'order_no' => $orderNo,
            'buyer_id' => 7,
            'buyer_name' => $buyerName,
            'channel' => $channel,
            'amount' => $amount,
            'score' => $score,
            'risk_level' => $risk,
            'decision' => $decision,
            'status' => $status,
            'rule_hits' => $ruleHits,
            'reason' => $ruleHits === '' ? '未命中风险规则' : '命中规则：' . $ruleHits,
            'dedupe_key' => null,
            'version' => 2,
            'created_at' => date('Y-m-d H:i:s', $createdTs),
            'updated_at' => date('Y-m-d H:i:s', $createdTs + 3600),
            'reviewed_at' => in_array($status, ['reviewing', 'released', 'blocked', 'closed'], true) ? date('Y-m-d H:i:s', $createdTs + 600) : null,
            'released_at' => $status === 'released' ? date('Y-m-d H:i:s', $createdTs + 1200) : null,
            'blocked_at' => $status === 'blocked' ? date('Y-m-d H:i:s', $createdTs + 1200) : null,
            'closed_at' => $status === 'closed' ? date('Y-m-d H:i:s', $createdTs + 1800) : null,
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

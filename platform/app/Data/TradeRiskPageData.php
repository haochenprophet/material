<?php
declare(strict_types=1);

/**
 * 交易风控页面视图模型（M05/M06 交易风控）：/admin/risk-control 的四态 + 决策筛选 + 事件详情与规则启停。
 *
 * 只做视图组合，数据来自 TradeRiskService；
 * 页面、键盘交互与 /admin/risk-control/{rows,summary,rules}.json 共用同一份模型。
 * - 状态 Tab 支持 ←/→/Home/End；列表 keyset 游标分页；
 * - 详情展示风险分/命中规则/决策/事件与动作表单（复核/放行/拦截/关闭，真实 POST + CSRF）；
 * - 390px 表格转卡片、点击区 ≥44px、结果区预留高度防抖动；无脚本时表单动作仍可用。
 */
final class TradeRiskPageData
{
    public const RESERVED_HEIGHT_PX = 520;
    public const MOBILE_WIDTH = 390;
    public const PAGE_SIZE = 20;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /** @var array<int,string> */
    public const FILTERS = ['all', 'open', 'reviewing', 'released', 'blocked', 'closed'];

    /**
     * @param array<string,mixed> $dashboard TradeRiskService::list()
     * @param array<string,mixed> $query
     * @param array{state?:string,error?:string,source?:string,detail?:array<string,mixed>|null,notice?:string,rules?:array<string,mixed>|null} $context
     * @return array<string,mixed>
     */
    public static function build(array $dashboard, array $query = [], array $context = []): array
    {
        $items = array_values(array_filter((array) ($dashboard['items'] ?? []), 'is_array'));
        $summary = is_array($dashboard['summary'] ?? null) ? $dashboard['summary'] : self::defaultSummary();
        $state = (string) ($context['state'] ?? '');
        if (!in_array($state, self::states(), true)) {
            if (isset($context['error']) && (string) $context['error'] !== '') {
                $state = self::STATE_ERROR;
            } elseif ($items === []) {
                $state = self::STATE_EMPTY;
            } else {
                $state = self::STATE_READY;
            }
        }
        if ($state === self::STATE_ERROR && (string) ($context['error'] ?? '') === '') {
            $context['error'] = '风控数据暂时不可用';
        }
        $error = $state === self::STATE_ERROR ? (string) ($context['error'] ?? '') : null;

        $selectedStatus = strtolower(trim((string) ($query['status'] ?? 'all')));
        if (!in_array($selectedStatus, self::FILTERS, true)) {
            $selectedStatus = 'all';
        }
        $selectedDecision = strtolower(trim((string) ($query['decision'] ?? '')));
        if (!in_array($selectedDecision, TradeRiskService::DECISIONS, true)) {
            $selectedDecision = '';
        }
        $byStatus = (array) ($summary['by_status'] ?? []);
        $tabs = [];
        foreach (self::FILTERS as $candidate) {
            $tabs[] = [
                'status' => $candidate,
                'label' => $candidate === 'all' ? '全部' : TradeRiskService::label($candidate),
                'count' => $candidate === 'all' ? (int) ($summary['total'] ?? 0) : (int) ($byStatus[$candidate] ?? 0),
                'active' => $candidate === $selectedStatus,
                'href' => self::filterUrl($query, ['status' => $candidate === 'all' ? null : $candidate, 'cursor' => null]),
            ];
        }

        $rows = [];
        foreach ($items as $index => $item) {
            $rows[] = [
                'index' => $index,
                'event_no' => (string) ($item['event_no'] ?? ''),
                'order_no' => (string) ($item['order_no'] ?? ''),
                'buyer_name' => (string) ($item['buyer_name'] ?? ''),
                'channel_label' => (string) ($item['channel_label'] ?? ''),
                'amount_display' => (string) ($item['amount_display'] ?? '¥0.00'),
                'score' => (int) ($item['score'] ?? 0),
                'risk_label' => (string) ($item['risk_label'] ?? ''),
                'risk_level' => (string) ($item['risk_level'] ?? 'low'),
                'decision' => (string) ($item['decision'] ?? 'allow'),
                'decision_label' => (string) ($item['decision_label'] ?? ''),
                'status' => (string) ($item['status'] ?? 'open'),
                'status_label' => (string) ($item['status_label'] ?? ''),
                'rule_hits' => (string) ($item['rule_hits'] ?? ''),
                'created_at' => (string) ($item['created_at'] ?? ''),
                'detail_url' => (string) ($item['detail_url'] ?? ('/admin/risk-control?event_no=' . rawurlencode((string) ($item['event_no'] ?? '')))),
            ];
        }

        $detailModel = self::detailModel($context['detail'] ?? null);
        $nextCursor = $dashboard['next_cursor'] ?? null;
        $hasMore = is_string($nextCursor) && $nextCursor !== '';
        $rules = is_array($context['rules'] ?? null) ? $context['rules'] : null;

        return [
            'state' => $state,
            'loading' => $state === self::STATE_LOADING,
            'empty' => $state === self::STATE_EMPTY,
            'error' => $error,
            'notice_text' => match ($state) {
                self::STATE_EMPTY => '当前筛选条件下暂无风控事件；可切换状态或发起一次评估。',
                self::STATE_LOADING => '正在加载风控事件…',
                self::STATE_ERROR => (string) $error,
                default => (string) ($context['notice'] ?? ''),
            },
            'rows' => $rows,
            'count' => count($rows),
            'kpis' => is_array($dashboard['kpis'] ?? null) ? $dashboard['kpis'] : TradeRiskService::kpis($summary),
            'summary' => $summary,
            'tabs' => $tabs,
            'filters' => [
                'status' => $selectedStatus === 'all' ? '' : $selectedStatus,
                'decision' => $selectedDecision,
                'q' => (string) ($query['q'] ?? ''),
            ],
            'next_url' => $hasMore ? self::filterUrl($query, ['cursor' => (string) $nextCursor]) : null,
            'has_more' => $hasMore,
            'detail' => $detailModel,
            'rules' => $rules,
            'decisions' => TradeRiskService::decisionLabels(),
            'channels' => TradeRiskService::channelLabels(),
            'source' => (string) ($context['source'] ?? ($dashboard['source'] ?? 'repository')),
            'generated_at' => (string) ($dashboard['generated_at'] ?? date('c')),
            'dry_run_notice' => '拦截黑名单通知为 dry-run：本页面不会向任何外部风控系统发送真实请求。',
            'aria' => [
                'section' => 'risk-control',
                'list' => 'risk-event-list',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
                'live' => 'risk-live',
                'tablist' => 'risk-status-tabs',
                'detail' => 'risk-detail',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => self::layoutBudget(),
            'endpoints' => [
                'rows' => '/admin/risk-control/rows.json',
                'summary' => '/admin/risk-control/summary.json',
                'rules' => '/admin/risk-control/rules.json',
                'evaluate' => '/admin/risk-control/evaluate',
                'action' => '/admin/risk-control/action',
                'rule' => '/admin/risk-control/rule',
            ],
            'page_size' => self::PAGE_SIZE,
        ];
    }

    /** 无数据库演示。 */
    public static function demoDashboard(): array
    {
        return (new TradeRiskService())->demoList([], null, self::PAGE_SIZE);
    }

    /** @return array<string,mixed> */
    public static function emptyDashboard(): array
    {
        return [
            'items' => [],
            'count' => 0,
            'next_cursor' => null,
            'has_more' => false,
            'limit' => self::PAGE_SIZE,
            'cursor_applied' => false,
            'summary' => self::defaultSummary(),
            'kpis' => TradeRiskService::kpis(self::defaultSummary()),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    public static function defaultSummary(): array
    {
        return [
            'total' => 0,
            'by_status' => array_fill_keys(TradeRiskService::STATUSES, 0),
            'by_decision' => array_fill_keys(TradeRiskService::DECISIONS, 0),
            'by_risk' => array_fill_keys(TradeRiskService::RISK_LEVELS, 0),
            'amount_total' => 0.0,
            'blocked_amount' => 0.0,
            'review_amount' => 0.0,
        ];
    }

    /** @return array<string,string> */
    public static function keyboardMap(): array
    {
        return [
            'ArrowLeft' => 'previous_status',
            'ArrowRight' => 'next_status',
            'Home' => 'first_status',
            'End' => 'last_status',
            'v' => 'review',
            'a' => 'release',
            'b' => 'block',
            'Escape' => 'close_detail',
        ];
    }

    /** 390px 视口预算。 */
    public static function layoutBudget(): array
    {
        $check = ViewportBudget::check([
            'viewport' => self::MOBILE_WIDTH,
            'columns' => 2,
            'card_min_width' => 0,
            'tap_target' => 44,
            'table' => false,
        ]);
        return [
            'reserved_height_px' => self::RESERVED_HEIGHT_PX,
            'mobile_width' => self::MOBILE_WIDTH,
            'columns_mobile' => 2,
            'table_to_cards' => true,
            'viewport_ok' => (bool) $check['ok'],
            'viewport_issues' => $check['issues'],
            'layout_shift_guard' => true,
            'css_min_height' => self::RESERVED_HEIGHT_PX . 'px',
        ];
    }

    /** @return array<int,string> */
    public static function states(): array
    {
        return [self::STATE_READY, self::STATE_LOADING, self::STATE_EMPTY, self::STATE_ERROR];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '风控状态筛选 6 档，Tab 支持 ←/→/Home/End；v 进入复核，a 放行，b 拦截，Esc 返回列表',
            '列表 keyset 游标分页；「加载更多」无脚本时退化为链接',
            '发起评估 / 复核 / 放行 / 拦截 / 关闭都是真实 POST 动作（CSRF），无脚本也可用',
            '规则启停只改状态、不删除；拦截黑名单通知为 dry-run',
            '390px 下表格转卡片、点击区 ≥44px、结果区预留 520px 高度防布局抖动',
            '动作结果来自 TradeRiskService 状态机，页面只展示结构化结果与命中规则',
        ];
    }

    /** @param mixed $detail @return array<string,mixed>|null */
    private static function detailModel(mixed $detail): ?array
    {
        if (!is_array($detail) || !is_array($detail['event'] ?? null)) {
            return null;
        }
        $event = $detail['event'];
        $actions = [];
        foreach ((array) ($detail['available_actions'] ?? []) as $action => $meta) {
            if (is_array($meta)) {
                $actions[(string) $action] = (string) ($meta['label'] ?? $action);
            }
        }
        $hits = [];
        foreach ((array) ($detail['rule_hits'] ?? []) as $hit) {
            if (is_string($hit) && $hit !== '') {
                $hits[] = $hit;
            }
        }
        return [
            'event_no' => (string) ($event['event_no'] ?? ''),
            'order_no' => (string) ($event['order_no'] ?? ''),
            'buyer_name' => (string) ($event['buyer_name'] ?? ''),
            'channel_label' => (string) ($event['channel_label'] ?? ''),
            'amount_display' => (string) ($event['amount_display'] ?? '¥0.00'),
            'score' => (int) ($event['score'] ?? 0),
            'risk_label' => (string) ($event['risk_label'] ?? ''),
            'decision_label' => (string) ($event['decision_label'] ?? ''),
            'status' => (string) ($event['status'] ?? 'open'),
            'status_label' => (string) ($event['status_label'] ?? ''),
            'reason' => (string) ($event['reason'] ?? ''),
            'rule_hits' => $hits,
            'created_at' => (string) ($event['created_at'] ?? ''),
            'reviewed_at' => (string) ($event['reviewed_at'] ?? ''),
            'released_at' => (string) ($event['released_at'] ?? ''),
            'blocked_at' => (string) ($event['blocked_at'] ?? ''),
            'available_actions' => $actions,
        ];
    }

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $patch
     */
    private static function filterUrl(array $query, array $patch): string
    {
        $params = [];
        foreach (['status', 'decision'] as $key) {
            if (array_key_exists($key, $patch)) {
                if ($patch[$key] !== null && $patch[$key] !== '') {
                    $params[$key] = (string) $patch[$key];
                }
                continue;
            }
            if (isset($query[$key]) && (string) $query[$key] !== '' && (string) $query[$key] !== 'all') {
                $params[$key] = (string) $query[$key];
            }
        }
        if (isset($patch['cursor']) && (string) $patch['cursor'] !== '') {
            $params['cursor'] = (string) $patch['cursor'];
        }
        return '/admin/risk-control' . ($params === [] ? '' : '?' . http_build_query($params));
    }
}

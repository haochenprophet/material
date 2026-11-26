<?php
declare(strict_types=1);

/**
 * 信用与账期页面视图模型（M05 信用与账期）：/finance/credit 的四态 + 状态筛选 + 账户详情与账龄。
 *
 * 只做视图组合，数据来自 CreditAccountService；
 * 页面、键盘交互与 /finance/credit/{rows,summary}.json 共用同一份模型。
 * - 状态 Tab 支持 ←/→/Home/End；列表 keyset 游标分页；
 * - 详情展示额度/账期/风险/事件与动作表单（冻结/解冻/还款/调额，真实 POST + CSRF）；
 * - 390px 表格转卡片、点击区 ≥44px、结果区预留高度防抖动；无脚本时表单动作仍可用。
 */
final class CreditAccountPageData
{
    public const RESERVED_HEIGHT_PX = 520;
    public const MOBILE_WIDTH = 390;
    public const PAGE_SIZE = 20;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /** @var array<int,string> */
    public const FILTERS = ['all', 'active', 'overdue', 'frozen', 'closed'];

    /**
     * @param array<string,mixed> $dashboard CreditAccountService::list()
     * @param array<string,mixed> $query
     * @param array{state?:string,error?:string,source?:string,detail?:array<string,mixed>|null,notice?:string,aging?:array<string,mixed>|null} $context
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
            $context['error'] = '信用数据暂时不可用';
        }
        $error = $state === self::STATE_ERROR ? (string) ($context['error'] ?? '') : null;

        $selectedStatus = strtolower(trim((string) ($query['status'] ?? 'all')));
        if (!in_array($selectedStatus, self::FILTERS, true)) {
            $selectedStatus = 'all';
        }
        $selectedRisk = strtolower(trim((string) ($query['risk_level'] ?? '')));
        if (!in_array($selectedRisk, CreditAccountService::RISK_LEVELS, true)) {
            $selectedRisk = '';
        }
        $byStatus = (array) ($summary['by_status'] ?? []);
        $tabs = [];
        foreach (self::FILTERS as $candidate) {
            $tabs[] = [
                'status' => $candidate,
                'label' => $candidate === 'all' ? '全部' : CreditAccountService::label($candidate),
                'count' => $candidate === 'all' ? (int) ($summary['total'] ?? 0) : (int) ($byStatus[$candidate] ?? 0),
                'active' => $candidate === $selectedStatus,
                'href' => self::filterUrl($query, ['status' => $candidate === 'all' ? null : $candidate, 'cursor' => null]),
            ];
        }

        $rows = [];
        foreach ($items as $index => $item) {
            $rows[] = [
                'index' => $index,
                'account_no' => (string) ($item['account_no'] ?? ''),
                'buyer_name' => (string) ($item['buyer_name'] ?? ''),
                'org_name' => (string) ($item['org_name'] ?? ''),
                'limit_display' => (string) ($item['limit_display'] ?? '¥0.00'),
                'used_display' => (string) ($item['used_display'] ?? '¥0.00'),
                'available_display' => (string) ($item['available_display'] ?? '¥0.00'),
                'due_days' => (int) ($item['due_days'] ?? 30),
                'status' => (string) ($item['status'] ?? 'active'),
                'status_label' => (string) ($item['status_label'] ?? ''),
                'risk_level' => (string) ($item['risk_level'] ?? 'low'),
                'risk_label' => (string) ($item['risk_label'] ?? ''),
                'score' => (int) ($item['score'] ?? 600),
                'created_at' => (string) ($item['created_at'] ?? ''),
                'detail_url' => (string) ($item['detail_url'] ?? ('/finance/credit?account_no=' . rawurlencode((string) ($item['account_no'] ?? '')))),
            ];
        }

        $detailModel = self::detailModel($context['detail'] ?? null);
        $nextCursor = $dashboard['next_cursor'] ?? null;
        $hasMore = is_string($nextCursor) && $nextCursor !== '';
        $aging = is_array($context['aging'] ?? null) ? $context['aging'] : null;

        return [
            'state' => $state,
            'loading' => $state === self::STATE_LOADING,
            'empty' => $state === self::STATE_EMPTY,
            'error' => $error,
            'notice_text' => match ($state) {
                self::STATE_EMPTY => '当前筛选条件下暂无信用账户；可切换状态或开通新账户。',
                self::STATE_LOADING => '正在加载信用账户…',
                self::STATE_ERROR => (string) $error,
                default => (string) ($context['notice'] ?? ''),
            },
            'rows' => $rows,
            'count' => count($rows),
            'kpis' => is_array($dashboard['kpis'] ?? null) ? $dashboard['kpis'] : CreditAccountService::kpis($summary),
            'summary' => $summary,
            'tabs' => $tabs,
            'filters' => [
                'status' => $selectedStatus === 'all' ? '' : $selectedStatus,
                'risk_level' => $selectedRisk,
                'q' => (string) ($query['q'] ?? ''),
            ],
            'next_url' => $hasMore ? self::filterUrl($query, ['cursor' => (string) $nextCursor]) : null,
            'has_more' => $hasMore,
            'detail' => $detailModel,
            'aging' => $aging,
            'source' => (string) ($context['source'] ?? ($dashboard['source'] ?? 'repository')),
            'generated_at' => (string) ($dashboard['generated_at'] ?? date('c')),
            'aria' => [
                'section' => 'credit',
                'list' => 'credit-list',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
                'live' => 'credit-live',
                'tablist' => 'credit-status-tabs',
                'detail' => 'credit-detail',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => self::layoutBudget(),
            'endpoints' => [
                'rows' => '/finance/credit/rows.json',
                'summary' => '/finance/credit/summary.json',
                'create' => '/finance/credit/create',
                'action' => '/finance/credit/action',
                'adjust' => '/finance/credit/adjust-limit',
            ],
            'create' => self::createDefaults(),
            'page_size' => self::PAGE_SIZE,
            'risks' => CreditAccountService::riskLabels(),
        ];
    }

    /** 无数据库演示。 */
    public static function demoDashboard(): array
    {
        return (new CreditAccountService())->demoList([], null, self::PAGE_SIZE);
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
            'kpis' => CreditAccountService::kpis(self::defaultSummary()),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    public static function defaultSummary(): array
    {
        return [
            'total' => 0,
            'by_status' => array_fill_keys(CreditAccountService::STATUSES, 0),
            'by_risk' => array_fill_keys(CreditAccountService::RISK_LEVELS, 0),
            'limit_total' => 0.0,
            'used_total' => 0.0,
            'available_total' => 0.0,
            'overdue_total' => 0.0,
        ];
    }

    /** @return array<string,mixed> */
    public static function createDefaults(): array
    {
        return [
            'buyer_name' => '',
            'org_name' => '',
            'credit_limit' => '',
            'used_amount' => '',
            'due_days' => 30,
            'risk_level' => 'low',
            'score' => 700,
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
            'n' => 'focus_create_form',
            'f' => 'freeze',
            'u' => 'unfreeze',
            'r' => 'repay',
            'l' => 'adjust_limit',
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
            '信用状态筛选 5 档，Tab 支持 ←/→/Home/End；n 聚焦新建表单，f 冻结，u 解冻，r 还款，l 调额，Esc 返回列表',
            '列表 keyset 游标分页；「加载更多」无脚本时退化为链接',
            '开户 / 冻结 / 解冻 / 还款 / 调额都是真实 POST 动作（CSRF），无脚本也可用',
            '额度口径 available = credit_limit − used_amount，页面展示详情；账龄按 0-30/31-60/61-90/90+ 分桶',
            '390px 下表格转卡片、点击区 ≥44px、结果区预留 520px 高度防布局抖动',
            '动作结果来自 CreditAccountService 状态机，页面只展示结构化结果与事件时间线',
        ];
    }

    /** @param mixed $detail @return array<string,mixed>|null */
    private static function detailModel(mixed $detail): ?array
    {
        if (!is_array($detail) || !is_array($detail['account'] ?? null)) {
            return null;
        }
        $account = $detail['account'];
        $events = [];
        foreach ((array) ($detail['events'] ?? []) as $event) {
            if (!is_array($event)) {
                continue;
            }
            $events[] = [
                'event_type' => (string) ($event['event_type'] ?? ''),
                'amount_display' => '¥' . number_format((float) ($event['amount'] ?? 0), 2),
                'message' => (string) ($event['message'] ?? ''),
                'actor' => (string) ($event['actor'] ?? ''),
                'occurred_at' => (string) ($event['occurred_at'] ?? ''),
            ];
        }
        $actions = [];
        foreach ((array) ($detail['available_actions'] ?? []) as $action => $meta) {
            if (is_array($meta)) {
                $actions[(string) $action] = (string) ($meta['label'] ?? $action);
            }
        }
        return [
            'account_no' => (string) ($account['account_no'] ?? ''),
            'buyer_name' => (string) ($account['buyer_name'] ?? ''),
            'org_name' => (string) ($account['org_name'] ?? ''),
            'limit_display' => (string) ($account['limit_display'] ?? '¥0.00'),
            'used_display' => (string) ($account['used_display'] ?? '¥0.00'),
            'available_display' => (string) ($account['available_display'] ?? '¥0.00'),
            'due_days' => (int) ($account['due_days'] ?? 30),
            'status' => (string) ($account['status'] ?? 'active'),
            'status_label' => (string) ($account['status_label'] ?? ''),
            'risk_label' => (string) ($account['risk_label'] ?? ''),
            'score' => (int) ($account['score'] ?? 600),
            'created_at' => (string) ($account['created_at'] ?? ''),
            'last_repay_at' => (string) ($account['last_repay_at'] ?? ''),
            'events' => $events,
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
        foreach (['status', 'risk_level'] as $key) {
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
        return '/finance/credit' . ($params === [] ? '' : '?' . http_build_query($params));
    }
}

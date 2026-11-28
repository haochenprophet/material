<?php
declare(strict_types=1);

/**
 * 结算分账页面视图模型（M05 结算分账）：/finance/settlements 的四态 + 状态筛选 + 计划详情与事件时间线。
 *
 * 只做视图组合，数据来自 SettlementPlanService；
 * 页面、键盘交互与 /finance/settlements/{rows,summary}.json 共用同一份模型。
 * - 状态 Tab 支持 ←/→/Home/End；列表 keyset 游标分页；
 * - 详情展示金额公式/周期/事件与 dry-run 放款通知说明，动作表单真实 POST（CSRF）；
 * - 390px 表格转卡片、点击区 ≥44px、结果区预留高度防抖动；无脚本时表单动作仍可用。
 */
final class SettlementPageData
{
    public const RESERVED_HEIGHT_PX = 520;
    public const MOBILE_WIDTH = 390;
    public const PAGE_SIZE = 20;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /** @var array<int,string> */
    public const FILTERS = ['all', 'draft', 'pending_review', 'approved', 'released', 'cancelled'];
    /** @var array<int,string> */
    public const CYCLES = ['T+1', 'T+7', 'T+30'];

    /**
     * @param array<string,mixed> $dashboard SettlementPlanService::list()
     * @param array<string,mixed> $query
     * @param array{state?:string,error?:string,source?:string,detail?:array<string,mixed>|null,notice?:string,reconciliation?:array<string,mixed>|null} $context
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
            $context['error'] = '结算数据暂时不可用';
        }
        $error = $state === self::STATE_ERROR ? (string) ($context['error'] ?? '') : null;

        $selectedStatus = strtolower(trim((string) ($query['status'] ?? 'all')));
        if (!in_array($selectedStatus, self::FILTERS, true)) {
            $selectedStatus = 'all';
        }
        $selectedCycle = strtoupper(trim((string) ($query['cycle'] ?? '')));
        if ($selectedCycle !== '' && !in_array($selectedCycle, self::CYCLES, true)) {
            $selectedCycle = '';
        }
        $selectedOrderNo = strtoupper(trim((string) ($query['order_no'] ?? '')));
        if ($selectedOrderNo !== '' && preg_match('/^SO-[A-Z0-9-]{6,36}$/', $selectedOrderNo) !== 1) {
            $selectedOrderNo = '';
        }
        $byStatus = (array) ($summary['by_status'] ?? []);
        $tabs = [];
        foreach (self::FILTERS as $candidate) {
            $tabs[] = [
                'status' => $candidate,
                'label' => $candidate === 'all' ? '全部' : SettlementPlanService::label($candidate),
                'count' => $candidate === 'all' ? (int) ($summary['total'] ?? 0) : (int) ($byStatus[$candidate] ?? 0),
                'active' => $candidate === $selectedStatus,
                'href' => self::filterUrl($query, ['status' => $candidate === 'all' ? null : $candidate, 'cursor' => null]),
            ];
        }

        $rows = [];
        foreach ($items as $index => $item) {
            $rows[] = [
                'index' => $index,
                'plan_no' => (string) ($item['plan_no'] ?? ''),
                'order_no' => (string) ($item['order_no'] ?? ''),
                'seller_name' => (string) ($item['seller_name'] ?? ''),
                'gross_display' => (string) ($item['gross_display'] ?? '¥0.00'),
                'commission_display' => (string) ($item['commission_display'] ?? '¥0.00'),
                'net_display' => (string) ($item['net_display'] ?? '¥0.00'),
                'status' => (string) ($item['status'] ?? 'draft'),
                'status_label' => (string) ($item['status_label'] ?? ''),
                'cycle' => (string) ($item['cycle'] ?? 'T+1'),
                'created_at' => (string) ($item['created_at'] ?? ''),
                'detail_url' => (string) ($item['detail_url'] ?? ('/finance/settlements?plan_no=' . rawurlencode((string) ($item['plan_no'] ?? '')))),
            ];
        }

        $detailModel = self::detailModel($context['detail'] ?? null);
        $nextCursor = $dashboard['next_cursor'] ?? null;
        $hasMore = is_string($nextCursor) && $nextCursor !== '';
        $reconciliation = is_array($context['reconciliation'] ?? null) ? $context['reconciliation'] : null;

        return [
            'state' => $state,
            'loading' => $state === self::STATE_LOADING,
            'empty' => $state === self::STATE_EMPTY,
            'error' => $error,
            'notice_text' => match ($state) {
                self::STATE_EMPTY => '当前筛选条件下暂无结算计划；可切换状态/周期或新建结算计划。',
                self::STATE_LOADING => '正在加载结算计划…',
                self::STATE_ERROR => (string) $error,
                default => (string) ($context['notice'] ?? ''),
            },
            'rows' => $rows,
            'count' => count($rows),
            'kpis' => is_array($dashboard['kpis'] ?? null) ? $dashboard['kpis'] : SettlementPlanService::kpis($summary),
            'summary' => $summary,
            'tabs' => $tabs,
            'filters' => [
                'status' => $selectedStatus === 'all' ? '' : $selectedStatus,
                'cycle' => $selectedCycle,
                'order_no' => $selectedOrderNo,
                'q' => (string) ($query['q'] ?? ''),
            ],
            'cycles' => self::CYCLES,
            'next_url' => $hasMore ? self::filterUrl($query, ['cursor' => (string) $nextCursor]) : null,
            'has_more' => $hasMore,
            'detail' => $detailModel,
            'reconciliation' => $reconciliation,
            'source' => (string) ($context['source'] ?? ($dashboard['source'] ?? 'repository')),
            'generated_at' => (string) ($dashboard['generated_at'] ?? date('c')),
            'dry_run_notice' => '放款通知为 dry-run：本页面不会向卖家或渠道发送任何真实请求。',
            'aria' => [
                'section' => 'settlements',
                'list' => 'settlement-list',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
                'live' => 'settlement-live',
                'tablist' => 'settlement-status-tabs',
                'detail' => 'settlement-detail',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => self::layoutBudget(),
            'endpoints' => [
                'rows' => '/finance/settlements/rows.json',
                'summary' => '/finance/settlements/summary.json',
                'create' => '/finance/settlements/create',
                'action' => '/finance/settlements/action',
            ],
            'create' => self::createDefaults(),
            'page_size' => self::PAGE_SIZE,
        ];
    }

    /** 无数据库演示。 */
    public static function demoDashboard(): array
    {
        return (new SettlementPlanService())->demoList([], null, self::PAGE_SIZE);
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
            'kpis' => SettlementPlanService::kpis(self::defaultSummary()),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    public static function defaultSummary(): array
    {
        return [
            'total' => 0,
            'by_status' => array_fill_keys(SettlementPlanService::STATUSES, 0),
            'by_cycle' => array_fill_keys(self::CYCLES, 0),
            'gross_total' => 0.0,
            'net_total' => 0.0,
            'released_total' => 0.0,
        ];
    }

    /** @return array<string,mixed> */
    public static function createDefaults(): array
    {
        return [
            'order_no' => '',
            'seller_name' => '',
            'gross_amount' => '',
            'cycle' => 'T+1',
            'commission_amount' => '',
            'dedupe_key' => '',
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
            's' => 'submit',
            'a' => 'approve',
            'r' => 'release',
            'c' => 'cancel',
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
            '结算状态筛选 6 档，Tab 支持 ←/→/Home/End；n 聚焦新建表单，s 提交复核，a 复核通过，r 放款，c 取消，Esc 返回列表',
            '列表 keyset 游标分页；「加载更多」无脚本时退化为链接',
            '新建结算 / 提交复核 / 复核通过 / 确认放款 / 取消都是真实 POST 动作（CSRF），无脚本也可用',
            '金额公式 seller_net = gross − commission − qc − logistics − refund，页面展示明细',
            '390px 下表格转卡片、点击区 ≥44px、结果区预留 520px 高度防布局抖动',
            '放款通知为 dry-run，页面明确提示不会向卖家或渠道发送请求',
        ];
    }

    /** @param mixed $detail @return array<string,mixed>|null */
    private static function detailModel(mixed $detail): ?array
    {
        if (!is_array($detail) || !is_array($detail['plan'] ?? null)) {
            return null;
        }
        $plan = $detail['plan'];
        $events = [];
        foreach ((array) ($detail['events'] ?? []) as $event) {
            if (!is_array($event)) {
                continue;
            }
            $events[] = [
                'event_type' => (string) ($event['event_type'] ?? ''),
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
            'plan_no' => (string) ($plan['plan_no'] ?? ''),
            'order_no' => (string) ($plan['order_no'] ?? ''),
            'seller_name' => (string) ($plan['seller_name'] ?? ''),
            'gross_display' => (string) ($plan['gross_display'] ?? '¥0.00'),
            'commission_display' => (string) ($plan['commission_display'] ?? '¥0.00'),
            'net_display' => (string) ($plan['net_display'] ?? '¥0.00'),
            'status' => (string) ($plan['status'] ?? 'draft'),
            'status_label' => (string) ($plan['status_label'] ?? ''),
            'cycle' => (string) ($plan['cycle'] ?? 'T+1'),
            'created_at' => (string) ($plan['created_at'] ?? ''),
            'submitted_at' => (string) ($plan['submitted_at'] ?? ''),
            'approved_at' => (string) ($plan['approved_at'] ?? ''),
            'released_at' => (string) ($plan['released_at'] ?? ''),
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
        foreach (['status', 'cycle', 'order_no', 'q'] as $key) {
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
        return '/finance/settlements' . ($params === [] ? '' : '?' . http_build_query($params));
    }
}

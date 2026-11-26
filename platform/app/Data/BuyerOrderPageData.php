<?php
declare(strict_types=1);

/**
 * 订单页面视图模型（M05 订单）：/buyer/orders 的四态 + 状态筛选 + 订单详情与事件时间线。
 *
 * 只做视图组合，数据来自 TradeOrderLifecycleService；
 * 页面、键盘交互与 /buyer/orders/{rows,summary}.json 共用同一份模型。
 * - 状态 Tab 支持 ←/→/Home/End；列表 keyset 游标分页；
 * - 详情展示金额/合同来源/状态进度/事件时间线，动作表单真实 POST（CSRF）；
 * - 390px 表格转卡片、点击区 ≥44px、结果区预留高度防抖动；无脚本时表单动作仍可用。
 */
final class BuyerOrderPageData
{
    public const RESERVED_HEIGHT_PX = 520;
    public const MOBILE_WIDTH = 390;
    public const PAGE_SIZE = 20;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /** @var array<int,string> */
    public const FILTERS = ['all', 'pending_confirm', 'confirmed', 'paid', 'shipped', 'completed', 'cancelled'];

    /**
     * @param array<string,mixed> $dashboard TradeOrderLifecycleService::dashboard()
     * @param array<string,mixed> $query
     * @param array{state?:string,error?:string,source?:string,detail?:array<string,mixed>|null,notice?:string} $context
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
            $context['error'] = '订单数据暂时不可用';
        }
        $error = $state === self::STATE_ERROR ? (string) ($context['error'] ?? '') : null;

        $selectedStatus = strtolower(trim((string) ($query['status'] ?? 'all')));
        if (!in_array($selectedStatus, self::FILTERS, true)) {
            $selectedStatus = 'all';
        }
        $byStatus = (array) ($summary['by_status'] ?? []);
        $tabs = [];
        foreach (self::FILTERS as $candidate) {
            $tabs[] = [
                'status' => $candidate,
                'label' => $candidate === 'all' ? '全部' : TradeOrderLifecycleService::label($candidate),
                'count' => $candidate === 'all' ? (int) ($summary['total'] ?? 0) : (int) ($byStatus[$candidate] ?? 0),
                'active' => $candidate === $selectedStatus,
                'href' => self::filterUrl($query, ['status' => $candidate === 'all' ? null : $candidate, 'cursor' => null]),
            ];
        }

        $rows = [];
        foreach ($items as $index => $item) {
            $rows[] = [
                'index' => $index,
                'order_no' => (string) ($item['order_no'] ?? ''),
                'title' => (string) ($item['title'] ?? ''),
                'seller_name' => (string) ($item['seller_name'] ?? ''),
                'contract_no' => (string) ($item['contract_no'] ?? ''),
                'amount_display' => (string) ($item['amount_display'] ?? '¥0.00'),
                'status' => (string) ($item['status'] ?? 'pending_confirm'),
                'status_label' => (string) ($item['status_label'] ?? ''),
                'progress_step' => (int) ($item['progress_step'] ?? 0),
                'progress_total' => (int) ($item['progress_total'] ?? 5),
                'created_at' => (string) ($item['created_at'] ?? ''),
                'detail_url' => (string) ($item['detail_url'] ?? ('/buyer/orders?order_no=' . rawurlencode((string) ($item['order_no'] ?? '')))),
            ];
        }

        $detailModel = self::detailModel($context['detail'] ?? null);
        $nextCursor = $dashboard['next_cursor'] ?? null;
        $hasMore = is_string($nextCursor) && $nextCursor !== '';

        return [
            'state' => $state,
            'loading' => $state === self::STATE_LOADING,
            'empty' => $state === self::STATE_EMPTY,
            'error' => $error,
            'notice_text' => match ($state) {
                self::STATE_EMPTY => '当前筛选条件下暂无订单；可切换状态或新建一笔订单。',
                self::STATE_LOADING => '正在加载订单…',
                self::STATE_ERROR => (string) $error,
                default => (string) ($context['notice'] ?? ''),
            },
            'rows' => $rows,
            'count' => count($rows),
            'kpis' => is_array($dashboard['kpis'] ?? null) ? $dashboard['kpis'] : TradeOrderLifecycleService::kpis($summary),
            'summary' => $summary,
            'tabs' => $tabs,
            'filters' => [
                'q' => (string) ($query['q'] ?? ''),
                'status' => $selectedStatus === 'all' ? '' : $selectedStatus,
                'contract_no' => (string) ($query['contract_no'] ?? ''),
            ],
            'next_url' => $hasMore ? self::filterUrl($query, ['cursor' => (string) $nextCursor]) : null,
            'has_more' => $hasMore,
            'detail' => $detailModel,
            'progress_labels' => self::progressLabels(),
            'source' => (string) ($context['source'] ?? ($dashboard['source'] ?? 'repository')),
            'generated_at' => (string) ($dashboard['generated_at'] ?? date('c')),
            'aria' => [
                'section' => 'orders',
                'list' => 'order-list',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
                'live' => 'order-live',
                'tablist' => 'order-status-tabs',
                'detail' => 'order-detail',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => self::layoutBudget(),
            'endpoints' => [
                'rows' => '/buyer/orders/rows.json',
                'summary' => '/buyer/orders/summary.json',
                'create' => '/buyer/orders/create',
                'action' => '/buyer/orders/action',
            ],
            'create' => self::createDefaults(),
            'page_size' => self::PAGE_SIZE,
        ];
    }

    /** 无数据库演示。 */
    public static function demoDashboard(): array
    {
        return (new TradeOrderLifecycleService())->demoList([], null, self::PAGE_SIZE);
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
            'kpis' => TradeOrderLifecycleService::kpis(self::defaultSummary()),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    public static function defaultSummary(): array
    {
        return [
            'total' => 0,
            'by_status' => array_fill_keys(TradeOrderLifecycleService::STATUSES, 0),
            'amount_total' => 0.0,
            'paid_amount' => 0.0,
            'open_amount' => 0.0,
        ];
    }

    /** @return array<string,mixed> */
    public static function createDefaults(): array
    {
        return [
            'title' => '',
            'seller_name' => '',
            'contract_no' => '',
            'qty' => '1',
            'unit' => '件',
            'unit_price' => '',
            'amount' => '',
            'source_type' => 'manual',
            'note' => '',
        ];
    }

    /** @return array<int,string> */
    public static function progressLabels(): array
    {
        return ['待确认', '已确认', '已支付', '已发货', '已完成'];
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
            'c' => 'confirm',
            'p' => 'pay',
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
            '订单状态筛选 7 档，Tab 支持 ←/→/Home/End；n 聚焦新建表单，c 确认，p 记录支付，Esc 返回列表',
            '列表 keyset 游标分页；「加载更多」无脚本时退化为链接',
            '新建订单 / 确认 / 支付 / 发货 / 完成 / 取消都是真实 POST 动作（CSRF），无脚本也可用',
            '详情展示金额、合同来源与 5 步进度（待确认→已完成）；事件时间线 append-only',
            '390px 下表格转卡片、点击区 ≥44px、结果区预留 520px 高度防布局抖动',
            '动作结果来自 TradeOrderLifecycleService 状态机，页面只展示结构化结果与事件时间线',
        ];
    }

    /** @param mixed $detail @return array<string,mixed>|null */
    private static function detailModel(mixed $detail): ?array
    {
        if (!is_array($detail) || !is_array($detail['order'] ?? null)) {
            return null;
        }
        $order = $detail['order'];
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
            'order_no' => (string) ($order['order_no'] ?? ''),
            'title' => (string) ($order['title'] ?? ''),
            'seller_name' => (string) ($order['seller_name'] ?? ''),
            'contract_no' => (string) ($order['contract_no'] ?? ''),
            'amount_display' => (string) ($order['amount_display'] ?? '¥0.00'),
            'status' => (string) ($order['status'] ?? 'pending_confirm'),
            'status_label' => (string) ($order['status_label'] ?? ''),
            'progress_step' => (int) ($order['progress_step'] ?? 0),
            'progress_total' => (int) ($order['progress_total'] ?? 5),
            'qty' => (float) ($order['qty'] ?? 0),
            'unit' => (string) ($order['unit'] ?? '件'),
            'unit_price' => (float) ($order['unit_price'] ?? 0),
            'source_type' => (string) ($order['source_type'] ?? 'manual'),
            'created_at' => (string) ($order['created_at'] ?? ''),
            'confirmed_at' => (string) ($order['confirmed_at'] ?? ''),
            'paid_at' => (string) ($order['paid_at'] ?? ''),
            'shipped_at' => (string) ($order['shipped_at'] ?? ''),
            'completed_at' => (string) ($order['completed_at'] ?? ''),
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
        foreach (['q', 'status', 'contract_no'] as $key) {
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
        return '/buyer/orders' . ($params === [] ? '' : '?' . http_build_query($params));
    }
}

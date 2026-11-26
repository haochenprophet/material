<?php
declare(strict_types=1);

/**
 * 售后页面视图模型（M05 售后）：/buyer/after-sales 的四态 + 状态筛选 + 工单详情与事件时间线。
 *
 * 只做视图组合，数据来自 AfterSalesCaseService；
 * 页面、键盘交互与 /buyer/after-sales/{rows,summary}.json 共用同一份模型。
 * - 状态 Tab 支持 ←/→/Home/End；列表 keyset 游标分页；
 * - 详情展示类型/原因/金额/退款/事件与 dry-run 通知说明，动作表单真实 POST（CSRF）；
 * - 390px 表格转卡片、点击区 ≥44px、结果区预留高度防抖动；无脚本时表单动作仍可用。
 */
final class AfterSalesPageData
{
    public const RESERVED_HEIGHT_PX = 520;
    public const MOBILE_WIDTH = 390;
    public const PAGE_SIZE = 20;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /** @var array<int,string> */
    public const FILTERS = ['all', 'pending', 'reviewing', 'approved', 'rejected', 'refunded', 'closed', 'cancelled'];

    /**
     * @param array<string,mixed> $dashboard AfterSalesCaseService::list()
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
            $context['error'] = '售后数据暂时不可用';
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
                'label' => $candidate === 'all' ? '全部' : AfterSalesCaseService::label($candidate),
                'count' => $candidate === 'all' ? (int) ($summary['total'] ?? 0) : (int) ($byStatus[$candidate] ?? 0),
                'active' => $candidate === $selectedStatus,
                'href' => self::filterUrl($query, ['status' => $candidate === 'all' ? null : $candidate, 'cursor' => null]),
            ];
        }

        $rows = [];
        foreach ($items as $index => $item) {
            $rows[] = [
                'index' => $index,
                'case_no' => (string) ($item['case_no'] ?? ''),
                'order_no' => (string) ($item['order_no'] ?? ''),
                'seller_name' => (string) ($item['seller_name'] ?? ''),
                'type' => (string) ($item['type'] ?? 'refund'),
                'type_label' => (string) ($item['type_label'] ?? ''),
                'reason_label' => (string) ($item['reason_label'] ?? ''),
                'priority' => (string) ($item['priority'] ?? 'normal'),
                'priority_label' => (string) ($item['priority_label'] ?? ''),
                'status' => (string) ($item['status'] ?? 'pending'),
                'status_label' => (string) ($item['status_label'] ?? ''),
                'amount_display' => (string) ($item['amount_display'] ?? '¥0.00'),
                'refunded_display' => (string) ($item['refunded_display'] ?? '¥0.00'),
                'created_at' => (string) ($item['created_at'] ?? ''),
                'detail_url' => (string) ($item['detail_url'] ?? ('/buyer/after-sales?case_no=' . rawurlencode((string) ($item['case_no'] ?? '')))),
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
                self::STATE_EMPTY => '当前筛选条件下暂无售后工单；可切换状态或新建一笔售后。',
                self::STATE_LOADING => '正在加载售后工单…',
                self::STATE_ERROR => (string) $error,
                default => (string) ($context['notice'] ?? ''),
            },
            'rows' => $rows,
            'count' => count($rows),
            'kpis' => is_array($dashboard['kpis'] ?? null) ? $dashboard['kpis'] : AfterSalesCaseService::kpis($summary),
            'summary' => $summary,
            'tabs' => $tabs,
            'filters' => [
                'status' => $selectedStatus === 'all' ? '' : $selectedStatus,
                'type' => (string) ($query['type'] ?? ''),
                'q' => (string) ($query['q'] ?? ''),
            ],
            'next_url' => $hasMore ? self::filterUrl($query, ['cursor' => (string) $nextCursor]) : null,
            'has_more' => $hasMore,
            'detail' => $detailModel,
            'source' => (string) ($context['source'] ?? ($dashboard['source'] ?? 'repository')),
            'generated_at' => (string) ($dashboard['generated_at'] ?? date('c')),
            'dry_run_notice' => '售后通知为 dry-run：本页面不会向商家或渠道发送任何真实请求。',
            'aria' => [
                'section' => 'after-sales',
                'list' => 'after-sales-list',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
                'live' => 'after-sales-live',
                'tablist' => 'after-sales-status-tabs',
                'detail' => 'after-sales-detail',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => self::layoutBudget(),
            'endpoints' => [
                'rows' => '/buyer/after-sales/rows.json',
                'summary' => '/buyer/after-sales/summary.json',
                'create' => '/buyer/after-sales/create',
                'action' => '/buyer/after-sales/action',
            ],
            'create' => self::createDefaults(),
            'page_size' => self::PAGE_SIZE,
            'types' => AfterSalesCaseService::typeLabels(),
            'priorities' => AfterSalesCaseService::priorityLabels(),
            'reasons' => AfterSalesCaseService::reasonLabels(),
        ];
    }

    /** 无数据库演示。 */
    public static function demoDashboard(): array
    {
        return (new AfterSalesCaseService())->demoList([], null, self::PAGE_SIZE);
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
            'kpis' => AfterSalesCaseService::kpis(self::defaultSummary()),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    public static function defaultSummary(): array
    {
        return [
            'total' => 0,
            'by_status' => array_fill_keys(AfterSalesCaseService::STATUSES, 0),
            'by_type' => array_fill_keys(AfterSalesCaseService::TYPES, 0),
            'amount_total' => 0.0,
            'refunded_total' => 0.0,
            'open_total' => 0.0,
        ];
    }

    /** @return array<string,mixed> */
    public static function createDefaults(): array
    {
        return [
            'order_no' => '',
            'type' => 'refund',
            'reason_code' => 'quality_issue',
            'priority' => 'normal',
            'qty' => 1,
            'amount' => '',
            'reason' => '',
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
            'a' => 'approve',
            'r' => 'review',
            'f' => 'refund',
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
            '售后状态筛选 8 档，Tab 支持 ←/→/Home/End；n 聚焦新建表单，r 受理，a 通过，f 退款，Esc 返回列表',
            '列表 keyset 游标分页；「加载更多」无脚本时退化为链接',
            '新建售后 / 受理 / 通过 / 拒绝 / 退款 / 关闭 / 撤销都是真实 POST 动作（CSRF），无脚本也可用',
            '外部通知为 dry-run，页面明确提示不会向商家或渠道发送请求',
            '390px 下表格转卡片、点击区 ≥44px、结果区预留 520px 高度防布局抖动',
            '动作结果来自 AfterSalesCaseService 状态机，页面只展示结构化结果与事件时间线',
        ];
    }

    /** @param mixed $detail @return array<string,mixed>|null */
    private static function detailModel(mixed $detail): ?array
    {
        if (!is_array($detail) || !is_array($detail['case'] ?? null)) {
            return null;
        }
        $case = $detail['case'];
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
            'case_no' => (string) ($case['case_no'] ?? ''),
            'order_no' => (string) ($case['order_no'] ?? ''),
            'seller_name' => (string) ($case['seller_name'] ?? ''),
            'type' => (string) ($case['type'] ?? 'refund'),
            'type_label' => (string) ($case['type_label'] ?? ''),
            'reason_label' => (string) ($case['reason_label'] ?? ''),
            'reason' => (string) ($case['reason'] ?? ''),
            'priority_label' => (string) ($case['priority_label'] ?? ''),
            'amount' => (float) ($case['amount'] ?? 0),
            'amount_display' => (string) ($case['amount_display'] ?? '¥0.00'),
            'refunded_display' => (string) ($case['refunded_display'] ?? '¥0.00'),
            'status' => (string) ($case['status'] ?? 'pending'),
            'status_label' => (string) ($case['status_label'] ?? ''),
            'created_at' => (string) ($case['created_at'] ?? ''),
            'reviewed_at' => (string) ($case['reviewed_at'] ?? ''),
            'approved_at' => (string) ($case['approved_at'] ?? ''),
            'refunded_at' => (string) ($case['refunded_at'] ?? ''),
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
        foreach (['status', 'type'] as $key) {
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
        return '/buyer/after-sales' . ($params === [] ? '' : '?' . http_build_query($params));
    }
}

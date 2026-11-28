<?php
declare(strict_types=1);

/**
 * 支付页面视图模型（M05 支付）：/buyer/payments 的四态 + 状态筛选 + 支付单详情与事件时间线。
 *
 * 只做视图组合，数据来自 PaymentIntentService；
 * 页面、键盘交互与 /buyer/payments/{rows,summary}.json 共用同一份模型。
 * - 状态 Tab 支持 ←/→/Home/End；列表 keyset 游标分页；
 * - 详情展示渠道/金额/退款/事件与 dry-run 通知说明，动作表单真实 POST（CSRF）；
 * - 390px 表格转卡片、点击区 ≥44px、结果区预留高度防抖动；无脚本时表单动作仍可用。
 */
final class PaymentPageData
{
    public const RESERVED_HEIGHT_PX = 520;
    public const MOBILE_WIDTH = 390;
    public const PAGE_SIZE = 20;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /** @var array<int,string> */
    public const FILTERS = ['all', 'created', 'authorized', 'captured', 'failed', 'refunded', 'cancelled'];

    /**
     * @param array<string,mixed> $dashboard PaymentIntentService::dashboard()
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
            $context['error'] = '支付数据暂时不可用';
        }
        $error = $state === self::STATE_ERROR ? (string) ($context['error'] ?? '') : null;

        $selectedStatus = strtolower(trim((string) ($query['status'] ?? 'all')));
        if (!in_array($selectedStatus, self::FILTERS, true)) {
            $selectedStatus = 'all';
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
                'label' => $candidate === 'all' ? '全部' : PaymentIntentService::label($candidate),
                'count' => $candidate === 'all' ? (int) ($summary['total'] ?? 0) : (int) ($byStatus[$candidate] ?? 0),
                'active' => $candidate === $selectedStatus,
                'href' => self::filterUrl($query, ['status' => $candidate === 'all' ? null : $candidate, 'cursor' => null]),
            ];
        }

        $rows = [];
        foreach ($items as $index => $item) {
            $rows[] = [
                'index' => $index,
                'payment_no' => (string) ($item['payment_no'] ?? ''),
                'order_no' => (string) ($item['order_no'] ?? ''),
                'channel' => (string) ($item['channel'] ?? 'sandbox'),
                'channel_label' => (string) ($item['channel_label'] ?? ''),
                'amount' => (float) ($item['amount'] ?? 0),
                'amount_display' => (string) ($item['amount_display'] ?? '¥0.00'),
                'refunded_display' => (string) ($item['refunded_display'] ?? '¥0.00'),
                'status' => (string) ($item['status'] ?? 'created'),
                'status_label' => (string) ($item['status_label'] ?? ''),
                'external_ref' => (string) ($item['external_ref'] ?? ''),
                'created_at' => (string) ($item['created_at'] ?? ''),
                'detail_url' => (string) ($item['detail_url'] ?? ('/buyer/payments?payment_no=' . rawurlencode((string) ($item['payment_no'] ?? '')))),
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
                self::STATE_EMPTY => '当前筛选条件下暂无支付单；可切换状态或新建一笔支付。',
                self::STATE_LOADING => '正在加载支付单…',
                self::STATE_ERROR => (string) $error,
                default => (string) ($context['notice'] ?? ''),
            },
            'rows' => $rows,
            'count' => count($rows),
            'kpis' => is_array($dashboard['kpis'] ?? null) ? $dashboard['kpis'] : PaymentIntentService::kpis($summary),
            'summary' => $summary,
            'tabs' => $tabs,
            'filters' => [
                'status' => $selectedStatus === 'all' ? '' : $selectedStatus,
                'channel' => (string) ($query['channel'] ?? ''),
                'order_no' => $selectedOrderNo,
            ],
            'next_url' => $hasMore ? self::filterUrl($query, ['cursor' => (string) $nextCursor]) : null,
            'has_more' => $hasMore,
            'detail' => $detailModel,
            'source' => (string) ($context['source'] ?? ($dashboard['source'] ?? 'repository')),
            'generated_at' => (string) ($dashboard['generated_at'] ?? date('c')),
            'dry_run_notice' => '外部渠道通知为 dry-run：本页面不会向真实渠道发送任何请求。',
            'aria' => [
                'section' => 'payments',
                'list' => 'payment-list',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
                'live' => 'payment-live',
                'tablist' => 'payment-status-tabs',
                'detail' => 'payment-detail',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => self::layoutBudget(),
            'endpoints' => [
                'rows' => '/buyer/payments/rows.json',
                'summary' => '/buyer/payments/summary.json',
                'create' => '/buyer/payments/create',
                'action' => '/buyer/payments/action',
            ],
            'create' => self::createDefaults(),
            'page_size' => self::PAGE_SIZE,
            'channels' => PaymentIntentService::channelLabels(),
        ];
    }

    /** 无数据库演示。 */
    public static function demoDashboard(): array
    {
        return (new PaymentIntentService())->demoList([], null, self::PAGE_SIZE);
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
            'kpis' => PaymentIntentService::kpis(self::defaultSummary()),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    public static function defaultSummary(): array
    {
        return [
            'total' => 0,
            'by_status' => array_fill_keys(PaymentIntentService::STATUSES, 0),
            'by_channel' => array_fill_keys(PdoPaymentIntentRepository::CHANNELS, 0),
            'amount_total' => 0.0,
            'captured_amount' => 0.0,
            'refunded_amount' => 0.0,
            'open_amount' => 0.0,
        ];
    }

    /** @return array<string,mixed> */
    public static function createDefaults(): array
    {
        return [
            'order_no' => '',
            'channel' => 'sandbox',
            'amount' => '',
            'currency' => 'CNY',
            'note' => '',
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
            'p' => 'capture',
            'r' => 'refund',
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
            '支付状态筛选 7 档，Tab 支持 ←/→/Home/End；n 聚焦新建表单，p 扣款，r 退款，Esc 返回列表',
            '列表 keyset 游标分页；「加载更多」无脚本时退化为链接',
            '新建支付 / 预授权 / 扣款 / 退款 / 取消 / 标记失败都是真实 POST 动作（CSRF），无脚本也可用',
            '外部渠道通知为 dry-run，页面明确提示不会向真实渠道发送请求',
            '390px 下表格转卡片、点击区 ≥44px、结果区预留 520px 高度防布局抖动',
            '动作结果来自 PaymentIntentService 状态机，页面只展示结构化结果与事件时间线',
        ];
    }

    /** @param mixed $detail @return array<string,mixed>|null */
    private static function detailModel(mixed $detail): ?array
    {
        if (!is_array($detail) || !is_array($detail['payment'] ?? null)) {
            return null;
        }
        $payment = $detail['payment'];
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
            'payment_no' => (string) ($payment['payment_no'] ?? ''),
            'order_no' => (string) ($payment['order_no'] ?? ''),
            'channel' => (string) ($payment['channel'] ?? 'sandbox'),
            'channel_label' => (string) ($payment['channel_label'] ?? ''),
            'amount_display' => (string) ($payment['amount_display'] ?? '¥0.00'),
            'refunded_display' => (string) ($payment['refunded_display'] ?? '¥0.00'),
            'status' => (string) ($payment['status'] ?? 'created'),
            'status_label' => (string) ($payment['status_label'] ?? ''),
            'external_ref' => (string) ($payment['external_ref'] ?? ''),
            'failure_reason' => (string) ($payment['failure_reason'] ?? ''),
            'created_at' => (string) ($payment['created_at'] ?? ''),
            'authorized_at' => (string) ($payment['authorized_at'] ?? ''),
            'captured_at' => (string) ($payment['captured_at'] ?? ''),
            'refunded_at' => (string) ($payment['refunded_at'] ?? ''),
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
        foreach (['status', 'channel', 'order_no'] as $key) {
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
        return '/buyer/payments' . ($params === [] ? '' : '?' . http_build_query($params));
    }
}

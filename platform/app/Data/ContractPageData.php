<?php
declare(strict_types=1);

/**
 * 合同页面视图模型（M05 合同）：/buyer/contracts 的四态 + 状态筛选 + 合同详情与事件时间线。
 *
 * 只做视图组合，数据来自 ContractService；
 * 页面、键盘交互与 /buyer/contracts/{rows,summary}.json 共用同一份模型。
 * - 状态 Tab 支持 ←/→/Home/End；列表 keyset 游标分页；
 * - 详情展示金额/签署方式/来源与事件时间线，动作表单真实 POST（CSRF）；
 * - 390px 表格转卡片、点击区 ≥44px、结果区预留高度防抖动；无脚本时表单动作仍可用。
 */
final class ContractPageData
{
    public const RESERVED_HEIGHT_PX = 520;
    public const MOBILE_WIDTH = 390;
    public const PAGE_SIZE = 20;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /** @var array<int,string> */
    public const FILTERS = ['all', 'draft', 'pending_sign', 'signed', 'active', 'completed', 'terminated', 'cancelled'];

    /**
     * @param array<string,mixed> $dashboard ContractService::dashboard()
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
            $context['error'] = '合同数据暂时不可用';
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
                'label' => $candidate === 'all' ? '全部' : ContractService::label($candidate),
                'count' => $candidate === 'all' ? (int) ($summary['total'] ?? 0) : (int) ($byStatus[$candidate] ?? 0),
                'active' => $candidate === $selectedStatus,
                'href' => self::filterUrl($query, ['status' => $candidate === 'all' ? null : $candidate, 'cursor' => null]),
            ];
        }

        $rows = [];
        foreach ($items as $index => $item) {
            $rows[] = [
                'index' => $index,
                'contract_no' => (string) ($item['contract_no'] ?? ''),
                'title' => (string) ($item['title'] ?? ''),
                'seller_name' => (string) ($item['seller_name'] ?? ''),
                'category' => (string) ($item['category'] ?? ''),
                'amount' => (float) ($item['amount'] ?? 0),
                'amount_display' => (string) ($item['amount_display'] ?? '¥0.00'),
                'currency' => (string) ($item['currency'] ?? 'CNY'),
                'status' => (string) ($item['status'] ?? 'draft'),
                'status_label' => (string) ($item['status_label'] ?? ''),
                'sign_mode' => (string) ($item['sign_mode'] ?? 'online'),
                'sign_mode_label' => (string) ($item['sign_mode_label'] ?? ''),
                'source_label' => (string) ($item['source_label'] ?? ''),
                'source_no' => (string) ($item['source_no'] ?? ''),
                'start_date' => (string) ($item['start_date'] ?? ''),
                'end_date' => (string) ($item['end_date'] ?? ''),
                'detail_url' => (string) ($item['detail_url'] ?? ('/buyer/contracts?contract_no=' . rawurlencode((string) ($item['contract_no'] ?? '')))),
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
                self::STATE_EMPTY => '当前筛选条件下暂无合同；可切换状态或新建一份合同。',
                self::STATE_LOADING => '正在加载合同…',
                self::STATE_ERROR => (string) $error,
                default => (string) ($context['notice'] ?? ''),
            },
            'rows' => $rows,
            'count' => count($rows),
            'kpis' => is_array($dashboard['kpis'] ?? null) ? $dashboard['kpis'] : ContractService::kpis($summary),
            'summary' => $summary,
            'tabs' => $tabs,
            'filters' => [
                'q' => (string) ($query['q'] ?? ''),
                'status' => $selectedStatus === 'all' ? '' : $selectedStatus,
                'sign_mode' => (string) ($query['sign_mode'] ?? ''),
            ],
            'next_url' => $hasMore ? self::filterUrl($query, ['cursor' => (string) $nextCursor]) : null,
            'has_more' => $hasMore,
            'detail' => $detailModel,
            'source' => (string) ($context['source'] ?? ($dashboard['source'] ?? 'repository')),
            'generated_at' => (string) ($dashboard['generated_at'] ?? date('c')),
            'aria' => [
                'section' => 'contracts',
                'list' => 'contract-list',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
                'live' => 'contract-live',
                'tablist' => 'contract-status-tabs',
                'detail' => 'contract-detail',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => self::layoutBudget(),
            'endpoints' => [
                'rows' => '/buyer/contracts/rows.json',
                'summary' => '/buyer/contracts/summary.json',
                'create' => '/buyer/contracts/create',
                'actions' => '/buyer/contracts/action',
            ],
            'create' => self::createDefaults(),
            'page_size' => self::PAGE_SIZE,
        ];
    }

    /** 无数据库演示。 */
    public static function demoDashboard(): array
    {
        return (new ContractService())->demoList([], null, self::PAGE_SIZE);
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
            'kpis' => ContractService::kpis(self::defaultSummary()),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    public static function defaultSummary(): array
    {
        return [
            'total' => 0,
            'by_status' => array_fill_keys(ContractService::STATUSES, 0),
            'by_sign_mode' => ['online' => 0, 'seal' => 0],
            'amount_total' => 0.0,
            'active_amount' => 0.0,
        ];
    }

    /** @return array<string,mixed> */
    public static function createDefaults(): array
    {
        return [
            'title' => '',
            'seller_name' => '',
            'seller_code' => '',
            'category' => '',
            'amount' => '',
            'currency' => 'CNY',
            'sign_mode' => 'online',
            'source_type' => 'manual',
            'source_no' => '',
            'start_date' => date('Y-m-d'),
            'end_date' => date('Y-m-d', time() + 86400 * 365),
            'owner' => '',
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
            's' => 'submit_sign',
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
            '合同状态筛选 8 档，Tab 支持 ←/→/Home/End；n 聚焦新建表单，s 触发提交签署',
            '列表 keyset 游标分页；「加载更多」无脚本时退化为链接',
            '新建合同 / 提交签署 / 签署 / 生效 / 完成 / 终止 / 取消都是真实 POST 动作（CSRF），无脚本也可用',
            '金额以人民币展示，签署方式区分在线签署与电子印章；来源单号可追溯到 RFQ/需求/订单',
            '390px 下表格转卡片、点击区 ≥44px、结果区预留 520px 高度防布局抖动',
            '动作结果来自 ContractService 状态机，页面只展示结构化结果与事件时间线',
        ];
    }

    /** @param mixed $detail @return array<string,mixed>|null */
    private static function detailModel(mixed $detail): ?array
    {
        if (!is_array($detail) || !is_array($detail['contract'] ?? null)) {
            return null;
        }
        $contract = $detail['contract'];
        $events = [];
        foreach ((array) ($detail['events'] ?? []) as $event) {
            if (!is_array($event)) {
                continue;
            }
            $events[] = [
                'event_type' => (string) ($event['event_type'] ?? ''),
                'from_status' => (string) ($event['from_status'] ?? ''),
                'to_status' => (string) ($event['to_status'] ?? ''),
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
            'contract_no' => (string) ($contract['contract_no'] ?? ''),
            'title' => (string) ($contract['title'] ?? ''),
            'seller_name' => (string) ($contract['seller_name'] ?? ''),
            'amount_display' => (string) ($contract['amount_display'] ?? '¥0.00'),
            'status' => (string) ($contract['status'] ?? ''),
            'status_label' => (string) ($contract['status_label'] ?? ''),
            'sign_mode_label' => (string) ($contract['sign_mode_label'] ?? ''),
            'source_label' => (string) ($contract['source_label'] ?? ''),
            'source_no' => (string) ($contract['source_no'] ?? ''),
            'start_date' => (string) ($contract['start_date'] ?? ''),
            'end_date' => (string) ($contract['end_date'] ?? ''),
            'owner' => (string) ($contract['owner'] ?? ''),
            'note' => (string) ($contract['note'] ?? ''),
            'created_at' => (string) ($contract['created_at'] ?? ''),
            'signed_at' => (string) ($contract['signed_at'] ?? ''),
            'terminated_at' => (string) ($contract['terminated_at'] ?? ''),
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
        foreach (['q', 'status', 'sign_mode'] as $key) {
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
        return '/buyer/contracts' . ($params === [] ? '' : '?' . http_build_query($params));
    }
}

<?php
declare(strict_types=1);

/**
 * 采购需求页面视图模型（M05 F01）：/buyer/requirements 的四态 + 状态筛选 + 需求详情 + 事件时间线。
 *
 * 只做视图组合，数据来自 PurchaseRequirementService；页面、键盘交互与
 * /buyer/requirements/{rows,summary}.json 共用同一份模型。
 * - 状态筛选 Tab 可键盘切换；列表支持「加载更多」游标分页；
 * - 390px 下表格转卡片、点击区 ≥44px、结果区预留高度防布局抖动；
 * - 新建/提交/批准/取消都有真实表单动作（POST + CSRF），无脚本时仍可用。
 */
final class PurchaseRequirementPageData
{
    public const RESERVED_HEIGHT_PX = 520;
    public const MOBILE_WIDTH = 390;
    public const PAGE_SIZE = 20;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /** @var array<int,string> */
    public const FILTERS = ['all', 'draft', 'submitted', 'approved', 'sourcing', 'awarded', 'closed', 'cancelled'];

    /**
     * @param array<string,mixed> $dashboard PurchaseRequirementService::dashboard()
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
            $context['error'] = '采购需求数据暂时不可用';
        }
        $error = $state === self::STATE_ERROR ? (string) ($context['error'] ?? '') : null;

        $selectedStatus = strtolower(trim((string) ($query['status'] ?? 'all')));
        if (!in_array($selectedStatus, self::FILTERS, true)) {
            $selectedStatus = 'all';
        }
        $tabs = [];
        $byStatus = (array) ($summary['by_status'] ?? []);
        foreach (self::FILTERS as $candidate) {
            $tabs[] = [
                'status' => $candidate,
                'label' => $candidate === 'all' ? '全部' : PurchaseRequirementService::label($candidate),
                'count' => $candidate === 'all' ? (int) ($summary['total'] ?? 0) : (int) ($byStatus[$candidate] ?? 0),
                'active' => $candidate === $selectedStatus,
                'href' => self::filterUrl($query, ['status' => $candidate === 'all' ? null : $candidate, 'cursor' => null]),
            ];
        }

        $detail = is_array($context['detail'] ?? null) ? $context['detail'] : null;
        $detailModel = null;
        if ($detail !== null) {
            $requirement = is_array($detail['requirement'] ?? null) ? $detail['requirement'] : null;
            if ($requirement !== null) {
                $events = [];
                foreach ((array) ($detail['events'] ?? []) as $event) {
                    if (!is_array($event)) {
                        continue;
                    }
                    $events[] = [
                        'id' => (int) ($event['id'] ?? 0),
                        'event_type' => (string) ($event['event_type'] ?? ''),
                        'message' => (string) ($event['message'] ?? ''),
                        'actor' => (string) ($event['actor'] ?? ''),
                        'occurred_at' => (string) ($event['occurred_at'] ?? ''),
                    ];
                }
                $detailModel = [
                    'req_no' => (string) ($requirement['req_no'] ?? ''),
                    'title' => (string) ($requirement['title'] ?? ''),
                    'status' => (string) ($requirement['status'] ?? 'draft'),
                    'status_label' => (string) ($requirement['status_label'] ?? ''),
                    'priority_label' => (string) ($requirement['priority_label'] ?? ''),
                    'category' => (string) ($requirement['category'] ?? ''),
                    'qty_display' => (string) ($requirement['qty_display'] ?? ''),
                    'unit' => (string) ($requirement['unit'] ?? ''),
                    'budget_display' => (string) ($requirement['budget_display'] ?? ''),
                    'currency' => (string) ($requirement['currency'] ?? 'CNY'),
                    'deadline_display' => (string) ($requirement['deadline_display'] ?? '—'),
                    'owner' => (string) ($requirement['owner'] ?? ''),
                    'note' => (string) ($requirement['note'] ?? ''),
                    'version' => (int) ($requirement['version'] ?? 1),
                    'created_at' => (string) ($requirement['created_at'] ?? ''),
                    'updated_at' => (string) ($requirement['updated_at'] ?? ''),
                    'events' => $events,
                    'available_actions' => (array) ($detail['available_actions'] ?? []),
                ];
            }
        }

        $nextCursor = $dashboard['next_cursor'] ?? null;
        $hasMore = is_string($nextCursor) && $nextCursor !== '';
        $rows = [];
        foreach ($items as $index => $item) {
            $rows[] = [
                'index' => $index,
                'req_no' => (string) ($item['req_no'] ?? ''),
                'title' => (string) ($item['title'] ?? ''),
                'category' => (string) ($item['category'] ?? ''),
                'category_display' => (string) ($item['category'] ?? '') !== '' ? (string) $item['category'] : '未分类',
                'qty_display' => (string) ($item['qty_display'] ?? ''),
                'unit' => (string) ($item['unit'] ?? ''),
                'budget_display' => (string) ($item['budget_display'] ?? '¥0.00'),
                'priority' => (string) ($item['priority'] ?? 'normal'),
                'priority_label' => (string) ($item['priority_label'] ?? '普通'),
                'status' => (string) ($item['status'] ?? 'draft'),
                'status_label' => (string) ($item['status_label'] ?? '草稿'),
                'deadline_display' => (string) ($item['deadline_display'] ?? '—'),
                'overdue' => (bool) ($item['overdue'] ?? false),
                'owner' => (string) ($item['owner'] ?? ''),
                'available_actions' => (array) ($item['available_actions'] ?? []),
                'detail_url' => (string) ($item['detail_url'] ?? ('/buyer/requirements?req_no=' . rawurlencode((string) ($item['req_no'] ?? '')))),
            ];
        }

        return [
            'state' => $state,
            'loading' => $state === self::STATE_LOADING,
            'empty' => $state === self::STATE_EMPTY,
            'error' => $error,
            'notice_text' => match ($state) {
                self::STATE_EMPTY => '当前筛选条件下暂无采购需求；可切换状态或新建一条需求。',
                self::STATE_LOADING => '正在加载采购需求…',
                self::STATE_ERROR => (string) $error,
                default => (string) ($context['notice'] ?? ''),
            },
            'rows' => $rows,
            'count' => count($rows),
            'kpis' => is_array($dashboard['kpis'] ?? null) ? $dashboard['kpis'] : PurchaseRequirementService::kpis($summary),
            'summary' => $summary,
            'status_breakdown' => PurchaseRequirementService::statusBreakdown($summary),
            'tabs' => $tabs,
            'filters' => [
                'q' => (string) ($query['q'] ?? ''),
                'status' => $selectedStatus === 'all' ? '' : $selectedStatus,
                'priority' => (string) ($query['priority'] ?? ''),
            ],
            'next_url' => $hasMore
                ? self::filterUrl($query, ['cursor' => (string) $nextCursor])
                : null,
            'has_more' => $hasMore,
            'detail' => $detailModel,
            'source' => (string) ($context['source'] ?? ($dashboard['source'] ?? 'repository')),
            'generated_at' => (string) ($dashboard['generated_at'] ?? date('c')),
            'aria' => [
                'section' => 'purchase-requirements',
                'list' => 'requirement-list',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
                'live' => 'requirement-live',
                'tablist' => 'requirement-status-tabs',
                'detail' => 'requirement-detail',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => self::layoutBudget(),
            'endpoints' => [
                'rows' => '/buyer/requirements/rows.json',
                'summary' => '/buyer/requirements/summary.json',
                'create' => '/buyer/requirements/create',
                'transition' => '/buyer/requirements/transition',
            ],
            'create' => self::createDefaults(),
            'page_size' => self::PAGE_SIZE,
        ];
    }

    /** 无数据库演示：保留完整结构，便于交互验收。 */
    public static function demoDashboard(): array
    {
        $service = new PurchaseRequirementService();
        return $service->demoList([], null, self::PAGE_SIZE);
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
            'kpis' => PurchaseRequirementService::kpis(self::defaultSummary()),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    public static function defaultSummary(): array
    {
        return [
            'total' => 0,
            'by_status' => array_fill_keys(PurchaseRequirementService::STATUSES, 0),
            'by_priority' => array_fill_keys(PdoPurchaseRequirementRepository::PRIORITIES, 0),
            'qty_total' => 0.0,
            'budget_total' => 0.0,
            'overdue' => 0,
        ];
    }

    /** @return array<string,mixed> */
    public static function createDefaults(): array
    {
        return [
            'title' => '',
            'category' => '',
            'qty' => '1',
            'unit' => '个',
            'target_price' => '0',
            'currency' => 'CNY',
            'priority' => 'normal',
            'deadline' => date('Y-m-d', time() + 86400 * 14),
            'need_date' => date('Y-m-d', time() + 86400 * 21),
            'owner' => '',
            'note' => '',
            'priorities' => PdoPurchaseRequirementRepository::PRIORITIES,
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
            'Escape' => 'close_detail',
        ];
    }

    /** 390px 视口预算：KPI 两列、表格转卡片、点击区 44px。 */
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
            '状态筛选 7 档（全部 + 6 个业务状态），Tab 支持 ←/→/Home/End 键盘切换',
            '列表 keyset 游标分页（不再用 offset），「加载更多」无脚本时退化为链接',
            '新建需求为真实 POST 表单（CSRF），无脚本时服务端校验并回填错误',
            '提交/批准/取消按状态机展示可用动作，非法动作不渲染按钮',
            '390px 下表格转卡片、点击区 ≥44px、结果区预留 520px 高度防抖动',
            '页面只消费结构化错误 code/message，不展示 SQL',
        ];
    }

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $overrides
     */
    private static function filterUrl(array $query, array $overrides = []): string
    {
        $params = array_filter([
            'q' => (string) ($query['q'] ?? ''),
            'status' => (string) ($query['status'] ?? ''),
            'priority' => (string) ($query['priority'] ?? ''),
            'cursor' => (string) ($query['cursor'] ?? ''),
            'req_no' => (string) ($query['req_no'] ?? ''),
        ], static fn (string $value): bool => $value !== '');
        foreach ($overrides as $key => $value) {
            if ($value === null || $value === '') {
                unset($params[$key]);
            } else {
                $params[$key] = (string) $value;
            }
        }
        return '/buyer/requirements' . ($params === [] ? '' : '?' . http_build_query($params));
    }
}

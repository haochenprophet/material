<?php
declare(strict_types=1);

/**
 * 比价与选择页面视图模型（M05 比价与选择）：/buyer/comparisons 的四态 + 快照筛选 + 排名与授标结果。
 *
 * 只做视图组合，数据来自 PriceComparisonService（比价引擎结果落 sc_price_comparison 快照）；
 * 页面、键盘交互与 /buyer/comparisons/{rows,summary}.json 共用同一份模型。
 * - 快照状态 Tab（全部/已计算/已授标/未授标）支持 ←/→/Home/End；
 * - 详情按 rfq_no 展示最近一次快照的排名、授标模式与节省金额；
 * - 390px 表格转卡片、点击区 ≥44px、结果区预留高度防抖动；重算/授标是真实 POST 动作。
 */
final class BuyerComparisonPageData
{
    public const RESERVED_HEIGHT_PX = 520;
    public const MOBILE_WIDTH = 390;
    public const PAGE_SIZE = 20;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /** @var array<int,string> */
    public const FILTERS = ['all', 'computed', 'awarded', 'no_award'];

    /** @var array<string,string> */
    public const STATUS_LABELS = [
        'computed' => '已计算',
        'awarded' => '已授标',
        'no_award' => '未授标',
    ];

    /**
     * @param array<string,mixed> $dashboard PriceComparisonService::list()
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
            $context['error'] = '比价快照暂时不可用';
        }
        $error = $state === self::STATE_ERROR ? (string) ($context['error'] ?? '') : null;

        $selectedStatus = strtolower(trim((string) ($query['status'] ?? 'all')));
        if (!in_array($selectedStatus, self::FILTERS, true)) {
            $selectedStatus = 'all';
        }
        $counts = ['all' => (int) ($summary['total'] ?? 0), 'computed' => 0, 'awarded' => 0, 'no_award' => 0];
        foreach ($items as $item) {
            $status = (string) ($item['status'] ?? '');
            if (array_key_exists($status, $counts)) {
                $counts[$status]++;
            }
        }
        $tabs = [];
        foreach (self::FILTERS as $candidate) {
            $tabs[] = [
                'status' => $candidate,
                'label' => $candidate === 'all' ? '全部' : (self::STATUS_LABELS[$candidate] ?? $candidate),
                'count' => $counts[$candidate],
                'active' => $candidate === $selectedStatus,
                'href' => self::filterUrl($query, ['status' => $candidate === 'all' ? null : $candidate, 'cursor' => null]),
            ];
        }

        $rows = [];
        foreach ($items as $index => $item) {
            $rows[] = [
                'index' => $index,
                'comparison_key' => (string) ($item['comparison_key'] ?? ''),
                'rfq_no' => (string) ($item['rfq_no'] ?? ''),
                'award_mode' => (string) ($item['award_mode'] ?? 'auto'),
                'award_mode_label' => self::awardModeLabel((string) ($item['award_mode'] ?? 'auto')),
                'status' => (string) ($item['status'] ?? 'computed'),
                'status_label' => (string) (self::STATUS_LABELS[(string) ($item['status'] ?? '')] ?? ($item['status'] ?? '')),
                'eligible_count' => (int) ($item['eligible_count'] ?? 0),
                'quote_count' => (int) ($item['quote_count'] ?? 0),
                'best_supplier_code' => (string) ($item['best_supplier_code'] ?? ''),
                'lowest_total' => (float) ($item['lowest_total'] ?? 0),
                'lowest_total_display' => '¥' . number_format((float) ($item['lowest_total'] ?? 0), 2),
                'awarded_total' => (float) ($item['awarded_total'] ?? 0),
                'awarded_total_display' => '¥' . number_format((float) ($item['awarded_total'] ?? 0), 2),
                'savings_display' => '¥' . number_format((float) ($item['savings_amount'] ?? 0), 2),
                'created_at' => (string) ($item['created_at'] ?? ''),
                'detail_url' => '/buyer/comparisons?rfq_no=' . rawurlencode((string) ($item['rfq_no'] ?? '')),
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
                self::STATE_EMPTY => '当前筛选条件下暂无比价快照；先在 RFQ 报价页提交报价并发起比价。',
                self::STATE_LOADING => '正在加载比价快照…',
                self::STATE_ERROR => (string) $error,
                default => (string) ($context['notice'] ?? ''),
            },
            'rows' => $rows,
            'count' => count($rows),
            'kpis' => is_array($dashboard['kpis'] ?? null) ? $dashboard['kpis'] : PriceComparisonService::kpis($summary),
            'summary' => $summary,
            'tabs' => $tabs,
            'filters' => [
                'q' => (string) ($query['q'] ?? ''),
                'rfq_no' => (string) ($query['rfq_no'] ?? ''),
                'status' => $selectedStatus === 'all' ? '' : $selectedStatus,
            ],
            'next_url' => $hasMore ? self::filterUrl($query, ['cursor' => (string) $nextCursor]) : null,
            'has_more' => $hasMore,
            'detail' => $detailModel,
            'source' => (string) ($context['source'] ?? ($dashboard['source'] ?? 'repository')),
            'generated_at' => (string) ($dashboard['generated_at'] ?? date('c')),
            'aria' => [
                'section' => 'comparisons',
                'list' => 'comparison-list',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
                'live' => 'comparison-live',
                'tablist' => 'comparison-status-tabs',
                'detail' => 'comparison-detail',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => self::layoutBudget(),
            'endpoints' => [
                'rows' => '/buyer/comparisons/rows.json',
                'summary' => '/buyer/comparisons/summary.json',
                'recompare' => '/buyer/comparisons/recompare',
                'award' => '/buyer/comparisons/award',
            ],
            'page_size' => self::PAGE_SIZE,
        ];
    }

    /** 无数据库演示（PriceComparisonService::demoList）。 */
    public static function demoDashboard(): array
    {
        return (new PriceComparisonService())->demoList(self::PAGE_SIZE);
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
            'kpis' => PriceComparisonService::kpis(self::defaultSummary()),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    public static function defaultSummary(): array
    {
        return [
            'total' => 0,
            'awarded' => 0,
            'no_award' => 0,
            'avg_eligible' => 0.0,
            'savings_total' => 0.0,
            'by_mode' => array_fill_keys(PriceComparisonService::AWARD_MODES, 0),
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
            'r' => 'recompare',
            'a' => 'award',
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
            '快照状态筛选 4 档（全部/已计算/已授标/未授标），Tab 支持 ←/→/Home/End',
            '列表 keyset 游标分页；「加载更多」无脚本时退化为链接',
            '重算比价（r）与授标（a）都是真实 POST 动作（CSRF），失败回到列表并给出结构化错误',
            '排名与授标金额来自 RfqEngine 计算并落快照；页面只展示结构化的 eligible/ranking/award',
            '390px 下表格转卡片、点击区 ≥44px、结果区预留 520px 高度防布局抖动',
            '快照只覆盖同 comparison_key，不删除历史；任何清理需人工确认',
        ];
    }

    public static function awardModeLabel(string $mode): string
    {
        return match (strtolower($mode)) {
            'auto' => '自动授标',
            'single' => '整单授标',
            'split' => '拆单授标',
            'partial' => '部分授标',
            'none' => '不授标',
            default => $mode,
        };
    }

    /** @param mixed $detail @return array<string,mixed>|null */
    private static function detailModel(mixed $detail): ?array
    {
        if (!is_array($detail) || !is_array($detail['snapshot'] ?? null)) {
            return null;
        }
        $snapshot = $detail['snapshot'];
        $ranking = [];
        foreach ((array) ($snapshot['ranking'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $ranking[] = [
                'rank' => (int) ($row['rank'] ?? 0),
                'supplier_code' => (string) ($row['supplier_code'] ?? ''),
                'supplier_name' => (string) ($row['supplier_name'] ?? ''),
                'quote_no' => (string) ($row['quote_no'] ?? $row['quote_code'] ?? ''),
                'total' => (float) ($row['total'] ?? 0),
                'total_display' => '¥' . number_format((float) ($row['total'] ?? 0), 2),
                'lead_days' => (int) ($row['lead_days'] ?? 0),
                'eligible' => (bool) ($row['eligible'] ?? false),
                'awarded' => (bool) ($row['awarded'] ?? false),
            ];
        }
        $award = [];
        foreach ((array) ($snapshot['award'] ?? []) as $line) {
            if (!is_array($line)) {
                continue;
            }
            $award[] = [
                'supplier_code' => (string) ($line['supplier_code'] ?? ''),
                'amount' => (float) ($line['amount'] ?? $line['total'] ?? 0),
                'amount_display' => '¥' . number_format((float) ($line['amount'] ?? $line['total'] ?? 0), 2),
            ];
        }
        return [
            'comparison_key' => (string) ($snapshot['comparison_key'] ?? ''),
            'rfq_no' => (string) ($snapshot['rfq_no'] ?? ''),
            'status_label' => (string) (self::STATUS_LABELS[(string) ($snapshot['status'] ?? '')] ?? ''),
            'award_mode_label' => self::awardModeLabel((string) ($snapshot['award_mode'] ?? 'auto')),
            'eligible_count' => (int) ($snapshot['eligible_count'] ?? 0),
            'quote_count' => (int) ($snapshot['quote_count'] ?? 0),
            'lowest_total_display' => '¥' . number_format((float) ($snapshot['lowest_total'] ?? 0), 2),
            'awarded_total_display' => '¥' . number_format((float) ($snapshot['awarded_total'] ?? 0), 2),
            'savings_display' => '¥' . number_format((float) ($snapshot['savings_amount'] ?? 0), 2),
            'created_at' => (string) ($snapshot['created_at'] ?? ''),
            'ranking' => $ranking,
            'award' => $award,
        ];
    }

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $patch
     */
    private static function filterUrl(array $query, array $patch): string
    {
        $params = [];
        foreach (['q', 'rfq_no', 'status'] as $key) {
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
        return '/buyer/comparisons' . ($params === [] ? '' : '?' . http_build_query($params));
    }
}

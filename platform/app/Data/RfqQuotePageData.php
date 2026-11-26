<?php
declare(strict_types=1);

/**
 * RFQ 与报价页面视图模型（M05 F02）：/buyer/rfqs 的四态 + 状态筛选 + RFQ 详情 + 报价与比价摘要。
 *
 * 只做视图组合，数据来自 RfqQuoteService（比价结果来自 PriceComparisonService）；
 * 页面、键盘交互与 /buyer/rfqs/{rows,summary}.json 共用同一份模型。
 * - 状态 Tab 键盘切换；列表游标分页；
 * - 详情区展示需求行、供应商报价（valid + reasons）与比价排名；
 * - 390px 表格转卡片、点击区 ≥44px、预留高度防抖动；无脚本时表单动作仍可用。
 */
final class RfqQuotePageData
{
    public const RESERVED_HEIGHT_PX = 560;
    public const MOBILE_WIDTH = 390;
    public const PAGE_SIZE = 20;
    public const MAX_RENDER_LINES = 12;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /** @var array<int,string> */
    public const FILTERS = ['all', 'draft', 'open', 'closed', 'awarded', 'cancelled'];

    /**
     * @param array<string,mixed> $dashboard RfqQuoteService::dashboard()
     * @param array<string,mixed> $query
     * @param array{state?:string,error?:string,source?:string,detail?:array<string,mixed>|null,comparison?:array<string,mixed>|null,latest?:array<string,mixed>|null,notice?:string} $context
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
            $context['error'] = 'RFQ 数据暂时不可用';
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
                'label' => $candidate === 'all' ? '全部' : RfqQuoteService::rfqLabel($candidate),
                'count' => $candidate === 'all' ? (int) ($summary['rfq_total'] ?? 0) : (int) ($byStatus[$candidate] ?? 0),
                'active' => $candidate === $selectedStatus,
                'href' => self::filterUrl($query, ['status' => $candidate === 'all' ? null : $candidate, 'cursor' => null]),
            ];
        }

        $rows = [];
        foreach ($items as $index => $item) {
            $rows[] = [
                'index' => $index,
                'rfq_no' => (string) ($item['rfq_no'] ?? ''),
                'requirement_no' => (string) ($item['requirement_no'] ?? ''),
                'title' => (string) ($item['title'] ?? ''),
                'currency' => (string) ($item['currency'] ?? 'CNY'),
                'status' => (string) ($item['status'] ?? 'draft'),
                'status_label' => (string) ($item['status_label'] ?? ''),
                'deadline_display' => (string) ($item['deadline_display'] ?? '—'),
                'invited_count' => (int) ($item['invited_count'] ?? 0),
                'quote_count' => (int) ($item['quote_count'] ?? 0),
                'quote_count_display' => (string) ($item['quote_count_display'] ?? '0 份'),
                'overdue' => (bool) ($item['overdue'] ?? false),
                'detail_url' => (string) ($item['detail_url'] ?? ('/buyer/rfqs?rfq_no=' . rawurlencode((string) ($item['rfq_no'] ?? '')))),
            ];
        }

        $detailModel = self::detailModel($context['detail'] ?? null);
        $comparisonModel = self::comparisonModel($context['comparison'] ?? null, $context['latest'] ?? null);
        $nextCursor = $dashboard['next_cursor'] ?? null;
        $hasMore = is_string($nextCursor) && $nextCursor !== '';

        return [
            'state' => $state,
            'loading' => $state === self::STATE_LOADING,
            'empty' => $state === self::STATE_EMPTY,
            'error' => $error,
            'notice_text' => match ($state) {
                self::STATE_EMPTY => '当前筛选条件下暂无 RFQ；可切换状态或新建一次询价。',
                self::STATE_LOADING => '正在加载 RFQ…',
                self::STATE_ERROR => (string) $error,
                default => (string) ($context['notice'] ?? ''),
            },
            'rows' => $rows,
            'count' => count($rows),
            'kpis' => is_array($dashboard['kpis'] ?? null) ? $dashboard['kpis'] : RfqQuoteService::kpis($summary),
            'summary' => $summary,
            'tabs' => $tabs,
            'filters' => [
                'q' => (string) ($query['q'] ?? ''),
                'status' => $selectedStatus === 'all' ? '' : $selectedStatus,
                'requirement_no' => (string) ($query['requirement_no'] ?? ''),
            ],
            'next_url' => $hasMore ? self::filterUrl($query, ['cursor' => (string) $nextCursor]) : null,
            'has_more' => $hasMore,
            'detail' => $detailModel,
            'comparison' => $comparisonModel,
            'source' => (string) ($context['source'] ?? ($dashboard['source'] ?? 'repository')),
            'generated_at' => (string) ($dashboard['generated_at'] ?? date('c')),
            'aria' => [
                'section' => 'rfq-quotes',
                'list' => 'rfq-list',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
                'live' => 'rfq-live',
                'tablist' => 'rfq-status-tabs',
                'detail' => 'rfq-detail',
                'compare' => 'rfq-compare-panel',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => self::layoutBudget(),
            'endpoints' => [
                'rows' => '/buyer/rfqs/rows.json',
                'summary' => '/buyer/rfqs/summary.json',
                'create' => '/buyer/rfqs/create',
                'quote' => '/buyer/rfqs/quote',
                'close' => '/buyer/rfqs/close',
                'compare' => '/buyer/rfqs/compare',
                'award' => '/buyer/rfqs/award',
            ],
            'create' => self::createDefaults(),
            'page_size' => self::PAGE_SIZE,
        ];
    }

    /** 无数据库演示。 */
    public static function demoDashboard(): array
    {
        return (new RfqQuoteService())->demoList([], null, self::PAGE_SIZE);
    }

    /** 无数据库演示详情（2 行需求 + 2 份报价）。 */
    public static function demoDetail(): array
    {
        $lines = [
            ['line_no' => 1, 'material_part' => 'R-0603-100K', 'material_name' => '0603 电阻 100kΩ', 'quantity' => 50000.0, 'unit' => '个', 'target_price' => 0.012, 'need_date' => date('Y-m-d', time() + 86400 * 7)],
            ['line_no' => 2, 'material_part' => 'C-0402-100N', 'material_name' => '0402 电容 100nF', 'quantity' => 20000.0, 'unit' => '个', 'target_price' => 0.02, 'need_date' => date('Y-m-d', time() + 86400 * 9)],
        ];
        $quotes = [
            [
                'quote_code' => 'Q-S1-DEMO', 'quote_no' => 'Q-S1-DEMO', 'supplier_code' => 'S1', 'supplier_name' => '深圳华芯电子',
                'currency' => 'CNY', 'status' => 'submitted', 'status_label' => '已提交', 'valid' => true, 'valid_label' => '有效',
                'tax_rate' => 0.13, 'payment_days' => 30, 'lead_days_max' => 7, 'subtotal' => 645.0, 'total_amount' => 728.85,
                'subtotal_display' => '¥645.00', 'total_display' => '¥728.85', 'valid_until' => date('Y-m-d', time() + 86400 * 30),
                'lines' => [['line_no' => 1, 'material_part' => 'R-0603-100K', 'unit_price' => 0.0115, 'quantity' => 50000.0, 'lead_days' => 5, 'moq' => 5000], ['line_no' => 2, 'material_part' => 'C-0402-100N', 'unit_price' => 0.0195, 'quantity' => 20000.0, 'lead_days' => 7, 'moq' => 2000]],
                'reasons' => [],
            ],
            [
                'quote_code' => 'Q-S2-DEMO', 'quote_no' => 'Q-S2-DEMO', 'supplier_code' => 'S2', 'supplier_name' => '东莞恒达元件',
                'currency' => 'CNY', 'status' => 'submitted', 'status_label' => '已提交', 'valid' => true, 'valid_label' => '有效',
                'tax_rate' => 0.13, 'payment_days' => 60, 'lead_days_max' => 4, 'subtotal' => 700.0, 'total_amount' => 791.0,
                'subtotal_display' => '¥700.00', 'total_display' => '¥791.00', 'valid_until' => date('Y-m-d', time() + 86400 * 30),
                'lines' => [['line_no' => 1, 'material_part' => 'R-0603-100K', 'unit_price' => 0.0125, 'quantity' => 50000.0, 'lead_days' => 3, 'moq' => 5000], ['line_no' => 2, 'material_part' => 'C-0402-100N', 'unit_price' => 0.0190, 'quantity' => 20000.0, 'lead_days' => 4, 'moq' => 2000]],
                'reasons' => [],
            ],
        ];
        return [
            'rfq' => ['rfq_no' => 'RFQ-20261126-0001', 'requirement_no' => 'PR-20261126-0001', 'title' => '0603 电阻年度框架询价', 'currency' => 'CNY', 'status' => 'open', 'status_label' => '报价中', 'deadline' => date('Y-m-d', time() + 86400 * 4), 'deadline_display' => date('Y-m-d', time() + 86400 * 4), 'invited_count' => 2, 'quote_count' => 2, 'quote_count_display' => '2 份', 'overdue' => false],
            'lines' => $lines,
            'line_count' => 2,
            'quotes' => $quotes,
            'quote_count' => 2,
            'valid_quote_count' => 2,
            'compare_ready' => true,
            'source' => 'demo',
        ];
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
            'kpis' => RfqQuoteService::kpis(self::defaultSummary()),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    public static function defaultSummary(): array
    {
        return [
            'rfq_total' => 0,
            'by_status' => array_fill_keys(RfqQuoteService::RFQ_STATUSES, 0),
            'quote_total' => 0,
            'valid_quote_total' => 0,
            'lowest_total' => 0.0,
        ];
    }

    /** @return array<string,mixed> */
    public static function createDefaults(): array
    {
        return [
            'title' => '',
            'requirement_no' => '',
            'currency' => 'CNY',
            'deadline' => date('Y-m-d', time() + 86400 * 7),
            'supplier_codes' => '',
            'line_part' => '',
            'line_name' => '',
            'line_qty' => '1',
            'line_unit' => '个',
            'line_target_price' => '0',
            'quote_no' => '',
            'quote_supplier' => '',
            'quote_tax_rate' => '0.13',
            'quote_payment_days' => '30',
            'lines_help' => '每行格式：行号|物料编码|数量|单价|交期天|MOQ，例如 1|R-0603-100K|50000|0.0115|5|5000',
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
            'c' => 'compare',
            'n' => 'focus_create_form',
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
            'RFQ 状态筛选 6 档，Tab 支持 ←/→/Home/End；c 触发比价、n 聚焦新建表单',
            '列表 keyset 游标分页；「加载更多」无脚本时退化为链接',
            '新建 RFQ / 提交报价 / 截止 / 比价 / 授标都是真实 POST 动作（CSRF），无脚本也可用',
            '报价行以「行号|物料编码|数量|单价|交期|MOQ」录入，服务端解析并交给 RfqEngine 校验',
            '390px 下需求行/报价表转卡片、点击区 ≥44px、结果区预留 560px 高度',
            '比价排名与授标金额来自 RfqEngine，页面只展示结构化结果与原因码',
        ];
    }

    /** @param mixed $detail @return array<string,mixed>|null */
    private static function detailModel(mixed $detail): ?array
    {
        if (!is_array($detail) || !is_array($detail['rfq'] ?? null)) {
            return null;
        }
        $rfq = $detail['rfq'];
        $lines = [];
        foreach ((array) ($detail['lines'] ?? []) as $line) {
            if (!is_array($line)) {
                continue;
            }
            $lines[] = [
                'line_no' => (int) ($line['line_no'] ?? 0),
                'material_part' => (string) ($line['material_part'] ?? ''),
                'material_name' => (string) ($line['material_name'] ?? ''),
                'quantity' => (float) ($line['quantity'] ?? 0),
                'quantity_display' => rtrim(rtrim(number_format((float) ($line['quantity'] ?? 0), 4, '.', ''), '0'), '.'),
                'unit' => (string) ($line['unit'] ?? 'pcs'),
                'target_price' => (float) ($line['target_price'] ?? 0),
                'target_price_display' => '¥' . number_format((float) ($line['target_price'] ?? 0), 4),
                'need_date' => (string) ($line['need_date'] ?? ''),
            ];
        }
        $quotes = [];
        foreach ((array) ($detail['quotes'] ?? []) as $quote) {
            if (!is_array($quote)) {
                continue;
            }
            $reasons = [];
            foreach ((array) ($quote['reasons'] ?? []) as $reason) {
                if (is_array($reason)) {
                    $reasons[] = [
                        'code' => (string) ($reason['code'] ?? ''),
                        'severity' => (string) ($reason['severity'] ?? 'info'),
                        'message' => (string) ($reason['message'] ?? ''),
                    ];
                }
            }
            $quotes[] = [
                'quote_no' => (string) ($quote['quote_no'] ?? $quote['quote_code'] ?? ''),
                'supplier_code' => (string) ($quote['supplier_code'] ?? ''),
                'supplier_name' => (string) ($quote['supplier_name'] ?? ''),
                'status' => (string) ($quote['status'] ?? 'submitted'),
                'status_label' => (string) ($quote['status_label'] ?? ''),
                'valid' => (bool) ($quote['valid'] ?? false),
                'valid_label' => (string) ($quote['valid_label'] ?? ''),
                'subtotal_display' => (string) ($quote['subtotal_display'] ?? '¥0.00'),
                'total_display' => (string) ($quote['total_display'] ?? '¥0.00'),
                'lead_days_max' => (int) ($quote['lead_days_max'] ?? 0),
                'payment_days' => (int) ($quote['payment_days'] ?? 0),
                'tax_rate' => (float) ($quote['tax_rate'] ?? 0),
                'valid_until' => (string) ($quote['valid_until'] ?? ''),
                'reasons' => $reasons,
                'reason_summary' => $reasons === [] ? '无告警' : implode('、', array_map(static fn (array $r): string => (string) $r['code'], $reasons)),
            ];
        }
        return [
            'rfq_no' => (string) ($rfq['rfq_no'] ?? ''),
            'requirement_no' => (string) ($rfq['requirement_no'] ?? ''),
            'title' => (string) ($rfq['title'] ?? ''),
            'currency' => (string) ($rfq['currency'] ?? 'CNY'),
            'status' => (string) ($rfq['status'] ?? 'draft'),
            'status_label' => (string) ($rfq['status_label'] ?? ''),
            'deadline_display' => (string) ($rfq['deadline_display'] ?? '—'),
            'invited_count' => (int) ($rfq['invited_count'] ?? 0),
            'quote_count' => (int) ($rfq['quote_count'] ?? 0),
            'lines' => $lines,
            'line_count' => count($lines),
            'quotes' => $quotes,
            'valid_quote_count' => (int) ($detail['valid_quote_count'] ?? 0),
            'compare_ready' => (bool) ($detail['compare_ready'] ?? false),
        ];
    }

    /**
     * @param mixed $comparison PriceComparisonService::compare() 结果
     * @param mixed $latest PriceComparisonService::latest() 结果
     * @return array<string,mixed>|null
     */
    private static function comparisonModel(mixed $comparison, mixed $latest): ?array
    {
        $snapshot = null;
        $ranking = [];
        $summary = [];
        if (is_array($comparison)) {
            $snapshot = is_array($comparison['snapshot'] ?? null) ? $comparison['snapshot'] : null;
            $ranking = (array) ($comparison['ranking'] ?? []);
            $summary = (array) ($comparison['summary'] ?? []);
        } elseif (is_array($latest) && is_array($latest['snapshot'] ?? null)) {
            $snapshot = $latest['snapshot'];
            $ranking = (array) ($snapshot['ranking'] ?? []);
            $summary = [
                'eligible_count' => (int) ($snapshot['eligible_count'] ?? 0),
                'quote_count' => (int) ($snapshot['quote_count'] ?? 0),
                'best_overall' => (string) ($snapshot['best_supplier_code'] ?? ''),
                'lowest_total' => (float) ($snapshot['lowest_total'] ?? 0),
                'highest_total' => 0.0,
                'potential_vs_budget' => (float) ($snapshot['savings_amount'] ?? 0),
                'award_ready' => (int) ($snapshot['eligible_count'] ?? 0) > 0,
            ];
        }
        if ($snapshot === null && $ranking === [] && $summary === []) {
            return null;
        }
        $rows = [];
        foreach ($ranking as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rows[] = [
                'supplier_code' => (string) ($row['supplier_code'] ?? ''),
                'supplier_name' => (string) ($row['supplier_name'] ?? ''),
                'rank' => (int) ($row['rank'] ?? 0),
                'composite_score' => number_format((float) ($row['composite_score'] ?? 0), 2),
                'total_display' => '¥' . number_format((float) ($row['total'] ?? ($row['awarded_total'] ?? 0)), 2),
                'lead_days_max' => (int) ($row['lead_days_max'] ?? 0),
                'payment_days' => (int) ($row['payment_days'] ?? 0),
            ];
        }
        return [
            'comparison_key' => (string) ($snapshot['comparison_key'] ?? ''),
            'status' => (string) ($snapshot['status'] ?? 'computed'),
            'award_mode' => (string) ($snapshot['award_mode'] ?? 'auto'),
            'eligible_count' => (int) ($summary['eligible_count'] ?? 0),
            'quote_count' => (int) ($summary['quote_count'] ?? 0),
            'best_overall' => (string) ($summary['best_overall'] ?? ''),
            'lowest_total_display' => '¥' . number_format((float) ($summary['lowest_total'] ?? 0), 2),
            'highest_total_display' => '¥' . number_format((float) ($summary['highest_total'] ?? 0), 2),
            'savings_display' => '¥' . number_format((float) ($summary['potential_vs_budget'] ?? 0), 2),
            'award_ready' => (bool) ($summary['award_ready'] ?? false),
            'ranking' => $rows,
            'updated_at' => (string) ($snapshot['updated_at'] ?? ''),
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
            'requirement_no' => (string) ($query['requirement_no'] ?? ''),
            'cursor' => (string) ($query['cursor'] ?? ''),
            'rfq_no' => (string) ($query['rfq_no'] ?? ''),
        ], static fn (string $value): bool => $value !== '');
        foreach ($overrides as $key => $value) {
            if ($value === null || $value === '') {
                unset($params[$key]);
            } else {
                $params[$key] = (string) $value;
            }
        }
        return '/buyer/rfqs' . ($params === [] ? '' : '?' . http_build_query($params));
    }
}

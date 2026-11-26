<?php
declare(strict_types=1);

/**
 * 搜索埋点看板视图模型（M04 F09）：/admin/search-analytics 的四态 + KPI + 事件表 + 三栏榜。
 *
 * 只做视图组合，不连数据库、不写 SQL；数据来自 SearchAnalyticsService::dashboard()。
 * 页面、键盘交互与 /admin/search-analytics/events.json 共用同一份模型：
 * - ready/loading/empty/error 四态齐备；
 * - 事件表在 390px 下由 CSS 转卡片列表（不横向滚动），行可键盘聚焦；
 * - 结果区预留高度 + 骨架屏，异步翻页不产生布局抖动。
 */
final class SearchAnalyticsPageData
{
    public const PAGE_SIZE = 20;
    public const RESERVED_HEIGHT_PX = 520;
    public const MOBILE_WIDTH = 390;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /**
     * @param array<string,mixed> $dashboard SearchAnalyticsService::dashboard() 的 data
     * @param array<string,mixed> $query 已归一化查询
     * @param array{state?:string,error?:string,source?:string} $context
     * @return array<string,mixed>
     */
    public static function build(array $dashboard, array $query = [], array $context = []): array
    {
        $summary = is_array($dashboard['summary'] ?? null) ? $dashboard['summary'] : self::emptySummary();
        $events = is_array($dashboard['events'] ?? null) ? $dashboard['events'] : [];
        $rawItems = array_values(array_filter((array) ($events['items'] ?? []), 'is_array'));

        $state = (string) ($context['state'] ?? '');
        if (!in_array($state, self::states(), true)) {
            if (isset($context['error']) && (string) $context['error'] !== '') {
                $state = self::STATE_ERROR;
            } elseif ($rawItems === []) {
                $state = self::STATE_EMPTY;
            } else {
                $state = self::STATE_READY;
            }
        }
        if ($state === self::STATE_ERROR && (string) ($context['error'] ?? '') === '') {
            $context['error'] = '搜索埋点数据暂时不可用';
        }
        $error = $state === self::STATE_ERROR ? (string) ($context['error'] ?? '') : null;

        $labels = SearchAnalyticsService::eventLabels();
        $rows = [];
        foreach ($rawItems as $index => $item) {
            $type = (string) ($item['event_type'] ?? $item['event'] ?? '');
            $position = (int) ($item['position'] ?? 0);
            $resultId = (int) ($item['result_id'] ?? 0);
            $rows[] = [
                'index' => $index,
                'id' => (int) ($item['id'] ?? 0),
                'event' => $type,
                'event_label' => (string) ($item['event_label'] ?? ($labels[$type] ?? $type)),
                'query' => (string) ($item['query_text'] ?? $item['query'] ?? ''),
                'surface' => (string) ($item['surface'] ?? 'search'),
                'click' => $resultId > 0 ? $resultId . '@' . $position : '—',
                'occurred_at' => (string) ($item['occurred_at'] ?? ''),
                'detail_url' => (string) ($item['detail_url'] ?? '/admin/search-analytics?event=' . rawurlencode($type)),
            ];
        }

        $eventCounts = (array) ($summary['by_event'] ?? []);
        $tabs = [];
        foreach ($labels as $type => $label) {
            $tabs[] = [
                'event' => $type,
                'label' => $label,
                'count' => (int) ($eventCounts[$type] ?? 0),
                'href' => self::href(['event' => $type], $query),
                'active' => (string) ($query['event'] ?? '') === $type,
            ];
        }

        $nextCursor = $events['next_cursor'] ?? null;
        return [
            'state' => $state,
            'rows' => $rows,
            'count' => count($rows),
            'total' => (int) ($summary['total'] ?? 0),
            'summary' => $summary,
            'kpis' => self::kpis($summary),
            'top_queries' => array_values(array_filter((array) ($dashboard['top_queries'] ?? []), 'is_array')),
            'zero_results' => array_values(array_filter((array) ($dashboard['zero_results'] ?? []), 'is_array')),
            'tabs' => $tabs,
            'filters' => [
                'q' => (string) ($query['q'] ?? ''),
                'event' => (string) ($query['event'] ?? ''),
                'surface' => (string) ($query['surface'] ?? ''),
                'window' => (string) ($query['window'] ?? '24h'),
            ],
            'options' => [
                'events' => $labels,
                'surfaces' => SearchAnalyticsService::surfaces(),
                'windows' => self::windowOptions(),
            ],
            'next_cursor' => is_string($nextCursor) && $nextCursor !== '' ? $nextCursor : null,
            'next_url' => is_string($nextCursor) && $nextCursor !== '' ? self::href(['cursor' => $nextCursor], $query) : null,
            'has_more' => is_string($nextCursor) && $nextCursor !== '',
            'empty' => $state === self::STATE_EMPTY,
            'loading' => $state === self::STATE_LOADING,
            'error' => $error,
            'notice' => match ($state) {
                self::STATE_EMPTY => '该筛选条件下暂无埋点事件；搜索请求产生后会实时出现在这里。',
                self::STATE_LOADING => '正在加载搜索埋点…',
                self::STATE_ERROR => (string) $error,
                default => '',
            },
            'source' => (string) ($context['source'] ?? 'sc_search_event'),
            'generated_at' => (string) ($dashboard['generated_at'] ?? date('c')),
            'aria' => [
                'section' => 'search-analytics',
                'results' => 'analytics-results',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
                'live' => 'analytics-live',
                'table' => 'analytics-table',
                'tablist' => 'analytics-tablist',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => self::layoutBudget(),
            'endpoint' => '/admin/search-analytics/events.json',
            'page_size' => self::PAGE_SIZE,
        ];
    }

    /** 无数据库时的演示数据：按 event/surface/q 过滤后返回，保持四态与字段完整，可交互体验。 */
    public static function demoDashboard(array $query = []): array
    {
        $now = time();
        $events = [
            ['id' => 6, 'event_type' => 'result_click', 'query_text' => '电阻 0603', 'surface' => 'search', 'result_id' => 42, 'position' => 1, 'occurred_at' => date('Y-m-d H:i:s', $now - 120)],
            ['id' => 5, 'event_type' => 'zero_result', 'query_text' => 'TE 连接器 12Pin', 'surface' => 'search', 'result_id' => 0, 'position' => 0, 'occurred_at' => date('Y-m-d H:i:s', $now - 300)],
            ['id' => 4, 'event_type' => 'search_query', 'query_text' => '电容 0805', 'surface' => 'page', 'result_id' => 0, 'position' => 0, 'occurred_at' => date('Y-m-d H:i:s', $now - 600)],
            ['id' => 3, 'event_type' => 'result_click', 'query_text' => '电容 0805', 'surface' => 'page', 'result_id' => 18, 'position' => 2, 'occurred_at' => date('Y-m-d H:i:s', $now - 900)],
            ['id' => 2, 'event_type' => 'search_query', 'query_text' => '电阻 0603', 'surface' => 'search', 'result_id' => 0, 'position' => 0, 'occurred_at' => date('Y-m-d H:i:s', $now - 1200)],
            ['id' => 1, 'event_type' => 'search_query', 'query_text' => '电感 10uH', 'surface' => 'suggest', 'result_id' => 0, 'position' => 0, 'occurred_at' => date('Y-m-d H:i:s', $now - 1800)],
        ];
        $eventFilter = trim((string) ($query['event'] ?? ''));
        $surfaceFilter = trim((string) ($query['surface'] ?? ''));
        $qFilter = trim((string) ($query['q'] ?? ''));
        $filtered = array_values(array_filter($events, static function (array $row) use ($eventFilter, $surfaceFilter, $qFilter): bool {
            if ($eventFilter !== '' && $row['event_type'] !== $eventFilter) {
                return false;
            }
            if ($surfaceFilter !== '' && $row['surface'] !== $surfaceFilter) {
                return false;
            }
            return $qFilter === '' || mb_stripos($row['query_text'], $qFilter) !== false;
        }));
        $labels = SearchAnalyticsService::eventLabels();
        $byEvent = ['search_query' => 0, 'result_click' => 0, 'zero_result' => 0];
        $counts = [];
        $zeroCounts = [];
        $unique = [];
        foreach ($filtered as $i => $row) {
            $filtered[$i]['event_label'] = $labels[$row['event_type']] ?? $row['event_type'];
            $filtered[$i]['detail_url'] = '/admin/search-analytics?event=' . rawurlencode($row['event_type']) . '&q=' . rawurlencode($row['query_text']);
            $byEvent[$row['event_type']] = ($byEvent[$row['event_type']] ?? 0) + 1;
            $counts[$row['query_text']] = ($counts[$row['query_text']] ?? 0) + 1;
            $unique[$row['query_text']] = true;
            if ($row['event_type'] === 'zero_result') {
                $zeroCounts[$row['query_text']] = ($zeroCounts[$row['query_text']] ?? 0) + 1;
            }
        }
        arsort($counts);
        $topQueries = [];
        foreach (array_slice($counts, 0, 8, true) as $term => $count) {
            $topQueries[] = ['query' => (string) $term, 'count' => $count, 'zero_results' => $zeroCounts[$term] ?? 0];
        }
        $zeroResults = [];
        foreach ($zeroCounts as $term => $count) {
            $zeroResults[] = ['query' => (string) $term, 'count' => $count];
        }
        $searches = (int) ($byEvent['search_query'] ?? 0);
        return [
            'summary' => [
                'total' => count($filtered),
                'by_event' => $byEvent,
                'unique_queries' => count($unique),
                'zero_result_rate' => $searches > 0 ? round($byEvent['zero_result'] / $searches, 4) : 0.0,
                'click_through_rate' => $searches > 0 ? round($byEvent['result_click'] / $searches, 4) : 0.0,
            ],
            'events' => ['items' => $filtered, 'count' => count($filtered), 'next_cursor' => null, 'has_more' => false, 'limit' => self::PAGE_SIZE],
            'top_queries' => $topQueries,
            'zero_results' => $zeroResults,
            'query' => [
                'event' => $eventFilter,
                'surface' => $surfaceFilter,
                'q' => $qFilter,
                'window' => in_array((string) ($query['window'] ?? '24h'), SearchAnalyticsService::WINDOWS, true) ? (string) $query['window'] : '24h',
                'since' => date('Y-m-d H:i:s', $now - 86400),
                'until' => '',
                'cursor' => '',
                'limit' => self::PAGE_SIZE,
            ],
            'generated_at' => date('c'),
        ];
    }

    /** 空看板（错误态/空态占位，字段与正常一致）。 */
    public static function emptyDashboard(): array
    {
        return [
            'summary' => self::emptySummary(),
            'events' => ['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'limit' => self::PAGE_SIZE],
            'top_queries' => [],
            'zero_results' => [],
            'query' => ['event' => '', 'surface' => '', 'q' => '', 'window' => '24h', 'since' => '', 'until' => '', 'cursor' => '', 'limit' => self::PAGE_SIZE],
            'generated_at' => date('c'),
        ];
    }

    /** @return array{total:int,by_event:array<string,int>,unique_queries:int,zero_result_rate:float,click_through_rate:float} */
    public static function emptySummary(): array
    {
        return [
            'total' => 0,
            'by_event' => ['search_query' => 0, 'result_click' => 0, 'zero_result' => 0],
            'unique_queries' => 0,
            'zero_result_rate' => 0.0,
            'click_through_rate' => 0.0,
        ];
    }

    /** @return array<int,array{key:string,label:string,value:string,hint:string}> */
    public static function kpis(array $summary): array
    {
        $byEvent = (array) ($summary['by_event'] ?? []);
        return [
            ['key' => 'total', 'label' => '事件总量', 'value' => number_format((int) ($summary['total'] ?? 0)), 'hint' => '窗口内全部埋点'],
            ['key' => 'queries', 'label' => '独立查询词', 'value' => number_format((int) ($summary['unique_queries'] ?? 0)), 'hint' => '去重后的 query_text'],
            ['key' => 'zero_rate', 'label' => '零结果率', 'value' => self::percent((float) ($summary['zero_result_rate'] ?? 0)), 'hint' => '零结果 / 搜索请求'],
            ['key' => 'ctr', 'label' => '点击率', 'value' => self::percent((float) ($summary['click_through_rate'] ?? 0)), 'hint' => '结果点击 / 搜索请求（点击事件 ' . (int) ($byEvent['result_click'] ?? 0) . '）'],
        ];
    }

    public static function percent(float $rate): string
    {
        $rate = max(0.0, min(1.0, $rate));
        return number_format($rate * 100, 1) . '%';
    }

    /** @return array<string,string> */
    public static function windowOptions(): array
    {
        return ['1h' => '最近 1 小时', '24h' => '最近 24 小时', '7d' => '最近 7 天', '30d' => '最近 30 天', 'all' => '全部'];
    }

    /** @return array<string,string> */
    public static function keyboardMap(): array
    {
        return [
            '/' => 'focus_filter',
            'Escape' => 'reset_filter',
            'ArrowDown' => 'next_row',
            'ArrowUp' => 'previous_row',
            'Home' => 'first_row',
            'End' => 'last_row',
            'Enter' => 'open_row',
            'ArrowLeft' => 'previous_tab',
            'ArrowRight' => 'next_tab',
        ];
    }

    /** 390px 视口预算：KPI 两列、事件表转卡片、点击区 44px、无横向滚动。 */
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
            'ready/loading/empty/error 四态齐备；错误态带重试链接',
            'KPI 4 项（总量/独立查询词/零结果率/点击率），口径与 SearchAnalyticsService 一致',
            '事件表语义化（caption/th scope），390px 转卡片列表，点击区 ≥44px',
            '结果区预留 520px 高度 + 骨架屏，异步加载不产生布局抖动',
            '键盘：/ 聚焦筛选、Esc 重置、↑/↓/Home/End 行导航、←/→ 切换事件 Tab、Enter 打开',
        ];
    }

    /** @param array<string,mixed> $overrides @param array<string,mixed> $query */
    private static function href(array $overrides, array $query): string
    {
        $params = array_filter([
            'q' => (string) ($query['q'] ?? ''),
            'event' => (string) ($query['event'] ?? ''),
            'surface' => (string) ($query['surface'] ?? ''),
            'window' => (string) ($query['window'] ?? '24h'),
        ], static fn (string $v): bool => $v !== '');
        foreach ($overrides as $key => $value) {
            $value = (string) $value;
            if ($value === '') {
                unset($params[$key]);
            } else {
                $params[$key] = $value;
            }
        }
        return '/admin/search-analytics' . ($params === [] ? '' : '?' . http_build_query($params));
    }
}

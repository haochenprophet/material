<?php
declare(strict_types=1);

/**
 * 搜索降级与兜底页面视图模型（M04 F10）：/admin/search-degradation 的四态 + 降级预览 + 快照/探针。
 *
 * 只做视图组合，数据来自 SearchFallbackService；页面、键盘交互与
 * /admin/search-degradation/{status,history,snapshots}.json 共用同一份模型。
 * - 降级模式可预览（?preview=normal|cache_only|db_fallback|filters_only），仅影响展示不写库；
 * - 快照/探针列表在 390px 下转卡片，无横向滚动；
 * - 结果区预留高度 + 骨架屏，异步刷新不产生布局抖动。
 */
final class SearchDegradationPageData
{
    public const RESERVED_HEIGHT_PX = 460;
    public const MOBILE_WIDTH = 390;
    public const PAGE_SIZE = 20;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    public const PREVIEWS = ['normal', 'cache_only', 'db_fallback', 'filters_only'];

    /**
     * @param array<string,mixed> $dashboard ['status'=>...,'snapshots'=>...,'history'=>...]
     * @param array<string,mixed> $query
     * @param array{state?:string,error?:string,source?:string,preview?:string} $context
     * @return array<string,mixed>
     */
    public static function build(array $dashboard, array $query = [], array $context = []): array
    {
        $status = is_array($dashboard['status'] ?? null) ? $dashboard['status'] : self::defaultStatus();
        $snapshots = is_array($dashboard['snapshots'] ?? null) ? $dashboard['snapshots'] : ['items' => [], 'next_cursor' => null];
        $history = is_array($dashboard['history'] ?? null) ? $dashboard['history'] : ['items' => [], 'next_cursor' => null];
        $snapshotItems = array_values(array_filter((array) ($snapshots['items'] ?? []), 'is_array'));
        $historyItems = array_values(array_filter((array) ($history['items'] ?? []), 'is_array'));

        $state = (string) ($context['state'] ?? '');
        if (!in_array($state, self::states(), true)) {
            if (isset($context['error']) && (string) $context['error'] !== '') {
                $state = self::STATE_ERROR;
            } elseif ($snapshotItems === [] && $historyItems === []) {
                $state = self::STATE_EMPTY;
            } else {
                $state = self::STATE_READY;
            }
        }
        if ($state === self::STATE_ERROR && (string) ($context['error'] ?? '') === '') {
            $context['error'] = '降级与兜底数据暂时不可用';
        }
        $error = $state === self::STATE_ERROR ? (string) ($context['error'] ?? '') : null;

        $mode = (string) ($status['mode'] ?? 'normal');
        if (!in_array($mode, SearchDegradationPolicy::MODES, true)) {
            $mode = 'normal';
        }
        $preview = (string) ($context['preview'] ?? '');
        $previewActive = in_array($preview, self::PREVIEWS, true);

        $snapshotRows = [];
        foreach ($snapshotItems as $index => $item) {
            $expired = (bool) ($item['expired'] ?? false);
            $snapshotRows[] = [
                'index' => $index,
                'id' => (int) ($item['id'] ?? 0),
                'cache_key' => (string) ($item['cache_key'] ?? ''),
                'cache_key_short' => self::shortKey((string) ($item['cache_key'] ?? '')),
                'query' => (string) ($item['query'] ?? ''),
                'mode' => (string) ($item['mode'] ?? 'cache_only'),
                'result_count' => (int) ($item['result_count'] ?? 0),
                'expires_at' => (string) ($item['expires_at'] ?? ''),
                'updated_at' => (string) ($item['updated_at'] ?? ''),
                'expired' => $expired,
                'detail_url' => '/admin/search-degradation?q=' . rawurlencode((string) ($item['query'] ?? '')),
            ];
        }
        $historyRows = [];
        foreach ($historyItems as $item) {
            $historyRows[] = [
                'id' => (int) ($item['id'] ?? 0),
                'snapshot_id' => (string) ($item['snapshot_id'] ?? ''),
                'captured_at' => (string) ($item['captured_at'] ?? ''),
                'search_ok' => (bool) ($item['search_ok'] ?? false),
                'cache_ok' => (bool) ($item['cache_ok'] ?? false),
                'db_ok' => (bool) ($item['db_ok'] ?? false),
                'index_lag_seconds' => (int) ($item['index_lag_seconds'] ?? 0),
                'mode' => (string) ($item['mode'] ?? ''),
            ];
        }

        $tabs = [];
        foreach (self::PREVIEWS as $candidate) {
            $tabs[] = [
                'mode' => $candidate,
                'label' => SearchFallbackService::modeLabels()[$candidate] ?? $candidate,
                'description' => SearchFallbackService::modeDescriptions()[$candidate] ?? '',
                'active' => ($previewActive ? $preview : $mode) === $candidate,
                'href' => '/admin/search-degradation?preview=' . rawurlencode($candidate),
            ];
        }

        $snapshotNext = $snapshots['next_cursor'] ?? null;
        $historyNext = $history['next_cursor'] ?? null;
        $health = is_array($status['health'] ?? null) ? $status['health'] : [];
        return [
            'state' => $state,
            'mode' => $mode,
            'mode_label' => (string) ($status['mode_label'] ?? (SearchFallbackService::modeLabels()[$mode] ?? $mode)),
            'mode_description' => SearchFallbackService::modeDescriptions()[$mode] ?? '',
            'preview' => $previewActive ? $preview : null,
            'notice' => (string) ($status['notice'] ?? ''),
            'allow_keyword' => (bool) ($status['allow_keyword'] ?? true),
            'max_results' => (int) ($status['max_results'] ?? 100),
            'ttl' => (int) ($status['ttl'] ?? 0),
            'health' => [
                'search_ok' => (bool) ($health['search_ok'] ?? true),
                'cache_ok' => (bool) ($health['cache_ok'] ?? true),
                'db_ok' => (bool) ($health['db_ok'] ?? true),
                'index_lag_seconds' => (int) ($health['index_lag_seconds'] ?? 0),
                'source' => (string) ($health['source'] ?? 'default'),
                'captured_at' => (string) ($health['captured_at'] ?? ''),
            ],
            'lag_thresholds' => is_array($status['lag_thresholds'] ?? null) ? $status['lag_thresholds'] : SearchDegradationPolicy::lagThresholds(),
            'summary' => is_array($status['snapshots'] ?? null) ? $status['snapshots'] : [
                'snapshots_total' => 0,
                'snapshots_active' => 0,
                'snapshots_expired' => 0,
                'health_snapshots' => 0,
            ],
            'kpis' => self::kpis($status),
            'tabs' => $tabs,
            'snapshot_rows' => $snapshotRows,
            'snapshot_count' => count($snapshotRows),
            'history_rows' => $historyRows,
            'history_count' => count($historyRows),
            'filters' => ['q' => (string) ($query['q'] ?? ''), 'preview' => $previewActive ? $preview : ''],
            'snapshot_next_url' => is_string($snapshotNext) && $snapshotNext !== ''
                ? '/admin/search-degradation?' . http_build_query(array_filter(['q' => (string) ($query['q'] ?? ''), 'cursor' => $snapshotNext]))
                : null,
            'history_next_url' => is_string($historyNext) && $historyNext !== ''
                ? '/admin/search-degradation?history_cursor=' . rawurlencode($historyNext)
                : null,
            'has_more_snapshots' => is_string($snapshotNext) && $snapshotNext !== '',
            'has_more_history' => is_string($historyNext) && $historyNext !== '',
            'empty' => $state === self::STATE_EMPTY,
            'loading' => $state === self::STATE_LOADING,
            'error' => $error,
            'notice_text' => match ($state) {
                self::STATE_EMPTY => '暂无结果快照与探针记录；主搜索不可用时会自动写入最近可用结果。',
                self::STATE_LOADING => '正在刷新降级状态…',
                self::STATE_ERROR => (string) $error,
                default => '',
            },
            'source' => (string) ($context['source'] ?? 'sc_search_fallback_result'),
            'generated_at' => (string) ($status['generated_at'] ?? date('c')),
            'aria' => [
                'section' => 'search-degradation',
                'results' => 'degradation-results',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
                'live' => 'degradation-live',
                'tablist' => 'degradation-tablist',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => self::layoutBudget(),
            'status_endpoint' => '/admin/search-degradation/status.json',
            'history_endpoint' => '/admin/search-degradation/history.json',
            'snapshots_endpoint' => '/admin/search-degradation/snapshots.json',
            'page_size' => self::PAGE_SIZE,
        ];
    }

    /** 无数据库/演示：保留完整结构，便于交互验收。 */
    public static function demoDashboard(): array
    {
        $now = time();
        return [
            'status' => self::defaultStatus(),
            'snapshots' => ['items' => [
                ['id' => 3, 'cache_key' => SearchCachePolicy::key(['q' => '电阻 0603']), 'query' => '电阻 0603', 'mode' => 'cache_only', 'result_count' => 12, 'expires_at' => date('Y-m-d H:i:s', $now + 20), 'updated_at' => date('Y-m-d H:i:s', $now - 10), 'expired' => false],
                ['id' => 2, 'cache_key' => SearchCachePolicy::key(['q' => 'TE 连接器']), 'query' => 'TE 连接器', 'mode' => 'db_fallback', 'result_count' => 4, 'expires_at' => date('Y-m-d H:i:s', $now - 30), 'updated_at' => date('Y-m-d H:i:s', $now - 90), 'expired' => true],
                ['id' => 1, 'cache_key' => SearchCachePolicy::key(['q' => '']), 'query' => '', 'mode' => 'cache_only', 'result_count' => 24, 'expires_at' => date('Y-m-d H:i:s', $now + 5), 'updated_at' => date('Y-m-d H:i:s', $now - 25), 'expired' => false],
            ], 'next_cursor' => null, 'has_more' => false],
            'history' => ['items' => [
                ['id' => 2, 'snapshot_id' => 'hs_demo0002', 'captured_at' => date('Y-m-d H:i:s', $now - 60), 'search_ok' => false, 'cache_ok' => true, 'db_ok' => true, 'index_lag_seconds' => 0, 'mode' => 'cache_only'],
                ['id' => 1, 'snapshot_id' => 'hs_demo0001', 'captured_at' => date('Y-m-d H:i:s', $now - 300), 'search_ok' => true, 'cache_ok' => true, 'db_ok' => true, 'index_lag_seconds' => 12, 'mode' => 'normal'],
            ], 'next_cursor' => null, 'has_more' => false],
        ];
    }

    /** @return array<string,mixed> */
    public static function emptyDashboard(): array
    {
        return [
            'status' => self::defaultStatus(),
            'snapshots' => ['items' => [], 'next_cursor' => null, 'has_more' => false],
            'history' => ['items' => [], 'next_cursor' => null, 'has_more' => false],
        ];
    }

    /** @return array<string,mixed> */
    public static function defaultStatus(): array
    {
        return [
            'mode' => 'normal',
            'mode_label' => '正常',
            'allow_keyword' => true,
            'max_results' => 100,
            'ttl' => 0,
            'notice' => '',
            'health' => ['search_ok' => true, 'cache_ok' => true, 'db_ok' => true, 'index_lag_seconds' => 0, 'source' => 'default', 'captured_at' => ''],
            'snapshots' => ['snapshots_total' => 0, 'snapshots_active' => 0, 'snapshots_expired' => 0, 'health_snapshots' => 0],
            'lag_thresholds' => SearchDegradationPolicy::lagThresholds(),
            'cache_key_example' => SearchCachePolicy::key(['q' => '']),
            'source' => 'default',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<int,array{key:string,label:string,value:string,hint:string}> */
    public static function kpis(array $status): array
    {
        $summary = is_array($status['snapshots'] ?? null) ? $status['snapshots'] : [];
        return [
            ['key' => 'mode', 'label' => '当前降级模式', 'value' => (string) ($status['mode_label'] ?? '正常'), 'hint' => 'SearchDegradationPolicy 判定'],
            ['key' => 'active', 'label' => '可用结果快照', 'value' => number_format((int) ($summary['snapshots_active'] ?? 0)), 'hint' => 'TTL 内可兜底'],
            ['key' => 'expired', 'label' => '过期快照', 'value' => number_format((int) ($summary['snapshots_expired'] ?? 0)), 'hint' => '只统计不删除'],
            ['key' => 'probes', 'label' => '健康探针', 'value' => number_format((int) ($summary['health_snapshots'] ?? 0)), 'hint' => '失败自动记录'],
        ];
    }

    /** @return array<string,string> */
    public static function keyboardMap(): array
    {
        return [
            'ArrowLeft' => 'previous_mode',
            'ArrowRight' => 'next_mode',
            'Home' => 'first_mode',
            'End' => 'last_mode',
            'r' => 'refresh_status',
            'Escape' => 'clear_preview',
        ];
    }

    /** 390px 视口预算：健康卡两列、快照/探针表转卡片、点击区 44px。 */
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
            '降级模式四档预览（仅展示）：normal / cache_only / db_fallback / filters_only',
            '健康矩阵三项（搜索/缓存/DB）+ 索引延迟，阈值 warn=30s / critical=300s',
            '快照过期只标记不删除；写 health 探针由 POST /api/v1/search/degradation/probe 完成',
            '390px 下健康卡两列、表格转卡片，点击区 ≥44px，结果区预留 460px 高度',
            '键盘：←/→ 切换模式预览、Home/End 首尾、r 刷新状态、Esc 清除预览',
        ];
    }

    private static function shortKey(string $cacheKey): string
    {
        if ($cacheKey === '') {
            return '—';
        }
        return strlen($cacheKey) > 14 ? substr($cacheKey, 0, 6) . '…' . substr($cacheKey, -4) : $cacheKey;
    }
}

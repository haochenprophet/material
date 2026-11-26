<?php
declare(strict_types=1);

/**
 * 搜索缓存运维页视图模型（M04 F08 交互）：/admin/search-cache 的缓存条目 / 策略 / 操作三块。
 *
 * 只做视图组合；真实读写在 FileSearchCache，key/TTL 规则来自 SearchCachePolicy。
 * - ready/loading/empty/error 四态齐备；
 * - 条目表 390px 转卡片，点击区 ≥44px，不横向滚动；
 * - 预热/失效表单在无脚本时 POST 原样提交（服务端重定向），有脚本时异步执行并播报。
 */
final class SearchCachePageData
{
    public const RESERVED_HEIGHT_PX = 420;
    public const MOBILE_WIDTH = 390;
    public const ENTRY_LIMIT = 50;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /**
     * @param array<string,mixed> $stats FileSearchCache::stats()
     * @param array<int,array<string,mixed>> $entries FileSearchCache::entries()
     * @param array{q?:string,surface?:string,role?:string,tab?:string,prefix?:string} $query
     * @param array{state?:string,error?:string,notice?:string,source?:string} $context
     * @return array<string,mixed>
     */
    public static function build(array $stats, array $entries, array $query = [], array $context = []): array
    {
        $rows = [];
        foreach ($entries as $entry) {
            $key = (string) ($entry['key'] ?? '');
            $state = 'active';
            if ((bool) ($entry['invalidated'] ?? false)) {
                $state = 'invalidated';
            } elseif ((bool) ($entry['expired'] ?? false)) {
                $state = 'expired';
            }
            $rows[] = [
                'key' => $key,
                'key_short' => strlen($key) > 16 ? substr($key, 0, 10) . '…' . substr($key, -4) : ($key !== '' ? $key : '—'),
                'ttl' => (int) ($entry['ttl'] ?? 0),
                'age' => (int) ($entry['age'] ?? 0),
                'expires_in' => (int) ($entry['expires_in'] ?? 0),
                'bytes' => (int) ($entry['bytes'] ?? 0),
                'state' => $state,
                'state_label' => ['active' => '可用', 'expired' => '已过期', 'invalidated' => '已失效'][$state],
            ];
        }

        $state = (string) ($context['state'] ?? '');
        if (!in_array($state, self::states(), true)) {
            if (isset($context['error']) && (string) $context['error'] !== '') {
                $state = self::STATE_ERROR;
            } elseif ($rows === []) {
                $state = self::STATE_EMPTY;
            } else {
                $state = self::STATE_READY;
            }
        }
        if ($state === self::STATE_ERROR && (string) ($context['error'] ?? '') === '') {
            $context['error'] = '搜索缓存数据暂时不可用';
        }
        $tab = (string) ($query['tab'] ?? 'entries');
        if (!in_array($tab, ['entries', 'policy'], true)) {
            $tab = 'entries';
        }
        $prefix = (string) ($query['prefix'] ?? 's:search:');
        if (!in_array($prefix, self::prefixOptions(), true)) {
            $prefix = 's:search:';
        }

        return [
            'state' => $state,
            'tab' => $tab,
            'rows' => $rows,
            'count' => count($rows),
            'stats' => [
                'dir' => (string) ($stats['dir'] ?? ''),
                'entries' => (int) ($stats['entries'] ?? 0),
                'active' => (int) ($stats['active'] ?? 0),
                'expired' => (int) ($stats['expired'] ?? 0),
                'bytes' => (int) ($stats['bytes'] ?? 0),
                'invalidations' => (int) ($stats['invalidations'] ?? 0),
                'oldest_age' => (int) ($stats['oldest_age'] ?? 0),
                'newest_age' => (int) ($stats['newest_age'] ?? 0),
            ],
            'kpis' => self::kpis($stats),
            'tabs' => [
                ['tab' => 'entries', 'label' => '缓存条目', 'href' => '/admin/search-cache?tab=entries', 'active' => $tab === 'entries'],
                ['tab' => 'policy', 'label' => '缓存策略', 'href' => '/admin/search-cache?tab=policy', 'active' => $tab === 'policy'],
            ],
            'policy' => self::policyRows(),
            'invalidation_prefixes' => SearchCachePolicy::invalidationPrefixes('search'),
            'prefix_options' => self::prefixOptions(),
            'prefix_labels' => self::prefixLabels(),
            'form' => [
                'q' => (string) ($query['q'] ?? ''),
                'surface' => (string) ($query['surface'] ?? 'search'),
                'role' => (string) ($query['role'] ?? 'public'),
                'prefix' => $prefix,
            ],
            'options' => [
                'surfaces' => SearchAnalyticsService::surfaces(),
                'roles' => ['public', 'buyer', 'seller', 'admin'],
            ],
            'empty' => $state === self::STATE_EMPTY,
            'loading' => $state === self::STATE_LOADING,
            'error' => $state === self::STATE_ERROR ? (string) ($context['error'] ?? '') : null,
            'notice' => (string) ($context['notice'] ?? ''),
            'notice_text' => match ($state) {
                self::STATE_EMPTY => '缓存为空：可在左侧表单预热一个查询，或等待搜索请求填充缓存。',
                self::STATE_LOADING => '正在刷新缓存条目…',
                self::STATE_ERROR => (string) ($context['error'] ?? '搜索缓存数据暂时不可用'),
                default => '',
            },
            'source' => (string) ($context['source'] ?? 'file_cache'),
            'aria' => [
                'section' => 'search-cache',
                'results' => 'cache-results',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
                'live' => 'cache-live',
                'tablist' => 'cache-tablist',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => self::layoutBudget(),
            'key_example' => SearchCachePolicy::key(['q' => '']),
            'prewarm_endpoint' => '/admin/search-cache/prewarm',
            'invalidate_endpoint' => '/admin/search-cache/invalidate',
            'stats_endpoint' => '/admin/search-cache/stats.json',
            'generated_at' => date('c'),
        ];
    }

    /** @param array<string,mixed> $stats @return array<int,array{key:string,label:string,value:string,hint:string}> */
    public static function kpis(array $stats): array
    {
        return [
            ['key' => 'entries', 'label' => '缓存条目', 'value' => number_format((int) ($stats['entries'] ?? 0)), 'hint' => '文件缓存总数'],
            ['key' => 'active', 'label' => '可用条目', 'value' => number_format((int) ($stats['active'] ?? 0)), 'hint' => 'TTL 内且未失效'],
            ['key' => 'expired', 'label' => '过期条目', 'value' => number_format((int) ($stats['expired'] ?? 0)), 'hint' => '只统计不删除'],
            ['key' => 'bytes', 'label' => '占用空间', 'value' => self::bytes((int) ($stats['bytes'] ?? 0)), 'hint' => '单条上限 256KB'],
        ];
    }

    /** @return array<int,array{name:string,ttl:int,scene:string}> */
    public static function policyRows(): array
    {
        return [
            ['name' => '热词结果', 'ttl' => SearchCachePolicy::TTL_HOT, 'scene' => '命中率高的查询，短 TTL 保新鲜'],
            ['name' => '普通结果', 'ttl' => SearchCachePolicy::TTL_NORMAL, 'scene' => '默认搜索读缓存'],
            ['name' => '空结果负缓存', 'ttl' => SearchCachePolicy::TTL_EMPTY, 'scene' => '防缓存穿透，避免反复打空查询'],
            ['name' => '降级结果', 'ttl' => SearchCachePolicy::TTL_FALLBACK, 'scene' => 'db_fallback 结果只缓存 5s'],
            ['name' => '仅筛选', 'ttl' => 0, 'scene' => 'filters_only 不缓存'],
        ];
    }

    /** @return array<int,string> */
    public static function prefixOptions(): array
    {
        return ['s:search:', 's:suggest:', 's:category:', 's:'];
    }

    /** @return array<string,string> */
    public static function prefixLabels(): array
    {
        return [
            's:search:' => '搜索场景（surface=search）',
            's:suggest:' => '建议场景（surface=suggest）',
            's:category:' => '品类场景（surface=category）',
            's:' => '全部搜索缓存',
        ];
    }

    /** @return array<string,string> */
    public static function keyboardMap(): array
    {
        return [
            'ArrowLeft' => 'previous_tab',
            'ArrowRight' => 'next_tab',
            'Home' => 'first_tab',
            'End' => 'last_tab',
            'r' => 'refresh_stats',
            'Escape' => 'clear_form',
            'Enter' => 'submit_form',
        ];
    }

    /** 390px：KPI 两列、条目表转卡片、点击区 44px、结果区预留高度。 */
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
            'key = surface|role|query|filters 规范化后 sha256 前 32 位，文件名为 sha1(key)',
            'TTL 分级：热词 10s / 普通 60s / 空结果 30s / 降级 5s / 仅筛选不缓存',
            '失效使用墓碑前缀（s:search: 等），不删除文件；过期条目只统计不清理',
            '预热/失效表单无脚本时原样 POST，有脚本时异步执行并在 aria-live 区播报',
            '键盘：←/→ 切换条目/策略 Tab、r 刷新统计、Esc 清空表单、Enter 提交',
        ];
    }

    public static function bytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return round($bytes / (1024 * 1024), 2) . ' MB';
    }

    /** @return array<string,mixed> */
    public static function demoStats(): array
    {
        return [
            'dir' => STORAGE_PATH . '/cache/search',
            'entries' => 3,
            'active' => 2,
            'expired' => 1,
            'bytes' => 4096,
            'invalidations' => 1,
            'oldest_age' => 120,
            'newest_age' => 8,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public static function demoEntries(): array
    {
        return [
            ['key' => SearchCachePolicy::key(['q' => '']), 'ttl' => 60, 'age' => 8, 'expires_in' => 52, 'bytes' => 1536, 'expired' => false, 'invalidated' => false],
            ['key' => SearchCachePolicy::key(['q' => '电阻 0603']), 'ttl' => 10, 'age' => 4, 'expires_in' => 6, 'bytes' => 1024, 'expired' => false, 'invalidated' => false],
            ['key' => SearchCachePolicy::key(['q' => 'TE 连接器']), 'ttl' => 30, 'age' => 120, 'expires_in' => 0, 'bytes' => 1536, 'expired' => true, 'invalidated' => false],
        ];
    }
}

<?php
declare(strict_types=1);

/**
 * 搜索建议页/交互/API 的视图模型（M04 F04 搜索建议）。
 *
 * 页面、键盘交互与 /api/v1/search/suggest 共用同一份状态机：
 * - ready/loading/empty/error 四态齐备，服务端渲染与前端渐进增强一致；
 * - 键盘导航（上下/Home/End/Enter/Escape/Tab）纯函数化，便于单测；
 * - 列表区域按最大建议数预留高度，避免异步刷新造成布局抖动（CLS）；
 * - 390px 视口预算复用 ViewportBudget，点击区 ≥ 44px。
 */
final class SearchSuggestionPageData
{
    public const MAX_ITEMS = 8;
    public const OPTION_HEIGHT_PX = 44;
    public const RESERVED_HEIGHT_PX = 364; // 8 × 44 + 12px 面板内边距
    public const MAX_PREFIX_LENGTH = 40;
    public const MOBILE_WIDTH = 390;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /**
     * @param array<int,array{term:string,hits:int,type?:string}> $terms
     * @param array{mode?:string,error?:string,source?:string,took_ms?:float,request_id?:string} $state
     * @return array{
     *   mode:string,prefix:string,items:array<int,array<string,mixed>>,count:int,
     *   empty:bool,loading:bool,error:?string,source:string,notice:string,
     *   aria:array<string,string>,keyboard:array<string,string>,
     *   layout:array<string,mixed>,listbox_id:string,active_descendant:?string,
     *   endpoint:string,min_prefix:int
     * }
     */
    public static function build(array $terms, string $prefix, array $state = []): array
    {
        $prefix = self::normalizePrefix($prefix);
        $mode = (string) ($state['mode'] ?? self::STATE_READY);
        if (!in_array($mode, self::states(), true)) {
            $mode = self::STATE_READY;
        }
        $source = (string) ($state['source'] ?? 'index_terms');
        $error = $mode === self::STATE_ERROR ? trim((string) ($state['error'] ?? '')) : null;
        if ($mode === self::STATE_ERROR && $error === '') {
            $error = '建议服务暂时不可用';
        }

        $items = [];
        $notice = '';
        if ($mode === self::STATE_READY) {
            $items = SearchSuggestionBuilder::suggest($terms, $prefix, self::MAX_ITEMS);
            if ($items === []) {
                $mode = self::STATE_EMPTY;
                $notice = $prefix === '' ? '输入关键词获取搜索建议' : '没有匹配的建议词';
            }
        } elseif ($mode === self::STATE_EMPTY) {
            $notice = $prefix === '' ? '输入关键词获取搜索建议' : '没有匹配的建议词';
        } elseif ($mode === self::STATE_LOADING) {
            $notice = '正在加载建议…';
        }

        $layout = self::layoutBudget();
        return [
            'mode' => $mode,
            'prefix' => $prefix,
            'items' => $items,
            'count' => count($items),
            'empty' => $mode === self::STATE_EMPTY,
            'loading' => $mode === self::STATE_LOADING,
            'error' => $error,
            'source' => $source,
            'notice' => $notice,
            'aria' => [
                'combobox' => 'suggest-combobox',
                'input' => 'suggest-input',
                'listbox' => 'suggest-listbox',
                'option_prefix' => 'suggest-option-',
                'expanded' => $items === [] ? 'false' : 'true',
                'autocomplete' => 'list',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => $layout,
            'listbox_id' => 'suggest-listbox',
            'active_descendant' => $items === [] ? null : 'suggest-option-0',
            'endpoint' => '/api/v1/search/suggest',
            'min_prefix' => (int) SearchSuggestionBuilder::limits()['min_prefix'],
        ];
    }

    /** 从查询参数构造（页面与 API 共用） */
    public static function fromQuery(array $terms, array $query): array
    {
        $state = [];
        if (isset($query['mode']) && is_string($query['mode']) && $query['mode'] !== '') {
            $state['mode'] = $query['mode'];
        }
        if (isset($query['source']) && is_string($query['source'])) {
            $state['source'] = $query['source'];
        }
        return self::build($terms, (string) ($query['q'] ?? ''), $state);
    }

    /** API 输出：游标/建议/降级标记；不含 HTML */
    public static function apiPayload(array $terms, string $prefix, int $limit = self::MAX_ITEMS, string $source = 'index_terms'): array
    {
        $model = self::build($terms, $prefix, ['source' => $source]);
        $items = array_slice($model['items'], 0, max(1, min(self::MAX_ITEMS, $limit)));
        return [
            'query' => ['raw' => (string) ($prefix ?? ''), 'normalized' => $model['prefix']],
            'items' => array_map(static fn (array $row): array => [
                'term' => (string) $row['term'],
                'hits' => (int) $row['hits'],
                'type' => (string) ($row['type'] ?? 'prefix'),
                'value' => (string) $row['term'],
            ], $items),
            'total' => count($items),
            'empty' => $items === [],
            'mode' => $items === [] ? self::STATE_EMPTY : self::STATE_READY,
            'source' => $source,
            'min_prefix' => (int) SearchSuggestionBuilder::limits()['min_prefix'],
            'max_suggestions' => self::MAX_ITEMS,
        ];
    }

    /** 纯函数键盘导航：返回新的 active 索引；-1 表示没有选中项 */
    public static function move(int $activeIndex, string $key, int $count): int
    {
        if ($count <= 0) {
            return -1;
        }
        $max = $count - 1;
        return match ($key) {
            'ArrowDown' => $activeIndex < 0 ? 0 : min($max, $activeIndex + 1),
            'ArrowUp' => $activeIndex < 0 ? $max : max(0, $activeIndex - 1),
            'Home' => 0,
            'End' => $max,
            'Escape' => -1,
            default => $activeIndex < 0 ? -1 : min($max, $activeIndex),
        };
    }

    /** 交互状态机：输入/选择/关闭后应呈现的状态 */
    public static function transition(string $current, string $event): string
    {
        $states = self::states();
        if (!in_array($current, $states, true)) {
            $current = self::STATE_READY;
        }
        return match ($event) {
            'input' => self::STATE_LOADING,
            'loaded' => self::STATE_READY,
            'emptied' => self::STATE_EMPTY,
            'failed' => self::STATE_ERROR,
            'retry' => self::STATE_LOADING,
            'selected', 'dismissed' => self::STATE_READY,
            default => $current,
        };
    }

    /** 390px 视口预算（单列列表、44px 点击区、无横向滚动） */
    public static function layoutBudget(): array
    {
        $check = ViewportBudget::check([
            'viewport' => self::MOBILE_WIDTH,
            'columns' => 1,
            'card_min_width' => 0,
            'tap_target' => self::OPTION_HEIGHT_PX,
            'table' => false,
        ]);
        return [
            'reserved_height_px' => self::RESERVED_HEIGHT_PX,
            'option_height_px' => self::OPTION_HEIGHT_PX,
            'mobile_width' => self::MOBILE_WIDTH,
            'viewport_ok' => (bool) $check['ok'],
            'viewport_issues' => $check['issues'],
            'layout_shift_guard' => true,
            'css_min_height' => self::RESERVED_HEIGHT_PX . 'px',
            'columns_mobile' => 1,
        ];
    }

    public static function keyboardMap(): array
    {
        return [
            'ArrowDown' => 'next',
            'ArrowUp' => 'previous',
            'Home' => 'first',
            'End' => 'last',
            'Enter' => 'select',
            'Tab' => 'commit',
            'Escape' => 'dismiss',
        ];
    }

    public static function states(): array
    {
        return [self::STATE_READY, self::STATE_LOADING, self::STATE_EMPTY, self::STATE_ERROR];
    }

    /** 演示/降级词表（无索引数据时页面仍可体验建议） */
    public static function defaultTerms(): array
    {
        return [
            ['term' => '电阻 0603', 'hits' => 120, 'type' => 'material'],
            ['term' => '电阻 0805', 'hits' => 90, 'type' => 'material'],
            ['term' => '电阻 1206', 'hits' => 60, 'type' => 'material'],
            ['term' => '电容 0603', 'hits' => 80, 'type' => 'material'],
            ['term' => '连接器 TE', 'hits' => 70, 'type' => 'material'],
            ['term' => '连接器 4Pin', 'hits' => 45, 'type' => 'material'],
            ['term' => '二极管 1N4148', 'hits' => 40, 'type' => 'material'],
            ['term' => '电感 10uH', 'hits' => 30, 'type' => 'material'],
            ['term' => '深圳智能终端', 'hits' => 20, 'type' => 'enterprise'],
            ['term' => '华强北工业', 'hits' => 15, 'type' => 'store'],
        ];
    }

    public static function normalizePrefix(string $prefix): string
    {
        $prefix = mb_strtolower(trim($prefix));
        if (mb_strlen($prefix) > self::MAX_PREFIX_LENGTH) {
            $prefix = mb_substr($prefix, 0, self::MAX_PREFIX_LENGTH);
        }
        return $prefix;
    }

    public static function rules(): array
    {
        return [
            '建议 = 前缀匹配 ∪ 热度排序，最多 8 条，空前缀不请求',
            'ready/loading/empty/error 四态齐备，错误可重试',
            '键盘：上下/Home/End 移动，Enter 选择，Tab 提交，Escape 关闭',
            '390px 视口单列、点击区 44px，列表预留高度避免布局抖动',
        ];
    }
}

<?php
declare(strict_types=1);

/**
 * 企业名录页/交互视图模型（M04 F05）。
 *
 * 页面四态（ready/loading/empty/error）+ 键盘可达 + 390px 视口预算 + 列表区域预留高度。
 * 只做视图组合，不直连数据库；数据来自 EnterpriseDirectoryService。
 */
final class EnterpriseDirectoryPageData
{
    public const PAGE_SIZE = 24;
    public const RESERVED_HEIGHT_PX = 520;
    public const ROW_HEIGHT_PX = 56;
    public const MOBILE_WIDTH = 390;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /**
     * @param array<string,mixed> $result EnterpriseDirectoryService::directory() 输出
     * @param array{state?:string,error?:string,summary?:array<string,int>,facets?:array<string,mixed>,filters?:array<string,mixed>} $context
     */
    public static function build(array $result, array $context = []): array
    {
        $items = array_values(array_filter((array) ($result['items'] ?? []), 'is_array'));
        $filters = self::normalizeFilters((array) ($context['filters'] ?? ($result['query'] ?? [])));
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
        $error = $state === self::STATE_ERROR ? (string) ($context['error'] ?? '企业名录加载失败，请稍后重试') : null;
        $nextCursor = $result['next_cursor'] ?? null;
        $nextUrl = null;
        if (is_string($nextCursor) && $nextCursor !== '') {
            $params = array_filter([
                'q' => $filters['q'],
                'type' => $filters['type'],
                'industry' => $filters['industry'],
                'region' => $filters['region'],
                'scale' => $filters['scale'],
                'role' => $filters['role'],
                'before' => $nextCursor,
            ], static fn ($v): bool => $v !== '' && $v !== null);
            $nextUrl = '/enterprises' . ($params === [] ? '' : '?' . http_build_query($params));
        }
        return [
            'state' => $state,
            'items' => $items,
            'count' => count($items),
            'total' => (int) ($result['total'] ?? count($items)),
            'next_cursor' => is_string($nextCursor) ? $nextCursor : null,
            'next_url' => $nextUrl,
            'has_more' => (bool) ($result['has_more'] ?? ($nextCursor !== null)),
            'empty' => $state === self::STATE_EMPTY,
            'loading' => $state === self::STATE_LOADING,
            'error' => $error,
            'notice' => match ($state) {
                self::STATE_EMPTY => '没有匹配的企业；调整关键词/行业/地区后再试。',
                self::STATE_LOADING => '正在加载企业名录…',
                self::STATE_ERROR => (string) $error,
                default => '',
            },
            'filters' => $filters,
            'summary' => self::normalizeSummary((array) ($context['summary'] ?? [])),
            'facets' => (array) ($context['facets'] ?? ($result['facets'] ?? [])),
            'aria' => [
                'region' => 'enterprise-directory',
                'results' => 'enterprise-directory-results',
                'count' => 'enterprise-directory-count',
                'list' => 'enterprise-directory-list',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
            ],
            'keyboard' => self::keyboardMap(),
            'layout' => self::layoutBudget(),
            'row_height_px' => self::ROW_HEIGHT_PX,
            'page_size' => self::PAGE_SIZE,
        ];
    }

    public static function loading(array $filters = []): array
    {
        return self::build(['items' => [], 'total' => 0, 'next_cursor' => null], ['state' => self::STATE_LOADING, 'filters' => $filters]);
    }

    public static function error(string $message, array $filters = []): array
    {
        return self::build(['items' => [], 'total' => 0, 'next_cursor' => null], ['state' => self::STATE_ERROR, 'error' => $message, 'filters' => $filters]);
    }

    /** @return array<string,string> */
    public static function keyboardMap(): array
    {
        return [
            '/' => 'focus-search',
            'Escape' => 'clear-filters',
            'ArrowDown' => 'next-row',
            'ArrowUp' => 'previous-row',
            'Home' => 'first-row',
            'End' => 'last-row',
            'Enter' => 'open-row',
        ];
    }

    /** 移动端快捷操作（页面按钮/说明与 JS 共用） */
    public static function shortcuts(): array
    {
        return [
            ['key' => '/', 'label' => '聚焦搜索'],
            ['key' => 'Esc', 'label' => '清空筛选'],
            ['key' => '↑/↓', 'label' => '切换企业'],
            ['key' => 'Enter', 'label' => '打开详情'],
        ];
    }

    /** 390px 视口预算：单列卡片、44px 点击区、窄屏表格转卡片不横向滚动 */
    public static function layoutBudget(): array
    {
        $check = ViewportBudget::check([
            'viewport' => self::MOBILE_WIDTH,
            'columns' => 1,
            'card_min_width' => 0,
            'tap_target' => self::ROW_HEIGHT_PX,
            'table' => false,
        ]);
        return [
            'reserved_height_px' => self::RESERVED_HEIGHT_PX,
            'row_height_px' => self::ROW_HEIGHT_PX,
            'mobile_width' => self::MOBILE_WIDTH,
            'viewport_ok' => (bool) $check['ok'],
            'viewport_issues' => $check['issues'],
            'use_card_list' => true,
            'layout_shift_guard' => true,
            'css_min_height' => self::RESERVED_HEIGHT_PX . 'px',
        ];
    }

    public static function states(): array
    {
        return [self::STATE_READY, self::STATE_LOADING, self::STATE_EMPTY, self::STATE_ERROR];
    }

    /** @return array<string,string> */
    public static function normalizeFilters(array $filters): array
    {
        $out = [];
        foreach (['q', 'type', 'industry', 'region', 'scale', 'role'] as $key) {
            $out[$key] = trim((string) ($filters[$key] ?? ''));
        }
        $out['before'] = (string) ($filters['before'] ?? '');
        return $out;
    }

    /** @return array{active:int,buyers:int,sellers:int,total:int} */
    private static function normalizeSummary(array $summary): array
    {
        return [
            'active' => max(0, (int) ($summary['active'] ?? 0)),
            'buyers' => max(0, (int) ($summary['buyers'] ?? 0)),
            'sellers' => max(0, (int) ($summary['sellers'] ?? 0)),
            'total' => max(0, (int) ($summary['total'] ?? 0)),
        ];
    }

    public static function rules(): array
    {
        return [
            'ready/loading/empty/error 四态齐备，错误可重试且保留筛选条件',
            '键盘：/ 聚焦搜索，Esc 清空筛选，↑/↓ 切换企业，Enter 打开详情',
            '390px 单列卡片、点击区 ≥44px，表格在窄屏转卡片避免横向滚动',
            '结果区域预留 520px 高度，异步刷新不产生布局抖动',
        ];
    }
}

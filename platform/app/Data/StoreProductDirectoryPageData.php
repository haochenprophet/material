<?php
declare(strict_types=1);

/**
 * 店铺与商品页面视图模型（M04 F06）：/shops 四态 + 语义结构 + 390px 预算。
 * 只做视图组合，数据来自 StoreProductDirectoryService。
 */
final class StoreProductDirectoryPageData
{
    public const PAGE_SIZE = 24;
    public const RESERVED_HEIGHT_PX = 320;
    public const CARD_MIN_WIDTH_PX = 240;
    public const MOBILE_WIDTH = 390;

    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';

    /**
     * @param array<string,mixed> $result StoreProductDirectoryService::stores() 输出
     * @param array{state?:string,error?:string,summary?:array<string,int>} $context
     */
    public static function build(array $result, array $context = []): array
    {
        $items = array_values(array_filter((array) ($result['items'] ?? []), 'is_array'));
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
        $error = $state === self::STATE_ERROR ? (string) ($context['error'] ?? '店铺商品加载失败，请稍后重试') : null;
        $nextCursor = $result['next_cursor'] ?? null;
        return [
            'state' => $state,
            'items' => $items,
            'count' => count($items),
            'total' => (int) ($result['total'] ?? count($items)),
            'next_cursor' => is_string($nextCursor) ? $nextCursor : null,
            'next_url' => is_string($nextCursor) && $nextCursor !== '' ? '/shops?cursor=' . rawurlencode($nextCursor) : null,
            'has_more' => (bool) ($result['has_more'] ?? ($nextCursor !== null)),
            'empty' => $state === self::STATE_EMPTY,
            'loading' => $state === self::STATE_LOADING,
            'error' => $error,
            'notice' => match ($state) {
                self::STATE_EMPTY => '暂无商家；入驻审核通过后会出现在这里。',
                self::STATE_LOADING => '正在加载店铺与商品…',
                self::STATE_ERROR => (string) $error,
                default => '',
            },
            'summary' => [
                'stores' => max(0, (int) ($context['summary']['stores'] ?? $result['total'] ?? 0)),
                'products' => max(0, (int) ($context['summary']['products'] ?? 0)),
            ],
            'aria' => [
                'section' => 'store-directory',
                'results' => 'store-directory-results',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
            ],
            'layout' => self::layoutBudget(),
            'page_size' => self::PAGE_SIZE,
        ];
    }

    public static function loading(array $context = []): array
    {
        return self::build(['items' => [], 'total' => 0, 'next_cursor' => null], ['state' => self::STATE_LOADING] + $context);
    }

    public static function error(string $message, array $context = []): array
    {
        return self::build(['items' => [], 'total' => 0, 'next_cursor' => null], ['state' => self::STATE_ERROR, 'error' => $message] + $context);
    }

    public static function layoutBudget(): array
    {
        $check = ViewportBudget::check([
            'viewport' => self::MOBILE_WIDTH,
            'columns' => 1,
            'card_min_width' => 0,
            'tap_target' => 44,
            'table' => false,
        ]);
        return [
            'reserved_height_px' => self::RESERVED_HEIGHT_PX,
            'card_min_width_px' => self::CARD_MIN_WIDTH_PX,
            'mobile_width' => self::MOBILE_WIDTH,
            'viewport_ok' => (bool) $check['ok'],
            'viewport_issues' => $check['issues'],
            'layout_shift_guard' => true,
            'css_min_height' => self::RESERVED_HEIGHT_PX . 'px',
        ];
    }

    public static function states(): array
    {
        return [self::STATE_READY, self::STATE_LOADING, self::STATE_EMPTY, self::STATE_ERROR];
    }

    public static function rules(): array
    {
        return [
            'ready/loading/empty/error 四态齐备，错误可重试',
            '店铺卡片语义化（h2/统计/进入商城链接），列表区 aria-busy',
            '390px 单列卡片、点击区 ≥44px，结果区预留 320px 高度避免抖动',
        ];
    }
}

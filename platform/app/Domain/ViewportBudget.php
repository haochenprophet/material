<?php
declare(strict_types=1);

/**
 * 移动端视口预算：390px 基线下的栅格/点击区/横向溢出约束。
 * 页面与前端组件共用；纯计算，便于单测与设计评审。
 */
final class ViewportBudget
{
    public const MOBILE_WIDTH = 390;
    public const TABLE_MIN_WIDTH = 720;
    public const MIN_TAP_PX = 44;
    public const MAX_COLUMNS_MOBILE = 2;

    /**
     * @param array{viewport:int,columns:int,card_min_width:int,tap_target:int,table:bool} $layout
     * @return array{ok:bool,issues:array<int,string>,suggest:array<string,mixed>}
     */
    public static function check(array $layout): array
    {
        $viewport = (int) ($layout['viewport'] ?? self::MOBILE_WIDTH);
        $columns = (int) ($layout['columns'] ?? self::MAX_COLUMNS_MOBILE);
        $cardMin = (int) ($layout['card_min_width'] ?? 0);
        $tap = (int) ($layout['tap_target'] ?? self::MIN_TAP_PX);
        $table = (bool) ($layout['table'] ?? false);
        $issues = [];

        if ($viewport < 320) {
            $issues[] = 'viewport_too_narrow';
        }
        if ($viewport < 768 && $columns > self::MAX_COLUMNS_MOBILE) {
            $issues[] = 'columns_exceed_mobile:' . $columns;
        }
        if ($cardMin > 0 && $columns > 0 && $cardMin * $columns > $viewport) {
            $issues[] = 'card_min_width_overflow';
        }
        if ($tap < self::MIN_TAP_PX) {
            $issues[] = 'tap_target_below_44';
        }
        if ($table && $viewport < self::TABLE_MIN_WIDTH) {
            $issues[] = 'table_requires_horizontal_scroll';
        }
        return [
            'ok' => $issues === [],
            'issues' => $issues,
            'suggest' => [
                'columns' => min($columns, $viewport < 768 ? self::MAX_COLUMNS_MOBILE : $columns),
                'use_card_list' => $table && $viewport < self::TABLE_MIN_WIDTH,
                'min_widths' => [320, 390, 768, 1024],
            ],
        ];
    }

    /** 断点清单（与 CSS 对齐） */
    public static function breakpoints(): array
    {
        return [320, 390, 768, 1024, 1440];
    }

    public static function rules(): array
    {
        return [
            '390px 基线：列表最多 2 列，卡片最小宽度之和不得超视口',
            '点击区 ≥ 44px（Apple HIG）',
            '表格在 <720px 转卡片列表，不允许横向滚动',
            '断点固定 320/390/768/1024/1440',
        ];
    }
}

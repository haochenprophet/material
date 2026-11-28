<?php
declare(strict_types=1);

/**
 * 找料策略读取（由 bin/spec-finder-train.php 生成 config/facet-policy.php）。
 *
 * 只做“读 + 兜底”，不含业务逻辑；缺文件时退回与训练基线一致的默认值，
 * 保证删掉配置也不会让页面降级或报错。
 */
final class MaterialFacetPolicy
{
    /** @var array<string,mixed>|null */
    private static ?array $cache = null;

    /** @return array<string,mixed> */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $defaults = [
            'query' => true,
            'chips' => 3,
            'visible' => 6,
            'rank' => 'persona',
            'spec_order' => [],
            'meta' => [],
        ];
        $file = PLATFORM_PATH . '/config/facet-policy.php';
        if (is_file($file)) {
            try {
                $data = require $file;
                if (is_array($data)) {
                    $defaults = array_replace($defaults, $data);
                }
            } catch (Throwable) {
                // 配置损坏不影响页面，沿用默认
            }
        }
        self::$cache = $defaults;
        return self::$cache;
    }

    public static function queryEnabled(): bool
    {
        return (bool) (self::all()['query'] ?? true);
    }

    /** 首屏“智能规格” chips 数量（0 表示不展示） */
    public static function chips(): int
    {
        return max(0, min(6, (int) (self::all()['chips'] ?? 3)));
    }

    /** 一组 facet 在折叠前展示几个选项 */
    public static function visible(): int
    {
        return max(3, min(12, (int) (self::all()['visible'] ?? 6)));
    }

    /** recommended 排序策略：price|lead|persona */
    public static function rank(): string
    {
        $mode = (string) (self::all()['rank'] ?? 'persona');
        return in_array($mode, ['price', 'lead', 'persona'], true) ? $mode : 'persona';
    }

    /** @return array<int,string> 该品类学习到的规格 facet 顺序 */
    public static function specOrder(string $categoryKey): array
    {
        $order = self::all()['spec_order'][$categoryKey] ?? [];
        return is_array($order) ? array_values(array_map('strval', $order)) : [];
    }

    /** @return array<string,mixed> */
    public static function meta(): array
    {
        $meta = self::all()['meta'] ?? [];
        return is_array($meta) ? $meta : [];
    }

    /** 训练摘要，用于后台/文档展示 */
    public static function summary(): string
    {
        $meta = self::meta();
        if ($meta === []) {
            return '默认策略（未训练）';
        }
        $rounds = (int) ($meta['rounds'] ?? 0);
        $improve = (float) ($meta['improvement'] ?? 0);
        $steps = (float) ($meta['best']['steps'] ?? 0);
        return '模拟搜索 ' . $rounds . ' 轮 · 奖励 ' . ($improve >= 0 ? '+' : '') . $improve . '% · 平均 ' . $steps . ' 步';
    }
}

<?php
declare(strict_types=1);

/**
 * 搜索降级策略：搜索不可用时按场景回退（DB 前缀查询 / 缓存 / 纯筛选），并输出提示。
 * 只做决策，不执行查询。
 */
final class SearchDegradationPolicy
{
    public const MODES = ['normal', 'cache_only', 'db_fallback', 'filters_only'];

    /**
     * @param array{search_ok:bool,cache_ok:bool,db_ok:bool,index_lag_seconds?:int} $health
     */
    public static function decide(array $health, string $surface = 'search'): array
    {
        foreach (['search_ok', 'cache_ok', 'db_ok'] as $k) {
            if (!array_key_exists($k, $health)) {
                throw new InvalidArgumentException('健康状态缺少字段：' . $k);
            }
        }
        $lag = (int) ($health['index_lag_seconds'] ?? 0);
        if ($health['search_ok'] === true && $lag <= 60) {
            return ['mode' => 'normal', 'ttl' => 0, 'notice' => ''];
        }
        if ($health['cache_ok'] === true) {
            return ['mode' => 'cache_only', 'ttl' => 30, 'notice' => '搜索服务繁忙，展示最近缓存结果'];
        }
        if ($health['db_ok'] === true) {
            return ['mode' => 'db_fallback', 'ttl' => 10, 'notice' => '已降级为关键词直查，结果可能不完整'];
        }
        return ['mode' => 'filters_only', 'ttl' => 0, 'notice' => '仅支持分类/属性筛选，请稍后重试'];
    }

    /**
     * 搜索页入口：判断是否允许搜索、降级后的最多结果数。
     * @return array{mode:string,allow_keyword:bool,max_results:int,notice:string}
     */
    public static function pagePolicy(array $health): array
    {
        $d = self::decide($health, 'page');
        return [
            'mode' => $d['mode'],
            'allow_keyword' => in_array($d['mode'], ['normal', 'cache_only', 'db_fallback'], true),
            'max_results' => match ($d['mode']) {
                'normal' => 100,
                'cache_only' => 24,
                'db_fallback' => 20,
                default => 0,
            },
            'notice' => $d['notice'],
        ];
    }

    /** 索引延迟告警阈值（秒） */
    public static function lagThresholds(): array
    {
        return ['warn' => 30, 'critical' => 300];
    }
}

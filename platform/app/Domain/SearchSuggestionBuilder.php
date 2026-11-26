<?php
declare(strict_types=1);

/**
 * 搜索建议：前缀匹配 + 热度排序（数据源由调用方提供，通常是 Redis/搜索索引的小词表）。
 * 纯函数实现，便于单测与缓存；不在请求里做全表 LIKE。
 */
final class SearchSuggestionBuilder
{
    private const MAX_SUGGESTIONS = 10;

    /**
     * @param array<int,array{term:string,hits:int,type?:string}> $terms
     * @return array<int,array{term:string,hits:int,type:string}>
     */
    public static function suggest(array $terms, string $prefix, int $limit = 8): array
    {
        $prefix = mb_strtolower(trim($prefix));
        $limit = max(1, min(self::MAX_SUGGESTIONS, $limit));
        if ($prefix === '') {
            return [];
        }
        $hits = [];
        foreach ($terms as $t) {
            $term = trim((string) ($t['term'] ?? ''));
            if ($term === '') {
                continue;
            }
            $lower = mb_strtolower($term);
            if (!str_starts_with($lower, $prefix)) {
                continue;
            }
            $hits[$term] = ($hits[$term] ?? 0) + max(1, (int) ($t['hits'] ?? 1));
        }
        arsort($hits);
        $out = [];
        foreach (array_slice($hits, 0, $limit, true) as $term => $hit) {
            $out[] = ['term' => (string) $term, 'hits' => (int) $hit, 'type' => 'prefix'];
        }
        return $out;
    }

    /** 企业/物料混合建议：按类型分组，各取前 N，避免单一类型霸屏 */
    public static function mixed(array $terms, string $prefix, int $perType = 3): array
    {
        $byType = [];
        foreach ($terms as $t) {
            $type = (string) ($t['type'] ?? 'material');
            $byType[$type][] = $t;
        }
        $out = [];
        foreach ($byType as $type => $items) {
            $s = self::suggest($items, $prefix, $perType);
            foreach ($s as $row) {
                $out[] = ['term' => $row['term'], 'hits' => $row['hits'], 'type' => $type];
            }
        }
        usort($out, static fn (array $a, array $b): int => $b['hits'] <=> $a['hits']);
        return array_slice($out, 0, self::MAX_SUGGESTIONS);
    }

    /** 建议查询的最小长度与结果上限（前端/接口共用） */
    public static function limits(): array
    {
        return ['min_prefix' => 1, 'max_suggestions' => self::MAX_SUGGESTIONS, 'source' => 'index_terms'];
    }
}

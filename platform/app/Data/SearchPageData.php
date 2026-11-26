<?php
declare(strict_types=1);

/**
 * 搜索页接线数据：缓存 key/TTL + 降级策略 + 建议 + 分面 + 结果 ID 列表。
 * 缓存读写/搜索调用均由调用方注入；本类只做组合与决策。
 */
final class SearchPageData
{
    /**
     * @param array{q?:string,filters?:array<string,string>,surface?:string,role?:string} $query
     * @param array{search_ok:bool,cache_ok:bool,db_ok:bool,index_lag_seconds?:int} $health
     * @param array<int,array{term:string,hits:int,type?:string}> $terms
     * @param array<int,array{attr_code:string,value_text?:?string,value_num?:?float}> $attrRows
     * @return array{mode:string,allow_keyword:bool,max_results:int,notice:string,cache_key:string,ttl:int,negative:bool,suggestions:array<int,array<string,mixed>>,facets:array<string,array<int,array{value:string,count:int}>>,result_ids:array<int,int>,empty:bool}
     */
    public static function build(array $query, array $health, array $terms = [], array $attrRows = [], array $resultIds = []): array
    {
        $policy = SearchDegradationPolicy::pagePolicy($health);
        $key = SearchCachePolicy::key([
            'q' => (string) ($query['q'] ?? ''),
            'filters' => (array) ($query['filters'] ?? []),
            'surface' => (string) ($query['surface'] ?? 'search'),
            'role' => (string) ($query['role'] ?? 'public'),
        ]);
        $ttl = SearchCachePolicy::ttlFor(['results' => count($resultIds), 'mode' => $policy['mode']]);
        $suggestions = $policy['mode'] === 'normal'
            ? SearchSuggestionBuilder::suggest($terms, (string) ($query['q'] ?? ''), 8)
            : [];
        $facets = $policy['allow_keyword'] ? FacetAggregator::byAttr($attrRows, [], 8) : [];
        $ids = array_slice(array_values(array_map('intval', $resultIds)), 0, max(0, $policy['max_results']));
        return [
            'mode' => $policy['mode'],
            'allow_keyword' => $policy['allow_keyword'],
            'max_results' => $policy['max_results'],
            'notice' => $policy['notice'],
            'cache_key' => $key,
            'ttl' => $ttl['ttl'],
            'negative' => $ttl['negative'],
            'suggestions' => $suggestions,
            'facets' => $facets,
            'result_ids' => $ids,
            'empty' => $ids === [],
        ];
    }

    /** 页面模板约定：搜索页需要的区块（供前端/组件对齐） */
    public static function blocks(): array
    {
        return [
            'search_box' => ['keyword', 'filters'],
            'suggestions' => ['terms'],
            'facets' => ['attr_code', 'buckets'],
            'results' => ['ids', 'pagination' => 'cursor'],
            'degraded_notice' => ['mode', 'notice'],
        ];
    }
}

<?php
declare(strict_types=1);

/**
 * 搜索页数据提供者：组合 OpenSearch 客户端（注入）+ 降级策略 + 缓存策略 + 建议/分面。
 * 默认不连外网；搜索失败自动按 SearchDegradationPolicy 降级。
 */
final class SearchPageProvider
{
    public function __construct(private readonly OpenSearchClient $client, private readonly string $index = 'materials_v1')
    {
    }

    /**
     * @param array{q?:string,filters?:array<string,string>,surface?:string,role?:string} $query
     * @param array{search_ok:bool,cache_ok:bool,db_ok:bool,index_lag_seconds?:int} $health
     * @param array<int,array{term:string,hits:int}> $terms
     * @param array<int,array{attr_code:string,value_text?:?string,value_num?:?float}> $attrRows
     * @return array<string,mixed>
     */
    public function build(array $query, array $health, array $terms = [], array $attrRows = []): array
    {
        $ids = [];
        $mode = (string) (SearchDegradationPolicy::pagePolicy($health)['mode'] ?? 'normal');
        if ($mode === 'normal') {
            try {
                $res = $this->client->search($this->index, [
                    'q' => (string) ($query['q'] ?? ''),
                    'filters' => (array) ($query['filters'] ?? []),
                    'size' => 24,
                ]);
                if (($res['ok'] ?? false) === true) {
                    $ids = (array) ($res['ids'] ?? []);
                } else {
                    $health['search_ok'] = false;
                }
            } catch (Throwable) {
                $health['search_ok'] = false;
            }
        }
        $data = SearchPageData::build($query, $health, $terms, $attrRows, $ids);
        $data['index'] = $this->index;
        $data['source'] = $ids === [] ? 'none_or_degraded' : 'opensearch';
        return $data;
    }

    public static function rules(): array
    {
        return [
            '搜索失败自动降级，不抛错到页面',
            '结果 ID 只来自 OpenSearch，详情仍回 MySQL 取',
            '缓存 key/TTL 由 SearchCachePolicy 统一',
            'deep pagination 禁用（size≤100、from≤10000）',
        ];
    }
}

<?php
declare(strict_types=1);

/**
 * 搜索管理服务：索引文档生成、建议、分面、重建计划与质量门禁组合（只读计算，不发请求）。
 */
final class SearchAdminService
{
    public function __construct(private readonly SearchPageProvider $provider)
    {
    }

    /**
     * 页面数据：直接委托 provider（含降级与缓存 key）。
     * @return array<string,mixed>
     */
    public function page(array $query, array $health, array $terms = [], array $attrRows = []): array
    {
        return $this->provider->build($query, $health, $terms, $attrRows);
    }

    /**
     * 重建计划：按索引名给出批次与文档数（不执行重建）。
     * @param array<int,array{id:int}> $rows
     * @return array{index:string,batches:int,batch_size:int,documents:int,plan:array<int,array<int,int>>}
     */
    public function reindexPlan(string $index, array $rows, int $batch = 500): array
    {
        if ($batch < 1 || $batch > 5000) {
            throw new InvalidArgumentException('批次大小 1–5000');
        }
        $ids = array_values(array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $rows));
        $ids = array_values(array_filter($ids, static fn (int $i): bool => $i > 0));
        $chunks = $ids === [] ? [] : array_chunk($ids, $batch);
        return ['index' => $index, 'batches' => count($chunks), 'batch_size' => $batch, 'documents' => count($ids), 'plan' => $chunks];
    }

    /** 质量指标 + 门禁，用于搜索发布检查 */
    public function qualityGate(array $events): array
    {
        $quality = SearchQualityEvaluator::evaluate($events);
        return ['quality' => $quality, 'gate' => SearchQualityGate::decide($quality)];
    }

    /** 建议与分面：搜索结果页侧栏数据 */
    public function sideData(array $terms, string $prefix, array $attrRows): array
    {
        return [
            'suggestions' => SearchSuggestionBuilder::suggest($terms, $prefix, 8),
            'facets' => FacetAggregator::byAttr($attrRows, [], 8),
        ];
    }

    public static function rules(): array
    {
        return [
            '重建只生成计划，实际 bulk 由 SearchSyncService 执行',
            '页面数据必须经 provider（含降级），禁止直连 OpenSearch',
            '质量门禁 block 时禁止发布搜索变更',
            '建议/分面只读，不写索引',
        ];
    }
}

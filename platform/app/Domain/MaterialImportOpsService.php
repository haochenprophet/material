<?php
declare(strict_types=1);

/**
 * 物料导入运维服务：staging 演练、导入会话计划、质量报告与去重候选统计组合。
 */
final class MaterialImportOpsService
{
    public function __construct(private readonly PdoMaterialScaleRepository $repo)
    {
    }

    /** staging 端到端演练（源→质量→去重→账本） */
    public function stagingDrill(StagingSourceAdapter $source, int $batch = 100): array
    {
        return (new StagingImportDrill($this->repo))->run($source, $batch);
    }

    /** 导入计划（1000 万口径） */
    public function plan(int $rows, int $batch = 5_000): array
    {
        return MaterialImportPlanner::plan($rows, $batch);
    }

    /** 质量规则批量检查 + 报告 */
    public function qualityReport(array $rows): array
    {
        return MaterialQualityRules::checkBatch($rows, 10);
    }

    /** 去重候选统计 */
    public function dedupCandidates(array $rows): array
    {
        return ['candidates' => count(MaterialDedupKey::candidates(array_map(static fn (array $r): array => [
            'id' => (int) ($r['id'] ?? 0),
            'part_number' => (string) ($r['part_number'] ?? ''),
            'brand' => (string) ($r['brand'] ?? ''),
            'package' => (string) ($r['package'] ?? ''),
        ], $rows)))];
    }

    public static function rules(): array
    {
        return [
            '演练只写质量/去重/账本，不写物料主数据',
            '正式导入需授权码 + 限流 + 断点守护',
            '质量规则只报告问题，不改数据',
            '去重只生成候选，人工复核后合并',
        ];
    }
}

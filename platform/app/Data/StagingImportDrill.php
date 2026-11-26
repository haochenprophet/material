<?php
declare(strict_types=1);

/**
 * staging 端到端演练：staging 源 → 质量规则 → 去重候选 → 导入会话账本（不写生产库）。
 */
final class StagingImportDrill
{
    public function __construct(private readonly PdoMaterialScaleRepository $repo)
    {
    }

    /**
     * @return array{rows:int,issues:int,dedup:int,batches:int,finished:bool,report:array<string,mixed>}
     */
    public function run(StagingSourceAdapter $source, int $batch = 100): array
    {
        $rows = $source->read(0, 5000);
        if ($rows === []) {
            throw new InvalidArgumentException('staging 源为空');
        }
        $session = new MaterialImportSession($this->repo, 'STG-' . date('YmdHis'), $source->path(), count($rows), $batch);
        $stats = ['rows' => count($rows), 'issues' => 0, 'dedup' => 0, 'batches' => 0, 'finished' => false, 'report' => []];
        $collected = [];
        foreach ($rows as $i => $r) {
            $normalized = [
                'id' => $i + 1,
                'part_number' => (string) ($r['part_number'] ?? ''),
                'name' => (string) ($r['name'] ?? ''),
                'package' => (string) ($r['package'] ?? ''),
                'uom' => (string) ($r['uom'] ?? 'K'),
                'brand' => (string) ($r['brand'] ?? ''),
            ];
            $issues = MaterialQualityRules::check($normalized);
            $stats['issues'] += count($issues);
            foreach ($issues as $issue) {
                if (($issue['severity'] ?? '') !== 'info') {
                    $this->repo->recordIssue($normalized['id'], (string) $issue['rule_code'], (string) $issue['severity'], (string) $issue['detail']);
                }
            }
            $collected[] = $normalized;
        }
        $review = new MaterialDedupReviewService($this->repo);
        $stats['dedup'] = $review->ingest($collected)['created'];
        $stats['batches'] = (int) ceil(count($rows) / max(1, $batch));
        $remaining = count($rows);
        while ($remaining > 0) {
            $take = min(max(1, $batch), $remaining);
            $session->advance($take, 0);
            $remaining -= $take;
        }
        $stats['finished'] = $session->finish('staging-drill');
        $stats['report'] = ['at' => date('c'), 'source' => $source->path(), 'stats' => $stats];
        $dir = (defined('STORAGE_PATH') ? STORAGE_PATH : sys_get_temp_dir()) . '/reports';
        if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
        $reportPath = $dir . '/staging-drill-' . date('YmdHis') . '.json';
        @file_put_contents($reportPath, json_encode($stats['report'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
        $stats['report_path'] = $reportPath;
        return $stats;
    }

    public static function rules(): array
    {
        return [
            '只读 staging 源，不读生产库表',
            '演练写质量工单/去重候选/导入账本（可审计），不写物料主数据',
            '批次号带 STG- 前缀，便于区分正式导入',
            '演练不删除任何数据',
        ];
    }
}

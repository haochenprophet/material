<?php
declare(strict_types=1);

/**
 * 物料导入流水线：分批取数（注入式）→ 质量规则 → 属性/去重/质量账本 → 会话推进。
 * 不含 SQL 取数实现；fetcher 由调用方注入（便于测试与分片读取）。
 */
final class MaterialImportPipeline
{
    /** @var callable */
    private $fetcher;

    /**
     * @param callable(int $offset,int $limit):array<int,array<string,mixed>> $fetcher
     */
    public function __construct(
        private readonly PdoMaterialScaleRepository $repo,
        callable $fetcher
    ) {
        $this->fetcher = $fetcher;
    }

    /**
     * @return array{processed:int,failed:int,issues:int,dedup:int,attrs:int,batches:int,finished:bool}
     */
    public function run(MaterialImportSession $session, int $maxBatches = 1000): array
    {
        $stats = ['processed' => 0, 'failed' => 0, 'issues' => 0, 'dedup' => 0, 'attrs' => 0, 'batches' => 0, 'finished' => false];
        $review = new MaterialDedupReviewService($this->repo);
        $collected = [];
        while ($stats['batches'] < $maxBatches) {
            $chunk = $session->nextChunk();
            if ($chunk === null) {
                $stats['finished'] = true;
                break;
            }
            $rows = ($this->fetcher)($chunk['offset'], $chunk['limit']);
            $failed = 0;
            foreach ($rows as $row) {
                $stats['processed']++;
                $issues = MaterialQualityRules::check($row);
                $stats['issues'] += count($issues);
                foreach ($issues as $issue) {
                    if (($issue['severity'] ?? '') !== 'info') {
                        $this->repo->recordIssue((int) ($row['id'] ?? 0), (string) $issue['rule_code'], (string) $issue['severity'], (string) $issue['detail']);
                    }
                }
                if (isset($row['attrs']) && is_array($row['attrs'])) {
                    $stats['attrs'] += $this->repo->bulkAttrs((int) ($row['id'] ?? 0), $row['attrs'])['ok'];
                }
                $collected[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'part_number' => (string) ($row['part_number'] ?? ''),
                    'brand' => (string) ($row['brand'] ?? ''),
                    'package' => (string) ($row['package'] ?? ''),
                ];
            }
            $session->advance(count($rows), $failed);
            $stats['failed'] += $failed;
            $stats['batches']++;
        }
        if ($collected !== []) {
            $dedup = $review->ingest($collected);
            $stats['dedup'] = $dedup['created'];
        }
        if ($stats['finished']) {
            $session->finish('pipeline');
        }
        return $stats;
    }
}

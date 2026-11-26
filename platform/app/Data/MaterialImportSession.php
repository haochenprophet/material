<?php
declare(strict_types=1);

/**
 * 物料导入会话：把"批次账本 + 分批计划 + 断点续跑"组合成可恢复的导入会话。
 *
 * 用法（伪代码）：
 *   $s = new MaterialImportSession($repo, 'BATCH-20261126-09', 'legacy-materiel', 10_000_000);
 *   while (($chunk = $s->nextChunk()) !== null) { ... 处理 $chunk ...; $s->advance($chunk['limit']); }
 *   $s->finish();
 * 只记账与推进游标，不执行真实 SQL；失败批次可 resume 继续。
 */
final class MaterialImportSession
{
    private int $processed = 0;
    private int $failed = 0;
    private bool $finished = false;

    public function __construct(
        private readonly PdoMaterialScaleRepository $repo,
        private readonly string $batchNo,
        private readonly string $source,
        private readonly int $totalRows,
        private readonly int $batchSize = MaterialImportPlanner::DEFAULT_BATCH
    ) {
        if ($totalRows < 0 || $batchSize < 1) {
            throw new InvalidArgumentException('导入会话参数非法');
        }
        $this->repo->openImportBatch($batchNo, $source, $totalRows);
    }

    public function batchId(): int
    {
        $batch = $this->repo->importBatch($this->batchNo);
        if ($batch === null) {
            throw new DomainException('导入批次不存在：' . $this->batchNo);
        }
        return (int) $batch['id'];
    }

    /** @return array{offset:int,limit:int}|null */
    public function nextChunk(): ?array
    {
        if ($this->finished) {
            return null;
        }
        return MaterialImportPlanner::nextChunk($this->processed, $this->totalRows, $this->batchSize);
    }

    public function advance(int $rows, int $failed = 0): void
    {
        // failed 是本批已处理行中的失败数（⊆ rows），不额外增加处理量
        if ($rows < 0 || $failed < 0 || $failed > $rows || $rows > $this->batchSize) {
            throw new InvalidArgumentException('推进行数非法');
        }
        $this->processed = min($this->totalRows, $this->processed + $rows);
        $this->failed += $failed;
    }

    public function progress(): array
    {
        $p = MaterialImportPlanner::progress($this->processed, $this->totalRows);
        $p['failed'] = $this->failed;
        return $p;
    }

    public function eta(float $rowsPerSecond): array
    {
        return MaterialImportPlanner::eta($this->processed, $this->totalRows, $rowsPerSecond);
    }

    /** 完成会话：写回批次账本；部分失败仍记为 done（failed_rows 保留） */
    public function finish(?string $reportPath = null): bool
    {
        if ($this->processed === 0 && $this->totalRows > 0) {
            throw new DomainException('未处理任何行，不能标记完成');
        }
        $this->finished = true;
        return $this->repo->finishImportBatch($this->batchId(), $this->processed, $this->failed, 'done', $reportPath);
    }

    /** 失败终止：记账为 failed，便于排查后重跑（重跑用新批次号） */
    public function abort(string $reportPath = ''): bool
    {
        $this->finished = true;
        return $this->repo->finishImportBatch($this->batchId(), $this->processed, $this->failed, 'failed', $reportPath);
    }

    public function isFinished(): bool
    {
        return $this->finished;
    }

    public function processed(): int
    {
        return $this->processed;
    }
}

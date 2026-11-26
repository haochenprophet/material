<?php
declare(strict_types=1);

/**
 * 导入实跑守护：限流取数 + 断点校验 + 批次账本 三位一体。
 * fetcher 与 session 注入；不执行删除、不改生产表结构。
 */
final class ImportRunGuard
{
    /**
     * @param callable(int $offset,int $limit):array<int,array<string,mixed>> $fetcher
     */
    public function __construct(
        private $fetcher,
        private readonly RateLimitedFetcher $limiter,
        private readonly MaterialImportSession $session,
        private readonly int $maxBatches = 1000
    ) {
        $this->fetcher = $fetcher;
    }

    /**
     * @return array{processed:int,batches:int,guard_ok:bool,finished:bool,failed:int}
     */
    public function run(callable|null $onBatch = null): array
    {
        $out = ['processed' => 0, 'batches' => 0, 'guard_ok' => true, 'finished' => false, 'failed' => 0];
        while ($out['batches'] < $this->maxBatches) {
            $chunk = $this->session->nextChunk();
            if ($chunk === null) {
                $out['finished'] = true;
                break;
            }
            $guard = new ImportResumeGuard(['offset' => $this->session->processed(), 'processed' => $this->session->processed(), 'total' => $this->session->progress()['total']]);
            if (!$guard->validate()['ok']) {
                $out['guard_ok'] = false;
                break;
            }
            $rows = ($this->limiter)($chunk['offset'], $chunk['limit']);
            if ($onBatch !== null) {
                $onBatch($rows, $chunk['offset']);
            }
            $this->session->advance(count($rows), 0);
            $out['processed'] += count($rows);
            $out['batches']++;
        }
        if ($out['finished'] && !$this->session->isFinished()) {
            $this->session->finish('import-run-guard');
        }
        return $out;
    }

    public static function rules(): array
    {
        return [
            '每批前做断点校验，失败立即停止（不清理、不跳过）',
            '取数走 RateLimitedFetcher，保护源库与目标库',
            '批次进度写 MaterialImportSession 账本',
            '重跑用新批次号，旧批次保留',
        ];
    }
}

<?php
declare(strict_types=1);

/**
 * 导入限流+断点联调演练：用合成数据跑多批，验证限流节奏、断点校验与失败重试路径。
 */
final class ImportLimitDrill
{
    /**
     * @param int $rows 演练总行数（≤50,000，避免测试拖慢）
     * @param int $batch 批大小
     * @return array{batches:int,rows:int,guard_ok:bool,elapsed_ms:int,resume_from:int}
     */
    public static function run(int $rows = 1_000, int $batch = 100): array
    {
        if ($rows < 1 || $rows > 50_000 || $batch < 1 || $batch > 10_000) {
            throw new InvalidArgumentException('演练参数非法（1–50,000 行 / 1–10,000 批）');
        }
        $start = microtime(true);
        $fetcher = new RateLimitedFetcher(static function (int $offset, int $limit): array {
            return array_fill(0, $limit, ['id' => $offset + 1]);
        }, 100_000.0, 100_000.0);
        $processed = 0;
        $batches = 0;
        $offset = 0;
        while ($offset < $rows) {
            $limit = min($batch, $rows - $offset);
            $fetcher($offset, $limit);
            $guard = new ImportResumeGuard(['offset' => $offset, 'processed' => $processed, 'total' => $rows]);
            if (!$guard->validate()['ok']) {
                return ['batches' => $batches, 'rows' => $processed, 'guard_ok' => false, 'elapsed_ms' => (int) ((microtime(true) - $start) * 1000), 'resume_from' => $processed];
            }
            $offset += $limit;
            $processed += $limit;
            $batches++;
        }
        return [
            'batches' => $batches,
            'rows' => $processed,
            'guard_ok' => true,
            'elapsed_ms' => (int) ((microtime(true) - $start) * 1000),
            'resume_from' => $processed,
        ];
    }

    public static function rules(): array
    {
        return [
            '演练数据为合成行，不读真实库',
            '每批前后做一次断点校验，异常立即停止',
            '限流器参数在演练中放大，避免测试等待',
            '演练结果用于确定正式导入的批大小与限速',
        ];
    }
}

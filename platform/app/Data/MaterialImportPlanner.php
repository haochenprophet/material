<?php
declare(strict_types=1);

/**
 * 批量导入规划器：1000 万物料导入的分批、断点、进度与 ETA。
 * 只算计划，不执行 SQL；真实导入由仓储/脚本按计划逐批执行并记账（sc_material_import_batch）。
 */
final class MaterialImportPlanner
{
    public const DEFAULT_BATCH = 5_000;
    public const MAX_BATCH = 50_000;

    /**
     * @return array{total:int,batch:int,batches:int,resume_offset:int,strategy:string}
     */
    public static function plan(int $total, int $batch = self::DEFAULT_BATCH): array
    {
        if ($total < 0) {
            throw new InvalidArgumentException('总行数不能为负');
        }
        $batch = max(1, min(self::MAX_BATCH, $batch));
        $batches = $total === 0 ? 0 : (int) ceil($total / $batch);
        return [
            'total' => $total,
            'batch' => $batch,
            'batches' => $batches,
            'resume_offset' => 0,
            'strategy' => 'keyset_by_id',
        ];
    }

    /** 下一批的 [offset, limit)；offset >= total 时返回 null 表示完成 */
    public static function nextChunk(int $offset, int $total, int $batch = self::DEFAULT_BATCH): ?array
    {
        if ($offset < 0 || $total < 0) {
            throw new InvalidArgumentException('offset/total 不能为负');
        }
        if ($offset >= $total) {
            return null;
        }
        $batch = max(1, min(self::MAX_BATCH, $batch));
        return ['offset' => $offset, 'limit' => min($batch, $total - $offset)];
    }

    /** @return array{done:int,total:int,remaining:int,pct:float} */
    public static function progress(int $processed, int $total): array
    {
        if ($processed < 0 || $total < 0 || $processed > $total) {
            throw new InvalidArgumentException('进度参数非法');
        }
        return [
            'done' => $processed,
            'total' => $total,
            'remaining' => $total - $processed,
            'pct' => $total === 0 ? 100.0 : round($processed * 100 / $total, 2),
        ];
    }

    /** @return array{seconds:float,human:string} 按实测 rows/sec 估算剩余时间 */
    public static function eta(int $processed, int $total, float $rowsPerSecond): array
    {
        if ($processed < 0 || $total < 0 || $rowsPerSecond <= 0) {
            throw new InvalidArgumentException('ETA 参数非法');
        }
        $remaining = max(0, $total - $processed);
        $seconds = $rowsPerSecond > 0 ? round($remaining / $rowsPerSecond, 1) : 0.0;
        $human = $seconds < 60 ? $seconds . 's' : ($seconds < 3600 ? round($seconds / 60, 1) . 'm' : round($seconds / 3600, 2) . 'h');
        return ['seconds' => $seconds, 'human' => $human];
    }

    /** 校验批次号格式（导入账本主键，便于重放） */
    public static function assertBatchNo(string $batchNo): void
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{3,63}$/', $batchNo)) {
            throw new InvalidArgumentException('批次号非法：' . $batchNo);
        }
    }
}

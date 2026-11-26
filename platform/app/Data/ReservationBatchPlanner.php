<?php
declare(strict_types=1);

/**
 * 预占批量释放计划：扫描过期预占、按批次释放（改状态），并给出容量回收估算。
 * 只生成计划，不执行 SQL。
 */
final class ReservationBatchPlanner
{
    public const DEFAULT_BATCH = 500;

    /**
     * @param array<int,array{id:int,expires_at:string,qty:float,status?:string}> $reservations
     * @return array{release:array<int,int>,keep:array<int,int>,reclaim_qty:float,batches:int,total:int}
     */
    public static function plan(array $reservations, ?int $now = null, int $batch = self::DEFAULT_BATCH): array
    {
        $batch = max(1, min(5000, $batch));
        $now = $now ?? time();
        $release = [];
        $keep = [];
        $reclaim = 0.0;
        foreach ($reservations as $r) {
            $id = (int) ($r['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $status = (string) ($r['status'] ?? 'active');
            if ($status !== 'active') {
                continue;
            }
            if (InventoryReservationGuard::isExpired((string) ($r['expires_at'] ?? ''), $now)) {
                $release[] = $id;
                $reclaim += max(0.0, (float) ($r['qty'] ?? 0));
            } else {
                $keep[] = $id;
            }
        }
        return [
            'release' => $release,
            'keep' => $keep,
            'reclaim_qty' => round($reclaim, 4),
            'batches' => $release === [] ? 0 : (int) ceil(count($release) / $batch),
            'total' => count($release) + count($keep),
        ];
    }

    /** @return array<int,array<int,int>> 按批次切分的预占 ID（顺序释放，便于限流） */
    public static function chunk(array $ids, int $batch = self::DEFAULT_BATCH): array
    {
        $batch = max(1, min(5000, $batch));
        return $ids === [] ? [] : array_chunk($ids, $batch);
    }

    public static function rules(): array
    {
        return [
            '只释放 status=active 且已过期的预占',
            '释放 = 置 status=expired/released，不删除记录',
            '按 500/批顺序执行，避免瞬时锁与主从延迟',
            '回收数量仅作容量参考，不直接改库存余额（走 stock_txn）',
        ];
    }
}

<?php
declare(strict_types=1);

/**
 * 预占释放执行器：把 ReservationBatchPlanner 的计划交给注入式更新器执行（分批、幂等、可审计）。
 * 更新器由调用方提供（真实库为 UPDATE status='expired'，测试为内存实现）。
 */
final class ReservationReleaseRunner
{
    /** @param callable(int $reservationId):bool $updater */
    private $updater;

    public function __construct(callable $updater, private readonly int $batch = 500)
    {
        if ($batch < 1 || $batch > 5000) {
            throw new InvalidArgumentException('批大小 1–5000');
        }
        $this->updater = $updater;
    }

    /**
     * @param array<int,array{id:int,expires_at:string,qty:float,status?:string}> $reservations
     * @return array{planned:int,released:int,failed:int,batches:int,dry_run:bool}
     */
    public function run(array $reservations, bool $dryRun = false): array
    {
        $plan = ReservationBatchPlanner::plan($reservations, null, $this->batch);
        $out = ['planned' => count($plan['release']), 'released' => 0, 'failed' => 0, 'batches' => $plan['batches'], 'dry_run' => $dryRun];
        if ($dryRun) {
            return $out;
        }
        foreach (ReservationBatchPlanner::chunk($plan['release'], $this->batch) as $chunk) {
            foreach ($chunk as $id) {
                try {
                    if (($this->updater)($id) === true) {
                        $out['released']++;
                    } else {
                        $out['failed']++;
                    }
                } catch (Throwable) {
                    $out['failed']++;
                }
            }
        }
        return $out;
    }

    public static function rules(): array
    {
        return [
            '默认 dry-run，只有显式 --execute 才改状态',
            '只释放已过期 active 预占，置 expired/released（不删除）',
            '每批 500，单条失败不中断整批但计数',
            '释放后库存余额必须由 stock_txn 冲销，不能直接改余额',
        ];
    }
}

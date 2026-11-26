<?php
declare(strict_types=1);

/**
 * 容量与水位告警：把分片/容量/队列进度换算成告警列表（warn/critical）。
 * 只产出告警，不发通知；由运维文件/监控消费。
 */
final class CapacityAlertRules
{
    public const SHARD_WARN_ROWS = 5_000_000;
    public const SHARD_CRITICAL_ROWS = 10_000_000;
    public const DISK_WARN_PCT = 75.0;
    public const DISK_CRITICAL_PCT = 88.0;
    public const QUEUE_WARN_RATIO = 0.02;
    public const QUEUE_CRITICAL_BLOCKED = 1;

    /**
     * @param array{shard_rows:array<string,int>,disk_used_pct:float,plan_blocked:int,plan_total:int} $state
     * @return array<int,array{level:string,code:string,message:string}> 按 critical→warn 排序
     */
    public static function evaluate(array $state): array
    {
        $alerts = [];
        foreach ((array) ($state['shard_rows'] ?? []) as $shard => $rows) {
            $rows = (int) $rows;
            if ($rows >= self::SHARD_CRITICAL_ROWS) {
                $alerts[] = ['level' => 'critical', 'code' => 'shard_rows_critical', 'message' => $shard . ' 单分片 ' . number_format($rows) . ' 行，需立即分片'];
            } elseif ($rows >= self::SHARD_WARN_ROWS) {
                $alerts[] = ['level' => 'warn', 'code' => 'shard_rows_warn', 'message' => $shard . ' 单分片 ' . number_format($rows) . ' 行，接近阈值'];
            }
        }
        $disk = (float) ($state['disk_used_pct'] ?? 0);
        if ($disk >= self::DISK_CRITICAL_PCT) {
            $alerts[] = ['level' => 'critical', 'code' => 'disk_critical', 'message' => '磁盘使用率 ' . $disk . '%，立即扩容/清理'];
        } elseif ($disk >= self::DISK_WARN_PCT) {
            $alerts[] = ['level' => 'warn', 'code' => 'disk_warn', 'message' => '磁盘使用率 ' . $disk . '%，关注增长'];
        }
        $blocked = (int) ($state['plan_blocked'] ?? 0);
        $total = (int) ($state['plan_total'] ?? 0);
        if ($blocked >= self::QUEUE_CRITICAL_BLOCKED) {
            $alerts[] = ['level' => 'warn', 'code' => 'plan_blocked', 'message' => '计划队列有 ' . $blocked . ' 条阻塞任务'];
        }
        if ($total > 0) {
            $ratio = $blocked / $total;
            if ($ratio >= self::QUEUE_WARN_RATIO) {
                $alerts[] = ['level' => 'warn', 'code' => 'plan_block_ratio', 'message' => '阻塞占比 ' . round($ratio * 100, 2) . '%'];
            }
        }
        usort($alerts, static fn (array $a, array $b): int => ($a['level'] === 'critical' ? 0 : 1) <=> ($b['level'] === 'critical' ? 0 : 1));
        return $alerts;
    }

    public static function isHealthy(array $alerts): bool
    {
        foreach ($alerts as $a) {
            if ($a['level'] === 'critical') {
                return false;
            }
        }
        return true;
    }

    public static function thresholds(): array
    {
        return [
            'shard_warn_rows' => self::SHARD_WARN_ROWS,
            'shard_critical_rows' => self::SHARD_CRITICAL_ROWS,
            'disk_warn_pct' => self::DISK_WARN_PCT,
            'disk_critical_pct' => self::DISK_CRITICAL_PCT,
        ];
    }
}

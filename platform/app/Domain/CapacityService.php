<?php
declare(strict_types=1);

/**
 * 容量服务：组合分片注册、分片规划、容量估算与告警，给页面/API 一个稳定出口。
 */
final class CapacityService
{
    public function __construct(
        private readonly PdoShardRegistryRepository $registry,
        private readonly ScaleShardMap $map = new ScaleShardMap()
    ) {
    }

    /** 注册标准分片规划（ent 4 / material 8 / listing 8 / order 16） */
    public function ensureDefaultPlan(string $prefix = 'shard'): int
    {
        $count = 0;
        foreach (['enterprise' => 4, 'material' => 8, 'listing' => 8, 'order' => 16] as $entity => $n) {
            for ($i = 0; $i < $n; $i++) {
                $this->registry->register($entity, $i, $prefix . '-' . $entity . '-' . $i, 'planned');
                $count++;
            }
        }
        return $count;
    }

    /** @return array{shards:array<string,array<string,mixed>>,capacity:array<string,array<string,mixed>>,alerts:array<int,array<string,string>>,health:string} */
    public function dashboard(): array
    {
        $shards = $this->map->describe(['enterprise' => 400_000, 'material' => 10_000_000, 'listing' => 30_000_000, 'order' => 50_000_000]);
        $capacity = MaterialCapacityPlanner::targetDataset();
        $rows = [];
        foreach ($shards as $entity => $d) {
            $rows[$entity . '0'] = (int) ($d['rows_per_shard_at_scale'] ?? 0);
        }
        $alerts = CapacityAlertRules::evaluate(['shard_rows' => $rows, 'disk_used_pct' => 0, 'plan_blocked' => 0, 'plan_total' => 10000]);
        return [
            'shards' => $shards,
            'capacity' => $capacity,
            'alerts' => $alerts,
            'health' => CapacityAlertRules::isHealthy($alerts) ? 'healthy' : 'attention',
        ];
    }

    /** 分片迁移检查：目标分片必须 online，源分片进入 draining */
    public function assertMigratable(string $entityType, int $fromShard, int $toShard): array
    {
        $list = $this->registry->of($entityType);
        $byNo = [];
        foreach ($list as $r) {
            $byNo[(int) $r['shard_no']] = (string) $r['status'];
        }
        $reasons = [];
        if (!isset($byNo[$toShard]) || $byNo[$toShard] !== 'online') {
            $reasons[] = 'target_not_online';
        }
        if (isset($byNo[$fromShard]) && $byNo[$fromShard] === 'offline') {
            $reasons[] = 'source_offline';
        }
        return ['ok' => $reasons === [], 'reasons' => $reasons];
    }

    public static function rules(): array
    {
        return [
            '容量看板只读，不触发迁移',
            '迁移前目标分片必须 online，源分片置 draining',
            '容量口径与 MaterialCapacityPlanner 保持一致',
            '告警阈值由 CapacityAlertRules 统一',
        ];
    }
}

<?php
declare(strict_types=1);

/**
 * 规模分片映射：实体类型 → 分片数/分片键类型 → 目标分片。
 *
 * 设计：
 * - 主体（买家/卖家/商家/企业）共用 enterprise_id 分片，4 库起步（每库 10 万主体）；
 * - 物料按 material_id 分片，8 库起步（每库 125 万，10M 总量）；
 * - 订单/交易按 buyer_enterprise_id 分片，16 库起步（写入量大）；
 * - 分片算法对数字键取模（范围扫描友好），非数字键用 crc32（与既有 ShardRouter 同族）。
 *
 * 约束：跨实体查询不在这里 JOIN，只决定"去哪取"，合并交给应用层（见 CrossShardJoinPlan）。
 */
final class ScaleShardMap
{
    /** @var array<string,int> */
    private array $plan;
    /** @var array<string,string> */
    private array $keys;

    /** @param array<string,int> $plan 实体类型 => 分片数 */
    public function __construct(array $plan = [])
    {
        $this->plan = $plan ?: [
            'enterprise' => 4,
            'material' => 8,
            'listing' => 8,
            'order' => 16,
        ];
        $this->keys = [
            'enterprise' => 'enterprise_id',
            'material' => 'material_id',
            'listing' => 'material_id',
            'order' => 'buyer_enterprise_id',
        ];
        foreach ($this->plan as $type => $count) {
            if (!is_string($type) || $type === '') {
                throw new InvalidArgumentException('实体类型必须是非空字符串');
            }
            if (!is_int($count) || $count < 1 || $count > 1024) {
                throw new InvalidArgumentException("分片数非法（{$type}）：" . var_export($count, true));
            }
        }
    }

    public function shardCount(string $entityType): int
    {
        $this->assertKnown($entityType);
        return $this->plan[$entityType];
    }

    public function shardKeyName(string $entityType): string
    {
        $this->assertKnown($entityType);
        return $this->keys[$entityType];
    }

    /** 数字键取模（稳定、可预测）；非数字键走 crc32 */
    public function shardFor(string $entityType, int|string $key): int
    {
        $count = $this->shardCount($entityType);
        $raw = trim((string) $key);
        if ($raw === '') {
            throw new InvalidArgumentException('分片键不能为空');
        }
        if (ctype_digit($raw)) {
            return (int) (((int) $raw) % $count);
        }
        return (int) (sprintf('%u', crc32($raw)) % $count);
    }

    /** @return array<string,array{shards:int,key:string,rows_per_shard_at_scale:int}> */
    public function describe(array $expectedRows = []): array
    {
        $out = [];
        foreach ($this->plan as $type => $count) {
            $rows = (int) ($expectedRows[$type] ?? 0);
            $out[$type] = [
                'shards' => $count,
                'key' => $this->keys[$type] ?? 'id',
                'rows_per_shard_at_scale' => $rows > 0 ? (int) ceil($rows / $count) : 0,
            ];
        }
        return $out;
    }

    /** 校验分片键是否可路由到已知分片（导入/写入前置检查） */
    public function assertRoutable(string $entityType, int|string $key): int
    {
        return $this->shardFor($entityType, $key);
    }

    private function assertKnown(string $entityType): void
    {
        if (!isset($this->plan[$entityType])) {
            throw new InvalidArgumentException('未注册的实体类型：' . $entityType);
        }
    }
}

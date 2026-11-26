<?php
declare(strict_types=1);

/**
 * 容量估算器：把"行数"换算成"数据量 / 索引量 / 分片 / 分区 / 副本成本"。
 *
 * 用于回答 10M 物料、40 万主体、3000 万 listing 到底要不要分库：
 * - ≤800 万行：单表 + 索引；
 * - ≤2000 万行：单库 + RANGE/LIST 分区；
 * - >2000 万行：分片（ScaleShardMap）。
 * 数字是"规划口径"，不是压测结果；用于排期与评审，不用于业务计费。
 */
final class MaterialCapacityPlanner
{
    public const SINGLE_TABLE_MAX_ROWS = 8_000_000;
    public const PARTITION_MAX_ROWS = 20_000_000;
    public const DEFAULT_ROW_BYTES = 620;
    public const DEFAULT_INDEX_FACTOR = 1.35;
    public const DEFAULT_REPLICAS = 3;
    public const PARTITION_TARGET_ROWS = 2_000_000;
    public const SHARD_TARGET_ROWS = 10_000_000;

    /**
     * @param array{row_bytes?:int,index_factor?:float,replicas?:int,partition_target?:int,shard_target?:int} $opts
     * @return array{
     *   rows:int,mode:string,row_bytes:int,data_gb:float,index_gb:float,
     *   per_replica_gb:float,total_gb:float,partitions:int,shards:int,notes:array<int,string>
     * }
     */
    public static function estimate(int $rows, array $opts = []): array
    {
        if ($rows < 0) {
            throw new InvalidArgumentException('行数不能为负');
        }
        $rowBytes = max(64, (int) ($opts['row_bytes'] ?? self::DEFAULT_ROW_BYTES));
        $indexFactor = max(0.0, (float) ($opts['index_factor'] ?? self::DEFAULT_INDEX_FACTOR));
        $replicas = max(1, (int) ($opts['replicas'] ?? self::DEFAULT_REPLICAS));
        $partitionTarget = max(100_000, (int) ($opts['partition_target'] ?? self::PARTITION_TARGET_ROWS));
        $shardTarget = max(1_000_000, (int) ($opts['shard_target'] ?? self::SHARD_TARGET_ROWS));

        $dataBytes = $rows * $rowBytes;
        $indexBytes = (int) round($dataBytes * $indexFactor);
        $perReplica = $dataBytes + $indexBytes;

        $mode = 'single_table';
        if ($rows > self::SINGLE_TABLE_MAX_ROWS) {
            $mode = $rows > self::PARTITION_MAX_ROWS ? 'sharded' : 'partitioned';
        }
        $partitions = $rows > self::SINGLE_TABLE_MAX_ROWS ? max(2, (int) ceil($rows / $partitionTarget)) : 1;
        $shards = $rows > self::PARTITION_MAX_ROWS ? max(2, (int) ceil($rows / $shardTarget)) : 1;

        $notes = [];
        if ($rows > self::SINGLE_TABLE_MAX_ROWS) {
            $notes[] = '超过单表阈值 ' . number_format(self::SINGLE_TABLE_MAX_ROWS) . ' 行：按 RANGE/LIST 分区，分区键与查询面一致';
        }
        if ($rows > self::PARTITION_MAX_ROWS) {
            $notes[] = '超过分区阈值 ' . number_format(self::PARTITION_MAX_ROWS) . ' 行：进入分片，按 ScaleShardMap 路由';
        }
        if ($rows >= 10_000_000) {
            $notes[] = '千万级：搜索走 OpenSearch，MySQL 只保留事务与详情';
            $notes[] = '冷热分层：90 天无访问转归档表/对象存储，主表只留热数据';
        }
        if ($rows >= 30_000_000) {
            $notes[] = '三千万级：写入走异步批量，读走只读副本，禁止大偏移分页（用游标）';
        }

        return [
            'rows' => $rows,
            'mode' => $mode,
            'row_bytes' => $rowBytes,
            'data_gb' => round($dataBytes / 1024 ** 3, 2),
            'index_gb' => round($indexBytes / 1024 ** 3, 2),
            'per_replica_gb' => round($perReplica / 1024 ** 3, 2),
            'total_gb' => round(($perReplica * $replicas) / 1024 ** 3, 2),
            'partitions' => $partitions,
            'shards' => $shards,
            'notes' => $notes,
        ];
    }

    /**
     * 本次目标数据集的总账（10 万买家 / 10 万卖家 / 10 万商家 / 10 万企业 / 1000 万物料）。
     * @return array<string,array<string,mixed>>
     */
    public static function targetDataset(): array
    {
        $sets = [
            'buyer' => 100_000,
            'seller' => 100_000,
            'merchant' => 100_000,
            'enterprise' => 100_000,
            'material' => 10_000_000,
            'listing' => 30_000_000,
            'material_attr_index' => 80_000_000,
            'order' => 50_000_000,
        ];
        $out = [];
        foreach ($sets as $name => $rows) {
            $out[$name] = self::estimate($rows, match ($name) {
                'material' => ['row_bytes' => 1_200, 'index_factor' => 0.9],
                'listing' => ['row_bytes' => 700, 'index_factor' => 0.8],
                'material_attr_index' => ['row_bytes' => 120, 'index_factor' => 0.5],
                'order' => ['row_bytes' => 900, 'index_factor' => 0.7],
                default => [],
            });
        }
        return $out;
    }

    /** 主体聚合：4 个 10 万集合是否要拆 4 个库（结论：不拆，同库分表 + 角色枚举） */
    public static function partyDecision(int $totalParties): array
    {
        $estimate = self::estimate($totalParties, ['row_bytes' => 900, 'index_factor' => 1.2]);
        return [
            'decision' => 'same_database_multi_role',
            'reason' => '同一主体多角色（既是买家又是卖家），拆 4 库会产生跨库唯一性与事务成本；角色用枚举 + profile 扩展表',
            'estimate' => $estimate,
            'shards' => max(1, (int) ceil($totalParties / 250_000)),
        ];
    }
}

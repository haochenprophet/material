<?php
declare(strict_types=1);

/**
 * 物料分区计划器：把 1000 万行换算成 RANGE 分区边界与可评审 DDL 文本。
 *
 * 只生成计划与 DDL 文本，**不执行**；DDL 需人工评审后由迁移流程执行。
 * 边界按 id 均分（AUTO_INCREMENT 可能稀疏，用 max_id/partitions 向上取整）。
 */
final class MaterialPartitionPlanner
{
    public const TABLE = 'material';
    public const DEFAULT_TARGET_ROWS = 2_000_000;
    public const DEFAULT_ROW_BYTES = 1_200;
    public const MAX_PARTITIONS = 64;

    /**
     * @return array{table:string,partitions:int,boundaries:array<int,int>,ddl:string,notes:array<int,string>}
     */
    public static function plan(int $maxId, int $rows, int $targetRows = self::DEFAULT_TARGET_ROWS): array
    {
        if ($maxId < 1 || $rows < 0) {
            throw new InvalidArgumentException('maxId 必须 ≥ 1 且 rows 不能为负');
        }
        $targetRows = max(100_000, $targetRows);
        $partitions = max(2, min(self::MAX_PARTITIONS, (int) ceil($rows / $targetRows)));
        // 边界：p1 覆盖 < boundary1，依次递增，最后分区用 MAXVALUE
        $step = (int) ceil($maxId / $partitions);
        $boundaries = [];
        $lines = [];
        for ($i = 1; $i < $partitions; $i++) {
            $boundaries[] = $step * $i;
        }
        $names = [];
        $prev = 0;
        $i = 1;
        foreach ($boundaries as $b) {
            $name = 'p' . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $names[] = $name;
            $lines[] = "  PARTITION {$name} VALUES LESS THAN ({$b})";
            $prev = $b;
            $i++;
        }
        $lines[] = '  PARTITION p' . str_pad((string) $partitions, 2, '0', STR_PAD_LEFT) . ' VALUES LESS THAN MAXVALUE';
        $ddl = "ALTER TABLE `" . self::TABLE . "` PARTITION BY RANGE (`id`) (\n" . implode(",\n", $lines) . "\n);";
        $notes = [
            '分区键必须是主键或唯一键前缀：material.id 满足（PRIMARY KEY (id)）',
            '分区只减少单表扫描与维护成本，不替代索引：列表查询仍需 (category_id,status,id) 复合索引',
            '执行前用 064 的 sc_material_partition_plan 记录计划，评审通过后再跑 DDL',
            '禁止 DROP PARTITION 清理数据（删除需人工确认）；冷数据用 archive_status=cold + 归档表',
        ];
        if ($rows > 20_000_000) {
            $notes[] = '超过 2000 万行：分区之上还需分片（ScaleShardMap.material）';
        }
        return [
            'table' => self::TABLE,
            'partitions' => $partitions,
            'boundaries' => $boundaries,
            'ddl' => $ddl,
            'notes' => $notes,
        ];
    }

    /** @param array<int,int> $boundaries */
    public static function assertValidBoundaries(array $boundaries, int $maxId): void
    {
        if ($boundaries === []) {
            return;
        }
        $prev = 0;
        foreach ($boundaries as $b) {
            if ($b <= $prev || $b >= $maxId) {
                throw new InvalidArgumentException('分区边界必须递增且小于 maxId：' . $b);
            }
            $prev = $b;
        }
    }

    /** 估算分区后单分区行数（用于评审容量） */
    public static function rowsPerPartition(int $rows, int $partitions): int
    {
        if ($partitions < 1) {
            throw new InvalidArgumentException('分区数必须 ≥ 1');
        }
        return (int) ceil($rows / $partitions);
    }
}

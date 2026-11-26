<?php
declare(strict_types=1);

/**
 * 分区计划账本仓储：把 MaterialPartitionPlanner 的计划落到 sc_material_partition_plan，
 * 供评审/执行/回滚引用。只写计划，不执行 DDL；标记 applied 由人工流程触发。
 */
final class PdoMaterialPartitionPlanRepository
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * 记录一份分区计划（幂等：同 table+partition_name 复用）。
     * @param array{table:string,partitions:int,boundaries:array<int,int>,ddl:string} $plan
     * @return array<int,int> 计划行 ID 列表
     */
    public function record(array $plan): array
    {
        $table = trim((string) ($plan['table'] ?? 'material'));
        if ($table === '') {
            throw new InvalidArgumentException('table 不能为空');
        }
        $boundaries = $plan['boundaries'] ?? [];
        $maxId = $boundaries === [] ? 1 : (int) max($boundaries) * 2;
        MaterialPartitionPlanner::assertValidBoundaries($boundaries, max(2, $maxId));
        $ids = [];
        $prev = 0;
        $i = 1;
        foreach ($boundaries as $b) {
            $ids[] = $this->upsert($table, 'p' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), $prev, (int) $b, (string) ($plan['ddl'] ?? ''));
            $prev = (int) $b;
            $i++;
        }
        $ids[] = $this->upsert($table, 'p' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), $prev, 0, (string) ($plan['ddl'] ?? ''));
        return $ids;
    }

    /** @return array<int,array<string,mixed>> */
    public function listByTable(string $table): array
    {
        $st = $this->pdo->prepare('SELECT * FROM sc_material_partition_plan WHERE table_name = ? ORDER BY id');
        $st->execute([$table]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function markApplied(string $table): int
    {
        $st = $this->pdo->prepare('UPDATE sc_material_partition_plan SET status = \'applied\' WHERE table_name = ? AND status = \'planned\'');
        $st->execute([$table]);
        return $st->rowCount();
    }

    /** 区间不重叠校验（计划评审用；MAXVALUE 行 range_max=0） */
    public function assertCoverage(string $table): bool
    {
        $rows = $this->listByTable($table);
        if ($rows === []) {
            throw new DomainException('无分区计划：' . $table);
        }
        $prevMax = -1;
        foreach ($rows as $r) {
            $min = (int) $r['range_min'];
            $max = (int) $r['range_max'];
            if ($min !== 0 && $min < $prevMax) {
                return false;
            }
            if ($max !== 0) {
                $prevMax = $max;
            }
        }
        return true;
    }

    private function upsert(string $table, string $name, int $min, int $max, string $ddl): int
    {
        $st = $this->pdo->prepare('SELECT id FROM sc_material_partition_plan WHERE table_name = ? AND partition_name = ? LIMIT 1');
        $st->execute([$table, $name]);
        $id = $st->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        $ins = $this->pdo->prepare('INSERT INTO sc_material_partition_plan (table_name, partition_name, range_min, range_max, strategy, status, ddl_text) VALUES (?,?,?,?,?,\'planned\',?)');
        $ins->execute([$table, $name, $min, $max, 'range_id', $ddl]);
        return (int) $this->pdo->lastInsertId();
    }
}

<?php
declare(strict_types=1);

/**
 * 跨库/跨分片关联规划器。
 *
 * 结论：分库后**不建跨库外键、不写跨库 JOIN**；
 * 只存 ID，由应用层分批取数 + 内存归并，或由读模型（搜索索引/数仓宽表）承接。
 * 本类提供两个能力：
 * 1. plan(): 给定"要关联的实体集合"，产出可执行的取数-归并步骤；
 * 2. inspectSql(): 静态检查 SQL 是否违反跨库约束（审计/CI 用）。
 */
final class CrossShardJoinPlan
{
    public const DEFAULT_BATCH = 500;

    /** 永远不允许的跨库动作 */
    public const FORBIDDEN = [
        'cross_database_join' => '禁止跨库 JOIN（不同 MySQL 实例无法 JOIN）',
        'cross_shard_fk' => '禁止跨分片外键（分片后外键无法维护）',
        'distributed_transaction' => '禁止跨库 XA 事务（用 outbox + 幂等消费替代）',
    ];

    /**
     * @param array{left:string,right:string,keys:array<int|string>,via?:string} $spec
     * @return array{strategy:string,batch:int,steps:array<int,string>,merge:string,fallback:string,forbidden:array<string,string>}
     */
    public function plan(array $spec): array
    {
        $left = trim((string) ($spec['left'] ?? ''));
        $right = trim((string) ($spec['right'] ?? ''));
        if ($left === '' || $right === '') {
            throw new InvalidArgumentException('必须给出 left/right 实体');
        }
        $keys = array_values((array) ($spec['keys'] ?? []));
        if ($keys === []) {
            throw new InvalidArgumentException('必须给出关联键集合');
        }
        $batch = (int) ($spec['batch'] ?? self::DEFAULT_BATCH);
        $batch = max(1, min(2000, $batch));
        $via = trim((string) ($spec['via'] ?? 'id'));
        $keyCount = count($keys);
        $batches = (int) ceil($keyCount / $batch);

        return [
            'strategy' => 'batch_id_fetch_then_hash_join',
            'batch' => $batch,
            'steps' => [
                "1. 从 {$left} 侧按分片键分批取主表（每批 {$batch} 个键，共 {$batches} 批）",
                "2. 用 {$via} 键对 {$right} 侧做 IN 查询，按分片分组并发（每批 ≤ {$batch}）",
                '3. 应用层按 ' . $via . ' 建哈希表归并，缺失侧填 null 并计入覆盖缺口',
                '4. 结果写入读模型（搜索索引/宽表）或直接返回，不落地跨库中间表',
            ],
            'merge' => 'hash_join_in_app',
            'fallback' => 'open_search_read_model',
            'forbidden' => self::FORBIDDEN,
        ];
    }

    /**
     * 静态检查：跨库前缀 JOIN、跨分片外键、XA 事务。
     * @return array{ok:bool,blocked:bool,reasons:array<int,string>,guidance:array<int,string>}
     */
    public function inspectSql(string $sql): array
    {
        $reasons = [];
        $guidance = [];
        $s = strtolower(preg_replace('/\s+/', ' ', $sql) ?? $sql);

        // 元数据查询（information_schema/performance_schema）允许 JOIN，不算业务跨库
        $metaJoin = (bool) preg_match('/\bjoin\s+`?(?:information_schema|performance_schema)`?\s*\./i', $s);
        if (!$metaJoin && preg_match('/\bjoin\s+`?[a-z0-9_]+`?\s*\./i', $s)) {
            $reasons[] = self::FORBIDDEN['cross_database_join'];
            $guidance[] = '改为两次单库查询 + 应用层归并（见 plan()），或用读模型';
        }
        if (str_contains($s, 'xa start') || str_contains($s, 'xa prepare') || str_contains($s, 'xa commit')) {
            $reasons[] = self::FORBIDDEN['distributed_transaction'];
            $guidance[] = '改用 outbox（已有 035）+ 幂等消费（036）+ saga（037）';
        }
        if (preg_match('/\bselect\b.*\bfrom\b.*\bjoin\b/i', $s) && preg_match('/\b_[a-z0-9_]+\.`?[a-z0-9_]+`?\./i', $s)) {
            $reasons[] = self::FORBIDDEN['cross_database_join'];
        }
        $reasons = array_values(array_unique($reasons));
        return [
            'ok' => $reasons === [],
            'blocked' => $reasons !== [],
            'reasons' => $reasons,
            'guidance' => array_values(array_unique($guidance)),
        ];
    }

    /** @return array<int,string> 供 README/评审引用的边界清单 */
    public function rules(): array
    {
        return [
            '跨库只存 ID，不建外键；引用完整性由应用层校验 + 对账任务保证',
            '同一分片内允许 JOIN 与外键（如 sc_party_role 与 profile）',
            '跨库事务必须 outbox；读侧用 CQRS 读模型或 OpenSearch',
            '全局 ID 用 GlobalId 生成，禁用各库 AUTO_INCREMENT 作为业务主键',
            '分片键一经确定不可变更；迁移用双写 + 回放 + 校验，禁止原地改分片键',
        ];
    }
}

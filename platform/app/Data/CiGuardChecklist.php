<?php
declare(strict_types=1);

/**
 * CI 守卫清单：把可自动化的架构约束串成一个可执行检查（只读）。
 * 供 bin/ci-guards.php 调用；也用于本地发布前检查。
 */
final class CiGuardChecklist
{
    /**
     * @param callable():array{ok:bool,detail:string} $sqlGuard
     * @param callable():array{ok:bool,detail:string} $slowQueryGuard
     * @param callable():array{ok:bool,detail:string} $planGuard
     * @return array{ok:bool,checks:array<int,array{name:string,ok:bool,detail:string}>}
     */
    public static function run(callable $sqlGuard, callable $slowQueryGuard, callable $planGuard): array
    {
        $checks = [];
        foreach ([['跨库 SQL 守卫', $sqlGuard], ['慢查询规则', $slowQueryGuard], ['计划队列完整性', $planGuard]] as [$name, $fn]) {
            try {
                $r = $fn();
                $checks[] = ['name' => $name, 'ok' => (bool) ($r['ok'] ?? false), 'detail' => (string) ($r['detail'] ?? '')];
            } catch (Throwable $e) {
                $checks[] = ['name' => $name, 'ok' => false, 'detail' => '异常：' . $e->getMessage()];
            }
        }
        $ok = true;
        foreach ($checks as $c) {
            if (!$c['ok']) {
                $ok = false;
            }
        }
        return ['ok' => $ok, 'checks' => $checks];
    }

    /** 慢查询静态样例检查（不连库） */
    public static function slowQuerySample(): array
    {
        $audit = QueryPlanRules::audit([
            ['table' => 'material', 'type' => 'ref', 'key' => 'idx_status', 'rows' => 10, 'extra' => ''],
            ['table' => 'listing', 'type' => 'ALL', 'key' => null, 'rows' => 5_000, 'extra' => 'Using where'],
        ], 5);
        $ok = $audit['checked'] === 2 && $audit['ok'] === 1 && $audit['warn'] === 1 && $audit['critical'] === 0;
        return ['ok' => $ok, 'detail' => sprintf('checked=%d ok=%d warn=%d critical=%d', $audit['checked'], $audit['ok'], $audit['warn'], $audit['critical'])];
    }

    /** 计划队列完整性：行数 10,000、ID 连续、状态合法 */
    public static function planIntegrity(string $csvPath): array
    {
        if (!is_file($csvPath)) {
            return ['ok' => false, 'detail' => '队列文件不存在'];
        }
        $fp = fopen($csvPath, 'rb');
        fgetcsv($fp, 0, ',', '"', '');
        $count = 0;
        $last = 0;
        $bad = 0;
        while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
            if ($r === [null] || count($r) < 13) {
                continue;
            }
            $count++;
            $id = (int) substr((string) $r[0], 6);
            if ($id !== $last + 1) {
                $bad++;
            }
            $last = $id;
            if (!in_array((string) $r[12], ['PENDING', 'DONE', 'BLOCKED', 'SKIPPED'], true)) {
                $bad++;
            }
        }
        fclose($fp);
        return ['ok' => $count === 10_000 && $bad === 0, 'detail' => 'rows=' . $count . ' anomalies=' . $bad];
    }

    public static function rules(): array
    {
        return [
            'CI 只读：守卫不修改代码/数据',
            '任一守卫失败即阻断发布',
            '跨库 SQL 守卫沿用 check-cross-shard-sql.php 的规则',
            '计划队列完整性要求 10,000 行且状态合法',
        ];
    }
}

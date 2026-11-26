<?php
declare(strict_types=1);

/**
 * 慢查询巡检报告：把 QueryPlanRules 巡检结果落盘为 JSON/Markdown（只写 storage）。
 */
final class QueryAuditReport
{
    /**
     * @param array<int,array<string,mixed>> $plans
     * @return array{audit:array<string,mixed>,json_path:string,md_path:string|null}
     */
    public static function write(array $plans, string $dir = ''): array
    {
        $dir = $dir !== '' ? $dir : (defined('STORAGE_PATH') ? STORAGE_PATH : sys_get_temp_dir());
        if (!SafeIo::mkdir($dir) && !is_dir($dir)) {
            throw new RuntimeException('无法创建报告目录：' . $dir);
        }
        $audit = QueryPlanRules::audit($plans, 20);
        $jsonPath = rtrim($dir, '/\\') . '/query-audit-report.json';
        if (!SafeIo::write($jsonPath, json_encode([
            'generated_at' => date('c'),
            'thresholds' => QueryPlanRules::thresholds(),
            'audit' => $audit,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL)) {
            throw new RuntimeException('无法写入巡检报告：' . $jsonPath);
        }
        $mdPath = rtrim($dir, '/\\') . '/query-audit-report.md';
        $lines = ['# 慢查询巡检报告', '', '- 生成：' . date('c'), '- 扫描：' . $audit['checked'] . ' 条', '- 结论：ok=' . $audit['ok'] . ' warn=' . $audit['warn'] . ' critical=' . $audit['critical'], '', '| 表 | type | key | rows | codes | level |', '|---|---|---|---:|---|---|'];
        foreach ($audit['top'] as $t) {
            $lines[] = '| ' . $t['table'] . ' | ' . $t['type'] . ' | ' . ($t['key'] ?? '-') . ' | ' . $t['rows'] . ' | ' . implode(',', $t['codes']) . ' | ' . $t['level'] . ' |';
        }
        if (!SafeIo::write($mdPath, implode("\n", $lines) . "\n")) {
            throw new RuntimeException('无法写入巡检报告：' . $mdPath);
        }
        return ['audit' => $audit, 'json_path' => $jsonPath, 'md_path' => $mdPath];
    }

    /** 真实巡检入口（有库时）：对白名单表执行 EXPLAIN（只读） */
    public static function explainSample(PDO $pdo): array
    {
        $queries = [
            ['table' => 'material', 'sql' => 'SELECT id FROM material WHERE lifecycle_status = ? ORDER BY id DESC LIMIT 24'],
            ['table' => 'listing', 'sql' => 'SELECT id FROM listing WHERE status = ? ORDER BY id DESC LIMIT 24'],
        ];
        $plans = [];
        foreach ($queries as $q) {
            try {
                $st = $pdo->prepare('EXPLAIN ' . $q['sql']);
                $st->execute(['active']);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                if (is_array($row)) {
                    $plans[] = ['table' => $q['table'], 'type' => (string) ($row['type'] ?? ''), 'key' => $row['key'] ?? null, 'rows' => (int) ($row['rows'] ?? 0), 'extra' => (string) ($row['Extra'] ?? '')];
                }
            } catch (Throwable) {
                // 表不存在或权限不足时跳过（只读巡检不阻断）
            }
        }
        return $plans;
    }

    public static function rules(): array
    {
        return [
            '只读：EXPLAIN + 规则判定，不建索引、不改 SQL',
            '报告写 storage/，随发布归档',
            'critical 项必须进入待办，不自动优化',
            '无库或表缺失时安全跳过',
        ];
    }
}

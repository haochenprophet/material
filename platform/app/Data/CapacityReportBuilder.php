<?php
declare(strict_types=1);

/**
 * 容量月度报表 + SLO 看板：汇总分片/容量/计划进度/SLO 预算，生成 Markdown/JSON。
 * 只读计算 + 写报告文件；不发通知、不改数据。
 */
final class CapacityReportBuilder
{
    /**
     * @param array<int,array{service:string,target:float,observed:float}> $services
     * @return array{generated_at:string,plan:array<string,mixed>,shards:array<string,array<string,mixed>>,capacity:array<string,array<string,mixed>>,slo:array<string,mixed>,health:string}
     */
    public static function build(array $plan, array $services = []): array
    {
        $shards = (new ScaleShardMap())->describe([
            'enterprise' => 400_000, 'material' => 10_000_000, 'listing' => 30_000_000, 'order' => 50_000_000,
        ]);
        $capacity = MaterialCapacityPlanner::targetDataset();
        $slo = [];
        foreach ($services as $s) {
            $slo[(string) $s['service']] = SloBudgetCalculator::assess((float) $s['target'], 30, (float) $s['observed']);
        }
        if ($slo === []) {
            $slo['platform'] = SloBudgetCalculator::assess(0.999, 30, 0.0005);
        }
        $fleet = SloBudgetCalculator::fleet($slo);
        $alerts = CapacityAlertRules::evaluate([
            'shard_rows' => ['material0' => (int) ($shards['material']['rows_per_shard_at_scale'] ?? 0)],
            'disk_used_pct' => 0,
            'plan_blocked' => (int) ($plan['blocked'] ?? 0),
            'plan_total' => (int) ($plan['total'] ?? 0),
        ]);
        $health = ($fleet['release_blocked'] === true || !CapacityAlertRules::isHealthy($alerts)) ? 'attention' : 'healthy';
        return [
            'generated_at' => date('c'),
            'plan' => $plan,
            'shards' => $shards,
            'capacity' => $capacity,
            'slo' => ['fleet' => $fleet, 'services' => $slo, 'alerts' => $alerts],
            'health' => $health,
        ];
    }

    /** @return string Markdown 报表内容 */
    public static function toMarkdown(array $report): string
    {
        $lines = [
            '# 规模容量与 SLO 报表',
            '',
            '- 生成：' . $report['generated_at'],
            '- 健康度：**' . $report['health'] . '**',
            '',
            '## 计划进度',
            '',
            '| 总数 | 完成 | 阻塞 | 进度 |',
            '|---:|---:|---:|---:|',
            '| ' . (int) ($report['plan']['total'] ?? 0) . ' | ' . (int) ($report['plan']['done'] ?? 0) . ' | ' . (int) ($report['plan']['blocked'] ?? 0) . ' | ' . ($report['plan']['progress_pct'] ?? 0) . '% |',
            '',
            '## 分片规划',
            '',
            '| 实体 | 分片 | 键 | 单片行数 |',
            '|---|---:|---|---:|',
        ];
        foreach ($report['shards'] as $entity => $d) {
            $lines[] = '| ' . $entity . ' | ' . $d['shards'] . ' | ' . $d['key'] . ' | ' . number_format((int) $d['rows_per_shard_at_scale']) . ' |';
        }
        $lines[] = '';
        $lines[] = '## 容量（3 副本）';
        $lines[] = '';
        $lines[] = '| 集合 | 行数 | 模式 | GB |';
        $lines[] = '|---|---:|---|---:|';
        foreach ($report['capacity'] as $name => $c) {
            $lines[] = '| ' . $name . ' | ' . number_format((int) $c['rows']) . ' | ' . $c['mode'] . ' | ' . $c['total_gb'] . ' |';
        }
        $lines[] = '';
        $lines[] = '## SLO';
        $lines[] = '';
        $lines[] = '| 服务 | 目标 | burn | 状态 |';
        $lines[] = '|---|---:|---:|---|';
        foreach ($report['slo']['services'] as $name => $s) {
            $lines[] = '| ' . $name . ' | ' . $s['target'] . ' | ' . $s['burn_rate'] . ' | ' . $s['status'] . ' |';
        }
        $lines[] = '';
        $lines[] = '> 报表只读生成；告警处置见 `docs/ONCALL-RUNBOOK-SCALE.md`。';
        return implode("\n", $lines) . "\n";
    }

    public static function rules(): array
    {
        return [
            '报表只读，不触发任何变更',
            '健康度 = 不健康：SLO 预算耗尽或存在 critical 容量告警',
            '月度归档到 storage/reports/ 与 docs/',
            '容量口径与 MaterialCapacityPlanner 一致',
        ];
    }
}

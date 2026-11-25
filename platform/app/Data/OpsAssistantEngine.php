<?php
declare(strict_types=1);

/** Rule-based operations assistant: anomaly hints, prioritized recommendations, action plans. */
final class OpsAssistantEngine
{
    /** @param array<string,array<int,float>> $series */
    public function detectAnomalies(array $series, float $zThreshold = 2.0): array
    {
        $out = [];
        foreach ($series as $metric => $values) {
            if ($values === []) { continue; }
            $n = count($values);
            $mean = array_sum($values) / $n;
            $var = 0.0;
            foreach ($values as $v) { $var += ($v - $mean) ** 2; }
            $sd = sqrt($var / max(1, $n));
            if ($sd === 0.0) { continue; }
            $last = $values[$n - 1];
            $z = ($last - $mean) / $sd;
            if (abs($z) >= $zThreshold) {
                $out[] = ['metric' => (string) $metric, 'value' => $last, 'mean' => round($mean, 3), 'z' => round($z, 3), 'direction' => $z > 0 ? 'spike' : 'drop'];
            }
        }
        return $out;
    }

    /** @param array<int,array<string,mixed>> $signals @return array<int,array{priority:string,action:string,reason:string}> */
    public function recommend(array $signals): array
    {
        $out = [];
        foreach ($signals as $s) {
            $type = (string) ($s['type'] ?? '');
            $severity = (string) ($s['severity'] ?? 'medium');
            $value = $s['value'] ?? null;
            $priority = match ($severity) { 'critical' => 'P0', 'high' => 'P1', 'medium' => 'P2', default => 'P3' };
            $action = match ($type) {
                'outbox_failed' => '检查消费者并重放失败事件',
                'disk_high' => '扩容或归档，禁止自动删除',
                'error_rate' => '回滚/降级并观察 SLO',
                'latency' => '检查慢查询与下游依赖',
                'stockout' => '触发补货与替代料推荐',
                'payment_failed' => '对账并人工复核',
                default => '进入人工排查队列',
            };
            $out[] = ['priority' => $priority, 'action' => $action, 'reason' => $type . ($value !== null ? '=' . $value : '')];
        }
        usort($out, static fn(array $a, array $b): int => $a['priority'] <=> $b['priority']);
        return $out;
    }

    /** @param array<int,array<string,mixed>> $signals */
    public function plan(array $signals): array
    {
        $recs = $this->recommend($signals);
        return ['generated_at' => date('c'), 'count' => count($recs), 'recommendations' => $recs, 'requires_human_confirmation' => true, 'notes' => '只给建议，不自动删除/变更'];
    }
}

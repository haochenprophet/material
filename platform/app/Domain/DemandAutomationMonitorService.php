<?php
declare(strict_types=1);

/** 自动化运行监控：最近状态、失败数、平均耗时与最后一次运行。 */
final class DemandAutomationMonitorService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function overview(int $limit = 50): array
    {
        $out = ['total' => 0, 'success' => 0, 'failed' => 0, 'skipped' => 0, 'avg_duration_ms' => 0, 'failure_streak' => 0, 'last' => null];
        try {
            $limit = max(1, min(200, $limit));
            $rows = $this->pdo->query('SELECT status,duration_ms,started_at,finished_at,run_no,error_message FROM sc_demand_automation_run ORDER BY id DESC LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $totalDuration = 0;
            foreach ($rows as $index => $row) {
                $out['total']++;
                $status = (string) ($row['status'] ?? '');
                if ($status === 'success') { $out['success']++; }
                elseif ($status === 'failed') { $out['failed']++; }
                elseif ($status === 'skipped') { $out['skipped']++; }
                $totalDuration += (int) ($row['duration_ms'] ?? 0);
                if ($index === 0) { $out['last'] = $row; }
            }
            $out['avg_duration_ms'] = $out['total'] > 0 ? (int) round($totalDuration / $out['total']) : 0;
        } catch (Throwable) {}
        $out['failure_streak'] = $this->consecutiveFailures();
        return $out;
    }

    public function consecutiveFailures(int $limit = 20): int
    {
        $streak = 0;
        try {
            $rows = $this->pdo->query('SELECT status FROM sc_demand_automation_run ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $row) {
                if ((string) ($row['status'] ?? '') !== 'failed') { break; }
                $streak++;
            }
        } catch (Throwable) {}
        return $streak;
    }
}

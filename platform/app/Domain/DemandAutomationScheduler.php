<?php
declare(strict_types=1);

/** 自动化运行调度与审计：每次运行留痕，失败告警。 */
final class DemandAutomationScheduler
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function run(string $trigger, bool $execute, ?int $buyerId, int $actorId = 0): array
    {
        $runNo = 'AUTO-' . date('YmdHis') . '-' . strtoupper(substr(hash('sha256', $trigger . ':' . microtime(true)), 0, 6));
        $now = date('Y-m-d H:i:s');
        $this->pdo->prepare('INSERT INTO sc_demand_automation_run (run_no,trigger_type,status,started_at,metrics_json,actor_id) VALUES (?,?,\'running\',?,\'{}\',?)')
            ->execute([$runNo, $trigger, $now, $actorId]);
        $start = microtime(true);
        try {
            $result = (new DemandAutomationRunner($this->pdo))->run($execute, $buyerId, $actorId);
            $status = 'success'; $error = '';
        } catch (Throwable $e) {
            $result = []; $status = 'failed'; $error = $e->getMessage();
            try {
                (new PdoDemandNotificationRepository($this->pdo))->push(0, 'admin', '', 'automation_failed', '需求自动化失败', $error, '/demands/finance', 'demand:automation:failed:' . $runNo);
            } catch (Throwable) {}
        }
        $duration = (int) round((microtime(true) - $start) * 1000);
        $this->pdo->prepare('UPDATE sc_demand_automation_run SET status=?,finished_at=?,duration_ms=?,metrics_json=?,error_message=? WHERE run_no=?')
            ->execute([$status, date('Y-m-d H:i:s'), $duration, json_encode($result, JSON_UNESCAPED_UNICODE), mb_substr($error, 0, 1000), $runNo]);
        return ['run_no' => $runNo, 'status' => $status, 'duration_ms' => $duration, 'result' => $result, 'error' => $error];
    }

    /** @return array<int,array<string,mixed>> */
    public function recent(int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        try {
            $stmt = $this->pdo->query('SELECT * FROM sc_demand_automation_run ORDER BY id DESC LIMIT ' . $limit);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { return []; }
    }
}

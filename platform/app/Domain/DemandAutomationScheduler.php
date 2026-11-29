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
        if (!$this->acquireLock($runNo)) {
            return ['run_no' => $runNo, 'status' => 'skipped', 'duration_ms' => 0, 'result' => [], 'error' => '已有自动化任务在运行'];
        }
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
        if ($status === 'failed') {
            $streak = (new DemandAutomationMonitorService($this->pdo))->consecutiveFailures();
            if ($streak >= 3) {
                try { (new PdoDemandNotificationRepository($this->pdo))->push(0, 'admin', '', 'automation_failed', '自动化连续失败 ' . $streak . ' 次', '请检查自动化任务与依赖服务：' . $error, '/demands/finance', 'demand:automation:streak:' . $streak . ':' . date('YmdH')); } catch (Throwable) {}
            }
        }
        $this->releaseLock($runNo);
        return ['run_no' => $runNo, 'status' => $status, 'duration_ms' => $duration, 'result' => $result, 'error' => $error];
    }

    /** @return array<string,mixed> */
    public function retry(string $runNo, int $actorId = 0): array
    {
        $stmt = $this->pdo->prepare('SELECT trigger_type FROM sc_demand_automation_run WHERE run_no=? LIMIT 1');
        $stmt->execute([$runNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { throw new RuntimeException('自动化运行不存在'); }
        return $this->run('retry:' . (string) ($row['trigger_type'] ?? 'ui'), true, null, $actorId);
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

    private function acquireLock(string $runNo): bool
    {
        try {
            $now = date('Y-m-d H:i:s');
            $stmt = $this->pdo->prepare("SELECT id FROM sc_demand_automation_lock WHERE lock_name='demand-automation' AND released_at IS NULL AND expires_at>? LIMIT 1");
            $stmt->execute([$now]);
            if ($stmt->fetch(PDO::FETCH_ASSOC) !== false) { return false; }
            $this->pdo->prepare('INSERT INTO sc_demand_automation_lock (lock_name,owner_run_no,acquired_at,expires_at) VALUES (?,?,?,?)')
                ->execute(['demand-automation', $runNo, $now, date('Y-m-d H:i:s', time() + 300)]);
            return true;
        } catch (Throwable) {
            return true; // 锁表不可用时保持可运行，审计运行记录仍会落库
        }
    }

    private function releaseLock(string $runNo): void
    {
        try { $this->pdo->prepare('UPDATE sc_demand_automation_lock SET released_at=? WHERE owner_run_no=? AND released_at IS NULL')->execute([date('Y-m-d H:i:s'), $runNo]); } catch (Throwable) {}
    }
}

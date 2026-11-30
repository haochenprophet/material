<?php
declare(strict_types=1);

/** 需求文档异步导入任务：入队、单任务执行、批量消费。不删除历史任务。 */
final class DemandImportJobService
{
    public function __construct(private readonly PDO $pdo, private readonly DemandCenterService $center)
    {
    }

    /** @param array<string,int> $mapping */
    public function enqueue(string $csv, array $viewer, string $filename, array $mapping = [], bool $draft = false): int
    {
        if (trim($csv) === '') { throw new InvalidArgumentException('导入内容为空'); }
        $now = date('Y-m-d H:i:s');
        $this->pdo->prepare('INSERT INTO sc_demand_import_job (owner_id,filename,csv_text,mapping_json,draft,status,total_rows,result_json,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([(int) ($viewer['id'] ?? 0), mb_substr($filename, 0, 160), $csv, json_encode($mapping, JSON_UNESCAPED_UNICODE), $draft ? 1 : 0, 'queued', 0, '{}', $now, $now]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string,mixed>|null */
    public function find(int $id, int $ownerId = 0): ?array
    {
        $sql = 'SELECT * FROM sc_demand_import_job WHERE id=?';
        $args = [$id];
        if ($ownerId > 0) { $sql .= ' AND owner_id=?'; $args[] = $ownerId; }
        $stmt = $this->pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute($args);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { return null; }
        $result = json_decode((string) ($row['result_json'] ?? '{}'), true);
        $row['result'] = is_array($result) ? $result : [];
        $row['draft'] = (bool) ($row['draft'] ?? false);
        return $row;
    }

    /** @return array<string,mixed> */
    public function run(int $id, int $ownerId = 0): array
    {
        $claim = $this->pdo->prepare("UPDATE sc_demand_import_job SET status='running',attempts=attempts+1,started_at=?,updated_at=? WHERE id=? AND status='queued'" . ($ownerId > 0 ? ' AND owner_id=' . $ownerId : ''));
        $now = date('Y-m-d H:i:s');
        $claim->execute([$now, $now, $id]);
        if ($claim->rowCount() < 1) {
            $job = $this->find($id, $ownerId);
            if ($job === null) { throw new InvalidArgumentException('导入任务不存在'); }
            return ['status' => (string) $job['status'], 'result' => (array) ($job['result'] ?? []), 'skipped' => true];
        }
        $job = $this->find($id, $ownerId);
        if ($job === null) { throw new RuntimeException('任务领取后读取失败'); }
        try {
            $mapping = json_decode((string) $job['mapping_json'], true) ?: [];
            $importer = new DemandImportService($this->center, $this->pdo);
            $ownerId = (int) $job['owner_id'];
            $ownerName = '用户#' . $ownerId;
            try {
                $userStmt = $this->pdo->prepare('SELECT display_name FROM user WHERE id=? LIMIT 1');
                $userStmt->execute([$ownerId]);
                $display = $userStmt->fetchColumn();
                if (is_string($display) && trim($display) !== '') { $ownerName = $display; }
            } catch (Throwable) {}
            $viewer = ['id' => $ownerId, 'name' => $ownerName, 'role' => 'buyer'];
            // 任务不保存用户名，发布方以 owner id 为准；display name 从用户表补齐。
            $result = $importer->import((string) $job['csv_text'], $viewer, (string) $job['filename'], $mapping, (bool) $job['draft'], function (int $done, int $total) use ($id): void {
                try {
                    $this->pdo->prepare('UPDATE sc_demand_import_job SET progress=?,progress_total=?,updated_at=? WHERE id=?')
                        ->execute([max(0, $done), max(0, $total), date('Y-m-d H:i:s'), $id]);
                } catch (Throwable) {}
            });
            $this->pdo->prepare("UPDATE sc_demand_import_job SET status='done',total_rows=?,batch_id=?,result_json=?,finished_at=?,updated_at=? WHERE id=?")
                ->execute([(int) ($result['rows'] ?? 0), (int) ($result['batch_id'] ?? 0) ?: null, json_encode($result, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $id]);
            return ['status' => 'done', 'result' => $result, 'skipped' => false];
        } catch (Throwable $e) {
            $message = UserError::message($e, '导入失败');
            $this->pdo->prepare("UPDATE sc_demand_import_job SET status='failed',error_text=?,finished_at=?,updated_at=? WHERE id=?")
                ->execute([mb_substr($message, 0, 500), date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $id]);
            $this->alertFailure($job, $message);
            return ['status' => 'failed', 'error' => $message, 'skipped' => false];
        }
    }

    /** 失败任务提醒运营；outbox 不可用时静默，不影响任务状态。 */
    private function alertFailure(array $job, string $error): void
    {
        try {
            $now = date('Y-m-d H:i:s');
            $this->pdo->prepare("INSERT INTO sc_notification_outbox (channel,template,recipient,subject,body,payload_json,dedupe_key,status,attempts,created_at,updated_at) VALUES ('system','demand_import_job_failed','admin',?,?,?,'demand-import-failed:" . (int) ($job['id'] ?? 0) . "','queued',0,?,?)")
                ->execute(['需求文档导入失败 #' . (int) ($job['id'] ?? 0), mb_substr($error, 0, 500), json_encode(['job_id' => (int) ($job['id'] ?? 0), 'filename' => (string) ($job['filename'] ?? '')], JSON_UNESCAPED_UNICODE), $now, $now]);
        } catch (Throwable) {
            // 告警失败不影响任务。
        }
    }

    public function process(int $limit = 10): int
    {
        $limit = max(1, min(100, $limit));
        $stmt = $this->pdo->query("SELECT id FROM sc_demand_import_job WHERE status='queued' ORDER BY id ASC LIMIT " . $limit);
        $done = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $id) {
            $result = $this->run((int) $id);
            if (($result['status'] ?? '') === 'done') { $done++; }
        }
        return $done;
    }

    /** 失败任务重试：failed → queued，只改状态不删任务。 */
    public function retry(int $id, int $ownerId = 0): array
    {
        $job = $this->find($id, $ownerId);
        if ($job === null) { throw new InvalidArgumentException('导入任务不存在'); }
        if ((string) $job['status'] !== 'failed') { throw new RuntimeException('只有失败任务可以重试'); }
        if ((int) ($job['attempts'] ?? 0) >= 3) { throw new RuntimeException('任务重试次数已达上限 3 次，请检查文档后重新上传'); }
        $sql = "UPDATE sc_demand_import_job SET status='queued',error_text='',result_json='{}',finished_at=NULL,updated_at=? WHERE id=? AND status='failed'";
        $args = [date('Y-m-d H:i:s'), $id];
        if ($ownerId > 0) { $sql .= ' AND owner_id=?'; $args[] = $ownerId; }
        $this->pdo->prepare($sql)->execute($args);
        $fresh = $this->find($id, $ownerId);
        if ($fresh === null) { throw new RuntimeException('重试后读取任务失败'); }
        return $fresh;
    }

    /** 超过单任务行数时自动按表头拆分为多个任务。 @param array<string,int> $mapping @return array<int,int> */
    public function enqueueChunks(string $csv, array $viewer, string $filename, array $mapping = [], bool $draft = false, int $chunkRows = 2000): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $lines = preg_split('/\r\n|\r|\n/', $csv) ?: [];
        $lines = array_values(array_filter($lines, static fn (string $line): bool => trim($line) !== ''));
        if (count($lines) < 2) { throw new InvalidArgumentException('导入内容为空或缺少数据行'); }
        $chunkRows = max(1, min(2000, $chunkRows));
        $header = array_shift($lines);
        if (count($lines) <= $chunkRows) { return [$this->enqueue($csv, $viewer, $filename, $mapping, $draft)]; }
        $ids = [];
        $chunks = array_chunk($lines, $chunkRows);
        $total = count($chunks);
        foreach ($chunks as $index => $chunk) {
            $partCsv = $header . "\n" . implode("\n", $chunk) . "\n";
            $ids[] = $this->enqueue($partCsv, $viewer, '[' . ($index + 1) . '/' . $total . '] ' . $filename, $mapping, $draft);
        }
        return $ids;
    }

    /** @return array<int,array<string,mixed>> */
    public function recent(int $ownerId = 0, int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        $sql = 'SELECT id,owner_id,filename,status,attempts,total_rows,batch_id,error_text,created_at,finished_at FROM sc_demand_import_job';
        $args = [];
        if ($ownerId > 0) { $sql .= ' WHERE owner_id=?'; $args[] = $ownerId; }
        $sql .= ' ORDER BY id DESC LIMIT ' . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** 取消排队中的任务；running/done/failed 不可取消。 */
    public function cancel(int $id, int $ownerId = 0): array
    {
        $job = $this->find($id, $ownerId);
        if ($job === null) { throw new InvalidArgumentException('导入任务不存在'); }
        if ((string) $job['status'] !== 'queued') { throw new RuntimeException('只有排队中的任务可以取消'); }
        $sql = "UPDATE sc_demand_import_job SET status='cancelled',finished_at=?,updated_at=? WHERE id=? AND status='queued'";
        $args = [date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $id];
        if ($ownerId > 0) { $sql .= ' AND owner_id=?'; $args[] = $ownerId; }
        $this->pdo->prepare($sql)->execute($args);
        $fresh = $this->find($id, $ownerId);
        if ($fresh === null) { throw new RuntimeException('取消后读取任务失败'); }
        return $fresh;
    }

    /** @return array{queued:int,running:int,done:int,failed:int,cancelled:int,rows:int} */
    public function stats(int $ownerId = 0): array
    {
        $out = ['queued' => 0, 'running' => 0, 'done' => 0, 'failed' => 0, 'cancelled' => 0, 'rows' => 0];
        try {
            $sql = 'SELECT status,COUNT(*) AS c,COALESCE(SUM(total_rows),0) AS rows FROM sc_demand_import_job';
            $args = [];
            if ($ownerId > 0) { $sql .= ' WHERE owner_id=?'; $args[] = $ownerId; }
            $sql .= ' GROUP BY status';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($args);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $key = (string) ($row['status'] ?? '');
                if (array_key_exists($key, $out)) { $out[$key] = (int) $row['c']; }
                if ($key === 'done') { $out['rows'] = (int) ($row['rows'] ?? 0); }
            }
        } catch (Throwable) {}
        return $out;
    }

    /** worker 崩溃后回收长时间 running 的任务；不删除任务。 */
    public function recoverStale(int $minutes = 15): int
    {
        $minutes = max(1, min(1440, $minutes));
        try {
            $stmt = $this->pdo->prepare("UPDATE sc_demand_import_job SET status='queued',started_at=NULL,updated_at=? WHERE status='running' AND started_at IS NOT NULL AND started_at < ?");
            $stmt->execute([date('Y-m-d H:i:s'), date('Y-m-d H:i:s', time() - $minutes * 60)]);
            return $stmt->rowCount();
        } catch (Throwable) {
            return 0;
        }
    }
}

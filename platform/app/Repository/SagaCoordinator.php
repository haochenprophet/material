<?php
declare(strict_types=1);

/** Durable saga orchestration with reverse compensation. */
final class SagaCoordinator
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<int,array{name:string,action:callable,compensate?:callable}> $steps
     * @return array{id:int,status:string}
     */
    public function run(string $sagaKey, string $sagaType, array $steps, array $payload = []): array
    {
        $sagaKey = trim($sagaKey);
        if ($sagaKey === '' || $steps === []) { throw new InvalidArgumentException('saga_key/步骤不能为空'); }
        $stmt = $this->pdo->prepare('SELECT id,status FROM saga_instance WHERE saga_key=?');
        $stmt->execute([$sagaKey]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($existing)) {
            if ((string) $existing['status'] === 'completed') { return ['id' => (int) $existing['id'], 'status' => 'completed']; }
            throw new RuntimeException('saga 已存在且未完成: ' . $existing['status']);
        }
        $stmt = $this->pdo->prepare('INSERT INTO saga_instance (saga_key,saga_type,status,payload) VALUES (?,?,\'running\',?)');
        $stmt->execute([$sagaKey, $sagaType, json_encode($payload, JSON_UNESCAPED_UNICODE)]);
        $sagaId = (int) $this->pdo->lastInsertId();
        foreach ($steps as $i => $step) {
            if (!isset($step['name'], $step['action'])) { throw new InvalidArgumentException('saga 步骤缺少 name/action'); }
            $stmt = $this->pdo->prepare("INSERT INTO saga_step (saga_id,step_no,step_name,status) VALUES (?,?,?,'pending')");
            $stmt->execute([$sagaId, $i + 1, (string) $step['name']]);
        }

        $completed = [];
        foreach ($steps as $i => $step) {
            $stepNo = $i + 1;
            try {
                ($step['action'])();
                $stmt = $this->pdo->prepare("UPDATE saga_step SET status='done', executed_at=CURRENT_TIMESTAMP WHERE saga_id=? AND step_no=?");
                $stmt->execute([$sagaId, $stepNo]);
                $completed[] = $i;
            } catch (Throwable $e) {
                $stmt = $this->pdo->prepare("UPDATE saga_step SET status='failed', error=?, executed_at=CURRENT_TIMESTAMP WHERE saga_id=? AND step_no=?");
                $stmt->execute([mb_substr($e->getMessage(), 0, 500), $sagaId, $stepNo]);
                $this->compensate($sagaId, $steps, $completed);
                AppLog::warning(__FILE__, $e);
                throw new RuntimeException('saga 失败并已补偿', 0, $e);
            }
        }
        $stmt = $this->pdo->prepare("UPDATE saga_instance SET status='completed' WHERE id=?");
        $stmt->execute([$sagaId]);
        return ['id' => $sagaId, 'status' => 'completed'];
    }

    /** @param array<int,array{name:string,action:callable,compensate?:callable}> $steps @param array<int,int> $completed */
    private function compensate(int $sagaId, array $steps, array $completed): void
    {
        $stmt = $this->pdo->prepare("UPDATE saga_instance SET status='compensating' WHERE id=?");
        $stmt->execute([$sagaId]);
        $compensated = 0;
        foreach (array_reverse($completed) as $i) {
            try {
                if (isset($steps[$i]['compensate'])) { ($steps[$i]['compensate'])(); }
                $stmt = $this->pdo->prepare("UPDATE saga_step SET status='compensated' WHERE saga_id=? AND step_no=?");
                $stmt->execute([$sagaId, $i + 1]);
                $compensated++;
            } catch (Throwable) {
                // 补偿失败保留 done 状态，交给人工/重试处理。
            }
        }
        $status = $compensated > 0 ? 'compensated' : 'failed';
        $stmt = $this->pdo->prepare('UPDATE saga_instance SET status=? WHERE id=?');
        $stmt->execute([$status, $sagaId]);
    }

    /** @return array<int,array<string,mixed>> */
    public function steps(string $sagaKey): array
    {
        $stmt = $this->pdo->prepare('SELECT s.step_no,s.step_name,s.status,s.error FROM saga_step s JOIN saga_instance i ON i.id=s.saga_id WHERE i.saga_key=? ORDER BY s.step_no');
        $stmt->execute([$sagaKey]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function status(string $sagaKey): ?string
    {
        $stmt = $this->pdo->prepare('SELECT status FROM saga_instance WHERE saga_key=?');
        $stmt->execute([$sagaKey]);
        $s = $stmt->fetchColumn();
        return $s !== false ? (string) $s : null;
    }
}

<?php
declare(strict_types=1);

/** Transactional outbox repository for reliable distributed events. */
final class OutboxRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function enqueue(string $eventKey, string $aggregateType, string $aggregateId, string $eventType, array $payload, int $delaySeconds = 0): int
    {
        if (trim($eventKey) === '' || trim($eventType) === '') { throw new InvalidArgumentException('outbox event_key/event_type 不能为空'); }
        $stmt = $this->pdo->prepare('SELECT id FROM integration_outbox WHERE event_key=?');
        $stmt->execute([$eventKey]);
        $id = $stmt->fetchColumn();
        if ($id !== false) { return (int) $id; }
        $available = date('Y-m-d H:i:s', time() + max(0, $delaySeconds));
        $stmt = $this->pdo->prepare("INSERT INTO integration_outbox (event_key,aggregate_type,aggregate_id,event_type,payload,status,attempts,available_at) VALUES (?,?,?,?,?,'pending',0,?)");
        $stmt->execute([$eventKey, $aggregateType, $aggregateId, $eventType, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $available]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function claim(int $limit = 10): array
    {
        $limit = max(1, min(100, $limit));
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE SKIP LOCKED' : '';
            $stmt = $this->pdo->prepare("SELECT * FROM integration_outbox WHERE status IN ('pending','failed') AND available_at<=? ORDER BY available_at,id LIMIT {$limit}{$lock}");
            $stmt->execute([date('Y-m-d H:i:s')]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $out = [];
            foreach ($rows as $row) {
                $up = $this->pdo->prepare("UPDATE integration_outbox SET status='processing', attempts=attempts+1 WHERE id=? AND status IN ('pending','failed')");
                $up->execute([(int) $row['id']]);
                if ($up->rowCount() === 1) {
                    $row['status'] = 'processing';
                    $row['attempts'] = (int) $row['attempts'] + 1;
                    $out[] = $row;
                }
            }
            $this->pdo->commit();
            return $out;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function markPublished(int $id): void
    {
        $stmt = $this->pdo->prepare("UPDATE integration_outbox SET status='published', published_at=CURRENT_TIMESTAMP, last_error=NULL WHERE id=?");
        $stmt->execute([$id]);
    }

    public function markFailed(int $id, string $error, int $retryDelaySeconds = 30): void
    {
        $available = date('Y-m-d H:i:s', time() + max(1, $retryDelaySeconds));
        $stmt = $this->pdo->prepare("UPDATE integration_outbox SET status='failed', last_error=?, available_at=? WHERE id=?");
        $stmt->execute([mb_substr($error, 0, 500), $available, $id]);
    }

    /** @return array<string,int> */
    public function statusCounts(): array
    {
        $out = ['pending' => 0, 'processing' => 0, 'published' => 0, 'failed' => 0];
        foreach ($this->pdo->query('SELECT status, COUNT(*) AS n FROM integration_outbox GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(string) $row['status']] = (int) $row['n'];
        }
        return $out;
    }
}

<?php
declare(strict_types=1);

/** Idempotent consumer inbox: at-least-once delivery, at-most-once side effect. */
final class IdempotentConsumer
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param callable():void $handler
     * @return bool true=executed; false=already processed / in progress
     */
    public function consume(string $consumerName, string $eventKey, callable $handler): bool
    {
        if (trim($consumerName) === '' || trim($eventKey) === '') { throw new InvalidArgumentException('consumer/event_key 不能为空'); }
        $stmt = $this->pdo->prepare('SELECT id,status FROM integration_inbox WHERE consumer_name=? AND event_key=?');
        $stmt->execute([$consumerName, $eventKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            if (in_array((string) $row['status'], ['processing', 'processed'], true)) { return false; }
            $id = (int) $row['id'];
            $stmt = $this->pdo->prepare("UPDATE integration_inbox SET status='processing', error=NULL WHERE id=?");
            $stmt->execute([$id]);
        } else {
            try {
                $stmt = $this->pdo->prepare("INSERT INTO integration_inbox (consumer_name,event_key,status) VALUES (?,?,'processing')");
                $stmt->execute([$consumerName, $eventKey]);
                $id = (int) $this->pdo->lastInsertId();
            } catch (PDOException $e) {
                if ((string) $e->getCode() === '23000') { return false; }
                throw $e;
            }
        }
        try {
            $handler();
            $stmt = $this->pdo->prepare("UPDATE integration_inbox SET status='processed', processed_at=CURRENT_TIMESTAMP, error=NULL WHERE id=?");
            $stmt->execute([$id]);
            return true;
        } catch (Throwable $e) {
            $stmt = $this->pdo->prepare("UPDATE integration_inbox SET status='failed', error=? WHERE id=?");
            $stmt->execute([mb_substr($e->getMessage(), 0, 500), $id]);
            throw $e;
        }
    }

    public function status(string $consumerName, string $eventKey): ?string
    {
        $stmt = $this->pdo->prepare('SELECT status FROM integration_inbox WHERE consumer_name=? AND event_key=?');
        $stmt->execute([$consumerName, $eventKey]);
        $s = $stmt->fetchColumn();
        return $s !== false ? (string) $s : null;
    }
}

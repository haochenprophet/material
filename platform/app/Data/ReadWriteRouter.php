<?php
declare(strict_types=1);

/** Read/write router: writes to primary, reads to replicas when configured. */
final class ReadWriteRouter
{
    /** @var array<int,PDO> */
    private array $replicas;
    private int $cursor = 0;

    /** @param array<int,PDO> $replicas */
    public function __construct(private readonly PDO $primary, array $replicas = [])
    {
        $this->replicas = array_values(array_filter($replicas, static fn ($p): bool => $p instanceof PDO));
    }

    public function primary(): PDO
    {
        return $this->primary;
    }

    public function read(): PDO
    {
        if ($this->replicas === []) { return $this->primary; }
        $pdo = $this->replicas[$this->cursor % count($this->replicas)];
        $this->cursor++;
        return $pdo;
    }

    public function isRead(string $sql): bool
    {
        return preg_match('/^\s*(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN)\b/i', $sql) === 1;
    }

    public function route(string $sql): PDO
    {
        return $this->isRead($sql) ? $this->read() : $this->primary;
    }

    /** @param array<int|string,mixed> $params @return array<int,array<string,mixed>> */
    public function fetchAll(string $sql, array $params = []): array
    {
        $stmt = $this->route($sql)->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function execute(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->primary->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function transaction(callable $fn): mixed
    {
        $this->primary->beginTransaction();
        try {
            $result = $fn($this->primary);
            $this->primary->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->primary->inTransaction()) { $this->primary->rollBack(); }
            throw $e;
        }
    }
}

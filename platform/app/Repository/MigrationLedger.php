<?php
declare(strict_types=1);

/** Migration ledger: checksummed, idempotent, ordered migrations with drift detection. */
final class MigrationLedger
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(120) PRIMARY KEY, checksum CHAR(64) NOT NULL, applied_at VARCHAR(40) NOT NULL)");
    }

    /** @param array<int,array{version:string,sql:string}> $migrations @return array{applied:array<int,string>,skipped:array<int,string>} */
    public function run(array $migrations): array
    {
        $applied = [];
        foreach ($migrations as $m) {
            $version = (string) ($m['version'] ?? ''); $sql = (string) ($m['sql'] ?? '');
            if ($version === '' || trim($sql) === '') { throw new InvalidArgumentException('迁移版本/SQL 非法'); }
            $checksum = hash('sha256', $sql);
            $stmt = $this->pdo->prepare('SELECT checksum FROM schema_migrations WHERE version=?');
            $stmt->execute([$version]);
            $existing = $stmt->fetchColumn();
            if ($existing !== false) {
                if (!hash_equals((string) $existing, $checksum)) { throw new RuntimeException('迁移校验和不一致: ' . $version); }
                continue;
            }
            $this->pdo->beginTransaction();
            try {
                $this->pdo->exec($sql);
                $ins = $this->pdo->prepare('INSERT INTO schema_migrations (version,checksum,applied_at) VALUES (?,?,?)');
                $ins->execute([$version, $checksum, date('c')]);
                $this->pdo->commit();
                $applied[] = $version;
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
                throw $e;
            }
        }
        return ['applied' => $applied, 'skipped' => array_values(array_diff(array_map(static fn(array $m): string => (string) $m['version'], $migrations), $applied))];
    }

    public function applied(): array
    {
        return $this->pdo->query('SELECT version,checksum,applied_at FROM schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

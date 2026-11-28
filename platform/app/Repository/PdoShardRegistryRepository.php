<?php
declare(strict_types=1);

/**
 * 分片注册仓储：sc_shard_map 的读写（注册/查询/状态迁移），MySQL/SQLite 双兼容。
 * 只改状态与配置，不删除行。
 */
final class PdoShardRegistryRepository
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /** @return int 分片行 ID（幂等：同 entity_type+shard_no 复用） */
    public function register(string $entityType, int $shardNo, string $dsnHint, string $status = 'planned'): int
    {
        $entityType = trim($entityType);
        if ($entityType === '' || $shardNo < 0) {
            throw new InvalidArgumentException('分片注册参数非法');
        }
        if (!in_array($status, ['planned', 'online', 'draining', 'offline'], true)) {
            throw new InvalidArgumentException('非法分片状态：' . $status);
        }
        $st = $this->pdo->prepare('SELECT id FROM sc_shard_map WHERE entity_type = ? AND shard_no = ? LIMIT 1');
        $st->execute([$entityType, $shardNo]);
        $id = $st->fetchColumn();
        if ($id !== false) {
            $up = $this->pdo->prepare('UPDATE sc_shard_map SET dsn_hint = ?, status = ? WHERE id = ?');
            $up->execute([$dsnHint, $status, (int) $id]);
            return (int) $id;
        }
        $span = intdiv(PHP_INT_MAX, 64);
        $ins = $this->pdo->prepare('INSERT INTO sc_shard_map (entity_type, shard_no, hash_min, hash_max, dsn_hint, status) VALUES (?,?,?,?,?,?)');
        $ins->execute([$entityType, $shardNo, $shardNo * $span, ($shardNo + 1) * $span - 1, $dsnHint, $status]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function of(string $entityType): array
    {
        $st = $this->pdo->prepare('SELECT * FROM sc_shard_map WHERE entity_type = ? ORDER BY shard_no');
        $st->execute([$entityType]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function setStatus(int $id, string $status): bool
    {
        if (!in_array($status, ['planned', 'online', 'draining', 'offline'], true)) {
            throw new InvalidArgumentException('非法分片状态：' . $status);
        }
        $st = $this->pdo->prepare('UPDATE sc_shard_map SET status = ?, updated_at = ? WHERE id = ?');
        $st->execute([$status, date('Y-m-d H:i:s'), $id]);
        if ($st->rowCount() > 0) {
            return true;
        }
        $cur = $this->pdo->prepare('SELECT status FROM sc_shard_map WHERE id=? LIMIT 1');
        $cur->execute([$id]);
        $current = $cur->fetchColumn();
        if ($current === false) { throw new RuntimeException('分片不存在'); }
        return (string) $current === $status;
    }

    /** @return array{online:int,planned:int,offline:int,total:int} */
    public function summary(): array
    {
        $out = ['online' => 0, 'planned' => 0, 'offline' => 0, 'total' => 0];
        foreach ($this->pdo->query('SELECT status, COUNT(*) AS c FROM sc_shard_map GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out[(string) $r['status']] = (int) $r['c'];
            $out['total'] += (int) $r['c'];
        }
        return $out;
    }

    public static function rules(): array
    {
        return [
            '分片注册幂等（entity_type+shard_no 唯一）',
            '状态迁移 planned→online→draining→offline，不删除行',
            'dsn_hint 只存提示，不存凭据',
            '容量/水位变更必须先改状态再迁移流量',
        ];
    }
}

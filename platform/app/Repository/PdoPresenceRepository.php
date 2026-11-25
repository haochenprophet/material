<?php
declare(strict_types=1);

/** Online presence registry with heartbeat TTL. */
final class PdoPresenceRepository
{
    public function __construct(private readonly PDO $pdo, private readonly int $ttlSeconds = 90)
    {
        if ($ttlSeconds < 10) { throw new InvalidArgumentException('TTL 过短'); }
    }

    public function heartbeat(int $userId, string $role = 'buyer', string $status = 'online'): void
    {
        if ($userId < 1 || trim($role) === '') { throw new InvalidArgumentException('用户/角色非法'); }
        if (!in_array($status, ['online', 'away', 'offline'], true)) { throw new InvalidArgumentException('状态非法'); }
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare('SELECT id FROM sc_user_presence WHERE user_id=?');
        $stmt->execute([$userId]);
        if ($stmt->fetchColumn() === false) {
            $stmt = $this->pdo->prepare('INSERT INTO sc_user_presence (user_id,role,status,last_seen_at) VALUES (?,?,?,?)');
            $stmt->execute([$userId, $role, $status, $now]);
        } else {
            $stmt = $this->pdo->prepare('UPDATE sc_user_presence SET role=?,status=?,last_seen_at=? WHERE user_id=?');
            $stmt->execute([$role, $status, $now, $userId]);
        }
    }

    public function isOnline(int $userId): bool
    {
        $stmt = $this->pdo->prepare("SELECT status,last_seen_at FROM sc_user_presence WHERE user_id=?");
        $stmt->execute([$userId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r) || $r['status'] === 'offline') { return false; }
        return strtotime((string) $r['last_seen_at']) >= time() - $this->ttlSeconds;
    }

    /** @return array<string,int> */
    public function onlineCounts(): array
    {
        $out = [];
        $cut = date('Y-m-d H:i:s', time() - $this->ttlSeconds);
        $stmt = $this->pdo->prepare('SELECT role,COUNT(*) n FROM sc_user_presence WHERE status<>\'offline\' AND last_seen_at>=? GROUP BY role');
        $stmt->execute([$cut]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) { $out[(string) $r['role']] = (int) $r['n']; }
        return $out;
    }

    public function onlineTotal(): int
    {
        return array_sum($this->onlineCounts());
    }

    /** @return array<int,array<string,mixed>> */
    public function onlineUsers(string $role = '', int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $sql = "SELECT user_id,role,status,last_seen_at FROM sc_user_presence WHERE status<>'offline' AND last_seen_at>=?";
        $args = [date('Y-m-d H:i:s', time() - $this->ttlSeconds)];
        if ($role !== '') { $sql .= ' AND role=?'; $args[] = $role; }
        $sql .= ' ORDER BY last_seen_at DESC LIMIT ' . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function markOffline(int $userId): void
    {
        $stmt = $this->pdo->prepare("UPDATE sc_user_presence SET status='offline' WHERE user_id=?");
        $stmt->execute([$userId]);
    }
}

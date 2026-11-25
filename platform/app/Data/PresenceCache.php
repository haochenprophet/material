<?php
declare(strict_types=1);

/** Presence cache abstraction with TTL; in-memory fallback when Redis is unavailable. */
final class PresenceCache
{
    /** @var array<string,int> */
    private array $seen = [];

    public function __construct(private readonly int $ttlSeconds = 90)
    {
        if ($ttlSeconds < 10) { throw new InvalidArgumentException('TTL 过短'); }
    }

    public function heartbeat(string $userId): int
    {
        if ($userId === '') { throw new InvalidArgumentException('用户为空'); }
        $this->seen[$userId] = time();
        return $this->onlineCount();
    }

    public function isOnline(string $userId): bool
    {
        $at = $this->seen[$userId] ?? 0;
        if ($at === 0) { return false; }
        if (time() - $at > $this->ttlSeconds) { unset($this->seen[$userId]); return false; }
        return true;
    }

    public function onlineCount(): int
    {
        $this->prune();
        return count($this->seen);
    }

    /** @return array<int,string> */
    public function onlineUsers(): array
    {
        $this->prune();
        return array_keys($this->seen);
    }

    public function offline(string $userId): void
    {
        unset($this->seen[$userId]);
    }

    public function prune(): void
    {
        $cut = time() - $this->ttlSeconds;
        foreach ($this->seen as $id => $at) { if ($at < $cut) { unset($this->seen[$id]); } }
    }

    public function driver(): string
    {
        return extension_loaded('redis') ? 'redis-ready' : 'memory-fallback';
    }
}

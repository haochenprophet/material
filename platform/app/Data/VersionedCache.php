<?php
declare(strict_types=1);

/** Local versioned cache with explicit invalidation (Redis-compatible semantics). */
final class VersionedCache
{
    private string $dir;
    private Closure $clock;

    public function __construct(string $dir, ?callable $clock = null)
    {
        $this->dir = rtrim($dir, '/\\');
        if (!is_dir($this->dir) && !SafeIo::mkdir($this->dir) && !is_dir($this->dir)) {
            throw new RuntimeException('cache dir 不可创建');
        }
        $this->clock = $clock !== null ? Closure::fromCallable($clock) : static fn(): int => time();
    }

    public function remember(string $key, callable $loader, int $ttl = 60): mixed
    {
        if ($ttl < 1) { throw new InvalidArgumentException('TTL 必须大于 0'); }
        $version = $this->version($key);
        $path = $this->path($key);
        if (is_file($path)) {
            $raw = SafeIo::read($path);
            $data = $raw !== null ? json_decode($raw, true) : null;
            if (is_array($data) && ($data['version'] ?? '') === $version && (int) ($data['expires'] ?? 0) > ($this->clock)()) {
                return $data['value'] ?? null;
            }
        }
        $value = $loader();
        $this->write($path, ['version' => $version, 'expires' => ($this->clock)() + $ttl, 'value' => $value]);
        return $value;
    }

    public function invalidate(string $key): void
    {
        $this->write($this->versionPath($key), ['token' => bin2hex(random_bytes(8)), 'updated' => ($this->clock)()]);
    }

    public function version(string $key): string
    {
        $path = $this->versionPath($key);
        if (!is_file($path)) {
            $this->write($path, ['token' => bin2hex(random_bytes(8)), 'updated' => ($this->clock)()]);
        }
        $data = json_decode((string) SafeIo::read($path), true);
        return is_array($data) ? (string) ($data['token'] ?? '') : '';
    }

    public function forget(string $key): void
    {
        $path = $this->path($key);
        if (is_file($path)) { SafeIo::unlink($path); }
    }

    private function path(string $key): string
    {
        return $this->dir . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    }

    private function versionPath(string $key): string
    {
        return $this->dir . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.version';
    }

    private function write(string $path, array $data): void
    {
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (!SafeIo::write($tmp, (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX)) {
            throw new RuntimeException('cache 写入失败');
        }
        if (!rename($tmp, $path)) { SafeIo::unlink($tmp); throw new RuntimeException('cache 原子替换失败'); }
    }
}

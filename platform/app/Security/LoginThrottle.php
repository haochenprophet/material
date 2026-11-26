<?php
declare(strict_types=1);

/**
 * 文件型登录失败限流：5 次 / 5 分钟，按 account+IP 隔离。
 * 只读/写 storage/cache/login，不使用数据库；缓存故障时放行，避免锁死登录。
 */
final class LoginThrottle
{
    private const MAX_FAILURES = 5;
    private const WINDOW_SECONDS = 300;

    public function __construct(private readonly string $dir)
    {
    }

    public function blocked(string $key): bool
    {
        $state = $this->read($key);
        if ($state === null) {
            return false;
        }
        if (time() - (int) ($state['first_at'] ?? 0) >= self::WINDOW_SECONDS) {
            return false;
        }
        return (int) ($state['failures'] ?? 0) >= self::MAX_FAILURES;
    }

    public function fail(string $key): void
    {
        SafeIo::mkdir($this->dir);
        $path = $this->path($key);
        $lockPath = $path . '.lock';
        $handle = fopen($lockPath, 'c');
        if (is_resource($handle)) {
            flock($handle, LOCK_EX);
        }
        try {
            $state = $this->read($key);
            $now = time();
            if ($state === null || $now - (int) ($state['first_at'] ?? 0) >= self::WINDOW_SECONDS) {
                $state = ['first_at' => $now, 'failures' => 0];
            }
            $state['failures'] = (int) ($state['failures'] ?? 0) + 1;
            $state['last_at'] = $now;
            SafeIo::write($path, json_encode($state, JSON_UNESCAPED_UNICODE) . PHP_EOL, LOCK_EX);
        } finally {
            if (is_resource($handle)) {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        }
    }

    public function clear(string $key): void
    {
        SafeIo::unlink($this->path($key));
    }

    public static function rules(): array
    {
        return [
            '5 次失败 / 300 秒窗口，按 account+IP 隔离',
            '文件缓存故障时放行，避免把全部登录锁死',
        ];
    }

    /** @return array{first_at:int,failures:int,last_at?:int}|null */
    private function read(string $key): ?array
    {
        $raw = SafeIo::read($this->path($key));
        if ($raw === null || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    private function path(string $key): string
    {
        return rtrim($this->dir, '/\\') . '/' . hash('sha256', $key) . '.json';
    }
}

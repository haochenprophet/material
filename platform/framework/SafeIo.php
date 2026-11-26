<?php
declare(strict_types=1);

/** 显式 I/O 包装：避免用 @ 静默吞掉缓存/归档故障，失败时写 AppLog。 */
final class SafeIo
{
    public static function read(string $path): ?string
    {
        if (!is_file($path) || !is_readable($path)) { return null; }
        $raw = file_get_contents($path);
        if ($raw === false) { AppLog::warning($path, new RuntimeException('read failed')); return null; }
        return $raw;
    }

    public static function write(string $path, string $data, int $flags = 0): bool
    {
        $ok = file_put_contents($path, $data, $flags);
        if ($ok === false) { AppLog::warning($path, new RuntimeException('write failed')); }
        return $ok !== false;
    }

    public static function append(string $path, string $data): bool
    {
        return self::write($path, $data, FILE_APPEND | LOCK_EX);
    }

    public static function mkdir(string $dir, int $mode = 0775): bool
    {
        if (is_dir($dir)) { return true; }
        $ok = mkdir($dir, $mode, true);
        if (!$ok && !is_dir($dir)) { AppLog::warning($dir, new RuntimeException('mkdir failed')); return false; }
        return true;
    }

    public static function unlink(string $path): bool
    {
        if (!is_file($path)) { return true; }
        $ok = unlink($path);
        if (!$ok) { AppLog::warning($path, new RuntimeException('unlink failed')); }
        return $ok;
    }

    public static function size(string $path): int
    {
        if (!is_file($path)) { return 0; }
        $size = filesize($path);
        return $size === false ? 0 : $size;
    }
}

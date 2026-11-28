<?php
declare(strict_types=1);

/** 最小结构化应用日志：不依赖外部包，失败时静默降级。 */
final class AppLog
{
    public static function warning(string $context, Throwable $e): void
    {
        self::write('WARN', $context, $e);
    }

    public static function error(string $context, Throwable $e): void
    {
        self::write('ERROR', $context, $e);
    }

    /**
     * 结构化审计事件（文件上传/分享/回收站等）。
     * 只追加日志，不写数据库；敏感信息由调用方自行脱敏。
     *
     * @param array<string,mixed> $data
     */
    public static function info(string $event, array $data = []): void
    {
        $dir = defined('STORAGE_PATH') ? STORAGE_PATH . '/logs' : sys_get_temp_dir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }
        $line = json_encode([
            'at' => date('c'),
            'level' => 'INFO',
            'event' => $event,
            'request_id' => defined('APP_REQUEST_ID') ? APP_REQUEST_ID : null,
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($line)) {
            @file_put_contents($dir . '/app.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        }
    }

    private static function write(string $level, string $context, Throwable $e): void
    {
        $dir = defined('STORAGE_PATH') ? STORAGE_PATH . '/logs' : sys_get_temp_dir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }
        $line = json_encode([
            'at' => date('c'),
            'level' => $level,
            'context' => $context,
            'request_id' => defined('APP_REQUEST_ID') ? APP_REQUEST_ID : null,
            'exception' => get_class($e),
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($line)) {
            @file_put_contents($dir . '/app.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        }
    }
}

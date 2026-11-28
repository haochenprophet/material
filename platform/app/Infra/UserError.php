<?php
declare(strict_types=1);

/**
 * 用户可见错误文案：业务异常原样展示，底层 PDO/存储异常生产环境隐藏细节。
 */
final class UserError
{
    /** @param string $fallback 生产环境 PDO 异常时展示的业务提示 */
    public static function message(Throwable $e, string $fallback = '操作失败'): string
    {
        if ($e instanceof PDOException) {
            AppLog::warning(__FILE__, $e);
            return APP_DEBUG ? $e->getMessage() : $fallback;
        }
        return $e->getMessage();
    }
}

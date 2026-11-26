<?php
declare(strict_types=1);

/** 写操作后失效搜索首屏缓存；缓存不存在时直接 no-op。 */
final class SearchCacheInvalidator
{
    public static function search(?string $dir = null): void
    {
        $dir = $dir !== null && $dir !== '' ? $dir : (defined('STORAGE_PATH') ? STORAGE_PATH . '/cache/search' : '');
        if ($dir === '' || !is_dir($dir)) {
            return;
        }
        try {
            (new FileSearchCache($dir))->invalidate('s:search:');
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
        }
    }

    public static function rules(): array
    {
        return [
            '写 listing/material 成功后按 s:search: 前缀失效',
            '缓存目录不存在时 no-op，不阻塞业务写入',
        ];
    }
}

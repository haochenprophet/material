<?php
declare(strict_types=1);
/** 搜索缓存清理：默认 dry-run；--execute 需 ALLOW_SEARCH_CACHE_PRUNE=1。仅删缓存文件。 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$execute = in_array('--execute', $argv, true);
$dir = defined('STORAGE_PATH') ? STORAGE_PATH . '/cache/search' : sys_get_temp_dir() . '/search-cache';
$cache = new FileSearchCache($dir);
$dry = $cache->pruneExpired(200, false);
if (!$execute) {
    echo json_encode(['ok' => true, 'mode' => 'dry-run', 'dir' => $dir] + $dry, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit(0);
}
if (getenv('ALLOW_SEARCH_CACHE_PRUNE') !== '1') {
    fwrite(STDERR, '拒绝执行：需显式设置 ALLOW_SEARCH_CACHE_PRUNE=1' . PHP_EOL);
    exit(2);
}
$result = $cache->pruneExpired(200, true);
$result['dry_run'] = $dry;
echo json_encode(['ok' => true, 'mode' => 'execute', 'dir' => $dir] + $result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit(0);

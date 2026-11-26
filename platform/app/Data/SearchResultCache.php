<?php
declare(strict_types=1);

/**
 * 搜索首屏结果缓存（文件实现，可由调用方替换为 Redis）。
 * 只缓存成功结果；缓存故障绝不影响搜索主流程。
 */
final class SearchResultCache
{
    private FileSearchCache $cache;
    private string $dir;

    public function __construct(string $dir)
    {
        $this->dir = $dir;
        $this->cache = new FileSearchCache($dir);
    }

    /**
     * @param array{q:string,filters?:array<string,string>,surface?:string,role?:string} $query
     * @param callable():array<string,mixed> $loader
     * @return array<string,mixed>
     */
    public function remember(array $query, callable $loader): array
    {
        $key = SearchCachePolicy::key($query);
        try {
            $hit = $this->cache->get($key);
            if (is_array($hit) && is_array($hit['value'] ?? null)) {
                return (array) $hit['value'];
            }
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
        }
        $lock = $this->lock($key);
        if ($lock !== null) {
            try {
                // 双重检查：等锁期间其他请求可能已经回填缓存。
                try {
                    $hit = $this->cache->get($key);
                    if (is_array($hit) && is_array($hit['value'] ?? null)) {
                        return (array) $hit['value'];
                    }
                } catch (Throwable $e) {
                    AppLog::warning(__FILE__, $e);
                }
                $result = $loader();
                $this->store($key, $query, $result);
                return $result;
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
        $result = $loader();
        $this->store($key, $query, $result);
        return $result;
    }

    /** @param array<string,mixed> $result */
    private function store(string $key, array $query, array $result): void
    {
        try {
            $ttl = SearchCachePolicy::ttlFor([
                'results' => count((array) ($result['items'] ?? [])),
                'mode' => (string) ($result['mode'] ?? 'normal'),
            ]);
            if ($ttl['cacheable']) {
                $this->cache->set($key, $result, $ttl['ttl'], [
                    'surface' => (string) ($query['surface'] ?? 'search'),
                    'role' => (string) ($query['role'] ?? 'public'),
                ]);
            }
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
        }
    }

    /** @return resource|null */
    private function lock(string $key)
    {
        try {
            $dir = rtrim($this->dir, '/\\') . '/locks';
            SafeIo::mkdir($dir);
            $handle = fopen($dir . '/' . hash('sha256', $key) . '.lock', 'c');
            if (!is_resource($handle)) {
                return null;
            }
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                fclose($handle);
                return null;
            }
            return $handle;
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return null;
        }
    }

    public static function rules(): array
    {
        return [
            '只缓存成功搜索首屏，筛选/分页变化用独立 key',
            '空结果负缓存 30s，普通 60s，缓存失败不影响搜索',
            '写物料/企业后由 SearchCachePolicy surface 前缀失效',
        ];
    }
}

<?php
declare(strict_types=1);

/**
 * 搜索缓存策略：key 规范化、TTL 分级、空结果负缓存、失效标记。
 * 只做策略与 key 生成，读写缓存由调用方（Redis/文件）执行。
 */
final class SearchCachePolicy
{
    public const TTL_NORMAL = 60;
    public const TTL_HOT = 10;
    public const TTL_EMPTY = 30;
    public const TTL_FALLBACK = 5;

    /**
     * @param array{q:string,filters?:array<string,string>,surface?:string,role?:string} $query
     */
    public static function key(array $query): string
    {
        $q = mb_strtolower(trim((string) ($query['q'] ?? '')));
        $filters = (array) ($query['filters'] ?? []);
        ksort($filters);
        $surface = (string) ($query['surface'] ?? 'search');
        $role = (string) ($query['role'] ?? 'public');
        $raw = $surface . '|' . $role . '|' . $q . '|' . json_encode($filters, JSON_UNESCAPED_UNICODE);
        return 's:' . substr(hash('sha256', $raw), 0, 32);
    }

    /**
     * @param array{results:int,mode?:string,hot?:bool} $outcome
     * @return array{ttl:int,negative:bool,cacheable:bool}
     */
    public static function ttlFor(array $outcome): array
    {
        $mode = (string) ($outcome['mode'] ?? 'normal');
        $results = (int) ($outcome['results'] ?? 0);
        if ($mode === 'filters_only') {
            return ['ttl' => 0, 'negative' => false, 'cacheable' => false];
        }
        if ($mode === 'db_fallback') {
            return ['ttl' => self::TTL_FALLBACK, 'negative' => false, 'cacheable' => true];
        }
        if ($results === 0) {
            return ['ttl' => self::TTL_EMPTY, 'negative' => true, 'cacheable' => true];
        }
        $hot = (bool) ($outcome['hot'] ?? false);
        return ['ttl' => $hot ? self::TTL_HOT : self::TTL_NORMAL, 'negative' => false, 'cacheable' => true];
    }

    /** 失效：写物料/企业后按 surface 批量失效（返回需删除的 key 前缀） */
    public static function invalidationPrefixes(string $surface = 'search'): array
    {
        return ['s:' . $surface . ':'];
    }

    public static function rules(): array
    {
        return [
            'key = surface|role|query|filters 规范化后 sha256 前 32 位',
            '空结果负缓存 30s，避免缓存穿透',
            '热词 10s，普通 60s，降级 5s，filters_only 不缓存',
            '写操作后按 surface 前缀失效，不整库清空',
        ];
    }
}

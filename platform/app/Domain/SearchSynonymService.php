<?php
declare(strict_types=1);

/** 全站搜索轻量同义词：命中零结果时扩展召回；只用于检索，不改写展示关键词。 */
final class SearchSynonymService
{
    /** @var array<string,array<int,string>>|null */
    private static ?array $map = null;

    /** @return array<string,array<int,string>> */
    private static function map(): array
    {
        if (self::$map !== null) { return self::$map; }
        $file = PLATFORM_PATH . '/config/search-synonyms.php';
        if (is_file($file)) {
            $loaded = require $file;
            if (is_array($loaded)) {
                $map = [];
                foreach ($loaded as $term => $synonyms) {
                    if (is_string($term) && $term !== '' && is_array($synonyms)) {
                        $map[$term] = array_values(array_filter(array_map('strval', $synonyms), static fn (string $word): bool => $word !== ''));
                    }
                }
                if ($map !== []) { return self::$map = $map; }
            }
        }
        return self::$map = ['连接器' => ['connector'], 'connector' => ['连接器']];
    }

    /** @return array<int,string> */
    public static function variants(string $query): array
    {
        $query = trim($query);
        if ($query === '') { return []; }
        $out = [];
        $lower = mb_strtolower($query);
        foreach (self::map() as $term => $synonyms) {
            if ($lower === mb_strtolower($term)) { foreach ($synonyms as $synonym) { $out[] = $synonym; } }
        }
        // 复合查询：逐词替换/追加同义词。
        $parts = preg_split('/\s+/u', $query) ?: [];
        if (count($parts) > 1) {
            foreach ($parts as $part) {
                $key = mb_strtolower($part);
                foreach (self::map() as $term => $synonyms) {
                    if ($key === mb_strtolower($term)) { foreach ($synonyms as $synonym) { $out[] = $synonym; } }
                }
            }
        }
        return array_values(array_unique(array_filter($out, static fn (string $word): bool => $word !== '')));
    }
}

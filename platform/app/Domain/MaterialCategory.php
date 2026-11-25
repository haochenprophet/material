<?php
declare(strict_types=1);

/**
 * 品类配置读取。配置来源：config/category-pages.php。
 */
final class MaterialCategory
{
    /** @var array<string, array<string, mixed>>|null */
    private static ?array $cache = null;

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        if (self::$cache === null) {
            $data = require PLATFORM_PATH . '/config/category-pages.php';
            self::$cache = is_array($data) ? $data : [];
        }
        return self::$cache;
    }

    public static function find(string $key): ?array
    {
        $all = self::all();
        return $all[$key] ?? null;
    }

    public static function defaultKey(): string
    {
        $all = self::all();
        return (string) (array_key_first($all) ?? 'resistor');
    }

    /** @return array<int, string> */
    public static function slugs(): array
    {
        return array_keys(self::all());
    }

    /** @return array<int, array<string, mixed>> */
    public static function search(string $query, int $limit = 6): array
    {
        $q = mb_strtolower(trim($query));
        if ($q === '') {
            return [];
        }
        $hits = [];
        foreach (self::all() as $key => $c) {
            $hay = mb_strtolower($c['name'] . ' ' . $c['en'] . ' ' . $c['lcsc'] . ' ' . $c['legacy_type'] . ' ' . implode(' ', $c['subs']));
            if (mb_strpos($hay, $q) === false) {
                continue;
            }
            $score = mb_strtolower($c['name']) === $q ? 0 : (mb_strpos(mb_strtolower($c['name']), $q) !== false ? 1 : 2);
            $hits[] = ['key' => $key, 'score' => $score, 'meta' => $c];
        }
        usort($hits, static fn (array $a, array $b): int => $a['score'] <=> $b['score']);
        return array_slice($hits, 0, max(1, min(10, $limit)));
    }

    /** @param array<string, mixed> $meta */
    public static function subName(array $meta, ?string $subKey): string
    {
        if ($subKey === null || $subKey === '') {
            return '全部';
        }
        return (string) (($meta['subs'][$subKey] ?? $subKey));
    }
}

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
            $data = self::base();
            $settings = self::settings();
            foreach ($data as $key => &$row) {
                $row['enabled'] = $settings[$key]['enabled'] ?? true;
                $row['sort'] = $settings[$key]['sort'] ?? 0;
            }
            unset($row);
            $data = array_filter($data, static fn (array $row): bool => $row['enabled'] === true);
            uasort($data, static fn (array $a, array $b): int => [$a['sort'], $a['name']] <=> [$b['sort'], $b['name']]);
            self::$cache = $data;
        }
        return self::$cache;
    }

    /** @return array<string, array<string, mixed>> */
    public static function base(): array
    {
        $data = require PLATFORM_PATH . '/config/category-pages.php';
        return is_array($data) ? $data : [];
    }

    /** @return array<string, array{enabled:bool,sort:int}> */
    public static function settings(): array
    {
        $out = [];
        $i = 0;
        foreach (self::base() as $key => $row) {
            $out[$key] = ['enabled' => true, 'sort' => ++$i];
        }
        $file = PLATFORM_PATH . '/storage/category-settings.json';
        if (is_file($file)) {
            $saved = json_decode((string) file_get_contents($file), true);
            if (is_array($saved)) {
                foreach ($out as $key => $default) {
                    if (isset($saved[$key]) && is_array($saved[$key])) {
                        $out[$key]['enabled'] = (bool) ($saved[$key]['enabled'] ?? true);
                        $out[$key]['sort'] = max(0, (int) ($saved[$key]['sort'] ?? $default['sort']));
                    }
                }
            }
        }
        return $out;
    }

    /** @param array<int, string> $enabledKeys @param array<string, int|string> $sorts */
    public static function saveSettings(array $enabledKeys, array $sorts = []): void
    {
        $base = self::base();
        $settings = [];
        $sort = 1;
        foreach ($base as $key => $row) {
            $settings[$key] = [
                'enabled' => in_array($key, $enabledKeys, true),
                'sort' => isset($sorts[$key]) ? max(0, (int) $sorts[$key]) : $sort,
            ];
            $sort++;
        }
        if (!array_filter($settings, static fn (array $s): bool => $s['enabled'])) {
            throw new InvalidArgumentException('至少保留一个启用品类');
        }
        $dir = PLATFORM_PATH . '/storage';
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new RuntimeException('无法创建 storage');
        }
        $json = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        if (file_put_contents($dir . '/category-settings.json', $json) === false) {
            throw new RuntimeException('无法写入品类设置');
        }
        self::$cache = null;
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

    public static function resetCache(): void
    {
        self::$cache = null;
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

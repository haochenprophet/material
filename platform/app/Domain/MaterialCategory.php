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

    /**
     * 品类视觉标识：24 类各自唯一的图标 / 颜色 / 代码。
     *
     * 目的：避免用户在中枢宫格与「按规格找料」卡片之间点错——
     * 同一品类在任何页面都用同一套图标+颜色+代码，且 24 类两两不同。
     *
     * @return array{icon:string,color:string,soft:string,code:string}
     */
    public static function visual(string $key): array
    {
        $table = self::visualTable();
        if (isset($table[$key])) {
            return $table[$key];
        }
        $meta = self::find($key);
        $icon = (string) ($meta['icon'] ?? 'box');
        if (!CuiIcon::exists($icon)) {
            $icon = 'box';
        }
        return [
            'icon' => $icon,
            'color' => (string) ($meta['color'] ?? '#0071e3'),
            'soft' => (string) ($meta['soft'] ?? '#eff6ff'),
            'code' => mb_strtoupper(mb_substr((string) ($meta['name'] ?? $key), 0, 2)),
        ];
    }

    /** @return array<string, array{icon:string,color:string,soft:string,code:string}> */
    public static function visualTable(): array
    {
        return [
            'resistor' => ['icon' => 'resistor', 'color' => '#e4572e', 'soft' => '#fff2ec', 'code' => 'R'],
            'capacitor' => ['icon' => 'capacitor', 'color' => '#d97706', 'soft' => '#fff8e7', 'code' => 'C'],
            'inductor' => ['icon' => 'inductor', 'color' => '#7c3aed', 'soft' => '#f5f0ff', 'code' => 'L'],
            'connector' => ['icon' => 'connector', 'color' => '#2563eb', 'soft' => '#edf4ff', 'code' => 'CN'],
            'discrete' => ['icon' => 'discrete', 'color' => '#dc2626', 'soft' => '#fff1f1', 'code' => 'D'],
            'ic' => ['icon' => 'chip', 'color' => '#0891b2', 'soft' => '#ecfeff', 'code' => 'IC'],
            'cpu' => ['icon' => 'cpu', 'color' => '#4f46e5', 'soft' => '#eef0ff', 'code' => 'CPU'],
            'chipset' => ['icon' => 'power', 'color' => '#0d9488', 'soft' => '#e8faf6', 'code' => 'PM'],
            'memory' => ['icon' => 'memory', 'color' => '#059669', 'soft' => '#e9fbf2', 'code' => 'MEM'],
            'programmable' => ['icon' => 'programmable', 'color' => '#c026d3', 'soft' => '#fdf0ff', 'code' => 'PGM'],
            'communication' => ['icon' => 'wireless', 'color' => '#0284c7', 'soft' => '#edf8ff', 'code' => 'COM'],
            'system' => ['icon' => 'motor', 'color' => '#475569', 'soft' => '#f1f5f9', 'code' => 'SYS'],
            'mechanical' => ['icon' => 'mechanical', 'color' => '#78716c', 'soft' => '#f5f5f4', 'code' => 'MEC'],
            'optoelectronics' => ['icon' => 'opto', 'color' => '#db2777', 'soft' => '#fdf2f8', 'code' => 'OPT'],
            'mobile-parts' => ['icon' => 'phone', 'color' => '#0369a1', 'soft' => '#eff8ff', 'code' => 'MOB'],
            'automotive' => ['icon' => 'car', 'color' => '#9f1239', 'soft' => '#fff1f2', 'code' => 'AUTO'],
            'robotics' => ['icon' => 'robot', 'color' => '#6d28d9', 'soft' => '#f5f3ff', 'code' => 'ROB'],
            'home-appliances' => ['icon' => 'appliance', 'color' => '#0f766e', 'soft' => '#f0fdfa', 'code' => 'HA'],
            'iot' => ['icon' => 'iot', 'color' => '#155e75', 'soft' => '#f0f9ff', 'code' => 'IOT'],
            'power-battery' => ['icon' => 'battery', 'color' => '#a16207', 'soft' => '#fefce8', 'code' => 'PWR'],
            'sensors' => ['icon' => 'sensor', 'color' => '#c2410c', 'soft' => '#fff7ed', 'code' => 'SNS'],
            'display-touch' => ['icon' => 'display', 'color' => '#1d4ed8', 'soft' => '#eff6ff', 'code' => 'LCD'],
            'rf-antenna' => ['icon' => 'antenna', 'color' => '#5b21b6', 'soft' => '#f5f3ff', 'code' => 'ANT'],
            'cable-wire' => ['icon' => 'cable', 'color' => '#854d0e', 'soft' => '#fffbeb', 'code' => 'CBL'],
        ];
    }
}

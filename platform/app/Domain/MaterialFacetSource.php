<?php
declare(strict_types=1);

/**
 * 规格分面的数据源：优先读库，未配置库时退回到旧库样本 fixture。
 *
 * 只读。DB 路径按 category_key 取有限行（上限 MaterialFacetIndex::MAX_ROWS），
 * 在 PHP 侧做规格解析与分档，避免把 JSON 规格计算下推到 SQL。
 */
final class MaterialFacetSource
{
    /** @var array<string,array<int,array<string,mixed>>>|null fixture 缓存 */
    private static ?array $fixture = null;

    /**
     * @param array{sub?:string,merchant?:string,min_price?:float,max_price?:float,lead?:int} $prefilter
     * @return array<int,array<string,mixed>>
     */
    public static function rows(string $categoryKey, array $prefilter = []): array
    {
        if (Database::configured()) {
            try {
                return (new PdoMaterialFacetRepository(Database::pdo()))->rows($categoryKey, $prefilter, MaterialFacetIndex::MAX_ROWS);
            } catch (Throwable) {
                // 读库失败不阻断浏览：退回样本
            }
        }
        return self::fixtureRows($categoryKey, $prefilter);
    }

    /** 只读旧库样本（确定性），供模拟/离线评估使用，不触碰数据库 */
    public static function samples(string $categoryKey, array $prefilter = []): array
    {
        return self::fixtureRows($categoryKey, $prefilter);
    }

    /** 数据来源标签，供页面如实标注 */
    public static function sourceLabel(): string
    {
        return Database::configured() ? '在售报价' : '旧库样本';
    }

    /**
     * 首页“按规格找料”：每类取样本中最高频的 1–2 个规格值。
     * @return array<int,array{slug:string,chips:array<int,array{label:string,href:string}>}>
     */
    public static function highlights(string $categoryKey, int $maxChips = 3, bool $preferDb = true): array
    {
        $rows = $preferDb ? self::rows($categoryKey) : self::fixtureRows($categoryKey);
        if ($rows === []) {
            return [];
        }
        $meta = MaterialCategory::find($categoryKey);
        $subs = is_array($meta['subs'] ?? null) ? $meta['subs'] : [];
        $index = MaterialFacetIndex::build($rows, $categoryKey, [], 'engineer', $subs);
        $candidates = [];
        foreach ($index['groups'] as $group) {
            if ((string) $group['key'] === 'subcategory') {
                continue; // 子类已有独立 chips，避免重复
            }
            if ((string) $group['group'] !== 'spec') {
                continue;
            }
            foreach ($group['options'] as $opt) {
                if ((int) $opt['count'] <= 0) {
                    continue;
                }
                $candidates[] = [
                    'label' => (string) $group['label'] . ' ' . (string) $opt['label'],
                    'count' => (int) $opt['count'],
                    'key' => (string) $group['key'],
                    'id' => (string) $opt['id'],
                ];
            }
        }
        usort($candidates, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
        $chips = [];
        $usedGroup = [];
        foreach ($candidates as $c) {
            if (count($chips) >= $maxChips) {
                break;
            }
            if (isset($usedGroup[$c['key']])) {
                continue;
            }
            $usedGroup[$c['key']] = true;
            $sel = MaterialFacetIndex::toggled([], $c['key'], $c['id']);
            $chips[] = [
                'label' => $c['label'],
                'href' => '/category/' . rawurlencode($categoryKey) . self::query($sel),
                'count' => $c['count'],
            ];
        }
        return $chips;
    }

    /** @param array<string,array<int,string>> $selected */
    public static function query(array $selected, array $extra = []): string
    {
        $q = [];
        foreach ($selected as $key => $ids) {
            if ($ids !== []) {
                $q['f'][$key] = array_values($ids);
            }
        }
        foreach ($extra as $k => $v) {
            if ($v !== '' && $v !== null && $v !== 0 && $v !== '0') {
                $q[$k] = $v;
            }
        }
        return $q === [] ? '' : '?' . http_build_query($q);
    }

    /**
     * @param array{sub?:string,merchant?:string,min_price?:float,max_price?:float,lead?:int} $prefilter
     * @return array<int,array<string,mixed>>
     */
    private static function fixtureRows(string $categoryKey, array $prefilter = []): array
    {
        if (self::$fixture === null) {
            $file = PLATFORM_PATH . '/database/fixtures/category-samples.json';
            $json = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            self::$fixture = is_array($json['categories'] ?? null) ? $json['categories'] : [];
        }
        $cat = self::$fixture[$categoryKey] ?? null;
        if (!is_array($cat)) {
            return [];
        }
        $sub = (string) ($prefilter['sub'] ?? '');
        $rows = [];
        foreach ((array) ($cat['samples'] ?? []) as $i => $s) {
            if (!is_array($s)) {
                continue;
            }
            if ($sub !== '' && (string) ($s['subcategory_key'] ?? '') !== $sub) {
                continue;
            }
            $rows[] = [
                'listing_id' => 0,
                'title' => (string) ($s['component_name'] ?? ''),
                'name' => (string) ($s['component_name'] ?? ''),
                'description' => (string) ($s['description'] ?? ''),
                'part_number' => (string) ($s['part_number'] ?? ''),
                'subcategory_key' => (string) ($s['subcategory_key'] ?? ''),
                'attrs' => [
                    'value' => (string) ($s['value'] ?? ''),
                    'package' => (string) ($s['package'] ?? ''),
                    'parameter_hint' => (string) ($s['component_name'] ?? ''),
                    'subcategory' => (string) ($s['subcategory_key'] ?? ''),
                ],
                'store_name' => '',
                'price' => null,
                'quantity' => null,
                'moq' => null,
                'lead_time_days' => null,
                'item_condition' => '',
                'grade' => '',
            ];
        }
        return $rows;
    }
}

<?php
declare(strict_types=1);

/**
 * 物料去重键：料号 + 厂商 + 封装 归一化后做 sha256，用于候选对生成与人工复核。
 * 只生成候选，不自动合并、不删除任何物料（合并/删除需人工确认）。
 */
final class MaterialDedupKey
{
    /**
     * 归一化料号：去空白/连字符/下划线，转大写。
     * 例："  abc-123_4 " → "ABC1234"
     */
    public static function normalizePartNumber(string $raw): string
    {
        $s = strtoupper(trim($raw));
        $s = str_replace([' ', "\t", "\n", '-', '_', '.', '/'], '', $s);
        return $s;
    }

    public static function normalizeBrand(string $raw): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $raw) ?? $raw));
    }

    public static function normalizePackage(string $raw): string
    {
        return strtoupper(trim($raw));
    }

    /**
     * @param array{part_number?:string,brand?:string,package?:string} $row
     */
    public static function key(array $row): string
    {
        $pn = self::normalizePartNumber((string) ($row['part_number'] ?? ''));
        if ($pn === '') {
            throw new InvalidArgumentException('part_number 不能为空（去重键必需）');
        }
        $brand = self::normalizeBrand((string) ($row['brand'] ?? ''));
        $pkg = self::normalizePackage((string) ($row['package'] ?? ''));
        return hash('sha256', $pn . '|' . $brand . '|' . $pkg);
    }

    /** 分组桶：取 key 前 2 位，便于按桶批量比对，避免全表 O(n²) */
    public static function bucket(string $key): string
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $key)) {
            throw new InvalidArgumentException('去重键必须是 64 位 sha256');
        }
        return substr($key, 0, 2);
    }

    /** 两条记录是否同一候选（同键） */
    public static function isSame(array $a, array $b): bool
    {
        return self::key($a) === self::key($b);
    }

    /**
     * 候选对生成：同桶内两两比较，返回候选对（不含自身）。
     * @param array<int,array{id:int,part_number:string,brand?:string,package?:string}> $rows
     * @return array<int,array{material_id:int,matched_material_id:int,key:string}>
     */
    public static function candidates(array $rows): array
    {
        $byBucket = [];
        foreach ($rows as $r) {
            $k = self::key($r);
            $byBucket[self::bucket($k)][] = ['id' => (int) $r['id'], 'key' => $k];
        }
        $out = [];
        $seen = [];
        foreach ($byBucket as $bucket => $items) {
            $n = count($items);
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    if ($items[$i]['key'] !== $items[$j]['key']) {
                        continue;
                    }
                    $a = (int) $items[$i]['id'];
                    $b = (int) $items[$j]['id'];
                    if ($a === $b) {
                        continue;
                    }
                    $pairKey = min($a, $b) . '-' . max($a, $b);
                    if (isset($seen[$pairKey])) {
                        continue;
                    }
                    $seen[$pairKey] = true;
                    $out[] = ['material_id' => min($a, $b), 'matched_material_id' => max($a, $b), 'key' => $items[$i]['key']];
                }
            }
        }
        return $out;
    }
}

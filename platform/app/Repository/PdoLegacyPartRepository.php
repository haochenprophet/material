<?php
declare(strict_types=1);

/**
 * 旧库 Greatwall CIS 25k 行只读查询。
 */
final class PdoLegacyPartRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{0:string,1:array<int,string>} */
    private function where(string $categoryKey, string $sub = '', string $q = ''): array
    {
        $where = [];
        $args = [];
        if ($categoryKey === 'optoelectronics') {
            $opto = "(component_name LIKE '%LED%' OR component_name LIKE '%OPTO%' OR component_name LIKE '%PHOTO%' OR component_name LIKE '%LASER%' OR component_name LIKE '%DISPLAY%' OR description LIKE '%LED%' OR description LIKE '%OPTO%' OR description LIKE '%PHOTO%' OR description LIKE '%LASER%' OR description LIKE '%DISPLAY%')";
            $where[] = $opto;
            $subMap = [
                'led_driver' => "(component_name LIKE '%LED DRIVER%' OR description LIKE '%LED DRIVER%')",
                'photo_sensor' => "(component_name LIKE '%PHOTO SENSOR%' OR component_name LIKE '%LIGHT SENSOR%' OR component_name LIKE '%PHOTODIODE%' OR description LIKE '%PHOTO SENSOR%' OR description LIKE '%LIGHT SENSOR%')",
                'optocoupler' => "(component_name LIKE '%OPTO%' OR component_name LIKE '%COUPLER%' OR description LIKE '%OPTO%' OR description LIKE '%COUPLER%')",
                'laser' => "(component_name LIKE '%LASER%' OR description LIKE '%LASER%')",
                'display' => "(component_name LIKE '%DISPLAY%' OR component_name LIKE '%LCD%' OR component_name LIKE '%OLED%' OR description LIKE '%DISPLAY%')",
                'led' => "(component_name LIKE '%LED%' OR description LIKE '%LED%')",
            ];
            if ($sub !== '' && isset($subMap[$sub])) { $where[] = $subMap[$sub]; }
        } else {
            $where[] = 'category_key=?';
            $args[] = $categoryKey;
            if ($sub !== '') { $where[] = 'subcategory_key=?'; $args[] = $sub; }
        }
        if ($q !== '') {
            $where[] = '(part_number LIKE ? OR component_name LIKE ? OR description LIKE ? OR value LIKE ?)';
            $like = '%' . mb_substr($q, 0, 80) . '%';
            array_push($args, $like, $like, $like, $like);
        }
        return [implode(' AND ', $where), $args];
    }

    /** @return array<int, array<string, mixed>> */
    public function search(string $categoryKey, string $sub = '', string $q = '', int $limit = 50, int $offset = 0): array
    {
        [$where, $args] = $this->where($categoryKey, $sub, $q);
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $stmt = $this->pdo->prepare("SELECT id,part_type,category_key,subcategory_key,part_number,greatwall_number,component_name,description,value,package_type FROM legacy_part WHERE {$where} ORDER BY part_number ASC LIMIT {$limit} OFFSET {$offset}");
        $stmt->execute($args);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function searchAll(string $q, int $limit = 12): array
    {
        $q = trim($q);
        if ($q === '') { return []; }
        $like = '%' . mb_substr($q, 0, 80) . '%';
        $limit = max(1, min(50, $limit));
        $stmt = $this->pdo->prepare("SELECT id,category_key,subcategory_key,part_number,component_name,description,value,package_type FROM legacy_part WHERE part_number LIKE ? OR component_name LIKE ? OR description LIKE ? OR value LIKE ? ORDER BY part_number ASC LIMIT {$limit}");
        $stmt->execute([$like, $like, $like, $like]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function export(string $categoryKey, string $sub = '', string $q = '', int $limit = 1000): array
    {
        [$where, $args] = $this->where($categoryKey, $sub, $q);
        $limit = max(1, min(1000, $limit));
        $stmt = $this->pdo->prepare("SELECT part_number,greatwall_number,component_name,description,value,package_type,subcategory_key FROM legacy_part WHERE {$where} ORDER BY part_number ASC LIMIT {$limit}");
        $stmt->execute($args);
        return $stmt->fetchAll() ?: [];
    }

    public function count(string $categoryKey, string $sub = '', string $q = ''): int
    {
        [$where, $args] = $this->where($categoryKey, $sub, $q);
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM legacy_part WHERE {$where}");
        $stmt->execute($args);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<string, int> */
    public function subCounts(string $categoryKey): array
    {
        if ($categoryKey === 'optoelectronics') {
            [$where, $args] = $this->where($categoryKey);
            $stmt = $this->pdo->prepare("SELECT component_name,description FROM legacy_part WHERE {$where}");
            $stmt->execute($args);
            $out = [];
            foreach ($stmt->fetchAll() ?: [] as $r) {
                $sub = LegacyPartClassifier::subcategory('optoelectronics', (string) $r['component_name'] . ' ' . (string) $r['description']);
                $out[$sub] = ($out[$sub] ?? 0) + 1;
            }
            return $out;
        }
        $stmt = $this->pdo->prepare('SELECT subcategory_key,COUNT(*) c FROM legacy_part WHERE category_key=? GROUP BY subcategory_key');
        $stmt->execute([$categoryKey]);
        $out = [];
        foreach ($stmt->fetchAll() ?: [] as $r) { $out[(string) $r['subcategory_key']] = (int) $r['c']; }
        return $out;
    }
}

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

    /** @return array<int, array<string, mixed>> */
    public function search(string $categoryKey, string $sub = '', string $q = '', int $limit = 50, int $offset = 0): array
    {
        $where = ['category_key=?'];
        $args = [$categoryKey];
        if ($sub !== '') { $where[] = 'subcategory_key=?'; $args[] = $sub; }
        if ($q !== '') {
            $where[] = '(part_number LIKE ? OR component_name LIKE ? OR description LIKE ? OR value LIKE ?)';
            $like = '%' . mb_substr($q, 0, 80) . '%';
            array_push($args, $like, $like, $like, $like);
        }
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $stmt = $this->pdo->prepare('SELECT id,part_type,category_key,subcategory_key,part_number,greatwall_number,component_name,description,value,package_type FROM legacy_part WHERE ' . implode(' AND ', $where) . " ORDER BY part_number ASC LIMIT {$limit} OFFSET {$offset}");
        $stmt->execute($args);
        return $stmt->fetchAll() ?: [];
    }

    public function count(string $categoryKey, string $sub = '', string $q = ''): int
    {
        $where = ['category_key=?'];
        $args = [$categoryKey];
        if ($sub !== '') { $where[] = 'subcategory_key=?'; $args[] = $sub; }
        if ($q !== '') {
            $where[] = '(part_number LIKE ? OR component_name LIKE ? OR description LIKE ? OR value LIKE ?)';
            $like = '%' . mb_substr($q, 0, 80) . '%';
            array_push($args, $like, $like, $like, $like);
        }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM legacy_part WHERE ' . implode(' AND ', $where));
        $stmt->execute($args);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<string, int> */
    public function subCounts(string $categoryKey): array
    {
        $stmt = $this->pdo->prepare('SELECT subcategory_key,COUNT(*) c FROM legacy_part WHERE category_key=? GROUP BY subcategory_key');
        $stmt->execute([$categoryKey]);
        $out = [];
        foreach ($stmt->fetchAll() ?: [] as $r) { $out[(string) $r['subcategory_key']] = (int) $r['c']; }
        return $out;
    }
}

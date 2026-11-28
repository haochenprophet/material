<?php
declare(strict_types=1);

/**
 * 规格分面用的只读查询：按品类取有限行，交给 PHP 侧解析规格。
 * 与 PdoCategoryCatalogRepository 的可见性条件保持一致（listed/未删除/未过期）。
 */
final class PdoMaterialFacetRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array{sub?:string,merchant?:string,min_price?:float,max_price?:float,lead?:int} $prefilter
     * @return array<int,array<string,mixed>>
     */
    public function rows(string $categoryKey, array $prefilter = [], int $limit = 4000): array
    {
        $where = [
            "l.status='listed'", 'l.deleted_at IS NULL', 'm.deleted_at IS NULL',
            'm.category_key=?', '(l.expires_at IS NULL OR l.expires_at > ?)',
        ];
        $args = [$categoryKey, date('Y-m-d H:i:s')];
        if (($prefilter['sub'] ?? '') !== '') {
            $where[] = 'm.subcategory_key=?';
            $args[] = (string) $prefilter['sub'];
        }
        if (($prefilter['merchant'] ?? '') !== '') {
            $where[] = 's.slug=?';
            $args[] = (string) $prefilter['merchant'];
        }
        if ((float) ($prefilter['min_price'] ?? 0) > 0) {
            $where[] = 'l.price>=?';
            $args[] = (float) $prefilter['min_price'];
        }
        if ((float) ($prefilter['max_price'] ?? 0) > 0) {
            $where[] = 'l.price<=?';
            $args[] = (float) $prefilter['max_price'];
        }
        if ((int) ($prefilter['lead'] ?? 0) > 0) {
            $where[] = 'l.lead_time_days<=?';
            $args[] = (int) $prefilter['lead'];
        }
        $limit = max(1, min(MaterialFacetIndex::MAX_ROWS, $limit));
        $sql = "SELECT l.id listing_id,l.title,l.price,l.quantity,l.moq,l.lead_time_days,l.grade,l.item_condition,l.warranty_days,
                       m.id material_id,m.part_number,m.name,m.description,m.attributes_summary,m.subcategory_key,
                       s.name store_name,s.slug store_slug,s.rating store_rating,s.rating_count store_rating_count
                FROM listing l JOIN material m ON m.id=l.material_id JOIN store s ON s.id=l.store_id
                WHERE " . implode(' AND ', $where) . " ORDER BY l.id DESC LIMIT {$limit}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        $rows = $stmt->fetchAll() ?: [];
        foreach ($rows as &$row) {
            $attrs = json_decode((string) ($row['attributes_summary'] ?? ''), true);
            $row['attrs'] = is_array($attrs) ? $attrs : [];
        }
        unset($row);
        return $rows;
    }
}

<?php
declare(strict_types=1);

/**
 * 真实 listing + material 的只读仓储。
 * 只读、参数绑定；不修改数据库。
 */
final class PdoListingRepository implements MaterialRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function all(int $limit = 0): array
    {
        $limitSql = '';
        if ($limit > 0) {
            $limitSql = ' LIMIT ' . max(1, min(100, $limit));
        }
        $sql = 'SELECT l.id, l.material_id, l.store_id, l.title, l.grade, l.price, l.quantity, l.lead_time_days, l.warranty_days, l.moq, l.qc_status, l.item_condition, l.certifications, l.expires_at,
                       m.part_number, m.description, b.name AS brand_name, s.name AS store_name, mc.avg_rating, mc.review_count,
                       (SELECT ma.path FROM material_attachment ma WHERE ma.material_id=m.id AND ma.type=\'image\' AND ma.deleted_at IS NULL ORDER BY ma.is_primary DESC, ma.sort ASC, ma.id ASC LIMIT 1) AS image_path,
                       w.name AS warehouse_name, loc.code AS location_code
                FROM listing l
                JOIN material m ON m.id = l.material_id
                LEFT JOIN brand b ON b.id = m.brand_id
                LEFT JOIN material_credit mc ON mc.material_id=m.id
                LEFT JOIN store s ON s.id=l.store_id
                LEFT JOIN warehouse w ON w.id = l.warehouse_id
                LEFT JOIN location loc ON loc.id = l.location_id
                WHERE l.status = \'listed\' AND l.deleted_at IS NULL AND m.deleted_at IS NULL
                  AND (l.expires_at IS NULL OR l.expires_at > ?)
                  AND m.category_key IS NULL
                ORDER BY l.id DESC' . $limitSql;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([date('Y-m-d H:i:s')]);
        return array_map([$this, 'map'], $stmt->fetchAll() ?: []);
    }

    public function find(string $id): ?array
    {
        $id = ltrim($id, 'pP');
        if ($id === '' || !ctype_digit($id)) {
            return null;
        }
        $sql = 'SELECT l.id, l.material_id, l.store_id, l.title, l.grade, l.price, l.quantity, l.lead_time_days, l.warranty_days, l.moq, l.qc_status, l.item_condition, l.certifications, l.expires_at,
                       m.part_number, m.description, b.name AS brand_name, s.name AS store_name, mc.avg_rating, mc.review_count,
                       (SELECT ma.path FROM material_attachment ma WHERE ma.material_id=m.id AND ma.type=\'image\' AND ma.deleted_at IS NULL ORDER BY ma.is_primary DESC, ma.sort ASC, ma.id ASC LIMIT 1) AS image_path,
                       w.name AS warehouse_name, loc.code AS location_code
                FROM listing l
                JOIN material m ON m.id = l.material_id
                LEFT JOIN brand b ON b.id = m.brand_id
                LEFT JOIN material_credit mc ON mc.material_id=m.id
                LEFT JOIN store s ON s.id=l.store_id
                LEFT JOIN warehouse w ON w.id = l.warehouse_id
                LEFT JOIN location loc ON loc.id = l.location_id
                WHERE l.id = :id AND l.status = \'listed\' AND l.deleted_at IS NULL AND m.deleted_at IS NULL
                  AND (l.expires_at IS NULL OR l.expires_at > :now)
                LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => (int) $id, 'now' => date('Y-m-d H:i:s')]);
        $row = $stmt->fetch();
        return is_array($row) ? $this->map($row) : null;
    }

    /** @param array<string, mixed> $row */
    private function map(array $row): array
    {
        $grade = (string) ($row['grade'] ?? 'NA');
        $price = (float) ($row['price'] ?? 0);
        $qty = (float) ($row['quantity'] ?? 0);
        $location = trim((string) ($row['warehouse_name'] ?? '') . ' ' . (string) ($row['location_code'] ?? ''));
        return [
            'id' => 'p' . (string) $row['id'],
            'listing_id' => (int) $row['id'],
            'material_id' => (int) ($row['material_id'] ?? 0),
            'brand_name' => trim((string) ($row['brand_name'] ?? '')),
            'image_path' => trim((string) ($row['image_path'] ?? '')),
            'rating' => (float) ($row['avg_rating'] ?? 0),
            'review_count' => (int) ($row['review_count'] ?? 0),
            'expires_at' => trim((string) ($row['expires_at'] ?? '')),
            'store_id' => (int) ($row['store_id'] ?? 0),
            'title' => (string) ($row['title'] ?? $row['part_number'] ?? '物料'),
            'spec' => trim((string) ($row['part_number'] ?? '') . ' · ' . $grade . ' 级'),
            'price' => '¥' . number_format($price, 2),
            'unit' => '个',
            'stock' => '库存 ' . number_format($qty, 0),
            'lead_time_days' => (int) ($row['lead_time_days'] ?? 0),
            'warranty_days' => (int) ($row['warranty_days'] ?? 0),
            'moq' => (float) ($row['moq'] ?? 0),
            'qc_status' => trim((string) ($row['qc_status'] ?? '')),
            'item_condition' => trim((string) ($row['item_condition'] ?? '')),
            'certifications' => trim((string) ($row['certifications'] ?? '')),
            'store_name' => trim((string) ($row['store_name'] ?? '')),
            'location' => $location,
            'badge' => $grade === 'NA' ? '待质检' : $grade . ' 级质检',
            'badgeKind' => $grade === 'A' ? 'ok' : ($grade === 'NA' ? 'warn' : ''),
            'thumb' => (string) ($row['part_number'] ?? '物料'),
            'thumbClass' => '',
        ];
    }
}

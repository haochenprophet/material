<?php
declare(strict_types=1);

/** 真实物料库（canonical material），只读；sc_material 仍保留演示主数据表单。 */
final class PdoCanonicalMaterialRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        $part = trim((string) ($data['part_number'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));
        if ($part === '' || $name === '') { throw new InvalidArgumentException('料号/名称不能为空'); }
        $dup = $this->pdo->prepare('SELECT id FROM material WHERE part_number=? AND deleted_at IS NULL LIMIT 1');
        $dup->execute([$part]);
        if ($dup->fetchColumn() !== false) { throw new RuntimeException('料号已存在'); }
        $uuid = sprintf('%s-%s-%s-%s-%s', bin2hex(random_bytes(4)), bin2hex(random_bytes(2)), bin2hex(random_bytes(2)), bin2hex(random_bytes(2)), bin2hex(random_bytes(6)));
        $code = trim((string) ($data['code'] ?? '')) ?: 'M-' . strtoupper(substr(hash('sha256', $part), 0, 10));
        $stmt = $this->pdo->prepare("INSERT INTO material (uuid,code,part_number,name,description,category_id,category_key,uom_id,lifecycle_status,datasheet_status,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
        try {
            $stmt->execute([$uuid, $code, $part, $name, (string) ($data['description'] ?? ''), (int) ($data['category_id'] ?? 0) ?: null, trim((string) ($data['category_key'] ?? '')) ?: null, 1, (string) ($data['lifecycle_status'] ?? 'active'), (string) ($data['datasheet_status'] ?? 'unknown'), (int) ($data['created_by'] ?? 0) ?: null]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                throw new RuntimeException('料号已存在', 0, $e);
            }
            throw $e;
        }
        return (int) $this->pdo->lastInsertId();
    }

    /** 为已存在 material 创建 draft listing（待审核），不重复建物料。 */
    public function createDraftListing(int $materialId, int $storeId, float $price, float $qty, string $title = '', int $warehouseId = 1, ?int $actorId = null): int
    {
        if ($materialId < 1 || $storeId < 1 || $price <= 0 || $qty <= 0) { throw new InvalidArgumentException('物料/店铺/价格/数量非法'); }
        $m = $this->pdo->prepare('SELECT id,name,category_id FROM material WHERE id=? AND deleted_at IS NULL LIMIT 1');
        $m->execute([$materialId]);
        $material = $m->fetch(PDO::FETCH_ASSOC);
        if (!is_array($material)) { throw new RuntimeException('物料不存在'); }
        $s = $this->pdo->prepare('SELECT id FROM store WHERE id=? LIMIT 1');
        $s->execute([$storeId]);
        if ($s->fetchColumn() === false) { throw new RuntimeException('店铺不存在'); }
        $title = trim($title) !== '' ? trim($title) : (string) ($material['name'] ?? '物料');
        $uuid = sprintf('%s-%s-%s-%s-%s', bin2hex(random_bytes(4)), bin2hex(random_bytes(2)), bin2hex(random_bytes(2)), bin2hex(random_bytes(2)), bin2hex(random_bytes(6)));
        $stmt = $this->pdo->prepare("INSERT INTO listing (uuid,store_id,material_id,category_id,title,description,item_condition,grade,qc_status,status,price_mode,price,currency,quantity,moq,uom_id,warehouse_id,location_id,lead_time_days,warranty_days,created_by) VALUES (?,?,?,?,?,'','surplus','NA','pending','pending_review','fixed',?,'CNY',?,1,1,?,1,3,30,?)");
        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            $stmt->execute([$uuid, $storeId, $materialId, (int) ($material['category_id'] ?? 0) ?: null, mb_substr($title, 0, 200), $price, $qty, $warehouseId, $actorId]);
            $listingId = (int) $this->pdo->lastInsertId();
            // 审核队列与 listing 必须同时成功，避免 pending_review 商品不进审核队列。
            $this->pdo->prepare("INSERT INTO listing_review (listing_id,reviewer_id,action,reason) VALUES (?,NULL,'submit',NULL)")->execute([$listingId]);
            if ($own) { $this->pdo->commit(); }
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        try {
            $this->pdo->prepare("INSERT INTO audit_log (actor_id,actor_type,action,object_type,object_id,after_json,request_id) VALUES (?, 'user', 'listing.submit', 'listing', ?, ?, ?)")
                ->execute([$actorId, (string) $listingId, json_encode(['status' => 'pending_review', 'source' => 'canonical_material'], JSON_UNESCAPED_UNICODE), 'canonical-material']);
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
        }
        return $listingId;
    }

    /** @return array<int,array<string,mixed>> */
    public function list(string $q = '', int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        $sql = 'SELECT m.id,m.part_number,m.name,m.lifecycle_status,m.datasheet_status,m.category_key,
                       l.id AS listing_id, l.price AS price
                FROM material m
                LEFT JOIN listing l ON l.material_id=m.id AND l.deleted_at IS NULL
                    AND NOT EXISTS (SELECT 1 FROM listing l2 WHERE l2.material_id=m.id AND l2.deleted_at IS NULL AND l2.id>l.id)
                WHERE m.deleted_at IS NULL';
        $args = [];
        if ($q !== '') { $sql .= " AND (m.part_number LIKE ? ESCAPE '!' OR m.name LIKE ? ESCAPE '!')"; $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%'; $args = [$like, $like]; }
        $sql .= ' ORDER BY m.id DESC LIMIT ' . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array{total:int,listed:int,with_datasheet:int,missing_datasheet:int,linked_datasheet:int,coverage:?float} */
    public function summary(): array
    {
        $row = $this->pdo->query("SELECT COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN datasheet_status IN ('available','uploaded','valid') THEN 1 ELSE 0 END),0) AS with_ds,
            (SELECT COUNT(DISTINCT material_id) FROM listing WHERE deleted_at IS NULL) AS listed,
            (SELECT COUNT(DISTINCT COALESCE(NULLIF(fl.object_id,''),'0')) FROM sc_file_object_link fl JOIN sc_file f ON f.id=fl.file_id WHERE fl.object_type='material' AND fl.link_role='datasheet' AND fl.unlinked_at IS NULL AND f.status='active') AS linked
            FROM material WHERE deleted_at IS NULL")->fetch(PDO::FETCH_ASSOC) ?: [];
        $total = (int) ($row['total'] ?? 0);
        $withDs = (int) ($row['with_ds'] ?? 0);
        $listed = (int) ($row['listed'] ?? 0);
        $linked = (int) ($row['linked'] ?? 0);
        return [
            'total' => $total,
            'listed' => $listed,
            'with_datasheet' => $withDs,
            'missing_datasheet' => max(0, $total - $withDs),
            'linked_datasheet' => $linked,
            'coverage' => $total > 0 ? round($linked / $total * 100, 2) : null,
        ];
    }
}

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
        $stmt->execute([$uuid, $code, $part, $name, (string) ($data['description'] ?? ''), (int) ($data['category_id'] ?? 0) ?: null, trim((string) ($data['category_key'] ?? '')) ?: null, 1, (string) ($data['lifecycle_status'] ?? 'active'), (string) ($data['datasheet_status'] ?? 'unknown'), (int) ($data['created_by'] ?? 0) ?: null]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function list(string $q = '', int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        $sql = 'SELECT m.id,m.part_number,m.name,m.lifecycle_status,m.datasheet_status,m.category_key,
                       (SELECT l.id FROM listing l WHERE l.material_id=m.id AND l.deleted_at IS NULL ORDER BY l.id DESC LIMIT 1) AS listing_id,
                       (SELECT l.price FROM listing l WHERE l.material_id=m.id AND l.deleted_at IS NULL ORDER BY l.id DESC LIMIT 1) AS price
                FROM material m WHERE m.deleted_at IS NULL';
        $args = [];
        if ($q !== '') { $sql .= ' AND (m.part_number LIKE ? OR m.name LIKE ?)'; $like = '%' . $q . '%'; $args = [$like, $like]; }
        $sql .= ' ORDER BY m.id DESC LIMIT ' . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array{total:int,listed:int,with_datasheet:int,missing_datasheet:int,linked_datasheet:int,coverage:?float} */
    public function summary(): array
    {
        $r = $this->pdo->query("SELECT COUNT(*) AS total, SUM(CASE WHEN datasheet_status IN ('available','uploaded','valid') THEN 1 ELSE 0 END) AS with_ds FROM material WHERE deleted_at IS NULL")->fetch(PDO::FETCH_ASSOC) ?: [];
        $total = (int) ($r['total'] ?? 0);
        $withDs = (int) ($r['with_ds'] ?? 0);
        $listed = 0;
        $linked = 0;
        try { $listed = (int) $this->pdo->query('SELECT COUNT(DISTINCT material_id) FROM listing WHERE deleted_at IS NULL')->fetchColumn(); } catch (Throwable) { }
        try { $linked = (int) $this->pdo->query("SELECT COUNT(DISTINCT COALESCE(NULLIF(fl.object_id,''),'0')) FROM sc_file_object_link fl JOIN sc_file f ON f.id=fl.file_id WHERE fl.object_type='material' AND fl.link_role='datasheet' AND fl.unlinked_at IS NULL AND f.status='active'")->fetchColumn(); } catch (Throwable) { }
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

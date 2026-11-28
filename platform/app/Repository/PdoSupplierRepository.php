<?php
declare(strict_types=1);

/** Supplier master + qualification. */
final class PdoSupplierRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function saveSupplier(string $code, string $name, string $type = 'distributor', string $owner = '', float $rating = 0, int $leadDays = 0, int $creditDays = 0, string $email = '', string $phone = '', ?int $orgId = null, ?int $storeId = null): int
    {
        $code = trim($code); $name = trim($name);
        if ($code === '' || $name === '') { throw new InvalidArgumentException('供应商编码/名称不能为空'); }
        if ($rating < 0 || $rating > 5) { throw new InvalidArgumentException('评分必须在 0–5'); }
        $stmt = $this->pdo->prepare('SELECT id FROM sc_supplier WHERE code=?');
        $stmt->execute([$code]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            $stmt = $this->pdo->prepare('UPDATE sc_supplier SET name=?, supplier_type=?, owner=?, rating=?, lead_days=?, credit_days=?, email=?, phone=?, org_id=?, store_id=? WHERE id=?');
            $stmt->execute([$name, $type, $owner, $rating, $leadDays, $creditDays, $email, $phone, $orgId, $storeId, (int) $id]);
            return (int) $id;
        }
        $stmt = $this->pdo->prepare('INSERT INTO sc_supplier (code,name,supplier_type,owner,status,rating,lead_days,credit_days,email,phone,org_id,store_id) VALUES (?,?,?,?,\'prospect\',?,?,?,?,?,?,?)');
        try {
            $stmt->execute([$code, $name, $type, $owner, $rating, $leadDays, $creditDays, $email, $phone, $orgId, $storeId]);
            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }
            // 并发首次创建撞唯一键：回读并更新，保持 saveSupplier 幂等。
            $find = $this->pdo->prepare('SELECT id FROM sc_supplier WHERE code=?');
            $find->execute([$code]);
            $id = $find->fetchColumn();
            if ($id === false) {
                throw $e;
            }
            $stmt = $this->pdo->prepare('UPDATE sc_supplier SET name=?, supplier_type=?, owner=?, rating=?, lead_days=?, credit_days=?, email=?, phone=?, org_id=?, store_id=? WHERE id=?');
            $stmt->execute([$name, $type, $owner, $rating, $leadDays, $creditDays, $email, $phone, $orgId, $storeId, (int) $id]);
            return (int) $id;
        }
    }

    public function qualify(int $supplierId, string $type, string $certificate = '', ?string $validUntil = null, string $status = 'valid', string $note = ''): int
    {
        if (!in_array($status, ['pending', 'valid', 'expired', 'rejected'], true)) { throw new InvalidArgumentException('资质状态非法'); }
        if ($supplierId < 1) { throw new InvalidArgumentException('供应商 ID 非法'); }
        $exists = $this->pdo->prepare('SELECT 1 FROM sc_supplier WHERE id=? LIMIT 1');
        $exists->execute([$supplierId]);
        if ($exists->fetchColumn() === false) { throw new RuntimeException('供应商不存在'); }
        $stmt = $this->pdo->prepare('INSERT INTO sc_supplier_qualification (supplier_id,qualification_type,certificate_no,valid_until,status,note) VALUES (?,?,?,?,?,?)');
        $stmt->execute([$supplierId, trim($type), $certificate, $validUntil, $status, $note]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int, array<string,mixed>> */
    public function suppliers(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        return $this->pdo->query('SELECT * FROM sc_supplier ORDER BY id DESC LIMIT ' . $limit)->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findSupplier(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_supplier WHERE id=?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string,mixed>> */
    public function qualifications(int $supplierId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_supplier_qualification WHERE supplier_id=? ORDER BY id DESC');
        $stmt->execute([$supplierId]);
        return $stmt->fetchAll() ?: [];
    }

    /**
     * 批量资质，避免供应商列表逐行查询。
     * @param array<int,int> $supplierIds
     * @return array<int,array<int,array<string,mixed>>>
     */
    public function qualificationsBatch(array $supplierIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $supplierIds), static fn (int $v): bool => $v > 0)));
        $out = [];
        foreach ($ids as $id) { $out[$id] = []; }
        if ($ids === []) { return $out; }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare('SELECT * FROM sc_supplier_qualification WHERE supplier_id IN (' . $ph . ') ORDER BY id DESC');
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $sid = (int) ($row['supplier_id'] ?? 0);
            if (isset($out[$sid])) { $out[$sid][] = $row; }
        }
        return $out;
    }

    /** @return array{suppliers:int,qualified:int,valid_qualifications:int,avg_rating:float} */
    public function summary(): array
    {
        $row = $this->pdo->query("SELECT
            (SELECT COUNT(*) FROM sc_supplier) AS suppliers,
            (SELECT COUNT(*) FROM sc_supplier WHERE status IN ('qualified','active')) AS qualified,
            (SELECT COUNT(*) FROM sc_supplier_qualification WHERE status='valid') AS valid_qualifications,
            (SELECT COALESCE(AVG(rating),0) FROM sc_supplier) AS avg_rating")->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'suppliers' => (int) ($row['suppliers'] ?? 0),
            'qualified' => (int) ($row['qualified'] ?? 0),
            'valid_qualifications' => (int) ($row['valid_qualifications'] ?? 0),
            'avg_rating' => (float) ($row['avg_rating'] ?? 0),
        ];
    }
}

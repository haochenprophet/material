<?php
declare(strict_types=1);

/** Enterprise material workflow: applications, approvals, procurement. */
final class PdoEnterpriseMaterialRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function materials(string $q = ''): array
    {
        $q = trim($q);
        if ($q !== '') {
            $stmt = $this->pdo->prepare("SELECT * FROM sc_material WHERE status='published' AND (part_no LIKE ? ESCAPE '!' OR name LIKE ? ESCAPE '!') ORDER BY part_no LIMIT 100");
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $stmt->execute([$like, $like]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        return $this->pdo->query("SELECT * FROM sc_material WHERE status='published' ORDER BY part_no LIMIT 100")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function alternatives(string $partNo): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_alternative WHERE primary_part=? ORDER BY status, id DESC LIMIT 50');
        $stmt->execute([$partNo]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function requests(string $status = '', ?int $enterpriseId = null): array
    {
        $where = [];
        $args = [];
        if ($status !== '') { $where[] = 'status=?'; $args[] = $status; }
        if ($enterpriseId !== null && $enterpriseId > 0) { $where[] = 'enterprise_id=?'; $args[] = $enterpriseId; }
        $sql = 'SELECT * FROM sc_material_request' . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where)) . ' ORDER BY id DESC LIMIT 200';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function createRequest(?int $enterpriseId, ?int $requesterId, ?int $projectId, ?int $materialId, string $partNo, string $name, float $qty, ?string $needDate, string $reason = ''): int
    {
        if (trim($partNo) === '' || trim($name) === '' || $qty <= 0) { throw new InvalidArgumentException('物料/数量非法'); }
        $no = 'MR-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $stmt = $this->pdo->prepare("INSERT INTO sc_material_request (request_no,enterprise_id,requester_user_id,project_id,material_id,part_no,name,qty,need_date,reason,status) VALUES (?,?,?,?,?,?,?,?,?,?,'submitted')");
        $stmt->execute([$no, $enterpriseId, $requesterId, $projectId, $materialId, trim($partNo), trim($name), $qty, $needDate, $reason]);
        $id = (int) $this->pdo->lastInsertId();
        $stmt = $this->pdo->prepare("INSERT INTO sc_material_approval (request_id,step,decision) VALUES (?,1,'pending')");
        $stmt->execute([$id]);
        return $id;
    }

    public function approve(int $requestId, ?int $approverId, string $decision, string $comment = '', ?int $enterpriseId = null): void
    {
        if (!in_array($decision, ['approved', 'rejected'], true)) { throw new InvalidArgumentException('审批决定非法'); }
        $stmt = $this->pdo->prepare('SELECT status,enterprise_id FROM sc_material_request WHERE id=?');
        $stmt->execute([$requestId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { throw new RuntimeException('申请不存在'); }
        if ($enterpriseId !== null && $enterpriseId > 0 && (int) $row['enterprise_id'] !== $enterpriseId) { throw new RuntimeException('跨租户签核拒绝'); }
        $status = (string) $row['status'];
        if ($status !== 'submitted') { throw new RuntimeException('申请不在待审批状态'); }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("UPDATE sc_material_approval SET decision=?,approver_user_id=?,comment=?,decided_at=CURRENT_TIMESTAMP WHERE request_id=? AND step=1");
            $stmt->execute([$decision, $approverId, $comment, $requestId]);
            $stmt = $this->pdo->prepare('UPDATE sc_material_request SET status=? WHERE id=?');
            $stmt->execute([$decision, $requestId]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function procure(int $requestId, ?int $supplierId, float $qty, float $unitPrice, ?string $expectedAt = null, ?int $enterpriseId = null): int
    {
        if ($qty <= 0 || $unitPrice < 0) { throw new InvalidArgumentException('采购数量/单价非法'); }
        $stmt = $this->pdo->prepare('SELECT status,enterprise_id FROM sc_material_request WHERE id=?');
        $stmt->execute([$requestId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { throw new RuntimeException('申请不存在'); }
        if ($enterpriseId !== null && $enterpriseId > 0 && (int) $row['enterprise_id'] !== $enterpriseId) { throw new RuntimeException('跨租户采购拒绝'); }
        $status = (string) $row['status'];
        if ($status !== 'approved') { throw new RuntimeException('只有已批准申请可采购'); }
        $amount = round($qty * $unitPrice, 4);
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("INSERT INTO sc_material_procurement (request_id,supplier_id,qty,unit_price,amount,status,expected_at) VALUES (?,?,?,?,?,'ordered',?)");
            $stmt->execute([$requestId, $supplierId, $qty, $unitPrice, $amount, $expectedAt]);
            $id = (int) $this->pdo->lastInsertId();
            $stmt = $this->pdo->prepare("UPDATE sc_material_request SET status='ordered' WHERE id=?");
            $stmt->execute([$requestId]);
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function pendingApprovals(?int $enterpriseId = null): array
    {
        $sql = "SELECT r.* FROM sc_material_request r JOIN sc_material_approval a ON a.request_id=r.id WHERE r.status='submitted' AND a.decision='pending'";
        $args = [];
        if ($enterpriseId !== null && $enterpriseId > 0) { $sql .= ' AND r.enterprise_id=?'; $args[] = $enterpriseId; }
        $sql .= ' ORDER BY r.id DESC LIMIT 100';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function procurements(?int $enterpriseId = null): array
    {
        $sql = 'SELECT p.* FROM sc_material_procurement p';
        $args = [];
        if ($enterpriseId !== null && $enterpriseId > 0) { $sql .= ' JOIN sc_material_request r ON r.id=p.request_id WHERE r.enterprise_id=?'; $args[] = $enterpriseId; }
        $sql .= ' ORDER BY p.id DESC LIMIT 100';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array{requests:int,pending:int,approved:int,ordered:int,procurements:float} */
    public function summary(): array
    {
        $r = $this->pdo->query("SELECT COUNT(*) AS requests, COALESCE(SUM(status='submitted'),0) AS pending, COALESCE(SUM(status='approved'),0) AS approved, COALESCE(SUM(status='ordered'),0) AS ordered FROM sc_material_request")->fetch(PDO::FETCH_ASSOC) ?: [];
        $p = (float) $this->pdo->query("SELECT COALESCE(SUM(amount),0) FROM sc_material_procurement WHERE status<>'cancelled'")->fetchColumn();
        return ['requests' => (int) ($r['requests'] ?? 0), 'pending' => (int) ($r['pending'] ?? 0), 'approved' => (int) ($r['approved'] ?? 0), 'ordered' => (int) ($r['ordered'] ?? 0), 'procurements' => round($p, 2)];
    }
}

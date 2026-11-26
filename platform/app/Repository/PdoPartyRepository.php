<?php
declare(strict_types=1);

/**
 * 主体角色仓储（MySQL / SQLite 双兼容，测试用内存 SQLite）。
 *
 * 只做角色与 profile 的增改查；不做任何删除（删除走人工确认策略）。
 * 幂等：openRole 按 (enterprise_id, role) 唯一键复用已有行。
 */
final class PdoPartyRepository
{
    /** @var array<string,array<int,string>> profile 可写列白名单 */
    private const PROFILE_COLUMNS = [
        'enterprise' => ['legal_name', 'registration_no', 'tax_no', 'capital', 'founded_year', 'employee_count', 'qualification_note'],
        'buyer' => ['procurement_categories', 'monthly_budget_level', 'payment_terms_days', 'preferred_regions', 'procurement_note'],
        'seller' => ['supply_categories', 'capacity_note', 'lead_time_days', 'delivery_regions', 'supply_note'],
        'merchant' => ['store_name', 'store_slug', 'commission_plan', 'settlement_cycle', 'store_status'],
    ];

    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /** @return array{id:int,created:bool} */
    public function openRole(int $enterpriseId, string $role, string $status = 'pending'): array
    {
        PartyRole::assertRole($role);
        if (!in_array($status, ['pending', 'active', 'suspended', 'closed'], true)) {
            throw new InvalidArgumentException('非法初始状态：' . $status);
        }
        if ($enterpriseId < 1) {
            throw new InvalidArgumentException('enterprise_id 必须为正整数');
        }
        $existing = $this->roleRow($enterpriseId, $role);
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'created' => false];
        }
        $st = $this->pdo->prepare(
            'INSERT INTO sc_party_role (enterprise_id, role, status, activated_at, created_at, updated_at)
             VALUES (:eid, :role, :status, :activated, :ts, :ts)'
        );
        $now = date('Y-m-d H:i:s');
        $st->execute([
            ':eid' => $enterpriseId,
            ':role' => $role,
            ':status' => $status,
            ':activated' => $status === 'active' ? $now : null,
            ':ts' => $now,
        ]);
        return ['id' => (int) $this->pdo->lastInsertId(), 'created' => true];
    }

    public function statusOf(int $enterpriseId, string $role): ?string
    {
        PartyRole::assertRole($role);
        $row = $this->roleRow($enterpriseId, $role);
        return $row === null ? null : (string) $row['status'];
    }

    /** 状态机迁移；非法迁移抛 DomainException，静默幂等（同状态返回 true） */
    public function setStatus(int $enterpriseId, string $role, string $to): bool
    {
        PartyRole::assertRole($role);
        $row = $this->roleRow($enterpriseId, $role);
        if ($row === null) {
            throw new DomainException("主体 {$enterpriseId} 未开通角色 {$role}");
        }
        $from = (string) $row['status'];
        if ($from === $to) {
            return true;
        }
        PartyRole::assertTransition($from, $to);
        $now = date('Y-m-d H:i:s');
        $activated = $to === 'active' && empty($row['activated_at']) ? $now : $row['activated_at'];
        $st = $this->pdo->prepare('UPDATE sc_party_role SET status = :s, activated_at = :a, updated_at = :ts WHERE id = :id');
        $st->execute([':s' => $to, ':a' => $activated, ':ts' => $now, ':id' => (int) $row['id']]);
        return true;
    }

    /** @return array<int,array{role:string,label:string,status:string,activated_at:?string}> */
    public function rolesOf(int $enterpriseId): array
    {
        $st = $this->pdo->prepare('SELECT role, status, activated_at FROM sc_party_role WHERE enterprise_id = :eid ORDER BY id');
        $st->execute([':eid' => $enterpriseId]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[] = [
                'role' => (string) $r['role'],
                'label' => PartyRole::label((string) $r['role']),
                'status' => (string) $r['status'],
                'activated_at' => $r['activated_at'] ?? null,
            ];
        }
        return $out;
    }

    /**
     * 角色列表（游标分页，禁止大偏移）。
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?int}
     */
    public function listByRole(string $role, ?int $afterId = null, int $limit = 20): array
    {
        PartyRole::assertRole($role);
        $limit = max(1, min(100, $limit));
        $sql = 'SELECT id, enterprise_id, role, status, activated_at, created_at FROM sc_party_role WHERE role = :role';
        $args = [':role' => $role];
        if ($afterId !== null && $afterId > 0) {
            $sql .= ' AND id > :after';
            $args[':after'] = $afterId;
        }
        $sql .= ' ORDER BY id ASC LIMIT ' . $limit;
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        $items = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $next = null;
        if (count($items) === $limit) {
            $next = (int) $items[count($items) - 1]['id'];
        }
        return ['items' => $items, 'next_cursor' => $next];
    }

    /** @return array<string,int> role => count */
    public function countByRole(): array
    {
        $out = [];
        $rows = $this->pdo->query('SELECT role, COUNT(*) AS c FROM sc_party_role GROUP BY role')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $r) {
            $out[(string) $r['role']] = (int) $r['c'];
        }
        foreach (PartyRole::ROLES as $role) {
            $out[$role] = $out[$role] ?? 0;
        }
        return $out;
    }

    /** @param array<string,mixed> $data */
    public function upsertProfile(int $enterpriseId, string $role, array $data): int
    {
        PartyRole::assertRole($role);
        $table = PartyRole::profileTable($role);
        $allowed = self::PROFILE_COLUMNS[$role] ?? [];
        $cols = [];
        $vals = [];
        foreach ($data as $k => $v) {
            if (!in_array($k, $allowed, true)) {
                continue;
            }
            $cols[] = $k;
            $vals[] = $v;
        }
        $now = date('Y-m-d H:i:s');
        $row = $this->profileRow($enterpriseId, $role);
        if ($row === null) {
            $sql = 'INSERT INTO ' . $table . ' (enterprise_id, ' . implode(', ', $cols) . ', created_at, updated_at) VALUES (:eid'
                . ($cols === [] ? '' : ', :' . implode(', :', $cols)) . ', :ts, :ts)';
            $st = $this->pdo->prepare($sql);
            $args = [':eid' => $enterpriseId, ':ts' => $now];
            foreach ($cols as $i => $c) {
                $args[':' . $c] = $vals[$i];
            }
            $st->execute($args);
            return (int) $this->pdo->lastInsertId();
        }
        if ($cols === []) {
            return (int) $row['id'];
        }
        $sets = implode(', ', array_map(static fn (string $c): string => $c . ' = :' . $c, $cols));
        $st = $this->pdo->prepare('UPDATE ' . $table . ' SET ' . $sets . ', updated_at = :ts WHERE id = :id');
        $args = [':ts' => $now, ':id' => (int) $row['id']];
        foreach ($cols as $i => $c) {
            $args[':' . $c] = $vals[$i];
        }
        $st->execute($args);
        return (int) $row['id'];
    }

    /** @return array<string,mixed>|null */
    public function profileOf(int $enterpriseId, string $role): ?array
    {
        return $this->profileRow($enterpriseId, $role);
    }

    /** @return array<string,mixed>|null */
    private function roleRow(int $enterpriseId, string $role): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM sc_party_role WHERE enterprise_id = :eid AND role = :role LIMIT 1');
        $st->execute([':eid' => $enterpriseId, ':role' => $role]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @return array<string,mixed>|null */
    private function profileRow(int $enterpriseId, string $role): ?array
    {
        $table = PartyRole::profileTable($role);
        $st = $this->pdo->prepare('SELECT * FROM ' . $table . ' WHERE enterprise_id = :eid LIMIT 1');
        $st->execute([':eid' => $enterpriseId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
}

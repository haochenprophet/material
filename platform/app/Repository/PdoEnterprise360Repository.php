<?php
declare(strict_types=1);

/**
 * 企业 360 读模型仓储：主体 + 角色 + 档案 + KYC + 指标 + 成员数。
 * 只读聚合（MySQL / SQLite 双兼容）；写操作仍走 PdoEnterpriseRepository / PdoPartyRepository。
 */
final class PdoEnterprise360Repository
{
    private ?bool $memberTableAvailable = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    private function hasMemberTable(): bool
    {
        if ($this->memberTableAvailable !== null) { return $this->memberTableAvailable; }
        try {
            $this->pdo->query('SELECT 1 FROM sc_enterprise_member LIMIT 1');
            return $this->memberTableAvailable = true;
        } catch (Throwable) {
            return $this->memberTableAvailable = false;
        }
    }

    /** @return array<string,mixed>|null */
    public function summary(int $enterpriseId): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM sc_enterprise WHERE id = ?');
        $st->execute([$enterpriseId]);
        $ent = $st->fetch(PDO::FETCH_ASSOC);
        if (!is_array($ent)) {
            return null;
        }
        $out = [
            'enterprise' => $ent,
            'roles' => [],
            'profiles' => [],
            'kyc' => null,
            'latest_metric' => null,
            'member_count' => 0,
            'role_count' => 0,
        ];
        if ($this->hasMemberTable()) {
            $st = $this->pdo->prepare('SELECT * FROM (SELECT role, status, activated_at, NULL AS member_count FROM sc_party_role WHERE enterprise_id = ? ORDER BY id) AS r'
                . ' UNION ALL '
                . 'SELECT NULL, NULL, NULL, COUNT(*) FROM sc_enterprise_member WHERE enterprise_id = ?');
            $st->execute([$enterpriseId, $enterpriseId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                if ($r['role'] === null) {
                    $out['member_count'] = (int) ($r['member_count'] ?? 0);
                    continue;
                }
                $out['roles'][] = ['role' => (string) $r['role'], 'label' => PartyRole::label((string) $r['role']), 'status' => (string) $r['status'], 'activated_at' => $r['activated_at']];
            }
        } else {
            $st = $this->pdo->prepare('SELECT role, status, activated_at FROM sc_party_role WHERE enterprise_id = ? ORDER BY id');
            $st->execute([$enterpriseId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $out['roles'][] = ['role' => (string) $r['role'], 'label' => PartyRole::label((string) $r['role']), 'status' => (string) $r['status'], 'activated_at' => $r['activated_at']];
            }
        }
        $out['role_count'] = count($out['roles']);
        foreach (PartyRole::PROFILE_TABLES as $role => $table) {
            try {
                $st = $this->pdo->prepare('SELECT * FROM ' . $table . ' WHERE enterprise_id = ? LIMIT 1');
                $st->execute([$enterpriseId]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                if (is_array($row)) {
                    $out['profiles'][$role] = $row;
                }
            } catch (Throwable) {
                // 档案表未建（部分重建库）时跳过，不阻断 360 视图
            }
        }
        try {
            $st = $this->pdo->prepare('SELECT * FROM sc_enterprise_kyc WHERE enterprise_id = ? LIMIT 1');
            $st->execute([$enterpriseId]);
            $out['kyc'] = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable) {
            $out['kyc'] = null;
        }
        try {
            $st = $this->pdo->prepare('SELECT * FROM sc_enterprise_metric WHERE enterprise_id = ? ORDER BY metric_date DESC LIMIT 1');
            $st->execute([$enterpriseId]);
            $out['latest_metric'] = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable) {
            $out['latest_metric'] = null;
        }
        $out['dual_role'] = PartyRole::isDualRole(array_column($out['roles'], 'role'));
        return $out;
    }

    /**
     * 按角色列企业（公开名录用），游标分页。
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?int}
     */
    public function listByRole(string $role, ?int $beforeId = null, int $limit = 24): array
    {
        PartyRole::assertRole($role);
        $limit = max(1, min(100, $limit));
        $sql = 'SELECT e.id, e.code, e.name, e.enterprise_type, e.industry, e.region, e.scale, e.credit_level, e.public_summary, r.status AS role_status
                FROM sc_enterprise e JOIN sc_party_role r ON r.enterprise_id = e.id
                WHERE e.status = \'active\' AND r.role = ? AND r.status = \'active\'';
        $args = [$role];
        if ($beforeId !== null && $beforeId > 0) {
            $sql .= ' AND e.id < ?';
            $args[] = $beforeId;
        }
        $sql .= ' ORDER BY e.id DESC LIMIT ' . ($limit + 1);
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $next = null;
        if (count($rows) > $limit) {
            $next = (int) $rows[$limit - 1]['id'];
            $rows = array_slice($rows, 0, $limit);
        }
        return ['items' => $rows, 'next_cursor' => $next];
    }

    /** @return array{active:int,role_counts:array<string,int>,kyc:array<string,int>} */
    public function coverage(): array
    {
        $out = ['active' => 0, 'role_counts' => [], 'kyc' => ['none' => 0, 'submitted' => 0, 'verified' => 0, 'rejected' => 0]];
        try {
            $out['active'] = (int) $this->pdo->query("SELECT COUNT(*) FROM sc_enterprise WHERE status='active'")->fetchColumn();
        } catch (Throwable) {
            $out['active'] = 0;
        }
        foreach (PartyRole::ROLES as $role) {
            $out['role_counts'][$role] = 0;
        }
        try {
            foreach ($this->pdo->query('SELECT role, COUNT(*) AS c FROM sc_party_role WHERE status = \'active\' GROUP BY role')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $out['role_counts'][(string) $r['role']] = (int) $r['c'];
            }
        } catch (Throwable) {
            // 角色表未建
        }
        try {
            foreach ($this->pdo->query('SELECT status, COUNT(*) AS c FROM sc_enterprise_kyc GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $out['kyc'][(string) $r['status']] = (int) $r['c'];
            }
        } catch (Throwable) {
            // KYC 表未建
        }
        return $out;
    }
}

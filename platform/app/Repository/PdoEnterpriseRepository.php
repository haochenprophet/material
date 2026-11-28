<?php
declare(strict_types=1);

/** Public enterprise directory for 100k-enterprise scale (cursor pagination). */
final class PdoEnterpriseRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?int}
     */
    public function publicDirectory(string $q = '', string $type = '', string $industry = '', string $region = '', ?int $beforeId = null, int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));
        $where = ["status='active'"];
        $args = [];
        if ($q !== '') {
            $where[] = "(name LIKE ? ESCAPE '!' OR public_summary LIKE ? ESCAPE '!' OR industry LIKE ? ESCAPE '!')";
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            array_push($args, $like, $like, $like);
        }
        if (in_array($type, ['buyer', 'seller', 'both'], true)) { $where[] = 'enterprise_type=?'; $args[] = $type; }
        if ($industry !== '') { $where[] = 'industry=?'; $args[] = $industry; }
        if ($region !== '') { $where[] = 'region=?'; $args[] = $region; }
        if ($beforeId !== null) { $where[] = 'id<?'; $args[] = $beforeId; }
        $sql = 'SELECT id,code,name,enterprise_type,industry,region,scale,credit_level,public_summary,logo_path,created_at FROM sc_enterprise WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT ' . ($limit + 1);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $next = null;
        if (count($rows) > $limit) {
            $next = (int) $rows[$limit - 1]['id'];
            $rows = array_slice($rows, 0, $limit);
        }
        return ['items' => $rows, 'next_cursor' => $next];
    }

    /** @return array<string,mixed>|null */
    public function findPublic(int $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM sc_enterprise WHERE id=? AND status='active'");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function createPending(string $code, string $name, string $type = 'both', string $industry = '', string $region = '', string $scale = 'small', string $summary = ''): int
    {
        $code = trim($code); $name = trim($name);
        if ($code === '' || $name === '') { throw new InvalidArgumentException('企业编码/名称不能为空'); }
        if (!in_array($type, ['buyer', 'seller', 'both'], true)) { throw new InvalidArgumentException('企业类型非法'); }
        if (!in_array($scale, ['micro', 'small', 'medium', 'large', 'key'], true)) { throw new InvalidArgumentException('企业规模非法'); }
        $stmt = $this->pdo->prepare('SELECT id FROM sc_enterprise WHERE code=?');
        $stmt->execute([$code]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) { return (int) $existing; }
        $stmt = $this->pdo->prepare('INSERT INTO sc_enterprise (code,name,enterprise_type,status,industry,region,scale,public_summary) VALUES (?,?,?,\'pending\',?,?,?,?)');
        try {
            $stmt->execute([$code, $name, $type, $industry, $region, $scale, $summary]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                $existing = $this->findByCode($code);
                if ($existing !== null) { return (int) $existing['id']; }
            }
            throw $e;
        }
        SearchCacheInvalidator::search();
        return (int) $this->pdo->lastInsertId();
    }

    public function setStatus(int $id, string $status): void
    {
        if (!in_array($status, ['pending', 'active', 'paused', 'closed'], true)) { throw new InvalidArgumentException('企业状态非法'); }
        $stmt = $this->pdo->prepare('UPDATE sc_enterprise SET status=? WHERE id=?');
        $stmt->execute([$status, $id]);
        if ($stmt->rowCount() < 1) {
            $exists = $this->pdo->prepare('SELECT 1 FROM sc_enterprise WHERE id=? LIMIT 1');
            $exists->execute([$id]);
            if ($exists->fetchColumn() === false) { throw new RuntimeException('企业不存在'); }
        }
        SearchCacheInvalidator::search();
    }

    /** @return array<string,mixed>|null */
    public function findByCode(string $code): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_enterprise WHERE code=?');
        $stmt->execute([trim($code)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array{active:int,buyers:int,sellers:int} */
    public function publicSummary(): array
    {
        return [
            'active' => (int) $this->pdo->query("SELECT COUNT(*) FROM sc_enterprise WHERE status='active'")->fetchColumn(),
            'buyers' => (int) $this->pdo->query("SELECT COUNT(*) FROM sc_enterprise WHERE status='active' AND enterprise_type='buyer'")->fetchColumn(),
            'sellers' => (int) $this->pdo->query("SELECT COUNT(*) FROM sc_enterprise WHERE status='active' AND enterprise_type='seller'")->fetchColumn(),
        ];
    }

    /** @return array<int, array<string,mixed>> */
    public function metrics(int $enterpriseId, int $days = 30): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_enterprise_metric WHERE enterprise_id=? ORDER BY metric_date DESC LIMIT ' . max(1, min(90, $days)));
        $stmt->execute([$enterpriseId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int, array<string,mixed>> */
    public function members(int $enterpriseId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_enterprise_member WHERE enterprise_id=? ORDER BY id ASC');
        $stmt->execute([$enterpriseId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** 返回企业联系人用户 ID。 */
    public function contactUserId(int $enterpriseId): ?int
    {
        $stmt = $this->pdo->prepare("SELECT user_id FROM sc_enterprise_member WHERE enterprise_id=? AND status='active' ORDER BY (member_role='owner') DESC, id ASC LIMIT 1");
        $stmt->execute([$enterpriseId]);
        $uid = $stmt->fetchColumn();
        return $uid !== false ? (int) $uid : null;
    }

    /** 返回用户当前所属企业 ID。 */
    public function enterpriseIdForUser(int $userId): ?int
    {
        $stmt = $this->pdo->prepare("SELECT enterprise_id FROM sc_enterprise_member WHERE user_id=? AND status='active' ORDER BY (member_role='owner') DESC, id ASC LIMIT 1");
        $stmt->execute([$userId]);
        $eid = $stmt->fetchColumn();
        return $eid !== false ? (int) $eid : null;
    }

    public function addMember(int $enterpriseId, int $userId, string $role = 'buyer'): int
    {
        if (!in_array($role, ['owner', 'admin', 'buyer', 'seller', 'viewer'], true)) { throw new InvalidArgumentException('企业成员角色非法'); }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM sc_enterprise WHERE id=?');
        $stmt->execute([$enterpriseId]);
        if ((int) $stmt->fetchColumn() === 0) { throw new InvalidArgumentException('企业不存在'); }
        $stmt = $this->pdo->prepare('SELECT id FROM sc_enterprise_member WHERE enterprise_id=? AND user_id=?');
        $stmt->execute([$enterpriseId, $userId]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) { return (int) $existing; }
        $stmt = $this->pdo->prepare('INSERT INTO sc_enterprise_member (enterprise_id,user_id,member_role,status) VALUES (?,?,?,\'invited\')');
        $stmt->execute([$enterpriseId, $userId, $role]);
        return (int) $this->pdo->lastInsertId();
    }

    public function setMemberStatus(int $memberId, string $status): void
    {
        if (!in_array($status, ['invited', 'active', 'disabled'], true)) { throw new InvalidArgumentException('企业成员状态非法'); }
        $stmt = $this->pdo->prepare('UPDATE sc_enterprise_member SET status=? WHERE id=?');
        $stmt->execute([$status, $memberId]);
        if ($status === 'active') {
            $stmt = $this->pdo->prepare('UPDATE sc_enterprise_member SET joined_at=COALESCE(joined_at,CURRENT_TIMESTAMP) WHERE id=?');
            $stmt->execute([$memberId]);
        }
    }

    public function upsertMetric(int $enterpriseId, string $date, float $gmv, int $orders, float $responseRate, float $deliveryScore, float $qualityScore = 0): int
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { throw new InvalidArgumentException('指标日期必须为 YYYY-MM-DD'); }
        $stmt = $this->pdo->prepare('SELECT id FROM sc_enterprise_metric WHERE enterprise_id=? AND metric_date=?');
        $stmt->execute([$enterpriseId, $date]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            $stmt = $this->pdo->prepare('UPDATE sc_enterprise_metric SET gmv=?, order_count=?, response_rate=?, delivery_score=?, quality_score=? WHERE id=?');
            $stmt->execute([$gmv, $orders, $responseRate, $deliveryScore, $qualityScore, (int) $id]);
            return (int) $id;
        }
        $stmt = $this->pdo->prepare('INSERT INTO sc_enterprise_metric (enterprise_id,metric_date,gmv,order_count,response_rate,delivery_score,quality_score) VALUES (?,?,?,?,?,?,?)');
        $stmt->execute([$enterpriseId, $date, $gmv, $orders, $responseRate, $deliveryScore, $qualityScore]);
        return (int) $this->pdo->lastInsertId();
    }
}

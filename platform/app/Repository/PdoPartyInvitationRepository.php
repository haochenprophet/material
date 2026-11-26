<?php
declare(strict_types=1);

/**
 * 企业成员邀请仓储：token 只存 sha256，支持过期/撤销/接受；不做删除。
 * 接受邀请后由调用方开通角色（sc_party_role），并写访问审计。
 */
final class PdoPartyInvitationRepository
{
    public const DEFAULT_TTL_HOURS = 72;

    /** @var array<int,string> */
    private const ROLES = ['owner', 'admin', 'buyer', 'seller', 'viewer'];

    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * 创建邀请，返回 [id, token]；token 只在创建时返回一次，库里只有哈希。
     * @return array{id:int,token:string,expires_at:string}
     */
    public function create(int $enterpriseId, string $email, string $role = 'buyer', ?int $invitedBy = null, int $ttlHours = self::DEFAULT_TTL_HOURS): array
    {
        if ($enterpriseId < 1) {
            throw new InvalidArgumentException('enterprise_id 必须为正整数');
        }
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('邀请邮箱非法');
        }
        if (!in_array($role, self::ROLES, true)) {
            throw new InvalidArgumentException('邀请角色非法：' . $role);
        }
        if ($ttlHours < 1 || $ttlHours > 24 * 30) {
            throw new InvalidArgumentException('邀请有效期非法（1–720 小时）');
        }
        $token = bin2hex(random_bytes(24));
        $hash = hash('sha256', $token);
        $expires = date('Y-m-d H:i:s', time() + $ttlHours * 3600);
        $st = $this->pdo->prepare('INSERT INTO sc_party_invitation (enterprise_id, invite_email, invite_role, token_hash, status, invited_by, expires_at) VALUES (?,?,?,?,\'pending\',?,?)');
        $st->execute([$enterpriseId, $email, $role, $hash, $invitedBy, $expires]);
        return ['id' => (int) $this->pdo->lastInsertId(), 'token' => $token, 'expires_at' => $expires];
    }

    /** @return array<string,mixed>|null */
    public function findByToken(string $token): ?array
    {
        if (strlen($token) < 32) {
            return null;
        }
        $st = $this->pdo->prepare('SELECT * FROM sc_party_invitation WHERE token_hash = ? LIMIT 1');
        $st->execute([hash('sha256', $token)]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** 有效状态判定：pending + 未过期 */
    public function isUsable(?array $row): bool
    {
        if ($row === null || (string) $row['status'] !== 'pending') {
            return false;
        }
        return strtotime((string) $row['expires_at']) > time();
    }

    /** 接受邀请：校验 token/状态/过期；返回邀请行（不改角色） */
    public function accept(string $token, int $userId): array
    {
        $row = $this->findByToken($token);
        if ($row === null) {
            throw new DomainException('邀请不存在');
        }
        if ((string) $row['status'] === 'revoked') {
            throw new DomainException('邀请已撤销');
        }
        if ((string) $row['status'] === 'accepted') {
            throw new DomainException('邀请已被使用');
        }
        if ((string) $row['status'] === 'expired' || strtotime((string) $row['expires_at']) <= time()) {
            $this->pdo->prepare('UPDATE sc_party_invitation SET status=\'expired\', updated_at=? WHERE id=?')->execute([date('Y-m-d H:i:s'), (int) $row['id']]);
            throw new DomainException('邀请已过期');
        }
        if ($userId < 1) {
            throw new InvalidArgumentException('接受邀请的 user_id 非法');
        }
        $st = $this->pdo->prepare('UPDATE sc_party_invitation SET status=\'accepted\', accepted_user_id=?, accepted_at=?, updated_at=? WHERE id=? AND status=\'pending\'');
        $st->execute([$userId, date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), (int) $row['id']]);
        if ($st->rowCount() === 0) {
            throw new DomainException('邀请状态已变化，请刷新');
        }
        return $row;
    }

    public function revoke(int $id, int $actorUserId = 0): bool
    {
        $st = $this->pdo->prepare('UPDATE sc_party_invitation SET status=\'revoked\', updated_at=? WHERE id=? AND status=\'pending\'');
        $st->execute([date('Y-m-d H:i:s'), $id]);
        return $st->rowCount() > 0;
    }

    /** @return array<int,array<string,mixed>> */
    public function pendingOf(int $enterpriseId, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $st = $this->pdo->prepare('SELECT id, invite_email, invite_role, status, expires_at, created_at FROM sc_party_invitation WHERE enterprise_id = ? AND status = \'pending\' ORDER BY id DESC LIMIT ' . $limit);
        $st->execute([$enterpriseId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** 过期清理只改状态，不删行 */
    public function expireStale(int $enterpriseId): int
    {
        $st = $this->pdo->prepare('UPDATE sc_party_invitation SET status=\'expired\', updated_at=? WHERE enterprise_id=? AND status=\'pending\' AND expires_at <= ?');
        $st->execute([date('Y-m-d H:i:s'), $enterpriseId, date('Y-m-d H:i:s')]);
        return $st->rowCount();
    }
}

<?php
declare(strict_types=1);

/**
 * 角色开通编排：把"接受邀请 → KYC 门槛 → 访问策略 → 开通角色 → 审计"串成一条链路。
 * 任何一步失败都不落角色；每次决策写 sc_party_access_audit（append-only）。
 */
final class PartyRoleActivationService
{
    /** 成员角色 → 默认开通的平台角色 */
    private const MEMBER_TO_PARTY = [
        'owner' => 'enterprise',
        'admin' => 'enterprise',
        'buyer' => 'buyer',
        'seller' => 'seller',
        'viewer' => 'enterprise',
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly PdoPartyInvitationRepository $invitations,
        private readonly PdoPartyRepository $parties,
        private readonly EnterpriseKycService $kyc
    ) {
    }

    public function partyRoleFor(string $memberRole): string
    {
        if (!isset(self::MEMBER_TO_PARTY[$memberRole])) {
            throw new InvalidArgumentException('非法成员角色：' . $memberRole);
        }
        return self::MEMBER_TO_PARTY[$memberRole];
    }

    /**
     * 接受邀请并开通对应角色。
     * @return array{enterprise_id:int,member_role:string,party_role:string,activated:bool,reason:string}
     */
    public function activateFromInvitation(string $token, int $userId): array
    {
        $invitation = $this->invitations->accept($token, $userId);
        $enterpriseId = (int) $invitation['enterprise_id'];
        $memberRole = (string) $invitation['invite_role'];
        $partyRole = $this->partyRoleFor($memberRole);
        $gate = $this->kyc->roleGate($enterpriseId, $partyRole);
        if ($gate['allowed'] !== true) {
            $this->audit($enterpriseId, $userId, 'role.activate', false, 'kyc_gate:' . $gate['kyc_status']);
            return [
                'enterprise_id' => $enterpriseId,
                'member_role' => $memberRole,
                'party_role' => $partyRole,
                'activated' => false,
                'reason' => 'kyc_gate_' . $gate['kyc_status'],
            ];
        }
        $this->parties->openRole($enterpriseId, $partyRole, 'active');
        $this->audit($enterpriseId, $userId, 'role.activate', true, 'invitation:' . $invitation['id']);
        return [
            'enterprise_id' => $enterpriseId,
            'member_role' => $memberRole,
            'party_role' => $partyRole,
            'activated' => true,
            'reason' => 'ok',
        ];
    }

    /**
     * 管理员直接开通角色（不走邀请），按 PartyAccessPolicy 校验成员角色与 KYC。
     * @return array{activated:bool,reason:string}
     */
    public function activateByMember(int $enterpriseId, string $memberRole, string $targetRole, int $actorUserId): array
    {
        $kycStatus = (string) $this->kyc->status($enterpriseId)['status'];
        $policy = PartyAccessPolicy::canActivateRole($memberRole, $kycStatus, $targetRole);
        if ($policy['allowed'] !== true) {
            $this->audit($enterpriseId, $actorUserId, 'role.activate', false, $policy['reason']);
            return ['activated' => false, 'reason' => $policy['reason']];
        }
        $this->parties->openRole($enterpriseId, $targetRole, 'active');
        $this->audit($enterpriseId, $actorUserId, 'role.activate', true, 'member:' . $memberRole);
        return ['activated' => true, 'reason' => 'ok'];
    }

    /** 待办：待审核 KYC 队列（后台页用） */
    public function kycQueue(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $st = $this->pdo->prepare('SELECT enterprise_id, status, legal_name, submitted_at FROM sc_enterprise_kyc WHERE status = \'submitted\' ORDER BY submitted_at ASC LIMIT ' . $limit);
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,int> */
    public function kycStats(): array
    {
        $out = ['none' => 0, 'submitted' => 0, 'verified' => 0, 'rejected' => 0];
        try {
            foreach ($this->pdo->query('SELECT status, COUNT(*) AS c FROM sc_enterprise_kyc GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $out[(string) $r['status']] = (int) $r['c'];
            }
        } catch (Throwable) {
            // 表未建
        }
        return $out;
    }

    private function audit(int $enterpriseId, int $userId, string $action, bool $allowed, string $reason): void
    {
        try {
            $st = $this->pdo->prepare('INSERT INTO sc_party_access_audit (enterprise_id, user_id, action, allowed, reason) VALUES (?,?,?,?,?)');
            $st->execute([$enterpriseId, $userId > 0 ? $userId : null, $action, $allowed ? 1 : 0, mb_substr($reason, 0, 255)]);
        } catch (Throwable) {
            // 审计表缺失不阻断主流程
        }
    }
}

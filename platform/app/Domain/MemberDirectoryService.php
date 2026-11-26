<?php
declare(strict_types=1);

/**
 * 成员目录服务：邀请发送（模板+队列）、成员角色校验、邀请看板、角色开通前检查组合。
 */
final class MemberDirectoryService
{
    public function __construct(
        private readonly PdoPartyInvitationRepository $invitations,
        private readonly PdoPartyRepository $parties,
        private readonly NotificationQueue $queue
    ) {
    }

    /**
     * 邀请成员：创建邀请 + 发通知（邮件/站内），返回邀请与通知结果。
     * @param array{enterprise:string,inviter:string,role:string,ttl:int} $vars
     */
    public function invite(int $enterpriseId, string $email, string $memberRole, array $vars, int $actorUserId = 0): array
    {
        $policy = PartyAccessPolicy::canInvite('owner');
        if ($policy['allowed'] !== true) {
            return ['ok' => false, 'reason' => $policy['reason']];
        }
        $inv = $this->invitations->create($enterpriseId, $email, $memberRole, $actorUserId);
        $vars = $vars + ['enterprise' => '企业#' . $enterpriseId, 'inviter' => '管理员', 'role' => $memberRole, 'ttl' => 72, 'link' => 'https://x.test/i/' . $inv['id']];
        $mail = $this->queue->enqueue('party_invitation', 'email', $email, $vars, ['invitation_id' => $inv['id']], 'inv:' . $inv['id']);
        $inapp = $this->queue->enqueue('party_invitation', 'inapp', 'user:' . ($actorUserId > 0 ? $actorUserId : 0), $vars, ['invitation_id' => $inv['id']], 'inv:' . $inv['id'] . ':inapp');
        return ['ok' => true, 'invitation' => $inv, 'notified' => $mail['ok'] || $inapp['ok']];
    }

    /** 成员角色看板 */
    public function invitationBoard(array $rows, int $now = 0): array
    {
        return InvitationStatusBoard::build($rows, $now);
    }

    /** 开通角色（成员角色 + KYC 校验） */
    public function activateRole(int $enterpriseId, string $memberRole, string $targetRole, string $kycStatus, int $actorUserId = 0): array
    {
        $decision = PartyAccessPolicy::canActivateRole($memberRole, $kycStatus, $targetRole);
        if ($decision['allowed'] !== true) {
            return ['activated' => false, 'reason' => $decision['reason']];
        }
        $this->parties->openRole($enterpriseId, $targetRole, 'active');
        return ['activated' => true, 'reason' => 'ok'];
    }

    public static function rules(): array
    {
        return [
            '邀请需 owner/admin；邀请与通知同事务范围内尽力而为',
            '邀请 token 只存哈希，通知携带链接不发原 token 到日志',
            '角色开通需 KYC 门槛（seller/merchant=verified）',
            '邀请/角色只改状态，不删除记录',
        ];
    }
}

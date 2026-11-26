<?php
declare(strict_types=1);

/**
 * 主体访问策略：谁能开通角色、谁能改档案、谁能邀请成员。
 *
 * 输入只有"成员角色 + KYC 状态 + 目标角色"，输出允许/拒绝与原因，便于：
 * - 服务端在执行前统一校验；
 * - 每次决策写 sc_party_access_audit（append-only，可审计）。
 * 全平台规则集中在这里，避免散落在页面/接口。
 */
final class PartyAccessPolicy
{
    /** 成员角色（sc_enterprise_member.member_role） */
    public const MEMBER_ROLES = ['owner', 'admin', 'buyer', 'seller', 'viewer'];

    /** 可开通/管理角色开通的成员角色 */
    private const ROLE_MANAGERS = ['owner', 'admin'];

    /** 可编辑角色档案的成员角色 */
    private const PROFILE_EDITORS = ['owner', 'admin', 'buyer', 'seller'];

    /**
     * @return array{allowed:bool,reason:string}
     */
    public static function canActivateRole(string $memberRole, string $kycStatus, string $targetRole): array
    {
        if (!in_array($memberRole, self::MEMBER_ROLES, true)) {
            return ['allowed' => false, 'reason' => 'unknown_member_role'];
        }
        PartyRole::assertRole($targetRole);
        if (!in_array($memberRole, self::ROLE_MANAGERS, true)) {
            return ['allowed' => false, 'reason' => 'member_role_not_manager'];
        }
        if (!in_array($kycStatus, EnterpriseKyc::STATUSES, true)) {
            return ['allowed' => false, 'reason' => 'unknown_kyc_status'];
        }
        if (!EnterpriseKyc::roleAllowed($kycStatus, $targetRole)) {
            return ['allowed' => false, 'reason' => 'kyc_gate_' . $targetRole];
        }
        return ['allowed' => true, 'reason' => 'ok'];
    }

    public static function canEditProfile(string $memberRole, string $targetRole): array
    {
        if (!in_array($memberRole, self::MEMBER_ROLES, true)) {
            return ['allowed' => false, 'reason' => 'unknown_member_role'];
        }
        PartyRole::assertRole($targetRole);
        if (!in_array($memberRole, self::PROFILE_EDITORS, true)) {
            return ['allowed' => false, 'reason' => 'member_role_readonly'];
        }
        if ($memberRole === 'buyer' && $targetRole !== 'buyer') {
            return ['allowed' => false, 'reason' => 'buyer_can_only_edit_buyer'];
        }
        if ($memberRole === 'seller' && $targetRole !== 'seller') {
            return ['allowed' => false, 'reason' => 'seller_can_only_edit_seller'];
        }
        return ['allowed' => true, 'reason' => 'ok'];
    }

    public static function canInvite(string $memberRole): array
    {
        if (!in_array($memberRole, self::MEMBER_ROLES, true)) {
            return ['allowed' => false, 'reason' => 'unknown_member_role'];
        }
        return in_array($memberRole, self::ROLE_MANAGERS, true)
            ? ['allowed' => true, 'reason' => 'ok']
            : ['allowed' => false, 'reason' => 'member_role_not_manager'];
    }

    public static function canViewAudit(string $memberRole): bool
    {
        return in_array($memberRole, self::ROLE_MANAGERS, true);
    }

    /** @return array<int,string> 供文档/前端提示的规则清单 */
    public static function rules(): array
    {
        return [
            '仅 owner/admin 可开通角色与邀请成员',
            'seller/merchant 角色要求 KYC=verified；buyer/enterprise 在 submitted 后可用',
            'buyer 成员只能编辑买家档案，seller 成员只能编辑卖家档案',
            '所有拒绝与允许决策都应写入 sc_party_access_audit，便于合规审计',
        ];
    }
}

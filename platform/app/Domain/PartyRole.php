<?php
declare(strict_types=1);

/**
 * 商业主体角色模型：买家 / 卖家 / 商家 / 企业。
 *
 * 关键决策（对应 docs/SCALE-DATA-ARCHITECTURE-100K-10M.md）：
 * 四个角色共用 sc_enterprise 主体（同库分表），不各自建库；
 * 角色差异放进 profile 扩展表，避免 200+ 列宽表与跨库事务。
 */
final class PartyRole
{
    public const ENTERPRISE = 'enterprise';
    public const BUYER = 'buyer';
    public const SELLER = 'seller';
    public const MERCHANT = 'merchant';

    /** @var array<int,string> */
    public const ROLES = [self::ENTERPRISE, self::BUYER, self::SELLER, self::MERCHANT];

    /** @var array<string,string> 角色 => 中文名 */
    public const LABELS = [
        self::ENTERPRISE => '企业主体',
        self::BUYER => '买家',
        self::SELLER => '卖家',
        self::MERCHANT => '商家',
    ];

    /** @var array<string,string> 角色 => profile 表 */
    public const PROFILE_TABLES = [
        self::ENTERPRISE => 'sc_enterprise_profile',
        self::BUYER => 'sc_buyer_profile',
        self::SELLER => 'sc_seller_profile',
        self::MERCHANT => 'sc_merchant_profile',
    ];

    /** @var array<string,array<int,string>> 状态机 */
    public const TRANSITIONS = [
        'pending' => ['active', 'closed'],
        'active' => ['suspended', 'closed'],
        'suspended' => ['active', 'closed'],
        'closed' => [],
    ];

    public static function assertRole(string $role): void
    {
        if (!in_array($role, self::ROLES, true)) {
            throw new InvalidArgumentException('非法角色：' . $role . '（允许：' . implode('/', self::ROLES) . '）');
        }
    }

    public static function profileTable(string $role): string
    {
        self::assertRole($role);
        return self::PROFILE_TABLES[$role];
    }

    public static function label(string $role): string
    {
        self::assertRole($role);
        return self::LABELS[$role];
    }

    public static function canTransition(string $from, string $to): bool
    {
        if (!isset(self::TRANSITIONS[$from])) {
            throw new InvalidArgumentException('未知角色状态：' . $from);
        }
        return in_array($to, self::TRANSITIONS[$from], true);
    }

    public static function assertTransition(string $from, string $to): void
    {
        if (!self::canTransition($from, $to)) {
            throw new DomainException("角色状态不允许从 {$from} 变更为 {$to}");
        }
    }

    /** 多角色主体：是否同时具备买家与卖家能力（商家默认含卖家能力） */
    public static function isDualRole(array $roles): bool
    {
        $set = array_fill_keys($roles, true);
        $selling = isset($set[self::SELLER]) || isset($set[self::MERCHANT]);
        return $selling && isset($set[self::BUYER]);
    }

    /** @return array{roles:array<int,string>,count:int,dual_role:bool,profiles:array<string,string>} */
    public static function summary(array $roles): array
    {
        $valid = array_values(array_filter($roles, static fn (string $r): bool => in_array($r, self::ROLES, true)));
        $profiles = [];
        foreach ($valid as $r) {
            $profiles[$r] = self::PROFILE_TABLES[$r];
        }
        return [
            'roles' => $valid,
            'count' => count($valid),
            'dual_role' => self::isDualRole($valid),
            'profiles' => $profiles,
        ];
    }
}

<?php
declare(strict_types=1);

/** R&D 可见性策略（F3 fail-closed 默认值；成员关系未落地前 rd=own/none）。 */
final class RndVisibilityPolicy
{
    public const SCOPE_ALL = 'all';
    public const SCOPE_OWN = 'own';
    public const SCOPE_NONE = 'none';

    public static function financeScope(string $role, bool $hasOwnMembership = false): string
    {
        if ($role === 'admin' || $role === 'finance') {
            return self::SCOPE_ALL;
        }
        if ($role === 'rd') {
            return $hasOwnMembership ? self::SCOPE_OWN : self::SCOPE_NONE;
        }
        return self::SCOPE_NONE;
    }

    public static function canViewFinance(string $role, bool $hasOwnMembership = false): bool
    {
        return self::financeScope($role, $hasOwnMembership) !== self::SCOPE_NONE;
    }

    public static function canViewAllFinance(string $role): bool
    {
        return self::financeScope($role) === self::SCOPE_ALL;
    }

    public static function canExportFinance(string $role): bool
    {
        return self::canViewAllFinance($role);
    }
}

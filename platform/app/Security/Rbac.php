<?php
declare(strict_types=1);

/**
 * 角色-权限矩阵。页面/路由只问 can()，不判断 role 字符串。
 */
final class Rbac
{
    /** @var array<string, array<int, string>> */
    private const PERMISSIONS = [
        'buyer' => ['catalog.view', 'bom.upload', 'quote.create', 'listing.create', 'listing.view', 'settlement.view', 'order.view', 'trace.view', 'issue.view', 'issue.create', 'task.view'],
        'seller' => ['catalog.view', 'listing.create', 'listing.view', 'quote.create', 'order.view', 'settlement.view', 'bom.upload', 'trace.view', 'issue.view', 'issue.create', 'task.view'],
        'qc' => ['catalog.view', 'qc.report', 'order.view', 'trace.view', 'issue.view', 'issue.create', 'task.view'],
        'finance' => ['order.view', 'settlement.view', 'settlement.approve', 'trace.view', 'issue.view', 'task.view', 'rnd.finance.view', 'trade.insight.view'],
        'rd' => ['rnd.view', 'rnd.manage', 'rnd.member.manage', 'npi.view', 'catalog.view', 'trace.view', 'issue.view', 'issue.create', 'task.view'],
        'npi' => ['npi.view', 'npi.manage', 'rnd.view', 'catalog.view', 'trace.view', 'issue.view', 'issue.create', 'task.view'],
        'admin' => ['*'],
    ];

    /** @var array<string, string> */
    private const LABELS = [
        'buyer' => '买家',
        'seller' => '卖家',
        'qc' => '质检',
        'finance' => '财务',
        'rd' => '研发',
        'npi' => 'NPI 管理',
        'admin' => '管理员',
    ];

    public static function can(string $role, string $permission): bool
    {
        $perms = self::PERMISSIONS[$role] ?? [];
        return in_array('*', $perms, true) || in_array($permission, $perms, true);
    }

    public static function label(string $role): string
    {
        return self::LABELS[$role] ?? $role;
    }

    /** 买 / 卖能力不是固定角色：买家可卖、卖家可买。@return array<int,string> */
    public static function tradeCapabilities(string $role): array
    {
        return match ($role) {
            'buyer', 'seller' => ['buy', 'sell'],
            'admin' => ['buy', 'sell', 'operate'],
            default => ['buy'],
        };
    }

    /** @return array<int, string> */
    public static function roles(): array
    {
        return array_keys(self::PERMISSIONS);
    }

    /** @return array<string, array<int, string>> */
    public static function matrix(): array
    {
        return self::PERMISSIONS;
    }
}

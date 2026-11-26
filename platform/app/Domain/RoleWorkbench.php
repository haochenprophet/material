<?php
declare(strict_types=1);

/**
 * 工作台角色视图：不同商业角色进入工作台看到不同模块（买家/卖家/商家/企业）。
 * 页面与服务端共用同一份配置，避免二次维护。
 */
final class RoleWorkbench
{
    private const MODULES = [
        'buyer' => [
            ['key' => 'rfq', 'label' => '采购需求', 'href' => '/enterprise', 'icon' => 'file'],
            ['key' => 'quotes', 'label' => '比价报价', 'href' => '/enterprise/followup', 'icon' => 'search'],
            ['key' => 'orders', 'label' => '我的订单', 'href' => '/account', 'icon' => 'box'],
            ['key' => 'suppliers', 'label' => '供应商库', 'href' => '/suppliers', 'icon' => 'user'],
            ['key' => 'messages', 'label' => '消息', 'href' => '/messages', 'icon' => 'chat'],
        ],
        'seller' => [
            ['key' => 'listings', 'label' => '我的物料', 'href' => '/seller/listings', 'icon' => 'list'],
            ['key' => 'quotes', 'label' => '报价管理', 'href' => '/seller', 'icon' => 'file'],
            ['key' => 'orders', 'label' => '销售订单', 'href' => '/seller', 'icon' => 'box'],
            ['key' => 'kyc', 'label' => '卖家认证', 'href' => '/seller/kyc', 'icon' => 'check'],
            ['key' => 'settlement', 'label' => '结算发票', 'href' => '/seller/settlements', 'icon' => 'card'],
        ],
        'merchant' => [
            ['key' => 'store', 'label' => '店铺装修', 'href' => '/merchant', 'icon' => 'box'],
            ['key' => 'listings', 'label' => '商品物料', 'href' => '/seller/listings', 'icon' => 'list'],
            ['key' => 'orders', 'label' => '商家订单', 'href' => '/seller', 'icon' => 'truck'],
            ['key' => 'commission', 'label' => '佣金规则', 'href' => '/seller/settlements', 'icon' => 'card'],
            ['key' => 'store_status', 'label' => '店铺状态', 'href' => '/merchant', 'icon' => 'settings'],
        ],
        'enterprise' => [
            ['key' => 'members', 'label' => '成员权限', 'href' => '/account', 'icon' => 'user'],
            ['key' => 'kyc', 'label' => '企业实名', 'href' => '/enterprises', 'icon' => 'check'],
            ['key' => 'projects', 'label' => '项目中心', 'href' => '/projects', 'icon' => 'file'],
            ['key' => 'analytics', 'label' => '经营数据', 'href' => '/analytics', 'icon' => 'list'],
            ['key' => 'support', 'label' => '客户服务', 'href' => '/support', 'icon' => 'chat'],
        ],
    ];

    public static function modules(string $role): array
    {
        PartyRole::assertRole($role);
        return self::MODULES[$role] ?? [];
    }

    /**
     * 多角色工作台：默认展示主角色模块，附角色切换。
     * @param array<int,string> $roles
     * @return array{active:string,tabs:array<int,array{role:string,label:string,count:int}>,modules:array<int,array<string,string>>}
     */
    public static function forRoles(array $roles): array
    {
        $valid = array_values(array_filter($roles, static fn (string $r): bool => in_array($r, PartyRole::ROLES, true)));
        if ($valid === []) {
            $valid = ['enterprise'];
        }
        $active = $valid[0];
        $tabs = [];
        foreach ($valid as $r) {
            $tabs[] = ['role' => $r, 'label' => PartyRole::label($r), 'count' => count(self::modules($r))];
        }
        return ['active' => $active, 'tabs' => $tabs, 'modules' => self::modules($active)];
    }

    /** 判断模块是否对角色可见（页面/接口鉴权用） */
    public static function canSee(string $role, string $moduleKey): bool
    {
        foreach (self::modules($role) as $m) {
            if ($m['key'] === $moduleKey) {
                return true;
            }
        }
        return false;
    }

    public static function summary(): array
    {
        $out = [];
        foreach (PartyRole::ROLES as $role) {
            $out[$role] = count(self::MODULES[$role] ?? []);
        }
        return $out;
    }
}

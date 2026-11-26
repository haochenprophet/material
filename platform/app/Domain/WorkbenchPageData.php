<?php
declare(strict_types=1);

/**
 * 工作台页面数据：把 RoleWorkbench 的模块配置与角色 KPI 组合成页面可直接渲染的结构。
 * 有库则读 360/指标；无库返回空态，页面不报错。
 */
final class WorkbenchPageData
{
    /**
     * @param array<int,string> $roles 当前主体拥有的角色
     * @param array<string,mixed>|null $summary PdoEnterprise360Repository::summary() 结果
     * @return array{active:string,tabs:array<int,array<string,mixed>>,modules:array<int,array<string,string>>,kpis:array<int,array{label:string,value:string,hint:string}>,empty:bool}
     */
    public static function build(array $roles, ?array $summary, string $preferredRole = ''): array
    {
        $wb = RoleWorkbench::forRoles($roles);
        $active = in_array($preferredRole, PartyRole::ROLES, true) ? $preferredRole : $wb['active'];
        $modules = RoleWorkbench::modules($active);
        $kpis = [];
        $empty = $summary === null;
        if ($summary !== null) {
            $ent = (array) ($summary['enterprise'] ?? []);
            $metric = is_array($summary['latest_metric'] ?? null) ? $summary['latest_metric'] : [];
            $kyc = is_array($summary['kyc'] ?? null) ? (string) $summary['kyc']['status'] : 'none';
            $kpis[] = ['label' => '企业规模', 'value' => (string) ($ent['scale'] ?? '—'), 'hint' => (int) ($ent['employee_count'] ?? 0) . ' 人'];
            $kpis[] = ['label' => '实名认证', 'value' => $kyc, 'hint' => $kyc === 'verified' ? '可开通卖家/商家' : '待完善'];
            $kpis[] = ['label' => '已开通角色', 'value' => (string) (int) ($summary['role_count'] ?? 0), 'hint' => implode('/', array_column((array) ($summary['roles'] ?? []), 'role'))];
            $kpis[] = ['label' => '近 30 天 GMV', 'value' => '¥' . number_format((float) ($metric['gmv'] ?? 0), 2), 'hint' => (int) ($metric['order_count'] ?? 0) . ' 单'];
        } else {
            $kpis[] = ['label' => '企业规模', 'value' => '—', 'hint' => '未绑定企业或未登录'];
            $kpis[] = ['label' => '实名认证', 'value' => 'none', 'hint' => '登录后可查看'];
            $kpis[] = ['label' => '已开通角色', 'value' => '0', 'hint' => '—'];
            $kpis[] = ['label' => '近 30 天 GMV', 'value' => '¥0.00', 'hint' => '0 单'];
        }
        return ['active' => $active, 'tabs' => $wb['tabs'], 'modules' => $modules, 'kpis' => $kpis, 'empty' => $empty];
    }
}

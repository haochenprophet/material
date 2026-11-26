<?php
declare(strict_types=1);

/**
 * 工作台服务：角色视图 + 页面数据 + 卖家订单页 + 移动端视口预算组合。
 */
final class WorkbenchService
{
    /**
     * @param array<int,string> $roles
     * @param array<string,mixed>|null $summary 360 摘要
     * @param array<int,array<string,mixed>> $orders 卖家订单读模型行
     */
    public function buyerSellerView(array $roles, ?array $summary, array $orders = [], int $sellerId = 0): array
    {
        return [
            'page' => WorkbenchPageData::build($roles, $summary),
            'seller_orders' => SellerOrderPageData::build($orders, $sellerId),
            'modules' => RoleWorkbench::summary(),
        ];
    }

    /** 移动端验收：默认 390px、2 列、44px 点击区、卡片列表 */
    public function mobileCheck(int $viewport = ViewportBudget::MOBILE_WIDTH, int $columns = 2, int $tap = 44, bool $table = false): array
    {
        return ViewportBudget::check(['viewport' => $viewport, 'columns' => $columns, 'card_min_width' => 180, 'tap_target' => $tap, 'table' => $table]);
    }

    /** 角色可见性校验（页面/接口鉴权用） */
    public function canSee(string $role, string $moduleKey): bool
    {
        return RoleWorkbench::canSee($role, $moduleKey);
    }

    public static function rules(): array
    {
        return [
            '工作台按角色返回模块，不堆叠全部功能',
            '卖家订单只读读模型，买家名称脱敏',
            '移动端 390px 基线：≤2 列、点击区 ≥44px',
            '表格 <720px 转卡片列表',
        ];
    }
}

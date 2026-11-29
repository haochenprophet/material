<?php
declare(strict_types=1);

/**
 * 左侧主导航：Apple 式低噪音信息架构，四组分类。
 * 技术与资源 / 商业角色 / 后台与数据 / 其他
 */
final class CuiSidebar
{
    /** @return array<int, array{title:string,items:array<int,array{label:string,href:string,icon:string,key:string}>}> */
    public static function groups(string $variant = 'buyer'): array
    {
        $tech = [
            ['label' => '首页', 'href' => '/', 'icon' => 'home', 'key' => 'home'],
            ['label' => '品类寻料', 'href' => '/search', 'icon' => 'search', 'key' => 'search'],
            ['label' => '物料商城', 'href' => '/shops', 'icon' => 'box', 'key' => 'shops'],
            ['label' => '旧库料号', 'href' => '/category/resistor/parts', 'icon' => 'file', 'key' => 'legacy'],
            ['label' => 'BOM 配单', 'href' => '/bom', 'icon' => 'upload', 'key' => 'bom'],
            ['label' => '需求中心', 'href' => '/demands', 'icon' => 'list', 'key' => 'demands'],
            ['label' => '项目中心', 'href' => '/projects', 'icon' => 'file', 'key' => 'projects'],
            ['label' => '供应链', 'href' => '/supply-chain', 'icon' => 'box', 'key' => 'supply'],
            ['label' => 'API / 技术资源', 'href' => '/developers', 'icon' => 'scan', 'key' => 'developers'],
            ['label' => 'UI 组件库', 'href' => '/ui', 'icon' => 'card', 'key' => 'ui'],
        ];

        if ($variant === 'admin') {
            $commercial = [
                ['label' => '买家视图', 'href' => '/orders/SO-20261124-0081', 'icon' => 'user', 'key' => 'admin-buyer'],
                ['label' => '企业采购', 'href' => '/enterprise', 'icon' => 'box', 'key' => 'admin-enterprise'],
                ['label' => '卖家工作台', 'href' => '/seller', 'icon' => 'home', 'key' => 'admin-seller'],
                ['label' => '商家入驻', 'href' => '/merchant', 'icon' => 'user', 'key' => 'admin-merchant'],
                ['label' => '商家商城', 'href' => '/shop/hqb-industrial', 'icon' => 'box', 'key' => 'admin-shop'],
            ];
            $backend = [
                ['label' => '运营总览', 'href' => '/admin/orders', 'icon' => 'home', 'key' => 'admin'],
                ['label' => '订单服务', 'href' => '/admin/orders', 'icon' => 'list', 'key' => 'admin-orders'],
                ['label' => '提报审核', 'href' => '/admin/listings', 'icon' => 'check', 'key' => 'admin-review'],
                ['label' => '质量分析', 'href' => '/quality/analytics', 'icon' => 'check', 'key' => 'admin-quality-analytics'],
                ['label' => '信用 / 商家', 'href' => '/admin/credits', 'icon' => 'card', 'key' => 'admin-credits'],
                ['label' => '商家认证', 'href' => '/admin/kyc', 'icon' => 'user', 'key' => 'admin-kyc'],
                ['label' => '沙箱支付', 'href' => '/admin/payments', 'icon' => 'card', 'key' => 'admin-payments'],
                ['label' => '对账中心', 'href' => '/finance/reconciliation', 'icon' => 'check', 'key' => 'admin-reconciliation'],
                ['label' => '发票税务', 'href' => '/finance/invoices', 'icon' => 'file', 'key' => 'admin-invoices'],
                ['label' => '佣金规则', 'href' => '/admin/commission', 'icon' => 'settings', 'key' => 'admin-commission'],
                ['label' => '盈利驾驶舱', 'href' => '/admin/profitability', 'icon' => 'card', 'key' => 'admin-profitability'],
                ['label' => '服务收入', 'href' => '/admin/service-charges', 'icon' => 'card', 'key' => 'admin-service-charges'],
                ['label' => '通知队列', 'href' => '/admin/notifications', 'icon' => 'chat', 'key' => 'admin-notifications'],
                ['label' => '库存账本', 'href' => '/ops/stock', 'icon' => 'box', 'key' => 'ops-stock'],
                ['label' => 'API Token', 'href' => '/admin/api-tokens', 'icon' => 'scan', 'key' => 'admin-api-tokens'],
                ['label' => '品类管理', 'href' => '/admin/categories', 'icon' => 'settings', 'key' => 'admin-categories'],
                ['label' => '品类数据质量', 'href' => '/admin/category-quality', 'icon' => 'check', 'key' => 'admin-quality'],
                ['label' => '版本 / 运维', 'href' => '/trace', 'icon' => 'settings', 'key' => 'admin-ops'],
            ];
        } elseif ($variant === 'seller') {
            $commercial = [
                ['label' => '卖家工作台', 'href' => '/seller', 'icon' => 'home', 'key' => 'seller'],
                ['label' => '买家视角', 'href' => '/orders/SO-20261124-0081', 'icon' => 'user', 'key' => 'seller-buyer'],
                ['label' => '企业采购', 'href' => '/enterprise', 'icon' => 'box', 'key' => 'seller-enterprise'],
                ['label' => '商家认证', 'href' => '/seller/kyc', 'icon' => 'user', 'key' => 'seller-kyc'],
                ['label' => '我的商城', 'href' => '/shop/hqb-industrial', 'icon' => 'box', 'key' => 'seller-shop'],
            ];
            $backend = [
                ['label' => '我的提报', 'href' => '/seller/listings', 'icon' => 'list', 'key' => 'seller-listings'],
                ['label' => '提报物料', 'href' => '/seller/listings/new', 'icon' => 'upload', 'key' => 'seller-new'],
                ['label' => '物料图片', 'href' => '/seller/images', 'icon' => 'camera', 'key' => 'seller-images'],
                ['label' => '结算 / 发票', 'href' => '/seller/settlements', 'icon' => 'card', 'key' => 'seller-settle'],
                ['label' => '版本 / 回溯', 'href' => '/trace', 'icon' => 'settings', 'key' => 'seller-trace'],
            ];
        } elseif ($variant === 'ops') {
            $commercial = [
                ['label' => '质检工作台', 'href' => '/pda', 'icon' => 'check', 'key' => 'qc'],
                ['label' => '订单服务', 'href' => '/admin/orders', 'icon' => 'list', 'key' => 'ops-orders'],
            ];
            $backend = [
                ['label' => '待检任务', 'href' => '/qc/QC-20261124-018', 'icon' => 'check', 'key' => 'qc-task'],
                ['label' => '拣货 / 库位', 'href' => '/ops/pick/P-1024', 'icon' => 'box', 'key' => 'qc-batch'],
                ['label' => '版本 / 运维', 'href' => '/trace', 'icon' => 'settings', 'key' => 'ops-trace'],
            ];
        } else {
            $commercial = [
                ['label' => '买家中心', 'href' => '/account', 'icon' => 'user', 'key' => 'buyer'],
                ['label' => '企业采购', 'href' => '/enterprise', 'icon' => 'box', 'key' => 'enterprise'],
                ['label' => '卖家中心', 'href' => '/seller', 'icon' => 'home', 'key' => 'seller'],
                ['label' => '商家入驻', 'href' => '/merchant', 'icon' => 'user', 'key' => 'merchant'],
                ['label' => '商家商城', 'href' => '/shop/hqb-industrial', 'icon' => 'box', 'key' => 'merchant-shop'],
            ];
            $backend = [
                ['label' => '我的订单', 'href' => '/orders/SO-20261124-0081', 'icon' => 'list', 'key' => 'orders'],
                ['label' => '项目 / BOM', 'href' => '/bom', 'icon' => 'file', 'key' => 'projects-bom'],
                ['label' => '数据 / 追溯', 'href' => '/trace', 'icon' => 'scan', 'key' => 'trace'],
            ];
        }

        $backend[] = ['label' => '问题中心', 'href' => '/issues', 'icon' => 'list', 'key' => 'issues'];
        $backend[] = ['label' => '提报问题', 'href' => '/issues/new', 'icon' => 'upload', 'key' => 'issue-new'];
        $backend[] = ['label' => '问题看板', 'href' => '/issues/board', 'icon' => 'list', 'key' => 'issue-board'];
        $backend[] = ['label' => '全部问题一览', 'href' => '/issues/overview', 'icon' => 'list', 'key' => 'issue-overview'];
        $backend[] = ['label' => '问题追踪', 'href' => '/issues/trace', 'icon' => 'scan', 'key' => 'issue-trace'];
        $backend[] = ['label' => '问题报告', 'href' => '/issues/report', 'icon' => 'scan', 'key' => 'issue-report'];

        $other = [
            ['label' => '我的项目', 'href' => '/bom', 'icon' => 'file', 'key' => 'other-projects'],
            ['label' => '订单服务', 'href' => '/orders/SO-20261124-0081', 'icon' => 'list', 'key' => 'other-orders'],
            ['label' => '帮助 / 文档', 'href' => '/service', 'icon' => 'file', 'key' => 'service'],
            ['label' => '多端 / 设备', 'href' => '/ui', 'icon' => 'scan', 'key' => 'other-device'],
            ['label' => '关于 / 版本', 'href' => '/trace', 'icon' => 'settings', 'key' => 'other-about'],
        ];

        return [
            ['title' => '技术与资源', 'items' => $tech],
            ['title' => '商业角色', 'items' => $commercial],
            ['title' => '后台与数据', 'items' => $backend],
            ['title' => '其他', 'items' => $other],
        ];
    }

    /** @return array<int, array{label:string, href:string, icon:string, key:string}> */
    public static function items(string $variant = 'buyer'): array
    {
        $out = [];
        foreach (self::groups($variant) as $group) {
            foreach ($group['items'] as $item) { $out[] = $item; }
        }
        return $out;
    }

    public static function render(string $active, string $variant = 'buyer'): string
    {
        $html = '<aside class="app-sidebar" id="appSidebar" aria-label="主导航">';
        $html .= '<a class="brand" href="' . Cui::url('/') . '"><em></em>' . CuiHtml::e(APP_NAME) . '</a>';
        foreach (self::groups($variant) as $group) {
            if ($group['items'] === []) { continue; }
            $html .= '<details class="side-group" open><summary class="side-group-title">' . CuiHtml::e($group['title']) . '</summary>';
            foreach ($group['items'] as $item) {
                $isActive = Cui::isActive($active, $item['key']);
                $html .= '<a class="side-item' . ($isActive ? ' active' : '') . '" href="' . Cui::url($item['href']) . '"' . ($isActive ? ' aria-current="page"' : '') . '>';
                $html .= Cui::icon($item['icon']) . '<span>' . CuiHtml::e($item['label']) . '</span></a>';
            }
            $html .= '</details>';
        }
        $html .= '<div class="side-foot">';
        $html .= '<a href="' . Cui::url('/seller') . '">卖家中心</a><br>';
        $html .= '<a href="' . Cui::url('/admin/orders') . '">运营后台</a><br>';
        $html .= '<a href="' . Cui::url('/trace') . '">版本 / 回溯</a>';
        $html .= '</div></aside>';
        return $html;
    }
}

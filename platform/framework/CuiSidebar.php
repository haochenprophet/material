<?php
declare(strict_types=1);

/**
 * 左侧主导航：Apple 式低噪音信息架构，四组分类。
 * 技术与资源 / 商业角色 / 后台与数据 / 其他
 *
 * label 存的是多语言键（i18n/locales/*.php），render() 时翻译；
 * groups()/items() 保持纯数据，便于测试与前端复用。
 */
final class CuiSidebar
{
    /** @return array<int, array{title:string,items:array<int,array{label:string,href:string,icon:string,key:string}>}> */
    public static function groups(string $variant = 'buyer'): array
    {
        $tech = [
            ['label' => 'nav.home', 'href' => '/', 'icon' => 'home', 'key' => 'home'],
            ['label' => 'nav.global_search', 'href' => '/search/all', 'icon' => 'search', 'key' => 'search'],
            ['label' => 'nav.shops', 'href' => '/shops', 'icon' => 'box', 'key' => 'shops'],
            ['label' => 'nav.legacy', 'href' => '/category/resistor/parts', 'icon' => 'file', 'key' => 'legacy'],
            ['label' => 'nav.bom', 'href' => '/bom', 'icon' => 'upload', 'key' => 'bom'],
            ['label' => 'nav.demands', 'href' => '/demands', 'icon' => 'list', 'key' => 'demands'],
            ['label' => 'side.projects', 'href' => '/projects', 'icon' => 'file', 'key' => 'projects'],
            ['label' => 'nav.supply', 'href' => '/supply-chain', 'icon' => 'box', 'key' => 'supply'],
            ['label' => 'side.developers', 'href' => '/developers', 'icon' => 'scan', 'key' => 'developers'],
            ['label' => 'side.ui', 'href' => '/ui', 'icon' => 'card', 'key' => 'ui'],
        ];

        if ($variant === 'admin') {
            $commercial = [
                ['label' => 'side.admin_buyer', 'href' => '/orders/SO-20261124-0081', 'icon' => 'user', 'key' => 'admin-buyer'],
                ['label' => 'nav.enterprise', 'href' => '/enterprise', 'icon' => 'box', 'key' => 'admin-enterprise'],
                ['label' => 'side.seller_workbench', 'href' => '/seller', 'icon' => 'home', 'key' => 'admin-seller'],
                ['label' => 'nav.merchant', 'href' => '/merchant', 'icon' => 'user', 'key' => 'admin-merchant'],
                ['label' => 'side.merchant_shop', 'href' => '/shop/hqb-industrial', 'icon' => 'box', 'key' => 'admin-shop'],
            ];
            $backend = [
                ['label' => 'side.admin_overview', 'href' => '/admin/orders', 'icon' => 'home', 'key' => 'admin'],
                ['label' => 'side.orders_service', 'href' => '/admin/orders', 'icon' => 'list', 'key' => 'admin-orders'],
                ['label' => 'side.admin_review', 'href' => '/admin/listings', 'icon' => 'check', 'key' => 'admin-review'],
                ['label' => 'side.quality_analytics', 'href' => '/quality/analytics', 'icon' => 'check', 'key' => 'admin-quality-analytics'],
                ['label' => 'side.admin_credits', 'href' => '/admin/credits', 'icon' => 'card', 'key' => 'admin-credits'],
                ['label' => 'side.admin_kyc', 'href' => '/admin/kyc', 'icon' => 'user', 'key' => 'admin-kyc'],
                ['label' => 'side.admin_payments', 'href' => '/admin/payments', 'icon' => 'card', 'key' => 'admin-payments'],
                ['label' => 'side.reconciliation', 'href' => '/finance/reconciliation', 'icon' => 'check', 'key' => 'admin-reconciliation'],
                ['label' => 'side.invoices', 'href' => '/finance/invoices', 'icon' => 'file', 'key' => 'admin-invoices'],
                ['label' => 'side.commission', 'href' => '/admin/commission', 'icon' => 'settings', 'key' => 'admin-commission'],
                ['label' => 'side.profitability', 'href' => '/admin/profitability', 'icon' => 'card', 'key' => 'admin-profitability'],
                ['label' => 'side.service_charges', 'href' => '/admin/service-charges', 'icon' => 'card', 'key' => 'admin-service-charges'],
                ['label' => 'side.notifications', 'href' => '/admin/notifications', 'icon' => 'chat', 'key' => 'admin-notifications'],
                ['label' => 'side.stock_ledger', 'href' => '/ops/stock', 'icon' => 'box', 'key' => 'ops-stock'],
                ['label' => 'side.api_tokens', 'href' => '/admin/api-tokens', 'icon' => 'scan', 'key' => 'admin-api-tokens'],
                ['label' => 'side.categories', 'href' => '/admin/categories', 'icon' => 'settings', 'key' => 'admin-categories'],
                ['label' => 'side.category_quality', 'href' => '/admin/category-quality', 'icon' => 'check', 'key' => 'admin-quality'],
                ['label' => 'side.ops', 'href' => '/trace', 'icon' => 'settings', 'key' => 'admin-ops'],
            ];
        } elseif ($variant === 'seller') {
            $commercial = [
                ['label' => 'side.seller_workbench', 'href' => '/seller', 'icon' => 'home', 'key' => 'seller'],
                ['label' => 'side.seller_buyer', 'href' => '/orders/SO-20261124-0081', 'icon' => 'user', 'key' => 'seller-buyer'],
                ['label' => 'nav.enterprise', 'href' => '/enterprise', 'icon' => 'box', 'key' => 'seller-enterprise'],
                ['label' => 'side.seller_kyc', 'href' => '/seller/kyc', 'icon' => 'user', 'key' => 'seller-kyc'],
                ['label' => 'side.my_shop', 'href' => '/shop/hqb-industrial', 'icon' => 'box', 'key' => 'seller-shop'],
            ];
            $backend = [
                ['label' => 'side.my_listings', 'href' => '/seller/listings', 'icon' => 'list', 'key' => 'seller-listings'],
                ['label' => 'side.new_listing', 'href' => '/seller/listings/new', 'icon' => 'upload', 'key' => 'seller-new'],
                ['label' => 'side.images', 'href' => '/seller/images', 'icon' => 'camera', 'key' => 'seller-images'],
                ['label' => 'side.settlement', 'href' => '/seller/settlements', 'icon' => 'card', 'key' => 'seller-settle'],
                ['label' => 'side.trace', 'href' => '/trace', 'icon' => 'settings', 'key' => 'seller-trace'],
            ];
        } elseif ($variant === 'ops') {
            $commercial = [
                ['label' => 'side.qc_workbench', 'href' => '/pda', 'icon' => 'check', 'key' => 'qc'],
                ['label' => 'side.orders_service', 'href' => '/admin/orders', 'icon' => 'list', 'key' => 'ops-orders'],
            ];
            $backend = [
                ['label' => 'side.qc_task', 'href' => '/qc/QC-20261124-018', 'icon' => 'check', 'key' => 'qc-task'],
                ['label' => 'side.pick', 'href' => '/ops/pick/P-1024', 'icon' => 'box', 'key' => 'qc-batch'],
                ['label' => 'side.ops', 'href' => '/trace', 'icon' => 'settings', 'key' => 'ops-trace'],
            ];
        } else {
            $commercial = [
                ['label' => 'side.buyer_center', 'href' => '/account', 'icon' => 'user', 'key' => 'buyer'],
                ['label' => 'nav.enterprise', 'href' => '/enterprise', 'icon' => 'box', 'key' => 'enterprise'],
                ['label' => 'side.seller_center', 'href' => '/seller', 'icon' => 'home', 'key' => 'seller'],
                ['label' => 'nav.merchant', 'href' => '/merchant', 'icon' => 'user', 'key' => 'merchant'],
                ['label' => 'side.merchant_shop', 'href' => '/shop/hqb-industrial', 'icon' => 'box', 'key' => 'merchant-shop'],
            ];
            $backend = [
                ['label' => 'nav.orders', 'href' => '/orders/SO-20261124-0081', 'icon' => 'list', 'key' => 'orders'],
                ['label' => 'side.projects_bom', 'href' => '/bom', 'icon' => 'file', 'key' => 'projects-bom'],
                ['label' => 'side.trace', 'href' => '/trace', 'icon' => 'scan', 'key' => 'trace'],
            ];
        }

        $backend[] = ['label' => 'nav.issues', 'href' => '/issues', 'icon' => 'list', 'key' => 'issues'];
        $backend[] = ['label' => 'nav.issue_new', 'href' => '/issues/new', 'icon' => 'upload', 'key' => 'issue-new'];
        $backend[] = ['label' => 'nav.issue_board', 'href' => '/issues/board', 'icon' => 'list', 'key' => 'issue-board'];
        $backend[] = ['label' => 'nav.issue_overview', 'href' => '/issues/overview', 'icon' => 'list', 'key' => 'issue-overview'];
        $backend[] = ['label' => 'nav.issue_trace', 'href' => '/issues/trace', 'icon' => 'scan', 'key' => 'issue-trace'];
        $backend[] = ['label' => 'nav.issue_report', 'href' => '/issues/report', 'icon' => 'scan', 'key' => 'issue-report'];
        $backend[] = ['label' => 'nav.task_center', 'href' => '/task-center', 'icon' => 'check', 'key' => 'tasks'];

        $other = [
            ['label' => 'side.other_projects', 'href' => '/bom', 'icon' => 'file', 'key' => 'other-projects'],
            ['label' => 'side.orders_service', 'href' => '/orders/SO-20261124-0081', 'icon' => 'list', 'key' => 'other-orders'],
            ['label' => 'side.help', 'href' => '/service', 'icon' => 'file', 'key' => 'service'],
            ['label' => 'side.device', 'href' => '/ui', 'icon' => 'scan', 'key' => 'other-device'],
            ['label' => 'side.about', 'href' => '/trace', 'icon' => 'settings', 'key' => 'other-about'],
        ];

        $groups = [
            ['title' => 'side.group.tech', 'items' => $tech],
            ['title' => 'side.group.commercial', 'items' => $commercial],
            ['title' => 'side.group.backend', 'items' => $backend],
            ['title' => 'side.group.other', 'items' => $other],
        ];

        if ($variant === 'admin') {
            $rnd = [
                ['label' => 'side.rnd', 'href' => '/rnd', 'icon' => 'check', 'key' => 'rnd'],
                ['label' => 'side.rnd_programs', 'href' => '/rnd/programs', 'icon' => 'file', 'key' => 'rnd-programs'],
                ['label' => 'side.rnd_projects', 'href' => '/rnd/projects', 'icon' => 'list', 'key' => 'rnd-projects'],
                ['label' => 'side.rnd_requirements', 'href' => '/rnd/requirements', 'icon' => 'list', 'key' => 'rnd-requirements'],
                ['label' => 'side.rnd_disciplines', 'href' => '/rnd/disciplines', 'icon' => 'scan', 'key' => 'rnd-disciplines'],
                ['label' => 'side.rnd_defects', 'href' => '/rnd/defects', 'icon' => 'alert', 'key' => 'rnd-defects'],
                ['label' => 'side.rnd_iterations', 'href' => '/rnd/iterations', 'icon' => 'scan', 'key' => 'rnd-iterations'],
                ['label' => 'side.rnd_releases', 'href' => '/rnd/releases', 'icon' => 'upload', 'key' => 'rnd-releases'],
                ['label' => 'side.rnd_integration', 'href' => '/rnd/integration', 'icon' => 'settings', 'key' => 'rnd-integration'],
                ['label' => 'side.rnd_final_items', 'href' => '/rnd/final-items', 'icon' => 'check', 'key' => 'rnd-final-items'],
                ['label' => 'side.rnd_excellence', 'href' => '/rnd/excellence', 'icon' => 'scan', 'key' => 'rnd-excellence'],
                ['label' => 'side.rnd_metrics', 'href' => '/rnd/metrics', 'icon' => 'scan', 'key' => 'rnd-metrics'],
            ];
            array_splice($groups, 2, 0, [['title' => 'side.group.rnd', 'items' => $rnd]]);
            $npi = [
                ['label' => 'side.laptop_npi', 'href' => '/laptop-npi', 'icon' => 'chip', 'key' => 'laptop-npi'],
                ['label' => 'side.laptop_npi_programs', 'href' => '/laptop-npi/programs', 'icon' => 'list', 'key' => 'laptop-npi-programs'],
                ['label' => 'side.laptop_npi_readiness', 'href' => '/laptop-npi/readiness', 'icon' => 'scan', 'key' => 'laptop-npi-readiness'],
                ['label' => 'side.laptop_npi_templates', 'href' => '/laptop-npi/templates', 'icon' => 'file', 'key' => 'laptop-npi-templates'],
                ['label' => 'side.laptop_npi_knowledge', 'href' => '/laptop-npi/knowledge', 'icon' => 'search', 'key' => 'laptop-npi-knowledge'],
                ['label' => 'side.laptop_npi_integration', 'href' => '/laptop-npi/integration', 'icon' => 'settings', 'key' => 'laptop-npi-integration'],
            ];
            array_splice($groups, 3, 0, [['title' => 'side.group.laptop_npi', 'items' => $npi]]);
        }

        // 数据层直接产出可直接展示的文案：groups()/items() 的调用方（测试、
        // 前端复用、站点地图）拿到的都是当前语言的可读字符串，而不是键名。
        foreach ($groups as $gi => $group) {
            $groups[$gi]['title'] = t($group['title']);
            foreach ($group['items'] as $ii => $item) {
                $groups[$gi]['items'][$ii]['label'] = t($item['label']);
            }
        }

        return $groups;
    }

    /** @return array<int, array{label:string, href:string, icon:string, key:string}> */
    public static function items(string $variant = 'buyer'): array
    {
        $out = [];
        foreach (self::groups($variant) as $group) {
            foreach ($group['items'] as $item) {
                $out[] = $item;
            }
        }
        return $out;
    }

    public static function render(string $active, string $variant = 'buyer'): string
    {
        $html = '<aside class="app-sidebar" id="appSidebar" aria-label="' . te('aria.main_nav') . '">';
        $html .= '<a class="brand" href="' . Cui::url('/') . '"><em></em>' . CuiHtml::e(APP_NAME) . '</a>';
        foreach (self::groups($variant) as $group) {
            if ($group['items'] === []) {
                continue;
            }
            $html .= '<details class="side-group" open><summary class="side-group-title">' . CuiHtml::e($group['title']) . '</summary>';
            foreach ($group['items'] as $item) {
                $isActive = Cui::isActive($active, $item['key']);
                $html .= '<a class="side-item' . ($isActive ? ' active' : '') . '" href="' . Cui::url($item['href']) . '"' . ($isActive ? ' aria-current="page"' : '') . '>';
                $html .= Cui::icon($item['icon']) . '<span>' . CuiHtml::e($item['label']) . '</span></a>';
            }
            $html .= '</details>';
        }
        // 语言菜单（移动端的主菜单就是侧栏，这里必须有入口）
        $html .= I18n::menuSection();
        $html .= '<div class="side-foot">';
        $html .= '<a href="' . Cui::url('/seller') . '">' . te('side.foot.seller') . '</a><br>';
        $html .= '<a href="' . Cui::url('/admin/orders') . '">' . te('side.foot.admin') . '</a><br>';
        $html .= '<a href="' . Cui::url('/trace') . '">' . te('side.foot.trace') . '</a>';
        $html .= '</div></aside>';
        return $html;
    }
}

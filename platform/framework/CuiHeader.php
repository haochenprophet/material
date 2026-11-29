<?php
declare(strict_types=1);

final class CuiHeader
{
    /** 常用功能横向菜单；active 由 Router layout 传入。 */
    private const MENU = [
        ['label' => '首页', 'href' => '/', 'key' => 'home'],
        ['label' => '品类寻料', 'href' => '/search', 'key' => 'search'],
        ['label' => '物料商城', 'href' => '/shops', 'key' => 'shops'],
        ['label' => 'BOM 配单', 'href' => '/bom', 'key' => 'bom'],
        ['label' => '需求中心', 'href' => '/demands', 'key' => 'demands'],
        ['label' => '项目', 'href' => '/projects', 'key' => 'projects'],
        ['label' => '供应链', 'href' => '/supply-chain', 'key' => 'supply'],
        ['label' => '买家', 'href' => '/account', 'key' => 'buyer'],
        ['label' => '卖家', 'href' => '/seller', 'key' => 'seller'],
        ['label' => '企业', 'href' => '/enterprise', 'key' => 'enterprise'],
        ['label' => '商家', 'href' => '/merchant', 'key' => 'merchant'],
        ['label' => '服务支持', 'href' => '/service', 'key' => 'service'],
        ['label' => '消息', 'href' => '/messages', 'key' => 'messages'],
        ['label' => '文件', 'href' => '/files', 'key' => 'files'],
        ['label' => '技术资源', 'href' => '/developers', 'key' => 'developers'],
        ['label' => '问题中心', 'href' => '/issues', 'key' => 'issues'],
    ];

    public static function render(string $query = '', string $active = ''): string
    {
        $user = Auth::user();
        $initial = $user !== null ? Cui::initials($user['name']) : '访';
        $role = $user !== null ? Rbac::label($user['role']) : '未登录';
        $avatarHref = $user !== null ? '/logout' : '/login';
        $avatarTitle = $user !== null ? ($user['name'] . ' · ' . $role . ' · 点击退出') : '登录';

        $html = '<header class="app-header">';
        $html .= '<button type="button" class="icon-btn only-mobile" data-action="toggle-sidebar" aria-label="打开菜单" aria-expanded="false">' . Cui::icon('menu') . '</button>';
        $html .= '<a class="app-logo" href="' . Cui::url('/') . '">' . CuiHtml::e(APP_NAME) . '</a>';
        $html .= '<nav class="app-menu" aria-label="常用功能">';
        foreach (self::MENU as $item) {
            $isActive = $active === $item['key'] || ($item['key'] === 'search' && in_array($active, ['category', 'legacy'], true));
            $html .= '<a class="app-menu-item' . ($isActive ? ' active' : '') . '" href="' . Cui::url($item['href']) . '"' . ($isActive ? ' aria-current="page"' : '') . '>' . CuiHtml::e($item['label']) . '</a>';
        }
        $html .= '</nav>';
        $html .= '<form class="app-search" action="' . Cui::url('/search') . '" method="get" role="search">';
        $html .= Cui::icon('search');
        $html .= '<input type="search" name="q" value="' . CuiHtml::e($query) . '" placeholder="搜索型号 / 品牌 / 封装" aria-label="搜索物料">';
        $html .= '<kbd>⌘K</kbd></form>';
        $html .= '<div class="app-head-actions">';
        $html .= '<a class="avatar" href="' . Cui::url($avatarHref) . '" aria-label="' . CuiHtml::e($avatarTitle) . '" title="' . CuiHtml::e($avatarTitle) . '">' . CuiHtml::e($initial) . '</a>';
        $html .= '</div></header>';
        return $html;
    }
}

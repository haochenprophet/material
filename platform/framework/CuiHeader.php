<?php
declare(strict_types=1);

final class CuiHeader
{
    /**
     * 常用功能横向菜单。label 是多语言键（见 i18n/locales/*.php），
     * 渲染时才翻译，因此切换语言不需要重建常量。
     */
    private const MENU = [
        ['label' => 'nav.home', 'href' => '/', 'key' => 'home'],
        ['label' => 'nav.global_search', 'href' => '/search/all', 'key' => 'search'],
        ['label' => 'nav.shops', 'href' => '/shops', 'key' => 'shops'],
        ['label' => 'nav.bom', 'href' => '/bom', 'key' => 'bom'],
        ['label' => 'nav.demands', 'href' => '/demands', 'key' => 'demands'],
        ['label' => 'nav.projects', 'href' => '/projects', 'key' => 'projects'],
        ['label' => 'nav.rnd', 'href' => '/rnd', 'key' => 'rnd'],
        ['label' => 'nav.laptop_npi', 'href' => '/laptop-npi', 'key' => 'laptop-npi'],
        ['label' => 'nav.supply', 'href' => '/supply-chain', 'key' => 'supply'],
        ['label' => 'nav.buyer', 'href' => '/account', 'key' => 'buyer'],
        ['label' => 'nav.seller', 'href' => '/seller', 'key' => 'seller'],
        ['label' => 'nav.enterprise', 'href' => '/enterprise', 'key' => 'enterprise'],
        ['label' => 'nav.merchant', 'href' => '/merchant', 'key' => 'merchant'],
        ['label' => 'nav.service', 'href' => '/service', 'key' => 'service'],
        ['label' => 'nav.messages', 'href' => '/messages', 'key' => 'messages'],
        ['label' => 'nav.files', 'href' => '/files', 'key' => 'files'],
        ['label' => 'nav.developers', 'href' => '/developers', 'key' => 'developers'],
        ['label' => 'nav.issues', 'href' => '/issues', 'key' => 'issues'],
        ['label' => 'nav.task_center', 'href' => '/task-center', 'key' => 'tasks'],
    ];

    public static function render(string $query = '', string $active = ''): string
    {
        $user = Auth::user();
        $initial = $user !== null ? Cui::initials($user['name']) : t('header.guest');
        $role = $user !== null ? Rbac::label($user['role']) : t('header.not_logged_in');
        $avatarHref = $user !== null ? '/logout' : '/login';
        $avatarTitle = $user !== null
            ? ($user['name'] . ' · ' . $role . ' · ' . t('header.logout_hint'))
            : t('header.login');
        $avatarHtml = $user !== null
            ? CuiUserAvatar::render($user, 'sm', $avatarTitle)
            : CuiHtml::e($initial);

        $html = '<header class="app-header">';
        $sidebarHide = te('layout.sidebar_hide');
        $sidebarShow = te('layout.sidebar_show');
        $html .= '<button type="button" class="icon-btn sidebar-collapse-toggle" data-action="toggle-sidebar-collapse" data-label-hide="' . CuiHtml::e($sidebarHide) . '" data-label-show="' . CuiHtml::e($sidebarShow) . '" aria-controls="appSidebar" aria-expanded="true" aria-label="' . CuiHtml::e($sidebarHide) . '" title="' . CuiHtml::e($sidebarHide) . '"><span class="sidebar-toggle-glyph" aria-hidden="true"></span></button>';
        $html .= '<button type="button" class="icon-btn only-mobile" data-action="toggle-sidebar" aria-label="' . te('layout.menu_open') . '" aria-expanded="false">' . Cui::icon('menu') . '</button>';
        $html .= '<a class="app-logo" href="' . Cui::url('/') . '">' . CuiHtml::e(APP_NAME) . '</a>';
        $html .= '<nav class="app-menu" aria-label="' . te('aria.main_nav') . '">';
        foreach (self::MENU as $item) {
            $isActive = $active === $item['key']
                || ($item['key'] === 'rnd' && str_starts_with($active, 'rnd'))
                || ($item['key'] === 'search' && in_array($active, ['category', 'legacy'], true));
            $html .= '<a class="app-menu-item' . ($isActive ? ' active' : '') . '" href="' . Cui::url($item['href']) . '"' . ($isActive ? ' aria-current="page"' : '') . '>' . te($item['label']) . '</a>';
        }
        $html .= '</nav>';
        $html .= '<a class="app-search app-search-entry" href="' . Cui::url('/search/all') . '" role="search" aria-label="' . te('nav.global_search') . '">';
        $html .= Cui::icon('search');
        $html .= '<span class="app-search-placeholder">' . te('nav.global_search') . '</span>';
        $html .= '<kbd>⌘K</kbd></a>';
        $html .= '<div class="app-head-actions">';
        // 语言菜单：无 JS 的 <details> 下拉，服务端渲染，点击即切换并记住选择。
        $html .= I18n::switcher();
        $html .= '<a class="avatar' . ($user !== null ? ' avatar--role' : '') . '" href="' . Cui::url($avatarHref) . '" aria-label="' . CuiHtml::e($avatarTitle) . '" title="' . CuiHtml::e($avatarTitle) . '">' . $avatarHtml . '</a>';
        $html .= '</div></header>';
        return $html;
    }
}

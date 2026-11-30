<?php
declare(strict_types=1);
$coverage = UniversalSearchService::coverage();
echo CuiBreadcrumb::render([['label' => '运营后台', 'href' => '/admin'], ['label' => '搜索覆盖矩阵']]);
echo CuiPageHeader::render([
    'title' => '搜索覆盖矩阵',
    'subtitle' => '逐个子菜单检查：数据源是否已注册 provider、入口页面、权限边界、尚未覆盖的菜单提示。',
    'actions' => [CuiButton::render(['label' => '搜索洞察', 'icon' => 'chart', 'href' => '/admin/search-insights']), CuiButton::render(['label' => '全站搜索', 'icon' => 'search', 'href' => '/search/all'])],
]);
echo '<div class="kpis">'
    . '<div class="kpi"><b>' . (int) $coverage['scope_count'] . '</b><span>搜索范围</span><em>scope</em></div>'
    . '<div class="kpi"><b>' . (int) $coverage['sections_count'] . '</b><span>接入栏目</span><em>页面</em></div>'
    . '<div class="kpi"><b>' . count((array) $coverage['uncovered_menu_hints']) . '</b><span>待补菜单</span><em>下一批</em></div>'
    . '</div>';
$rows = [];
foreach ((array) $coverage['rows'] as $row) {
    $rows[] = [
        '<code>' . CuiHtml::e((string) $row['scope']) . '</code>',
        CuiHtml::e((string) $row['label']),
        CuiHtml::e(implode(' · ', (array) $row['sections'])),
        CuiHtml::e((string) $row['permission']),
        CuiBadge::render('已接入', 'ok'),
    ];
}
echo '<section class="service-panel"><div class="section-head"><h2>已注册搜索范围</h2><span>' . count($rows) . ' 个</span></div>';
echo CuiTable::render(['scope', '栏目', '页面', '权限', '状态'], $rows);
echo '</section>';
echo '<section class="service-panel"><div class="section-head"><h2>下一批待补</h2><span>尚未注册独立 provider 或尚未接入搜索框</span></div><ul>';
foreach ((array) $coverage['uncovered_menu_hints'] as $hint) { echo '<li><code>' . CuiHtml::e((string) $hint) . '</code></li>'; }
echo '</ul></section>';

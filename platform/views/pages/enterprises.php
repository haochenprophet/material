<?php
declare(strict_types=1);
$items = [];
$next = null;
$summary = ['active' => 0, 'buyers' => 0, 'sellers' => 0];
$q = trim((string) ($_GET['q'] ?? ''));
$type = trim((string) ($_GET['type'] ?? ''));
$industry = trim((string) ($_GET['industry'] ?? ''));
$region = trim((string) ($_GET['region'] ?? ''));
$role = trim((string) ($_GET['role'] ?? ''));
$before = isset($_GET['before']) ? (int) $_GET['before'] : null;
if (Database::configured()) {
    try {
        $repo = new PdoEnterpriseRepository(Database::pdo());
        if ($role !== '' && in_array($role, PartyRole::ROLES, true)) {
            // 按商业角色筛选：走 360 读模型（sc_enterprise JOIN sc_party_role）
            $repo360 = new PdoEnterprise360Repository(Database::pdo());
            $result = $repo360->listByRole($role, $before, 24);
        } else {
            $result = $repo->publicDirectory($q, $type, $industry, $region, $before, 24);
        }
        $items = $result['items'];
        $next = $result['next_cursor'];
        $summary = $repo->publicSummary();
    } catch (Throwable) {
        $items = [];
    }
}
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '企业名录']]);
echo CuiPageHeader::render([
    'title' => '企业名录',
    'subtitle' => '面向 10 万买家 / 10 万卖家 / 10 万商家 / 10 万企业的公开目录；游标分页，避免深分页。',
    'actions' => [CuiButton::render(['label' => '企业工作台', 'icon' => 'box', 'href' => '/enterprise'])],
]);
echo '<div class="kpis"><div class="kpi"><b>' . (int) $summary['active'] . '</b><span>展示企业</span><em>active</em></div><div class="kpi"><b>' . (int) $summary['buyers'] . '</b><span>买家</span><em>公开</em></div><div class="kpi"><b>' . (int) $summary['sellers'] . '</b><span>卖家</span><em>公开</em></div><div class="kpi"><b>24</b><span>每页</span><em>cursor</em></div></div>';
echo '<section class="service-panel"><div class="section-head"><h3>搜索与筛选</h3><span>关键词/行业/地区/角色</span></div>';
echo '<div class="chip-row role-chips">';
$roleChips = ['' => '全部角色'] + array_combine(PartyRole::ROLES, array_map(static fn (string $r): string => PartyRole::label($r), PartyRole::ROLES));
foreach ($roleChips as $code => $label) {
    $active = $role === $code;
    $href = '/enterprises' . ($code === '' ? '' : '?role=' . rawurlencode($code));
    echo '<a class="chip' . ($active ? ' chip-active' : '') . '" href="' . Cui::url($href) . '">' . CuiHtml::e($label) . '</a>';
}
echo '</div>';
echo '<form method="get" action="' . Cui::url('/enterprises') . '" class="cat-filter">';
if ($role !== '') {
    echo '<input type="hidden" name="role" value="' . CuiHtml::e($role) . '">';
}
echo '<div class="filter-group"><span>关键词</span><input class="input" name="q" value="' . CuiHtml::e($q) . '" placeholder="企业名称/行业/简介"></div>';
echo '<div class="filter-group"><span>类型</span><select class="input" name="type"><option value="">全部</option><option value="buyer"' . ($type === 'buyer' ? ' selected' : '') . '>买家</option><option value="seller"' . ($type === 'seller' ? ' selected' : '') . '>卖家</option><option value="both"' . ($type === 'both' ? ' selected' : '') . '>双向</option></select></div>';
echo '<div class="filter-group"><span>行业</span><input class="input" name="industry" value="' . CuiHtml::e($industry) . '"></div>';
echo '<div class="filter-group"><span>地区</span><input class="input" name="region" value="' . CuiHtml::e($region) . '"></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '筛选', 'variant' => 'primary', 'type' => 'submit']) . '</div></form></section>';

echo '<section class="service-panel"><div class="section-head"><h3>企业列表</h3><span>' . count($items) . ' 条</span></div>';
if ($items === []) {
    echo '<p class="hint">暂无公开企业；入驻审核通过后会出现在这里。</p>';
} else {
    $rows = [];
    foreach ($items as $e) {
        $link = '<a href="' . Cui::url('/enterprises/' . (int) $e['id']) . '">' . CuiHtml::e((string) $e['name']) . '</a>';
        $rows[] = [$link, CuiHtml::e((string) $e['enterprise_type']), CuiHtml::e((string) ($e['industry'] ?? '')), CuiHtml::e((string) ($e['region'] ?? '')), CuiBadge::render((string) $e['scale'], 'warn'), CuiBadge::render((string) $e['credit_level'], 'ok')];
    }
    echo CuiTable::render(['企业', '类型', '行业', '地区', '规模', '信用'], $rows);
    if ($next !== null) {
        $query = array_filter(['q' => $q, 'type' => $type, 'industry' => $industry, 'region' => $region, 'role' => $role, 'before' => $next], static fn ($v): bool => $v !== '' && $v !== null);
        echo '<p><a class="btn btn-sm" href="' . Cui::url('/enterprises?' . http_build_query($query)) . '">下一页 →</a></p>';
    }
}
echo '</section>';

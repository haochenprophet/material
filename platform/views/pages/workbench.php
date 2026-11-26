<?php
declare(strict_types=1);
$rolesParam = trim((string) ($_GET['roles'] ?? 'enterprise'));
$roles = array_values(array_filter(array_map('trim', explode(',', $rolesParam)), static fn (string $r): bool => in_array($r, PartyRole::ROLES, true)));
$preferred = trim((string) ($_GET['role'] ?? ''));
$summary = null;
$enterpriseId = isset($_GET['enterprise']) ? (int) $_GET['enterprise'] : 0;
if (Database::configured() && $enterpriseId > 0) {
    try {
        $summary = (new PdoEnterprise360Repository(Database::pdo()))->summary($enterpriseId);
    } catch (Throwable) {
        $summary = null;
    }
}
$page = WorkbenchPageData::build($roles, $summary, $preferred);
$active = $page['active'];

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '工作台']]);
echo CuiPageHeader::render([
    'title' => '角色工作台',
    'subtitle' => '同一主体多角色（买家/卖家/商家/企业）进入不同工作台；10 万级主体按角色分流，避免一个页面堆所有功能。',
    'actions' => [CuiButton::render(['label' => '企业名录', 'icon' => 'box', 'href' => '/enterprises'])],
]);
echo '<div class="chip-row">';
$roleList = implode(',', array_column($page['tabs'], 'role'));
foreach ($page['tabs'] as $tab) {
    $href = '/workbench?roles=' . rawurlencode($roleList) . '&role=' . rawurlencode((string) $tab['role'])
        . ($enterpriseId > 0 ? '&enterprise=' . $enterpriseId : '');
    $cls = $tab['role'] === $active ? 'chip chip-active' : 'chip';
    echo '<a class="' . $cls . '" href="' . Cui::url($href) . '">' . CuiHtml::e((string) $tab['label']) . ' · ' . (int) $tab['count'] . '</a>';
}
echo '</div>';
echo '<div class="kpis">';
foreach ($page['kpis'] as $kpi) {
    echo '<div class="kpi"><b>' . CuiHtml::e((string) $kpi['value']) . '</b><span>' . CuiHtml::e((string) $kpi['label']) . '</span><em>' . CuiHtml::e((string) $kpi['hint']) . '</em></div>';
}
echo '</div>';
if ($page['empty']) {
    echo '<p class="hint">未绑定企业：绑定后展示实名、角色与经营指标。<a href="' . Cui::url('/enterprises') . '">去企业名录</a></p>';
}
echo '<section class="service-panel"><div class="section-head"><h3>' . CuiHtml::e(PartyRole::label($active)) . '工作台</h3><span>'
    . count($page['modules']) . ' 个模块</span></div>';
echo '<div class="dev-grid">';
foreach ($page['modules'] as $m) {
    echo '<a class="dev-card" href="' . Cui::url($m['href']) . '"><span class="dev-icon">' . Cui::icon($m['icon']) . '</span>'
        . '<h3>' . CuiHtml::e($m['label']) . '</h3><p><code>' . CuiHtml::e($m['key']) . '</code></p><i>打开 →</i></a>';
}
echo '</div></section>';

<?php
declare(strict_types=1);
$rolesParam = trim((string) ($_GET['roles'] ?? 'enterprise'));
$roles = array_values(array_filter(array_map('trim', explode(',', $rolesParam)), static fn (string $r): bool => in_array($r, PartyRole::ROLES, true)));
$wb = RoleWorkbench::forRoles($roles);
$active = (string) ($_GET['role'] ?? $wb['active']);
if (!in_array($active, PartyRole::ROLES, true)) {
    $active = $wb['active'];
}
$modules = RoleWorkbench::modules($active);

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '工作台']]);
echo CuiPageHeader::render([
    'title' => '角色工作台',
    'subtitle' => '同一主体多角色（买家/卖家/商家/企业）进入不同工作台；10 万级主体按角色分流，避免一个页面堆所有功能。',
    'actions' => [CuiButton::render(['label' => '企业名录', 'icon' => 'box', 'href' => '/enterprises'])],
]);
echo '<div class="chip-row">';
foreach ($wb['tabs'] as $tab) {
    $href = '/workbench?roles=' . rawurlencode(implode(',', array_column($wb['tabs'], 'role'))) . '&role=' . rawurlencode($tab['role']);
    $cls = $tab['role'] === $active ? 'chip chip-active' : 'chip';
    echo '<a class="' . $cls . '" href="' . Cui::url($href) . '">' . CuiHtml::e($tab['label']) . ' · ' . (int) $tab['count'] . '</a>';
}
echo '</div>';
echo '<section class="service-panel"><div class="section-head"><h3>' . CuiHtml::e(PartyRole::label($active)) . '工作台</h3><span>'
    . count($modules) . ' 个模块</span></div>';
echo '<div class="dev-grid">';
foreach ($modules as $m) {
    echo '<a class="dev-card" href="' . Cui::url($m['href']) . '"><span class="dev-icon">' . Cui::icon($m['icon']) . '</span>'
        . '<h3>' . CuiHtml::e($m['label']) . '</h3><p><code>' . CuiHtml::e($m['key']) . '</code></p><i>打开 →</i></a>';
}
echo '</div></section>';

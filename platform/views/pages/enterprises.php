<?php
declare(strict_types=1);
/**
 * M04 F05 企业名录页。
 * 服务端通过 EnterpriseDirectoryService 取数（页面不直连 SQL）；
 * 四态（ready/loading/empty/error）+ 键盘可达 + 390px 移动端卡片列表。
 */
$q = trim((string) ($_GET['q'] ?? ''));
$type = trim((string) ($_GET['type'] ?? ''));
$industry = trim((string) ($_GET['industry'] ?? ''));
$region = trim((string) ($_GET['region'] ?? ''));
$scale = trim((string) ($_GET['scale'] ?? ''));
$role = trim((string) ($_GET['role'] ?? ''));
$cursor = trim((string) ($_GET['cursor'] ?? ''));
$before = isset($_GET['before']) ? (int) $_GET['before'] : null;
$filters = ['q' => $q, 'type' => $type, 'industry' => $industry, 'region' => $region, 'scale' => $scale, 'role' => $role, 'before' => $before ?? ''];
$page = EnterpriseDirectoryPageData::build(['items' => [], 'total' => 0], ['filters' => $filters, 'state' => 'empty']);
if (Database::configured()) {
    try {
        if ($role !== '' && in_array($role, PartyRole::ROLES, true)) {
            // 按商业角色筛选：走 360 读模型（sc_enterprise JOIN sc_party_role）
            $repo360 = new PdoEnterprise360Repository(Database::pdo());
            $result = $repo360->listByRole($role, $before, 24);
            $summary = (new PdoEnterpriseRepository(Database::pdo()))->publicSummary();
            $page = EnterpriseDirectoryPageData::build(
                ['items' => $result['items'], 'next_cursor' => $result['next_cursor'] !== null ? (string) $result['next_cursor'] : null, 'total' => count($result['items']), 'has_more' => $result['next_cursor'] !== null],
                ['filters' => $filters, 'summary' => $summary]
            );
        } else {
            $service = new EnterpriseDirectoryService(new PdoEnterpriseDirectoryRepository(Database::pdo()));
            $safe = $service->safeDirectory([
                'q' => $q,
                'type' => $type,
                'industry' => $industry,
                'region' => $region,
                'scale' => $scale,
                'cursor' => $cursor,
                'limit' => EnterpriseDirectoryPageData::PAGE_SIZE,
            ]);
            if ($safe['ok']) {
                $stats = $service->summary();
                $page = EnterpriseDirectoryPageData::build($safe['data'], ['filters' => $filters, 'summary' => $stats['summary']]);
            } else {
                $page = EnterpriseDirectoryPageData::error((string) $safe['error']['message'], $filters);
            }
        }
    } catch (Throwable) {
        $page = EnterpriseDirectoryPageData::error('企业名录数据暂时不可用，请稍后重试', $filters);
    }
}
$items = $page['items'];
$layout = $page['layout'];
$summary = $page['summary'];

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '企业名录']]);
echo CuiPageHeader::render([
    'title' => '企业名录',
    'subtitle' => '面向 10 万买家 / 10 万卖家 / 10 万商家 / 10 万企业的公开目录；游标分页，避免深分页。',
    'actions' => [CuiButton::render(['label' => '企业工作台', 'icon' => 'box', 'href' => '/enterprise'])],
]);
echo CuiSectionSearch::render('enterprises', '', '搜索企业名称 / 行业 / 地区');
echo '<div class="kpis"><div class="kpi"><b>' . (int) $summary['active'] . '</b><span>展示企业</span><em>active</em></div><div class="kpi"><b>' . (int) $summary['buyers'] . '</b><span>买家</span><em>公开</em></div><div class="kpi"><b>' . (int) $summary['sellers'] . '</b><span>卖家</span><em>公开</em></div><div class="kpi"><b>' . EnterpriseDirectoryPageData::PAGE_SIZE . '</b><span>每页</span><em>cursor</em></div></div>';

// 目录主区域：四态 + 键盘可达
echo '<div data-directory data-directory-endpoint="/api/v1/directory/enterprises" data-directory-state="' . CuiHtml::e($page['state']) . '">';
echo '<section class="service-panel" aria-labelledby="enterprise-directory" id="enterprise-directory-region">';
echo '<div class="section-head"><h3 id="enterprise-directory">企业列表</h3><span id="enterprise-directory-count" data-directory-count>' . (int) $page['count'] . ' 条 · ' . CuiHtml::e((string) $page['state']) . '</span></div>';
if ($page['error'] !== null) {
    echo '<div class="alert alert-warn" data-directory-error role="alert">' . CuiHtml::e((string) $page['error'])
        . ' <a class="link" href="' . Cui::url('/enterprises') . '">重试</a></div>';
}
echo '<p class="hint small" id="enterprise-directory-hint">键盘：/ 聚焦搜索 · Esc 清空筛选 · ↑/↓ 切换企业 · Enter 打开详情</p>';
echo '<div class="directory-skeleton" data-directory-skeleton aria-hidden="true"' . ($page['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 4; $i++) {
    echo '<div class="directory-skeleton-row"></div>';
}
echo '</div>';
echo '<div id="enterprise-directory-results" data-directory-results aria-busy="' . CuiHtml::e($page['aria']['busy']) . '" style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';

// 搜索与筛选（保留既有表单结构：关键词/类型/行业/地区）
echo '<div class="section-head"><h3>搜索与筛选</h3><span>关键词/行业/地区/规模/角色</span></div>';
echo '<div class="chip-row role-chips">';
$roleChips = ['' => '全部角色'] + array_combine(PartyRole::ROLES, array_map(static fn (string $r): string => PartyRole::label($r), PartyRole::ROLES));
foreach ($roleChips as $code => $label) {
    $active = $role === $code;
    $href = '/enterprises' . ($code === '' ? '' : '?role=' . rawurlencode($code));
    echo '<a class="chip' . ($active ? ' chip-active' : '') . '" href="' . Cui::url($href) . '">' . CuiHtml::e($label) . '</a>';
}
echo '</div>';
echo '<form method="get" action="' . Cui::url('/enterprises') . '" class="cat-filter" data-directory-form role="search">';
if ($role !== '') {
    echo '<input type="hidden" name="role" value="' . CuiHtml::e($role) . '">';
}
echo '<div class="filter-group"><label for="dir-q">关键词</label><input id="dir-q" class="input" name="q" value="' . CuiHtml::e($q) . '" placeholder="企业名称/行业/简介" data-directory-search></div>';
echo '<div class="filter-group"><label for="dir-type">类型</label><select id="dir-type" class="input" name="type"><option value="">全部</option><option value="buyer"' . ($type === 'buyer' ? ' selected' : '') . '>买家</option><option value="seller"' . ($type === 'seller' ? ' selected' : '') . '>卖家</option><option value="both"' . ($type === 'both' ? ' selected' : '') . '>双向</option></select></div>';
echo '<div class="filter-group"><label for="dir-industry">行业</label><input id="dir-industry" class="input" name="industry" value="' . CuiHtml::e($industry) . '"></div>';
echo '<div class="filter-group"><label for="dir-region">地区</label><input id="dir-region" class="input" name="region" value="' . CuiHtml::e($region) . '"></div>';
echo '<div class="filter-group"><label for="dir-scale">规模</label><select id="dir-scale" class="input" name="scale"><option value="">全部</option><option value="micro"' . ($scale === 'micro' ? ' selected' : '') . '>微型</option><option value="small"' . ($scale === 'small' ? ' selected' : '') . '>小型</option><option value="medium"' . ($scale === 'medium' ? ' selected' : '') . '>中型</option><option value="large"' . ($scale === 'large' ? ' selected' : '') . '>大型</option><option value="key"' . ($scale === 'key' ? ' selected' : '') . '>重点</option></select></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '筛选', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';

if ($page['state'] === 'error') {
    echo '<p class="hint">筛选条件已保留，可重试或放宽条件。</p>';
} elseif ($items === []) {
    echo '<p class="hint" data-directory-empty>' . CuiHtml::e((string) $page['notice']) . '</p>';
} else {
    $rows = [];
    foreach ($items as $e) {
        $link = '<a href="' . Cui::url('/enterprises/' . (int) $e['id']) . '">' . CuiHtml::e((string) $e['name']) . '</a>';
        $rows[] = [$link, CuiHtml::e((string) ($e['type_label'] ?? $e['enterprise_type'])), CuiHtml::e((string) ($e['industry'] ?? '')), CuiHtml::e((string) ($e['region'] ?? '')), CuiBadge::render((string) ($e['scale_label'] ?? $e['scale']), 'warn'), CuiBadge::render((string) $e['credit_level'], 'ok')];
    }
    echo CuiTable::render(['企业', '类型', '行业', '地区', '规模', '信用'], $rows);
    if ($page['next_url'] !== null) {
        echo '<p><a class="btn btn-sm" data-directory-next href="' . Cui::url((string) $page['next_url']) . '">下一页 →</a></p>';
    }
}
echo '</div></section></div>';

echo '<section class="service-panel">';
echo '<div class="section-head"><h3>目录能力边界</h3><span>游标分页 / 幂等写入 / 结构化错误</span></div><ul class="bullet-list">';
foreach (EnterpriseDirectoryPageData::rules() as $rule) {
    echo '<li>' . CuiHtml::e($rule) . '</li>';
}
echo '</ul></section>';

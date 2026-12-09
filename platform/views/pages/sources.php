<?php
declare(strict_types=1);
/** 源头工厂目录：登录后可见；只展示准入公开信息，不展示联系人、邮箱、电话、成交价格。 */
if (!Auth::check()) {
    header('Location: ' . Cui::url('/login?next=' . rawurlencode('/sources')));
    return;
}
if (!Auth::can('listing.view')) {
    http_response_code(403);
    echo CuiEmpty::render('无权查看', '该目录仅对已登录的交易角色开放。', CuiButton::render(['label' => '返回首页', 'href' => '/']));
    return;
}

$rows = [];
$summary = ['suppliers' => 0, 'qualified' => 0, 'valid_qualifications' => 0, 'avg_rating' => 0.0];
$qualifications = [];
$q = trim((string) ($_GET['q'] ?? ''));
if (Database::configured()) {
    try {
        $repo = new PdoSupplierRepository(Database::pdo());
        $rows = $repo->suppliers(200);
        $summary = $repo->summary();
        $ids = array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $rows);
        if ($ids !== []) { $qualifications = $repo->qualificationsBatch($ids); }
    } catch (Throwable) {
        $rows = [];
    }
}
if ($q !== '') {
    $rows = array_values(array_filter($rows, static fn (array $r): bool => mb_stripos((string) ($r['name'] ?? '') . ' ' . (string) ($r['code'] ?? ''), $q) !== false));
}

$typeLabels = ['manufacturer' => '原厂 / 工厂', 'distributor' => '渠道 / 分销', 'broker' => '贸易 / 撮合', 'service' => '服务 / 机构'];
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '源头工厂']]);
echo CuiPageHeader::render([
    'title' => '源头工厂',
    'subtitle' => '已准入供给方目录；只展示公开准入、交期与资质数量，联系方式与成交细节不在此页披露。',
    'actions' => [CuiButton::render(['label' => '商家入驻', 'variant' => 'primary', 'href' => '/merchant']), CuiButton::render(['label' => '返回首页', 'icon' => 'home', 'href' => '/'])],
]);
echo '<div class="kpis"><div class="kpi"><b>' . (int) $summary['suppliers'] . '</b><span>准入工厂 / 机构</span><em>公开目录</em></div><div class="kpi"><b>' . (int) $summary['qualified'] . '</b><span>已准入</span><em>qualified / active</em></div><div class="kpi"><b>' . (int) $summary['valid_qualifications'] . '</b><span>有效资质</span><em>仅数量</em></div><div class="kpi"><b>' . number_format((float) $summary['avg_rating'], 2) . '</b><span>平均评分</span><em>0–5</em></div></div>';
echo '<div class="alert alert-info" role="note">隐私说明：本页不展示联系人、手机号、邮箱、报价与成交金额；成交明细仅对授权角色开放。</div>';
echo '<form class="filter-bar" method="get" action="' . Cui::url('/sources') . '" role="search"><input class="input" name="q" value="' . CuiHtml::e($q) . '" placeholder="搜索工厂名称 / 编码"><button class="btn btn-primary" type="submit">搜索</button>' . ($q !== '' ? '<a class="link" href="' . Cui::url('/sources') . '">重置</a>' : '') . '</form>';

$tableRows = [];
foreach ($rows as $row) {
    $id = (int) ($row['id'] ?? 0);
    $count = count((array) ($qualifications[$id] ?? []));
    $tableRows[] = [
        '<b>' . CuiHtml::e((string) ($row['name'] ?? '未命名')) . '</b><div class="tiny">' . CuiHtml::e((string) ($row['code'] ?? '')) . '</div>',
        CuiHtml::e($typeLabels[(string) ($row['supplier_type'] ?? '')] ?? (string) ($row['supplier_type'] ?? '—')),
        number_format((float) ($row['rating'] ?? 0), 2),
        (int) ($row['lead_days'] ?? 0) . ' 天',
        $count . ' 项',
        CuiBadge::render((string) ($row['status'] ?? 'unknown'), in_array((string) ($row['status'] ?? ''), ['qualified', 'active'], true) ? 'ok' : 'muted'),
    ];
}
if ($tableRows === []) {
    echo CuiEmpty::render('暂无公开工厂目录', $q !== '' ? '没有匹配的工厂，试试其他关键词。' : '供给方完成准入后会出现在这里。', CuiButton::render(['label' => '商家入驻', 'variant' => 'primary', 'href' => '/merchant']));
} else {
    echo '<div class="table-wrap">' . CuiTable::render(['工厂 / 机构', '类型', '评分', '交期', '资质', '状态'], $tableRows) . '</div>';
}

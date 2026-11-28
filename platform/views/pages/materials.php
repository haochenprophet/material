<?php
declare(strict_types=1);
$rows = [];
$summary = ['total' => 0, 'active' => 0, 'nrnd' => 0, 'eol' => 0];
$canonicalRows = [];
$canonicalSummary = ['total' => 0, 'listed' => 0, 'with_datasheet' => 0, 'missing_datasheet' => 0, 'linked_datasheet' => 0, 'coverage' => null];
$q = trim((string) ($_GET['q'] ?? ''));
if (Database::configured()) {
    try {
        $repo = new PdoMaterialMasterRepository(Database::pdo());
        $rows = $repo->materials($q);
        $summary = $repo->summary();
        $canonicalRepo = new PdoCanonicalMaterialRepository(Database::pdo());
        $canonicalRows = $canonicalRepo->list($q, 100);
        $canonicalSummary = $canonicalRepo->summary();
    } catch (Throwable) {
        $rows = [];
    }
}
$notice = Cui::flash('material_notice');
$error = Cui::flash('material_error');

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '物料主数据']]);
echo CuiPageHeader::render([
    'title' => '物料主数据',
    'subtitle' => '料号、名称、分类、品牌、单位、生命周期、MOQ 与参考价，全平台唯一物料源。',
    'actions' => [CuiButton::render(['label' => '品类寻料', 'icon' => 'search', 'href' => '/catalog']), CuiButton::render(['label' => '供应链控制台', 'icon' => 'box', 'href' => '/supply-chain'])],
]);
if ($notice !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }

echo '<div class="kpis"><div class="kpi"><b>' . (int) $summary['total'] . '</b><span>物料总数</span><em>主数据</em></div><div class="kpi"><b>' . (int) $summary['active'] . '</b><span>量产</span><em>active</em></div><div class="kpi"><b>' . (int) $summary['nrnd'] . '</b><span>不推荐新设计</span><em>NRND</em></div><div class="kpi"><b>' . (int) $summary['eol'] . '</b><span>停产/淘汰</span><em>EOL</em></div></div>';

echo '<section class="service-panel"><div class="section-head"><h3>新建/更新物料</h3><span>按料号 upsert</span></div>';
if (!Auth::check()) { echo '<p class="hint">需要登录。</p>'; } else {
    echo '<form method="post" action="' . Cui::url('/materials') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><span>料号</span><input class="input" name="part_no" required placeholder="TE-170364-1"></div>';
    echo '<div class="filter-group"><span>名称</span><input class="input" name="name" required></div>';
    echo '<div class="filter-group"><span>分类</span><input class="input" name="category" placeholder="连接器"></div>';
    echo '<div class="filter-group"><span>品牌</span><input class="input" name="brand" placeholder="TE"></div>';
    echo '<div class="filter-group"><span>单位</span><input class="input" name="unit" value="pcs" size="6"></div>';
    echo '<div class="filter-group"><span>生命周期</span><select class="input" name="lifecycle"><option value="active">active</option><option value="nrnd">NRND</option><option value="eol">EOL</option><option value="obsolete">obsolete</option></select></div>';
    echo '<div class="filter-group"><span>MOQ</span><input class="input" name="moq" type="number" min="0" step="1" value="1"></div>';
    echo '<div class="filter-group"><span>参考价</span><input class="input" name="reference_price" type="number" min="0" step="0.0001" value="0"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '保存物料', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>物料档案</h3><form class="cat-filter" method="get" action="' . Cui::url('/materials') . '"><input class="input" name="q" value="' . CuiHtml::e($q) . '" placeholder="料号/名称"><button class="btn btn-sm" type="submit">搜索</button></form></div>';
if ($rows === []) { echo '<p class="hint">暂无物料；先创建料号。</p>'; }
else {
    $list = [];
    foreach ($rows as $m) {
        $list[] = [CuiHtml::e((string) $m['part_no']), CuiHtml::e((string) $m['name']), CuiHtml::e((string) ($m['category'] ?? '')), CuiHtml::e((string) ($m['brand'] ?? '')), CuiHtml::e((string) $m['unit']), '¥' . number_format((float) $m['reference_price'], 4), CuiBadge::render((string) $m['lifecycle'], in_array((string) $m['lifecycle'], ['active'], true) ? 'ok' : 'warn')];
    }
    echo CuiTable::render(['料号', '名称', '分类', '品牌', '单位', '参考价', '生命周期'], $list);
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>新增真实物料</h3><span>写入 material 主数据</span></div>';
if (!Auth::can('listing.create')) {
    echo '<p class="hint">需要物料提报权限。</p>';
} else {
    echo '<form method="post" action="' . Cui::url('/materials/canonical/create') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><label for="cm-part">料号</label><input class="input" id="cm-part" name="part_number" required placeholder="MPN-..."></div>';
    echo '<div class="filter-group"><label for="cm-name">名称</label><input class="input" id="cm-name" name="name" required></div>';
    echo '<div class="filter-group"><label for="cm-cat">品类 key</label><input class="input" id="cm-cat" name="category_key" placeholder="connector"></div>';
    echo '<div class="filter-group"><label for="cm-life">生命周期</label><select class="input" id="cm-life" name="lifecycle_status"><option value="active">active</option><option value="nrnd">nrnd</option><option value="eol">eol</option></select></div>';
    echo '<div class="filter-group"><label for="cm-desc">描述</label><input class="input" id="cm-desc" name="description"></div>';
    echo '<div class="filter-group"><label for="cm-store">店铺 ID（选填上架）</label><input class="input" id="cm-store" name="store_id" type="number" min="0"></div>';
    echo '<div class="filter-group"><label for="cm-wh">仓库 ID</label><input class="input" id="cm-wh" name="warehouse_id" type="number" min="1" value="1"></div>';
    echo '<div class="filter-group"><label for="cm-price">价格</label><input class="input" id="cm-price" name="price" type="number" min="0" step="0.01" value="0"></div>';
    echo '<div class="filter-group"><label for="cm-qty">数量</label><input class="input" id="cm-qty" name="qty" type="number" min="0" step="0.01" value="0"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '创建物料', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>平台真实物料库</h3><span>material 表 · ' . (int) $canonicalSummary['total'] . ' 条 · 已上架 ' . (int) $canonicalSummary['listed'] . ' · 有规格书 ' . (int) $canonicalSummary['with_datasheet'] . ' · 文件覆盖 ' . ($canonicalSummary['coverage'] === null ? 'N/A' : (float) $canonicalSummary['coverage'] . '%') . '</span></div>';
if ($canonicalRows === []) {
    echo '<p class="hint">真实物料库暂无记录。</p>';
} else {
    $canonicalList = [];
    foreach ($canonicalRows as $m) {
        $listingId = (int) ($m['listing_id'] ?? 0);
        $canonicalActions = $listingId > 0
            ? '<a class="btn btn-sm" href="' . Cui::url('/p/' . $listingId) . '">查看商品</a> '
                . '<a class="btn btn-sm" href="' . Cui::url('/p/' . $listingId . '/datasheet') . '">规格书</a>'
            : '—';
        $canonicalList[] = [
            CuiHtml::e((string) ($m['part_number'] ?? '')),
            CuiHtml::e((string) ($m['name'] ?? '')),
            CuiHtml::e((string) ($m['category_key'] ?? '')),
            CuiBadge::render((string) ($m['lifecycle_status'] ?? 'unknown'), in_array((string) ($m['lifecycle_status'] ?? ''), ['active'], true) ? 'ok' : 'warn'),
            CuiBadge::render((string) ($m['datasheet_status'] ?? 'unknown'), in_array((string) ($m['datasheet_status'] ?? ''), ['available', 'uploaded', 'valid'], true) ? 'ok' : 'warn'),
            $canonicalActions,
            '<a class="btn btn-sm" href="' . Cui::url('/seller/listings/new?part_number=' . rawurlencode((string) ($m['part_number'] ?? '')) . '&title=' . rawurlencode((string) ($m['name'] ?? ''))) . '">上架</a>',
        ];
    }
    echo CuiTable::render(['料号', '名称', '品类', '生命周期', '规格书状态', '入口', '操作'], $canonicalList);
    echo '<p class="hint">真实物料库按 material 表只读展示；新增/更新仍走上方 sc_material 表单，后续可合并为单一主数据写入口。</p>';
}
echo '</section>';

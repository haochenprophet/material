<?php
declare(strict_types=1);
/** @var string $q */
$q = trim((string) ($q ?? ''));
$products = CatalogRepositoryFactory::make()->all();
if ($q !== '') {
    $products = array_values(array_filter($products, static function (array $p) use ($q): bool {
        return mb_stripos($p['title'] . ' ' . $p['spec'], $q) !== false;
    }));
}
$stockFilter = (string) ($_GET['stock'] ?? '');
$gradeFilter = (string) ($_GET['grade'] ?? '');
$locationFilter = (string) ($_GET['location'] ?? '');
$sort = (string) ($_GET['sort'] ?? '');
if ($stockFilter === 'in') {
    $products = array_values(array_filter($products, static fn(array $p): bool => (int) preg_replace('/\D+/', '', (string) ($p['stock'] ?? '0')) > 0));
}
if ($gradeFilter !== '') {
    $products = array_values(array_filter($products, static fn(array $p): bool => mb_stripos((string) ($p['badge'] ?? ''), $gradeFilter) !== false));
}
if ($locationFilter !== '') {
    $products = array_values(array_filter($products, static fn(array $p): bool => mb_stripos((string) ($p['location'] ?? ''), $locationFilter) !== false));
}
if ($sort === 'price_asc') {
    usort($products, static function (array $a, array $b): int {
        $pa = (float) preg_replace('/[^0-9.]/', '', (string) ($a['price'] ?? '0'));
        $pb = (float) preg_replace('/[^0-9.]/', '', (string) ($b['price'] ?? '0'));
        return $pa <=> $pb;
    });
}
$categoryHits = MaterialCategory::search($q);
$legacyHits = [];
if ($q !== '' && Database::configured()) {
    $legacyHits = (new PdoLegacyPartRepository(Database::pdo()))->searchAll($q, 12);
}

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '寻料 / 搜索'],
]);

echo CuiPageHeader::render([
    'title' => $q !== '' ? '搜索：' . $q : '全部物料',
    'subtitle' => '共 ' . count($products) . ' 条在售结果' . (count($legacyHits) > 0 ? ' + ' . count($legacyHits) . ' 条旧库料号' : '') . '；按价格/库存/质检/交期筛选。',
    'actions' => [
        CuiButton::render(['label' => '筛选', 'icon' => 'filter', 'data' => ['action' => 'toast', 'toast' => '筛选用底部抽屉；演示版仅展示交互入口']]),
    ],
]);

echo '<form class="filter-bar" action="' . Cui::url('/search') . '" method="get">';
echo '<input class="input" type="search" name="q" value="' . CuiHtml::e($q) . '" placeholder="型号 / 品牌 / 封装 / 参数" aria-label="搜索">';
echo CuiButton::render(['label' => '搜索', 'variant' => 'primary', 'type' => 'submit']);
echo '</form>';
echo '<div class="bom-quick">';
echo '<div class="bom-quick-copy"><b>BOM 配单</b><span>上传 CSV / Excel，自动匹配库存、商家与替代料</span></div>';
echo '<div class="bom-quick-actions">' . CuiButton::render(['label' => '上传 BOM', 'icon' => 'upload', 'href' => '/bom', 'attrs' => ['class' => 'btn-bom']]) . CuiButton::render(['label' => '开始配单', 'icon' => 'scan', 'href' => '/bom', 'attrs' => ['class' => 'btn-bom-ghost']]) . '</div>';
echo '</div>';

if ($categoryHits !== []) {
    echo '<div class="search-cat-box"><span class="search-cat-kicker">品类直达</span><div class="search-cat-list">';
    foreach ($categoryHits as $hit) {
        $c = $hit['meta'];
        echo '<a href="' . Cui::url('/category/' . rawurlencode((string) $hit['key'])) . '" style="--cat:' . CuiHtml::e($c['color']) . ';--cat-soft:' . CuiHtml::e($c['soft']) . '">' . Cui::icon((string) $c['icon']) . '<b>' . CuiHtml::e((string) $c['name']) . '</b><span>' . number_format((int) $c['count']) . ' 样本</span></a>';
    }
    echo '</div></div>';
}
if ($legacyHits !== []) {
    echo '<div class="card legacy-search"><div class="section-head"><h3>旧库料号</h3><span>Greatwall CIS 原始数据</span></div><div class="legacy-hit-list">';
    foreach ($legacyHits as $hit) {
        $catMeta = MaterialCategory::find((string) $hit['category_key']);
        $catName = $catMeta['name'] ?? (string) $hit['category_key'];
        echo '<a href="' . Cui::url('/category/' . rawurlencode((string) $hit['category_key']) . '/parts?q=' . rawurlencode($q)) . '"><code>' . CuiHtml::e((string) $hit['part_number']) . '</code><span>' . CuiHtml::e((string) $hit['component_name']) . '</span><em>' . CuiHtml::e((string) $catName) . '</em></a>';
    }
    echo '</div></div>';
}

$base = '/search?q=' . rawurlencode($q);
echo CuiChips::render([
    ['label' => '全部', 'href' => $base, 'active' => $stockFilter === '' && $gradeFilter === '' && $locationFilter === '' && $sort === ''],
    ['label' => '有库存', 'href' => $base . '&stock=in', 'active' => $stockFilter === 'in'],
    ['label' => 'A 级质检', 'href' => $base . '&grade=A', 'active' => $gradeFilter === 'A'],
    ['label' => '深圳现货', 'href' => $base . '&location=' . rawurlencode('深圳'), 'active' => $locationFilter === '深圳'],
    ['label' => '价格从低到高', 'href' => $base . '&sort=price_asc', 'active' => $sort === 'price_asc'],
]);

if ($products === []) {
    if ($legacyHits !== []) {
        echo '<div class="card search-fallback"><span class="pill">旧库可继续查</span><h3>在售目录暂无匹配</h3><p>旧库找到 ' . count($legacyHits) . ' 条相近料号，可继续按原厂型号核对。</p><a class="btn btn-bom" href="' . Cui::url('/category/resistor/parts?q=' . rawurlencode($q)) . '">' . Cui::icon('file') . '<span>查看旧库料号</span></a></div>';
    } else {
        echo CuiEmpty::render('没有找到匹配物料', '换个型号/品牌，或上传 BOM 让我们帮你找。', CuiButton::render(['label' => '上传 BOM', 'icon' => 'upload', 'href' => '/bom', 'attrs' => ['class' => 'btn-bom']]));
    }
} else {
    echo '<div class="product-grid">';
    foreach ($products as $p) {
        echo CuiProductCard::render($p);
    }
    echo '</div>';
}

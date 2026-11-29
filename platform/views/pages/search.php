<?php
declare(strict_types=1);
/** @var string $q */
$q = trim((string) ($q ?? ($_GET['q'] ?? '')));
$type = (string) ($_GET['type'] ?? 'all');
if (!in_array($type, ['all', 'listing', 'doc', 'legacy', 'enterprise'], true)) {
    $type = 'all';
}
$cursor = (string) ($_GET['cursor'] ?? '');
$stockFilter = (string) ($_GET['stock'] ?? '');
$gradeFilter = (string) ($_GET['grade'] ?? '');
$categoryFilter = (string) ($_GET['category'] ?? '');

$result = null;
$productCards = [];
$docItems = [];
$facets = [];
$notice = '';
if (Database::configured()) {
    try {
        $repo = new PdoSearchRepository(Database::pdo());
        $searchOptions = [
            'type' => $type,
            'cursor' => $cursor,
            'stock' => $stockFilter === 'in',
            'grade' => $gradeFilter,
            'category' => $categoryFilter,
            'limit' => 24,
        ];
        $load = static fn(): array => $repo->search($q, $searchOptions);
        if ($cursor === '') {
            $result = (new SearchResultCache(STORAGE_PATH . '/cache/search'))->remember([
                'q' => $q,
                'filters' => array_filter([
                    'type' => $type,
                    'stock' => $stockFilter,
                    'grade' => $gradeFilter,
                    'category' => $categoryFilter,
                ], static fn($v): bool => $v !== '' && $v !== 'all'),
                'surface' => 'search',
                'role' => 'public',
            ], $load);
        } else {
            $result = $load();
        }
        foreach ($result['items'] as $item) {
            if (($item['source'] ?? '') === 'listing') {
                $productCards[] = $repo->toProductCard($item);
            } else {
                $docItems[] = $item;
            }
        }
        $facets = $result['facets']['source'] ?? [];
    } catch (Throwable) {
        $notice = '数据库搜索暂不可用，已切换为演示目录。';
        $result = null;
    }
}
if ($result === null) {
    // 演示模式：内存 BM25 排序（无数据库时仍可体验相关性排序）
    $engine = new SearchRankingEngine();
    $docs = [];
    $demo = CatalogRepositoryFactory::make()->all();
    foreach ($demo as $p) {
        $docs[] = [
            'id' => (string) $p['id'],
            'title' => (string) $p['title'],
            'body' => (string) ($p['spec'] ?? '') . ' ' . (string) ($p['location'] ?? ''),
            'tags' => [(string) ($p['badge'] ?? '')],
            'meta' => ['source' => 'demo'],
        ];
    }
    $engine->indexDocs('demo', $docs);
    $ranked = $engine->search('demo', $q, [], 24);
    $byId = [];
    foreach ($demo as $p) {
        $byId[(string) $p['id']] = $p;
    }
    foreach ($ranked as $row) {
        if (isset($byId[(string) $row['id']])) {
            $productCards[] = $byId[(string) $row['id']];
        }
    }
    $result = [
        'query' => ['raw' => $q, 'normalized' => $q, 'tokens' => $engine->tokenize($q)],
        'items' => [],
        'facets' => ['source' => ['demo' => count($productCards)]],
        'total' => count($productCards),
        'limit' => 24,
        'has_more' => false,
        'next_cursor' => null,
        'suggestions' => [],
        'took_ms' => 0.0,
        'bounded' => true,
    ];
    $facets = ['demo' => count($productCards)];
}

$categoryHits = MaterialCategory::search($q);
$baseQuery = static function (array $overrides = []) use ($q, $type, $stockFilter, $gradeFilter, $categoryFilter): string {
    $params = array_filter([
        'q' => $q,
        'type' => $type !== 'all' ? $type : '',
        'stock' => $stockFilter,
        'grade' => $gradeFilter,
        'category' => $categoryFilter,
    ], static fn($v): bool => $v !== '' && $v !== null);
    foreach ($overrides as $k => $v) {
        if ($v === '' || $v === null) {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    return $params === [] ? '' : '?' . http_build_query($params);
};
$sourceLabels = ['listing' => '在售物料', 'legacy' => '旧库料号', 'enterprise' => '企业', 'doc' => '站内索引', 'demo' => '演示目录'];
$total = (int) ($result['total'] ?? 0);
$took = (float) ($result['took_ms'] ?? 0.0);
$queryInfo = (array) ($result['query'] ?? []);
$tokens = (array) ($queryInfo['tokens'] ?? []);

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '寻料 / 搜索'],
]);
echo CuiPageHeader::render([
    'title' => $q !== '' ? '搜索：' . $q : '全部物料',
    'subtitle' => $q !== '' 
        ? '候选 ' . number_format($total) . ' 条（BM25 相关性排序，多源召回，有界候选池）；' . (count($tokens) > 0 ? '检索词：' . implode(' / ', array_slice($tokens, 0, 8)) : '') . ($took > 0 ? '；' . $took . ' ms' : '')
        : '输入型号、料号、品牌、参数或品类；支持中文 2-gram、型号分段、拼写容错与多源结果合并。',
    'actions' => [
        CuiButton::render(['label' => '筛选', 'icon' => 'filter', 'data' => ['action' => 'toast', 'toast' => '筛选使用底部抽屉；支持类型/库存/等级/品类']]),
    ],
]);
if ($notice !== '') {
    echo '<div class="alert alert-warn">' . CuiHtml::e($notice) . '</div>';
}
if (!empty($result['relaxed'])) {
    echo '<div class="alert alert-info">当前筛选条件没有命中，已为你放宽品类/库存/等级筛选，展示更相关的结果。</div>';
}

echo '<form class="filter-bar" action="' . Cui::url('/search') . '" method="get">';
echo '<input class="input" type="search" name="q" value="' . CuiHtml::e($q) . '" placeholder="型号 / 料号 / 品牌 / 封装 / 参数 / 企业" aria-label="搜索">';
echo '<input type="hidden" name="type" value="' . CuiHtml::e($type) . '">';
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

$chips = [];
$facetTotal = (int) ($facets['listing'] ?? 0) + (int) ($facets['legacy'] ?? 0) + (int) ($facets['enterprise'] ?? 0) + (int) ($facets['doc'] ?? 0) + (int) ($facets['demo'] ?? 0);
$chips[] = ['label' => '全部 ' . $facetTotal, 'href' => Cui::url('/search' . $baseQuery(['type' => ''])), 'active' => $type === 'all'];
foreach ($sourceLabels as $key => $label) {
    if ($key === 'demo' && !isset($facets['demo'])) {
        continue;
    }
    if (!isset($facets[$key])) {
        continue;
    }
    $chips[] = ['label' => $label . ' ' . (int) $facets[$key], 'href' => Cui::url('/search' . $baseQuery(['type' => $key === 'doc' ? 'doc' : $key])), 'active' => $type === ($key === 'doc' ? 'doc' : $key)];
}
$chips[] = ['label' => '有库存', 'href' => Cui::url('/search' . $baseQuery(['stock' => $stockFilter === 'in' ? '' : 'in'])), 'active' => $stockFilter === 'in'];
$chips[] = ['label' => 'A 级质检', 'href' => Cui::url('/search' . $baseQuery(['grade' => $gradeFilter === 'A' ? '' : 'A'])), 'active' => $gradeFilter === 'A'];
if ($chips !== []) {
    echo CuiChips::render($chips);
}

$suggestions = (array) ($result['suggestions'] ?? []);
$insightPrices = []; $insightSuppliers = []; $insightStock = 0; $insightLeads = [];
foreach ((array) ($result['items'] ?? []) as $item) {
    if (($item['source'] ?? '') !== 'listing') { continue; }
    $meta = (array) ($item['meta'] ?? []);
    if (isset($meta['price']) && is_numeric($meta['price'])) { $insightPrices[] = (float) $meta['price']; }
    if ((float) ($meta['quantity'] ?? 0) > 0) { $insightStock++; }
    if ((int) ($meta['lead_time_days'] ?? 0) > 0) { $insightLeads[] = (int) $meta['lead_time_days']; }
    $store = trim((string) ($meta['store_name'] ?? ''));
    if ($store !== '') { $insightSuppliers[$store] = true; }
}
if ($productCards !== []) {
    echo '<div class="search-insight" role="status">';
    if ($insightPrices !== []) { echo '<span><b>¥' . number_format(min($insightPrices), 2) . '–¥' . number_format(max($insightPrices), 2) . '</b> 价格区间</span>'; }
    echo '<span><b>' . $insightStock . '</b> 条有库存</span><span><b>' . count($insightSuppliers) . '</b> 家供应商</span>';
    if ($insightLeads !== []) { echo '<span>最快交期 <b>' . min($insightLeads) . '</b> 天</span>'; }
    echo '<span><b>' . count($productCards) . '</b> 条可比较</span>';
    echo '<span class="search-insight-next">下一步：' . CuiButton::render(['label' => '发布需求询价', 'href' => '/demands?tab=publish', 'size' => 'sm']) . CuiButton::render(['label' => '上传 BOM 配单', 'href' => '/bom', 'size' => 'sm']) . '</span>';
    echo '</div>';
}
if ($q !== '' && $total === 0) {
    if ($suggestions !== []) {
        echo '<div class="card search-fallback"><span class="pill">你是不是想搜</span><h3>没有直接命中，试试这些</h3><p>';
        foreach ($suggestions as $suggestion) {
            echo '<a class="link" href="' . Cui::url('/search?q=' . rawurlencode((string) $suggestion)) . '">' . CuiHtml::e((string) $suggestion) . '</a> ';
        }
        echo '</p></div>';
    } else {
        echo CuiEmpty::render('没有找到匹配物料', '换个型号/品牌/参数，或上传 BOM 让我们帮你找。', CuiButton::render(['label' => '上传 BOM', 'icon' => 'upload', 'href' => '/bom']) . ' ' . CuiButton::render(['label' => '发布需求', 'href' => '/demands?tab=publish&q=' . rawurlencode($q)]) . ' ' . CuiButton::render(['label' => '浏览商城', 'href' => '/shops']));
    }
}

if ($productCards !== []) {
    echo '<div class="section-head"><h3>在售物料</h3><span>' . count($productCards) . ' 条 · BM25 排序</span></div>';
    echo '<div class="product-grid">';
    foreach ($productCards as $p) {
        echo CuiProductCard::render($p);
    }
    echo '</div>';
}

if ($docItems !== []) {
    echo '<section class="service-panel"><div class="section-head"><h3>其他来源</h3><span>' . count($docItems) . ' 条（旧库料号 / 企业 / 站内索引）</span></div>';
    echo '<div class="legacy-hit-list">';
    foreach ($docItems as $item) {
        $source = (string) ($item['source'] ?? '');
        $label = $sourceLabels[$source] ?? $source;
        $highlight = (string) ($item['highlight'] ?? '');
        $snippet = $highlight !== '' ? $highlight : CuiHtml::e((string) ($item['snippet'] ?? ''));
        echo '<a href="' . Cui::url((string) ($item['url'] ?? '/search')) . '">'
            . '<span class="badge">' . CuiHtml::e($label) . '</span>'
            . '<code>' . CuiHtml::e((string) ($item['title'] ?? '')) . '</code>'
            . '<span>' . $snippet . '</span>'
            . (isset($item['typo']) ? '<em>拼写容错</em>' : '')
            . '</a>';
    }
    echo '</div></section>';
}

if ($result['next_cursor'] !== null) {
    $next = Cui::url('/search' . $baseQuery(['cursor' => (string) $result['next_cursor']]));
    echo '<p style="margin:18px 0"><a class="btn btn-sm" href="' . $next . '">下一页 →</a></p>';
}

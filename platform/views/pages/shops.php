<?php
declare(strict_types=1);
/**
 * M04 F06 店铺与商品（物料商城）页。
 * 优先使用 StoreProductDirectoryService（新发现读模型）；若旧库尚未迁移 067 表，
 * 自动回退到既有 PdoStoreRepository，保证线上兼容。四态齐备。
 */
$page = StoreProductDirectoryPageData::build(['items' => [], 'total' => 0], ['state' => 'empty']);
$stores = [];
$fallbackNotice = '';
$cursor = trim((string) ($_GET['cursor'] ?? ''));
if (Database::configured()) {
    try {
        $service = new StoreProductDirectoryService(new PdoStoreProductDirectoryRepository(Database::pdo()));
        $safe = $service->safeStores(['cursor' => $cursor, 'limit' => StoreProductDirectoryPageData::PAGE_SIZE]);
        if ($safe['ok']) {
            $summary = $service->summary();
            $page = StoreProductDirectoryPageData::build($safe['data'], ['summary' => $summary]);
            $stores = $page['items'];
        } else {
            throw new RuntimeException((string) $safe['error']['message']);
        }
    } catch (Throwable) {
        try {
            $stores = (new PdoStoreRepository(Database::pdo()))->all(true);
            $page = StoreProductDirectoryPageData::build(['items' => $stores, 'total' => count($stores)], []);
            foreach ($stores as $i => $row) {
                $stores[$i] = ['store_id' => (int) $row['id'], 'store_slug' => (string) $row['slug'], 'store_name' => (string) $row['name'], 'product_count' => (int) ($row['live_listings'] ?? 0), 'in_stock_count' => (int) ($row['live_listings'] ?? 0), 'min_price' => 0.0, 'min_price_text' => '询价', 'url' => '/shop/' . rawurlencode((string) $row['slug']), 'legacy' => true, 'legacy_row' => $row];
            }
            $page['items'] = $stores;
            $page['count'] = count($stores);
            $page['state'] = $stores === [] ? 'empty' : 'ready';
            $fallbackNotice = '店铺发现读模型未迁移，已回退既有商城数据。';
        } catch (Throwable) {
            $page = StoreProductDirectoryPageData::error('店铺数据暂时不可用，请稍后重试');
        }
    }
}
$layout = $page['layout'];
$storeExtras = [];
if ($stores !== [] && Database::configured()) {
    try {
        $ops = new StoreManagementService(Database::pdo());
        foreach ($stores as $shopRow) {
            $sid = (int) ($shopRow['store_id'] ?? 0);
            if ($sid > 0) { $storeExtras[$sid] = $ops->publicBadges($sid); }
        }
    } catch (Throwable) {
        $storeExtras = [];
    }
}

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '物料商城']]);
echo CuiPageHeader::render([
    'title' => '物料商城',
    'subtitle' => '按商家信用等级选料；每个商家一个独立商城，点评可追溯。',
    'actions' => [CuiButton::render(['label' => '寻料', 'href' => '/search'])],
]);
echo CuiSectionSearch::render('stores', '', '搜索店铺名称 / 描述');
if ($fallbackNotice !== '') {
    echo '<div class="alert alert-warn">' . CuiHtml::e($fallbackNotice) . '</div>';
}
if ($page['error'] !== null) {
    echo '<div class="alert alert-warn" data-store-error role="alert">' . CuiHtml::e((string) $page['error']) . ' <a class="link" href="' . Cui::url('/shops') . '">重试</a></div>';
}
echo '<section class="service-panel" id="store-directory" data-store-directory data-store-state="' . CuiHtml::e($page['state']) . '" aria-labelledby="store-directory-title">';
echo '<div class="section-head"><h2 id="store-directory-title">商家商城</h2><span>' . (int) $page['count'] . ' 家 · ' . CuiHtml::e((string) $page['state']) . '</span></div>';
echo '<div class="shop-skeleton" data-store-skeleton aria-hidden="true"' . ($page['loading'] ? '' : ' hidden') . '><div class="shop-skeleton-row"></div><div class="shop-skeleton-row"></div><div class="shop-skeleton-row"></div></div>';
$reservedStyle = $page['aria']['busy'] === 'true' ? ' style="min-height:' . (int) $layout['reserved_height_px'] . 'px"' : '';
echo '<div id="store-directory-results" data-store-results aria-busy="' . CuiHtml::e($page['aria']['busy']) . '"' . $reservedStyle . '>';
if ($page['state'] === 'error') {
    echo '<p class="hint">可稍后重试；商城列表与搜索不受影响。</p>';
} elseif ($stores === []) {
    echo CuiEmpty::render('暂无商家', '配置数据库/完成商家入驻后会显示商家商城。');
} else {
    $shopProductTotal = 0; $shopStockTotal = 0; $shopMinPrices = [];
    foreach ($stores as $shopRow) {
        $shopProductTotal += (int) ($shopRow['product_count'] ?? 0);
        $shopStockTotal += (int) ($shopRow['in_stock_count'] ?? 0);
        if ((float) ($shopRow['min_price'] ?? 0) > 0) { $shopMinPrices[] = (float) $shopRow['min_price']; }
    }
    echo '<div class="shop-insight" role="status"><span><b>' . count($stores) . '</b> 家商城</span><span><b>' . $shopProductTotal . '</b> 件在售</span><span><b>' . $shopStockTotal . '</b> 件有货</span>';
    if ($shopMinPrices !== []) { echo '<span>起价低至 <b>¥' . number_format(min($shopMinPrices), 2) . '</b></span>'; }
    echo '<span class="shop-insight-next"><a class="link" href="' . Cui::url('/demands?tab=publish') . '">批量询价 →</a></span></div>';
    echo '<div class="shop-grid">';
    foreach ($stores as $s) {
        if (!empty($s['legacy'])) {
            $row = $s['legacy_row'];
            $grade = (string) ($row['grade'] ?? 'NA');
            $score = (int) ($row['score'] ?? 0);
            $rating = (float) ($row['rating'] ?? 0);
            $logo = (string) ($row['logo'] ?? '');
            echo CuiCard::render(
                '<div class="shop-card-head"><div class="shop-logo">' . ($logo !== '' ? '<img src="' . CuiHtml::e($logo) . '" alt="">' : '店') . '</div>'
                . '<div><div class="shop-name">' . CuiHtml::e((string) $row['name']) . '</div><div class="muted small">' . CuiHtml::e((string) ($row['merchant_code'] ?? '未认证')) . ' · ' . CuiHtml::e((string) ($row['address'] ?? '')) . '</div></div>'
                . '<div class="credit-pill credit-' . CuiHtml::e(strtolower($grade)) . '">' . CuiHtml::e($grade) . '<small>' . $score . '</small></div></div>'
                . '<div class="shop-stats"><span>★ ' . number_format($rating, 1) . '</span><span>' . (int) ($row['review_count'] ?? 0) . ' 条点评</span><span>' . (int) ($row['live_listings'] ?? 0) . ' 件在售</span></div>'
                . '<p class="muted">' . CuiHtml::e((string) ($row['description'] ?? '')) . '</p>'
                . '<div class="shop-actions">' . CuiButton::render(['label' => '进入商城', 'variant' => 'primary', 'href' => '/shop/' . rawurlencode((string) $row['slug'])]) . '<a class="link" href="' . Cui::url('/demands?tab=publish') . '">批量询价 →</a></div>'
            );
            continue;
        }
        echo '<article class="shop-directory-card" data-store-row>'
            . '<h3 class="shop-name"><a href="' . Cui::url((string) $s['url']) . '">' . CuiHtml::e((string) $s['store_name']) . '</a></h3>'
            . '<p class="muted small">' . CuiHtml::e((string) $s['store_slug']) . ' · 商品 ' . (int) $s['product_count'] . ' 件 · 有货 ' . (int) $s['in_stock_count'] . ' 件</p>'
            . '<div class="shop-tags">';
        foreach ($storeExtras[(int) $s['store_id']]['badges'] ?? [] as $badge) { echo '<span>' . CuiHtml::e((string) $badge['label']) . '</span>'; }
        foreach (array_slice($storeExtras[(int) $s['store_id']]['tags'] ?? [], 0, 4) as $tag) { echo '<span>' . CuiHtml::e((string) $tag) . '</span>'; }
        echo '</div>'
            . '<div class="shop-stats"><span>起价 ' . CuiHtml::e((string) $s['min_price_text']) . '</span><span>' . (int) $s['product_count'] . ' 件在售</span></div>'
            . '<div class="shop-actions">' . CuiButton::render(['label' => '进入商城', 'variant' => 'primary', 'href' => (string) $s['url']]) . '<a class="link" href="' . Cui::url('/demands?tab=publish') . '">批量询价 →</a></div>'
            . '</article>';
    }
    echo '</div>';
    if ($page['next_url'] !== null) {
        echo '<p><a class="btn btn-sm" href="' . Cui::url((string) $page['next_url']) . '">下一页 →</a></p>';
    }
}
echo '</div></section>';

if ($page['items'] !== [] && $page['state'] === 'ready') {
    echo '<section class="service-panel"><div class="section-head"><h3>商品发现</h3><span>按店铺/类目/关键词检索</span></div><p class="hint">可通过 <code>/api/v1/directory/products</code> 按类目、品牌与关键词检索商品；游标分页。</p></section>';
}

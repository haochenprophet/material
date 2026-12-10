<?php
declare(strict_types=1);
/** @var string $slug */
$store = null;
$listings = [];
$reviews = [];
$historySpark = '';
$storeOps = null;
$announcements = [];
$featured = [];
$featuredIds = [];
$reviewRepo = null;
$promotions = [];
$followState = ['count' => 0, 'following' => false];
$q = trim((string) ($_GET['q'] ?? ''));
$cat = max(0, (int) ($_GET['cat'] ?? 0));
$categories = [];
$reviewSummary = ['total' => 0, 'average' => 0.0, 'distribution' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]];
$contactUserId = null;
if (Database::configured()) {
    $repo = new PdoStoreRepository(Database::pdo());
    $store = $repo->findBySlug((string) ($slug ?? ''));
    if ($store !== null && (string) $store['status'] === 'active') {
        $listings = $repo->listings((int) $store['id']);
        $reviews = (new PdoReviewRepository(Database::pdo()))->forStore((int) $store['id'], 20);
        $reviewRepo = new PdoReviewRepository(Database::pdo());
        $history = (new PdoCreditRepository(Database::pdo()))->history('merchant', (int) $store['id'], 10);
        $historySpark = (new CreditHistory())->sparkline((new CreditHistory())->points($history), 320, 64);
        try {
            $storeOps = new StoreManagementService(Database::pdo());
            $opsStore = $storeOps->find((int) $store['id']);
            if ($opsStore !== null) { $store = array_merge($store, $opsStore); }
            $announcements = $storeOps->announcements((int) $store['id'], 3);
            $promotions = $storeOps->promotions((int) $store['id'], true, 3);
            $followState = $storeOps->followState((int) $store['id'], (int) (Auth::id() ?? 0));
            $categories = $storeOps->categories((int) $store['id']);
            $reviewSummary = $storeOps->reviewSummary((int) $store['id']);
            $contactUserId = $storeOps->contactUserId((int) $store['id']);
            $featured = $storeOps->featured((int) $store['id'], 8);
            foreach ($featured as $f) { $featuredIds[(int) $f['listing_id']] = true; }
            if ($featuredIds !== []) {
                usort($listings, static fn (array $a, array $b): int => ((int) isset($featuredIds[(int) $a['id']]) <=> (int) isset($featuredIds[(int) $b['id']])) * -1);
            }
        } catch (Throwable) {
            $storeOps = null;
        }
    } else {
        $store = null;
    }
}
if ($store === null) {
    echo CuiBreadcrumb::render([['label' => '物料商城', 'href' => '/shops'], ['label' => '商家']]);
    echo CuiEmpty::render('商城不存在或已暂停', '换一个商家看看。', CuiButton::render(['label' => '返回商城', 'href' => '/shops']));
    return;
}
if ($q !== '') {
    $needle = mb_strtolower($q);
    $listings = array_values(array_filter($listings, static function (array $row) use ($needle): bool {
        $haystack = mb_strtolower(implode(' ', [
            (string) ($row['title'] ?? ''),
            (string) ($row['part_number'] ?? ''),
            (string) ($row['material_name'] ?? ''),
        ]));
        return mb_strpos($haystack, $needle) !== false;
    }));
}
if ($cat > 0) {
    $listings = array_values(array_filter($listings, static fn (array $row): bool => (int) ($row['category_id'] ?? 0) === $cat));
}
$sort = (string) ($_GET['sort'] ?? '');
if ($sort === 'price_asc') {
    usort($listings, static fn (array $a, array $b): int => (float) ($a['price'] ?? 0) <=> (float) ($b['price'] ?? 0));
} elseif ($sort === 'price_desc') {
    usort($listings, static fn (array $a, array $b): int => (float) ($b['price'] ?? 0) <=> (float) ($a['price'] ?? 0));
} elseif ($sort === 'newest') {
    usort($listings, static fn (array $a, array $b): int => (int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0));
}
$totalListings = count($listings);
$perPage = 24;
$totalPages = max(1, (int) ceil($totalListings / $perPage));
$pageNo = max(1, min($totalPages, (int) ($_GET['page'] ?? 1)));
$pageListings = array_slice($listings, ($pageNo - 1) * $perPage, $perPage);
$shopUrl = static function (array $params) use ($slug): string {
    $params = array_filter($params, static fn ($v): bool => $v !== '' && $v !== null);
    return '/shop/' . rawurlencode((string) $slug) . ($params !== [] ? '?' . http_build_query($params) : '');
};
$grade = (string) ($store['grade'] ?? 'NA');
$score = (int) ($store['score'] ?? 0);
$rating = (float) ($store['rating'] ?? 0);
$banner = trim((string) ($store['banner'] ?? $store['profile_banner'] ?? ''));
$logo = trim((string) ($store['logo'] ?? ''));
$serviceTags = $storeOps !== null ? $storeOps->serviceTags($store) : [];
$badges = $storeOps !== null ? $storeOps->trustBadges($store) : [];
$shippingPolicy = trim((string) ($store['shipping_policy'] ?? ''));
$afterSalesPolicy = trim((string) ($store['after_sales_policy'] ?? ''));
$serviceHours = trim((string) ($store['service_hours'] ?? ''));
$servicePhone = trim((string) ($store['service_phone'] ?? ''));
echo '<style>.shop-banner{height:170px;border-radius:16px;background-size:cover;background-position:center;margin-bottom:10px;border:1px solid #e5e5ea}.shop-tags{display:flex;gap:5px;flex-wrap:wrap;margin:8px 0}.shop-tags span{font-size:10px;background:#ecfdf5;color:#047857;padding:3px 7px;border-radius:4px}.shop-announce{border-left:3px solid #f59e0b;background:#fffbeb;border-radius:8px;padding:8px 11px;margin:8px 0;font-size:11.5px;color:#92400e}</style>';
if ($banner !== '') { echo '<div class="shop-banner" style="background-image:url(' . CuiHtml::e($banner) . ')" role="img" aria-label="' . CuiHtml::e((string) $store['name']) . ' 店铺横幅"></div>'; }
$announcementText = '';
foreach ($announcements as $a) { if ((string) ($a['status'] ?? '') === 'active') { $announcementText .= '<b>' . CuiHtml::e((string) $a['title']) . '</b>：' . CuiHtml::e((string) $a['body']) . '<br>'; } }
if ($announcementText !== '') { echo '<div class="shop-announce">' . $announcementText . '</div>'; }
if ($promotions !== []) {
    echo '<div class="shop-tags" style="margin:6px 0">';
    foreach ($promotions as $promo) {
        echo '<span style="background:#fff7ed;color:#9a3412">' . CuiHtml::e((string) ($promo['title'] ?? '')) . ' · ' . CuiHtml::e((string) ($promo['benefit'] ?? '')) . '</span>';
    }
    echo '</div>';
}
echo '<div class="shop-hero">';
echo '<div><div class="eyebrow-dark">商家商城 · ' . CuiHtml::e((string) ($store['merchant_code'] ?? '未认证')) . '</div><div style="display:flex;align-items:center;gap:9px">' . ($logo !== '' ? '<img src="' . CuiHtml::e($logo) . '" alt="" style="width:38px;height:38px;border-radius:9px;object-fit:cover">' : '') . '<h1>' . CuiHtml::e((string) $store['name']) . '</h1></div><p class="muted">' . CuiHtml::e((string) ($store['tagline'] ?? '')) . ' ' . CuiHtml::e((string) ($store['profile_description'] ?? $store['description'] ?? '')) . '</p><div class="shop-tags">';
foreach ($badges as $badge) { echo '<span style="background:#eff6ff;color:#1e40af">' . CuiHtml::e((string) $badge['label']) . '</span>'; }
foreach (array_slice($serviceTags, 0, 8) as $tag) { echo '<span>' . CuiHtml::e($tag) . '</span>'; }
echo '</div><div class="shop-stats"><span>★ ' . number_format($rating, 1) . '</span><span>' . (int) ($store['review_count'] ?? 0) . ' 条点评</span><span>' . $totalListings . ' 件在售</span><span>关注 ' . (int) $followState['count'] . '</span><span>响应 &lt; ' . (int) ($store['response_hours'] ?? 24) . ' 小时</span><span>起订 ' . (int) ($store['min_order_qty'] ?? 1) . ' 件</span></div></div>';
if ($shippingPolicy !== '' || $afterSalesPolicy !== '') {
    echo '<div class="shop-tags" style="margin:6px 0">';
    if ($shippingPolicy !== '') { echo '<span style="background:#f0fdf4;color:#166534">' . CuiHtml::e($shippingPolicy) . '</span>'; }
    if ($afterSalesPolicy !== '') { echo '<span style="background:#fef2f2;color:#991b1b">' . CuiHtml::e($afterSalesPolicy) . '</span>'; }
    echo '</div>';
}
if ($serviceHours !== '' || $servicePhone !== '') {
    echo '<div class="shop-tags" style="margin:6px 0">';
    if ($serviceHours !== '') { echo '<span style="background:#f8fafc;color:#334155">' . CuiHtml::e($serviceHours) . '</span>'; }
    if ($servicePhone !== '') { echo '<a class="btn btn-sm" href="tel:' . CuiHtml::e(rawurlencode($servicePhone)) . '">' . CuiHtml::e($servicePhone) . '</a>'; }
    echo '</div>';
}
if ((int) ($store['vacation_mode'] ?? 0) === 1) {
    echo '<div class="shop-announce"><b>' . CuiHtml::e((string) ($store['vacation_note'] ?: '休假中')) . '</b>' . ((string) ($store['vacation_until'] ?? '') !== '' ? ' · ' . CuiHtml::e((string) $store['vacation_until']) : '') . '</div>';
}
echo '<div class="credit-box"><div class="credit-grade credit-' . CuiHtml::e(strtolower($grade)) . '">' . CuiHtml::e($grade) . '</div><div><b>信用分 ' . $score . ' / 100</b><p class="small muted">由全部商品点评聚合，类似芝麻信用</p></div></div>';
echo '</div>';
$storeSchema = [
    '@context' => 'https://schema.org',
    '@type' => 'Store',
    'name' => (string) $store['name'],
    'url' => Cui::absoluteUrl('/shop/' . rawurlencode((string) ($slug ?? ''))),
    'description' => (string) ($store['tagline'] ?: $store['description'] ?? ''),
    'telephone' => (string) ($store['service_phone'] ?? ''),
];
if ($logo !== '') { $storeSchema['logo'] = Cui::absoluteUrl($logo); }
if ((int) ($store['review_count'] ?? 0) > 0) {
    $storeSchema['aggregateRating'] = [
        '@type' => 'AggregateRating',
        'ratingValue' => round((float) ($store['avg_rating'] ?? $store['rating'] ?? 0), 2),
        'reviewCount' => (int) $store['review_count'],
    ];
}
echo '<script type="application/ld+json" nonce="' . CuiHtml::e(Cui::cspNonce()) . '">' . json_encode($storeSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
$interactionType = 'store';
$interactionId = (string) $store['id'];
$interactionReturn = '/shop/' . rawurlencode((string) ($slug ?? ''));
require PLATFORM_PATH . '/views/components/interaction-bar.php';
if (Auth::check() && Auth::hasDatabaseIdentity()) {
    echo '<form method="post" action="' . Cui::url('/shop/' . rawurlencode((string) ($slug ?? '')) . '/follow') . '" style="display:inline-block;margin:6px 0">' . Cui::csrfField() . '<button class="btn btn-sm" type="submit" aria-pressed="' . ($followState['following'] ? 'true' : 'false') . '">关注</button> <span class="small muted">' . (int) $followState['count'] . '</span></form>';
}
$contactHref = $contactUserId !== null ? '/messages?to=' . $contactUserId . '&contact=seller' : '/messages?contact=seller';
echo '<span style="display:inline-block;margin-left:6px">' . CuiButton::render(['label' => '消息', 'icon' => 'chat', 'href' => $contactHref]) . '</span>';
$shopNotice = Cui::flash('shop_notice');
$shopError = Cui::flash('shop_error');
if ($shopNotice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($shopNotice) . '</div>'; }
if ($shopError !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($shopError) . '</div>'; }

if ($historySpark !== '') {
    echo CuiCard::render(CuiCard::header('商家信用趋势', '最近 10 次重算') . $historySpark);
}

echo CuiCard::render(CuiCard::header('在售物料', '共 ' . $totalListings . ' 件') . CuiSectionSearch::render('store_products', $q, '搜索'));
if ($categories !== []) {
    echo '<div class="filter-bar" style="margin:6px 0"><a class="btn btn-sm' . ($cat === 0 ? ' btn-primary' : '') . '" href="' . Cui::url($shopUrl(['q' => $q, 'sort' => $sort])) . '">全部</a>';
    foreach ($categories as $category) {
        echo '<a class="btn btn-sm' . ($cat === (int) $category['id'] ? ' btn-primary' : '') . '" href="' . Cui::url($shopUrl(['q' => $q, 'sort' => $sort, 'cat' => (int) $category['id']])) . '">' . CuiHtml::e((string) $category['name']) . ' (' . (int) $category['count'] . ')</a>';
    }
    echo '</div>';
}
echo '<div class="filter-bar" style="margin:6px 0">';
foreach (['' => '★', 'price_asc' => '¥↑', 'price_desc' => '¥↓', 'newest' => '#'] as $sortKey => $sortLabel) {
    echo '<a class="btn btn-sm' . ($sort === $sortKey ? ' btn-primary' : '') . '" href="' . Cui::url($shopUrl(['q' => $q, 'cat' => $cat, 'sort' => $sortKey])) . '">' . CuiHtml::e($sortLabel) . '</a>';
}
echo '</div>';
if ($q !== '') {
    echo '<p class="hint">搜索 <b>' . CuiHtml::e($q) . '</b> · ' . $totalListings . ' 件 · <a class="link" href="' . Cui::url($shopUrl(['sort' => $sort, 'cat' => $cat])) . '">全部</a></p>';
}
if ($listings === []) {
    echo '<div class="notice">' . ($q !== '' ? '搜索 · 物料' : '该商家暂无已上架物料。') . '</div>';
} else {
    echo '<div class="product-grid">';
    foreach ($pageListings as $l) {
        $img = (string) ($l['image_path'] ?? '');
        echo CuiProductCard::render([
            'id' => 'p' . (int) $l['id'],
            'title' => (string) $l['title'],
            'spec' => (string) $l['part_number'] . ' · ' . (string) $l['grade'] . ' 级',
            'price' => '¥' . number_format((float) $l['price'], 2),
            'unit' => '个',
            'stock' => '库存 ' . number_format((float) $l['quantity'], 0),
            'location' => (string) $store['name'],
            'badge' => (string) ($l['material_grade'] ?? '待评'),
            'badgeKind' => ((string) ($l['material_grade'] ?? '') === 'AA' || (string) ($l['material_grade'] ?? '') === 'AAA') ? 'ok' : '',
            'thumb' => (string) $l['part_number'],
            'image' => $img,
        ]);
    }
    echo '</div>';
    if ($totalPages > 1) {
        echo '<div class="filter-bar" style="margin:8px 0">';
        if ($pageNo > 1) { echo '<a class="btn btn-sm" href="' . Cui::url($shopUrl(['q' => $q, 'sort' => $sort, 'cat' => $cat, 'page' => $pageNo - 1])) . '">←</a>'; }
        echo '<span class="small muted">' . $pageNo . ' / ' . $totalPages . '</span>';
        if ($pageNo < $totalPages) { echo '<a class="btn btn-sm" href="' . Cui::url($shopUrl(['q' => $q, 'sort' => $sort, 'cat' => $cat, 'page' => $pageNo + 1])) . '">→</a>'; }
        echo '</div>';
    }
}
echo '</div>';

$reviewHtml = '<div class="review-list">';
$summaryMax = max(1, ...array_values($reviewSummary['distribution']));
$reviewHtml .= '<div style="margin-bottom:8px">';
foreach ([5, 4, 3, 2, 1] as $star) {
    $count = (int) ($reviewSummary['distribution'][$star] ?? 0);
    $width = (int) round($count / $summaryMax * 100);
    $reviewHtml .= '<div style="display:flex;align-items:center;gap:6px;margin:2px 0"><span class="stars" style="width:58px">' . str_repeat('★', $star) . '</span><div style="flex:1;height:5px;background:#eef2f7;border-radius:3px;overflow:hidden"><i style="display:block;height:100%;width:' . $width . '%;background:#f59e0b"></i></div><span class="small muted">' . $count . '</span></div>';
}
$reviewHtml .= '</div>';
if ($reviews === []) {
    $reviewHtml .= '<div class="notice">暂无点评。</div>';
}
foreach ($reviews as $r) {
    $stars = str_repeat('★', (int) $r['rating']) . str_repeat('☆', 5 - (int) $r['rating']);
    $reviewHtml .= '<div class="review-item"><div class="review-top"><b>' . CuiHtml::e((string) $r['author_name']) . '</b><span class="stars">' . $stars . '</span><span class="muted small">' . CuiHtml::e((string) ($r['material_name'] ?? '')) . ' · ' . CuiHtml::e(substr((string) $r['created_at'], 0, 10)) . '</span></div><p>' . CuiHtml::e((string) $r['content']) . '</p>';
    foreach ($reviewRepo !== null ? $reviewRepo->replies((int) $r['id']) : [] as $reply) {
        $reviewHtml .= '<div class="muted small" style="background:#f8fafc;border-left:2px solid #93c5fd;padding:4px 8px;margin:4px 0">商家回复：' . CuiHtml::e((string) ($reply['content'] ?? '')) . '</div>';
    }
    $reviewHtml .= '</div>';
}
$reviewHtml .= '</div>';
echo CuiCard::render(CuiCard::header('全部商品点评', count($reviews) . ' 条') . $reviewHtml);
echo '<p class="small muted">信用分只统计 visible 点评；后台可隐藏违规点评并自动重算。</p>';

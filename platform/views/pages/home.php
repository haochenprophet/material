<?php
declare(strict_types=1);
/** @var array<int, array<string, mixed>> $products */
$products = CatalogRepositoryFactory::make()->all(12);

$categories = MaterialCategory::all();
$categoryTotal = array_sum(array_map(static fn (array $c): int => empty($c['virtual']) ? (int) $c['count'] : 0, $categories));
$homeJsonLd = [
    '@context' => 'https://schema.org',
    '@type' => 'Organization',
    'name' => APP_NAME,
    'url' => Cui::absoluteUrl('/'),
    'description' => '电子物料选型、BOM 配单与供需交易平台',
    'logo' => Cui::absoluteUrl('/assets/img/app-icon.svg'),
];
echo '<script type="application/ld+json" nonce="' . CuiHtml::e(Cui::cspNonce()) . '">' . json_encode($homeJsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';

echo '<section class="cat-hub" id="categories">';
echo '<h1 class="sr-only">格物致知 · 电子物料选型与 BOM 配单</h1>';
echo '<form class="cat-hub-search cat-hub-search-top" action="' . Cui::url('/search') . '" method="get" role="search">';
echo '<span class="hub-search-icon">' . Cui::icon('search') . '</span>';
echo '<label class="sr-only" for="hub-q">搜索物料</label>';
echo '<input id="hub-q" type="search" name="q" placeholder="输入型号 / 品牌 / 封装 / 参数，例如：STM32、0402、TVS、DDR">';
echo '<button class="btn btn-primary" type="submit">搜全站</button>';
echo '</form>';
echo '<div class="cat-hub-head"><div><span class="cat-kicker">品类寻料 · CATEGORY HUB</span><h2>按品类快速找料</h2><p>24 个物料大类，覆盖 25,270 条旧库样本；按商家、价格、交期、参数快速缩小范围。</p></div><a class="link" href="' . Cui::url('/search') . '">全站搜索 →</a></div>';
echo '<div class="cat-hub-grid">';
foreach ($categories as $key => $c) {
    $visual = MaterialCategory::visual((string) $key);
    echo '<a class="cat-hub-card" href="' . Cui::url('/category/' . rawurlencode((string) $key)) . '" style="--cat:' . CuiHtml::e($visual['color']) . ';--cat-soft:' . CuiHtml::e($visual['soft']) . '" aria-label="' . CuiHtml::e((string) $c['name']) . ' 品类">';
    echo '<span class="cat-hub-icon">' . Cui::icon($visual['icon']) . '</span>';
    echo '<span class="cat-hub-name">' . CuiHtml::e((string) $c['name']) . '<i class="cat-code" aria-hidden="true">' . CuiHtml::e($visual['code']) . '</i></span>';
    echo '<span class="cat-hub-en">' . CuiHtml::e((string) $c['en']) . '</span>';
    echo '<span class="cat-hub-count">' . number_format((int) $c['count']) . ' <i>样本</i></span>';
    echo '<span class="cat-hub-tagline">' . CuiHtml::e((string) $c['tagline']) . '</span>';
    echo '<span class="cat-hub-subs">';
    foreach (array_slice($c['subs'], 0, 3) as $sn) {
        echo '<i>' . CuiHtml::e((string) $sn) . '</i>';
    }
    echo '</span></a>';
}
echo '</div>';
echo '<div class="cat-hub-foot"><span><b>' . count($categories) . '</b> 个品类</span><span><b>' . number_format($categoryTotal) . '</b> 条旧库样本</span><span>价格为演示参考 · 支持 BOM 配单</span></div>';
echo '</section>';

if (Auth::check() && (string) (Auth::user()['role'] ?? '') === 'buyer' && Database::configured()) {
    $homeOverview = null;
    try { $homeOverview = (new BuyerAccountOverviewService(Database::pdo()))->overview((int) Auth::id()); } catch (Throwable) {}
    if (is_array($homeOverview)) {
        echo '<section class="home-next" aria-labelledby="home-next-title"><div class="home-next-main"><span class="cat-kicker">YOUR NEXT STEP</span><h2 id="home-next-title">继续你的采购</h2><p>';
        echo '待完善需求 <b>' . (int) $homeOverview['pending_demands'] . '</b> · 待处理报价 <b>' . (int) $homeOverview['pending_quotes'] . '</b> · 进行中订单 <b>' . (int) $homeOverview['active_orders'] . '</b> · 待支付 <b>' . (int) $homeOverview['pending_payments'] . '</b>';
        echo '</p>';
        if (($homeOverview['latest_demand']['title'] ?? '') !== '') { echo '<div class="home-next-latest">最近需求：<a href="/demands?tab=mine&rfq_no=' . rawurlencode((string) $homeOverview['latest_demand']['rfq_no']) . '">' . CuiHtml::e((string) $homeOverview['latest_demand']['title']) . '</a><span>' . CuiHtml::e((string) ($homeOverview['latest_demand']['status'] ?? '')) . '</span></div>'; }
        echo '</div><div class="home-next-actions"><a class="btn btn-primary" href="' . Cui::url((string) $homeOverview['next']['href']) . '">' . CuiHtml::e((string) $homeOverview['next']['label']) . ' →</a><a class="btn" href="' . Cui::url('/search') . '">继续找料</a></div></section>';
    }
}

/* 按规格找料：每类取旧库样本中最高频的规格特征，点一下直达已筛选品类页 */
echo '<section class="spec-quick" aria-labelledby="spec-quick-head">';
echo '<div class="spec-quick-head"><h2 id="spec-quick-head">按规格找料</h2><p>24 个大类的高频规格特征，点击直接进入已筛选结果，省去逐层点选</p></div>';
echo '<div class="spec-quick-grid">';
foreach ($categories as $key => $c) {
    $visual = MaterialCategory::visual((string) $key);
    $chips = MaterialFacetSource::highlights((string) $key, 3, false);
    $catUrl = Cui::url('/category/' . rawurlencode((string) $key));
    echo '<article class="spec-quick-card" style="--cat:' . CuiHtml::e($visual['color']) . ';--cat-soft:' . CuiHtml::e($visual['soft']) . '">';
    echo '<a class="spec-quick-top" href="' . $catUrl . '" aria-label="' . CuiHtml::e((string) $c['name']) . ' 全部在售">';
    echo '<span class="spec-quick-icon">' . Cui::icon($visual['icon']) . '</span>';
    echo '<span class="spec-quick-title"><span class="spec-quick-name">' . CuiHtml::e((string) $c['name']) . '<i class="spec-quick-code" aria-hidden="true">' . CuiHtml::e($visual['code']) . '</i></span>';
    echo '<span class="spec-quick-en">' . CuiHtml::e(substr((string) $c['en'], 0, 22)) . '</span></span>';
    echo '<span class="spec-quick-go" aria-hidden="true">全部 →</span>';
    echo '</a>';
    echo '<div class="spec-quick-chips">';
    if ($chips === []) {
        echo '<span class="spec-quick-empty">暂无规格样本</span>';
    }
    foreach ($chips as $chip) {
        $chipLabel = (string) $c['name'] . ' · ' . (string) $chip['label'];
        echo '<a class="spec-quick-chip" href="' . Cui::url((string) $chip['href']) . '" aria-label="' . CuiHtml::e($chipLabel) . '，查看该规格" title="' . CuiHtml::e($chipLabel . ' · 匹配 ' . (int) ($chip['count'] ?? 0) . ' 条（' . MaterialFacetSource::sourceLabel() . '）') . '">';
        echo CuiHtml::e((string) $chip['label']);
        echo '<em>' . number_format((int) ($chip['count'] ?? 0)) . '</em>';
        echo '</a>';
    }
    echo '</div></article>';
}
echo '</div></section>';

echo '<section class="role-portals" aria-labelledby="role-heading">';
echo '<div class="role-head"><div><span class="cat-kicker">TRADE ROLES</span><h2 id="role-heading">让每一种角色都更快成交</h2><p>买家、卖家、企业、商家共用一套物料数据、报价与履约基础设施。</p></div><a class="link" href="' . Cui::url('/shops') . '">进入物料商城 →</a></div>';
echo '<div class="role-grid">';
$roles = [
    ['买家', '选型、比价、BOM 配单', '25,270 旧库料号', 'search', '/search', 'blue'],
    ['卖家', '提报、库存、结算', '30 分钟报价', 'upload', '/seller', 'teal'],
    ['企业', '批量采购、合同、对账', '批量询价', 'box', '/enterprise', 'amber'],
    ['商家', '入驻、KYC、商家商城', '认证后开店', 'card', '/merchant', 'rose'],
];
foreach ($roles as [$name, $desc, $metric, $icon, $href, $tone]) {
    echo '<a class="role-card role-' . CuiHtml::e($tone) . '" href="' . Cui::url($href) . '">';
    echo '<span class="role-icon">' . Cui::icon($icon) . '</span>';
    echo '<span class="role-body"><b>' . CuiHtml::e($name) . '</b><span>' . CuiHtml::e($desc) . '</span></span>';
    echo '<span class="role-meta">' . CuiHtml::e($metric) . ' <i>→</i></span>';
    echo '</a>';
}
echo '</div></section>';

echo CuiChips::render([
    ['label' => '全部', 'active' => true],
    ['label' => '连接器', 'href' => '/search?q=连接器'],
    ['label' => '被动件', 'href' => '/search?q=电容'],
    ['label' => 'IC', 'href' => '/search?q=STM32'],
    ['label' => '停产物料', 'href' => '/search?q=停产'],
    ['label' => '设备/仪器', 'href' => '/search'],
]);

echo CuiCard::header('为你推荐 · 检测过、可追溯', '', '<a class="link" href="' . Cui::url('/search') . '">查看全部 →</a>');
echo '<div class="product-grid">';
foreach ($products as $p) {
    echo CuiProductCard::render($p);
}
echo '</div>';

echo CuiCard::render(
    '<div class="grid3"><div class="mini"><b>120+</b><span>源头工厂/机构</span></div><div class="mini"><b>1,200+</b><span>活跃买家</span></div><div class="mini"><b>100%</b><span>货值 ≥5,000 元批次全检</span></div></div>',
    ['class' => 'trust-card']
);

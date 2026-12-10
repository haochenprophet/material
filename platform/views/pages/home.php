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

echo '<style>
.supply-ad{position:relative;overflow:hidden;margin:14px 0 16px;padding:14px 18px;border:1px solid rgba(147,197,253,.28);border-radius:14px;background:radial-gradient(560px 220px at 92% 0%,rgba(45,212,191,.22),transparent 65%),linear-gradient(112deg,#0b1733,#1e3a8a 58%,#0f766e);color:#fff;box-shadow:0 14px 34px rgba(15,23,42,.18)}
.supply-ad:before{content:"";position:absolute;inset:0;background-image:linear-gradient(rgba(255,255,255,.04) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.04) 1px,transparent 1px);background-size:30px 30px;mask-image:linear-gradient(90deg,rgba(0,0,0,.55),transparent 75%);pointer-events:none}
.supply-ad-inner{position:relative;display:flex;align-items:center;gap:18px;flex-wrap:wrap}
.supply-ad-copy{flex:1 1 300px;min-width:0}
.supply-ad-kicker{display:inline-flex;padding:3px 8px;border-radius:999px;background:rgba(255,255,255,.13);color:#bae6fd;font-size:9.5px;font-weight:800;letter-spacing:.08em;text-transform:uppercase}
.supply-ad-title{margin:6px 0 3px;font-size:18px;line-height:1.25;letter-spacing:-.35px;color:#fff}
.supply-ad-copy p{margin:0;color:#c7d2fe;font-size:11px;line-height:1.6;max-width:520px}
.supply-ad-stats{display:flex;gap:8px;flex:0 1 390px;justify-content:center}
.supply-ad-stat{min-width:104px;padding:7px 10px;border:1px solid rgba(255,255,255,.16);border-radius:10px;background:rgba(255,255,255,.09);text-align:center}
.supply-ad-stat strong{display:block;color:#fff;font-size:19px;line-height:1.15;letter-spacing:-.4px}
.supply-ad-stat span{display:block;margin-top:1px;color:#bfdbfe;font-size:9.5px;white-space:nowrap}
.supply-ad-actions{display:flex;flex-direction:column;gap:6px;flex:0 0 118px}
.supply-ad-cta{width:100%;background:#fff;border-color:#fff;color:#1e3a8a;box-shadow:0 5px 16px rgba(0,0,0,.12);justify-content:center}
.supply-ad-cta:hover{background:#eff6ff;border-color:#bfdbfe;color:#1e3a8a}
.home-fold{display:block}
.home-fold>.home-fold-summary{list-style:none;cursor:pointer;user-select:none}
.home-fold>.home-fold-summary::-webkit-details-marker{display:none}
.home-fold>.home-fold-summary:hover .home-fold-state{background:#dbeafe}
.home-fold-state{display:inline-flex;align-items:center;gap:5px;margin-left:5px;padding:2px 7px;border:1px solid #dbeafe;border-radius:999px;background:#eff6ff;color:#1e40af;font-size:9px;font-weight:800;white-space:nowrap;vertical-align:middle}
.home-fold-state i{width:5px;height:5px;border-right:1.5px solid currentColor;border-bottom:1.5px solid currentColor;transform:rotate(45deg);transition:transform .15s}
.home-fold[open] .home-fold-state i{transform:rotate(-135deg)}
.home-fold-shut{display:none}
.home-fold[open] .home-fold-open{display:none}
.home-fold[open] .home-fold-shut{display:inline}
.home-fold[open]>.cat-hub-grid{margin-top:4px}
.cat-hub-spec-wrap{position:relative;margin-top:14px;padding-top:14px;border-top:1px solid rgba(0,113,227,.12)}
.cat-hub-spec-wrap .cat-hub-head{margin-bottom:10px}
.trust-link{display:flex;flex-direction:column;align-items:center;gap:2px;color:inherit;text-decoration:none;border-radius:10px;padding:8px 6px;transition:background .15s,transform .15s}
.trust-link:hover{background:#eff6ff;text-decoration:none;transform:translateY(-1px)}
.trust-link em{font-style:normal;font-size:9.5px;color:#0066cc;font-weight:700}
.trust-link b{color:#0066cc}
@media(max-width:980px){.supply-ad-stats{flex:1 1 100%;justify-content:flex-start;order:3}.supply-ad-actions{margin-left:auto}}
@media(max-width:620px){.supply-ad{padding:13px}.supply-ad-inner{gap:10px}.supply-ad-title{font-size:16px}.supply-ad-stats{gap:5px}.supply-ad-stat{min-width:0;flex:1;padding:6px 5px}.supply-ad-stat strong{font-size:16px}.supply-ad-stat span{font-size:8.5px;white-space:normal}.supply-ad-actions{width:100%;margin:2px 0 0;flex:0 0 auto}.supply-ad-actions .supply-ad-cta{flex:0 0 auto;margin:0}}
</style>';

echo '<section class="cat-hub" id="categories">';
echo '<h1 class="sr-only">格物致知 · 电子物料选型与 BOM 配单</h1>';
echo '<form class="cat-hub-search cat-hub-search-top" action="' . Cui::url('/search') . '" method="get" role="search">';
echo '<span class="hub-search-icon">' . Cui::icon('search') . '</span>';
echo '<label class="sr-only" for="hub-q">搜索物料</label>';
echo '<input id="hub-q" type="search" name="q" placeholder="输入型号 / 品牌 / 封装 / 参数，例如：STM32、0402、TVS、DDR">';
echo '<button class="btn btn-primary" type="submit">搜全站</button>';
echo '</form>';
echo '<section class="supply-ad" aria-labelledby="supply-ad-title"><div class="supply-ad-inner">';
echo '<div class="supply-ad-copy"><span class="supply-ad-kicker">源头工厂 · 全检保障 · 买卖双向</span><h2 class="supply-ad-title" id="supply-ad-title">把工厂能力，变成持续订单</h2><p>免费入驻，直连平台活跃买家；买家可卖、卖家可买，一个账号打通采购与供给，让每一份能力都被认真看见。</p></div>';
echo '<div class="supply-ad-stats"><div class="supply-ad-stat"><strong>120+</strong><span>源头工厂/机构</span></div><div class="supply-ad-stat"><strong>1,200+</strong><span>活跃买家</span></div><div class="supply-ad-stat"><strong>100%</strong><span>货值 ≥5,000 元批次全检</span></div></div>';
echo '<div class="supply-ad-actions"><a class="btn supply-ad-cta" href="' . Cui::url('/merchant') . '">商家入驻 →</a><a class="btn supply-ad-cta" href="' . Cui::url('/register') . '">用户注册 →</a></div>';
echo '</div></section>';
echo '<details class="home-fold" id="category-fold"><summary class="cat-hub-head home-fold-summary"><div><span class="cat-kicker">品类寻料 · CATEGORY HUB</span><h2>按品类快速找料</h2><p>24 个物料大类，覆盖 25,270 条旧库样本；按商家、价格、交期、参数快速缩小范围。<span class="home-fold-state"><span class="home-fold-open">展开</span><span class="home-fold-shut">收起</span><i aria-hidden="true"></i></span></p></div><a class="link" href="' . Cui::url('/search') . '">全站搜索 →</a></summary>';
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
echo '</details>';

echo '<div class="cat-hub-spec-wrap">';
echo '<details class="home-fold" id="spec-fold"><summary class="cat-hub-head home-fold-summary"><div><span class="cat-kicker">规格寻料 · SPEC HUB</span><h2 id="spec-quick-head">按规格找料</h2><p>24 个大类的高频规格特征，点击直接进入已筛选结果，省去逐层点选<span class="home-fold-state"><span class="home-fold-open">展开</span><span class="home-fold-shut">收起</span><i aria-hidden="true"></i></span></p></div></summary>';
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
echo '</div></details>';
echo '</div>';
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

/* 按规格找料已并入品类域，位于品类折叠下方 */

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

echo '<details class="home-recommend" id="home-recommend">';
echo '<summary class="home-recommend-head"><span class="home-recommend-title">为你推荐 · 检测过、可追溯</span><span class="home-recommend-actions"><a class="link" href="' . Cui::url('/search') . '">查看全部 →</a><span class="home-recommend-chevron" aria-hidden="true"></span></span></summary>';
echo '<div class="product-grid">';
foreach ($products as $p) {
    echo CuiProductCard::render($p);
}
echo '</div>';
echo '</details>';

echo CuiCard::render(
    '<div class="grid3">'
    . '<a class="mini trust-link" href="' . Cui::url('/sources') . '" aria-label="查看源头工厂名录"><b>120+</b><span>源头工厂/机构</span><em>查看名录 →</em></a>'
    . '<a class="mini trust-link" href="' . Cui::url('/active-buyers') . '" aria-label="查看活跃买家"><b>1,200+</b><span>活跃买家</span><em>查看买家 →</em></a>'
    . '<a class="mini trust-link" href="' . Cui::url('/trade/insights') . '" aria-label="查看最近成交和近期交易物料统计"><b>100%</b><span>货值 ≥5,000 元批次全检</span><em>成交 / 物料统计 →</em></a>'
    . '</div>',
    ['class' => 'trust-card']
);

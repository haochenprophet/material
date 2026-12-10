<?php
declare(strict_types=1);

$merchantOverview = ['store_id' => null, 'kyc_status' => 'not_started', 'listings' => 0, 'listed' => 0, 'pending' => 0, 'next' => ['label' => '提交商家认证', 'href' => '/seller/kyc']];
$onboardingTimeline = [];
$onboardingStoreId = MerchantContext::storeId();
if (Database::configured() && $onboardingStoreId !== null) {
    try { $merchantOverview = (new MerchantOnboardingOverviewService(Database::pdo()))->overview($onboardingStoreId); } catch (Throwable) {}
    try { $onboardingTimeline = (new MerchantOnboardingTimelineService(Database::pdo()))->timeline($onboardingStoreId); } catch (Throwable) { $onboardingTimeline = []; }
} elseif (Database::configured()) {
    try { $merchantOverview = (new MerchantOnboardingOverviewService(Database::pdo()))->overview(null); } catch (Throwable) {}
}

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '商家入驻']]);
echo CuiPageHeader::render([
    'title' => '商家入驻',
    'subtitle' => '认证、提报、审核、开店；把库存与专业能力变成可持续的商家生意。',
    'actions' => [
        CuiButton::render(['label' => '财务总览', 'icon' => 'card', 'href' => '/finance?as=seller']),
        CuiButton::render(['label' => '开始认证', 'icon' => 'user', 'href' => '/seller/kyc', 'attrs' => ['class' => 'btn-bom']]),
        CuiButton::render(['label' => '商家工作台', 'icon' => 'home', 'href' => '/seller']),
        CuiButton::render(['label' => I18n::t('side.my_shop'), 'icon' => 'box', 'href' => '/seller/store']),
        CuiButton::render(['label' => '商家服务', 'icon' => 'chat', 'href' => '/support']),
    ],
]);
echo CuiSectionSearch::render('merchants', '', '搜索商家店铺名称 / slug');

echo '<section class="service-hero"><div><span class="pill">MERCHANT PROGRAM</span><h2>好料，值得被更多买家看见</h2><p>统一物料数据、报价与履约基础设施；认证商家获得商城展示、询价与结算能力。</p></div>';
echo '<div class="service-hero-metrics"><div><b>' . (int) $merchantOverview['listings'] . '<span>条</span></b><small>已提报物料</small></div><div><b>' . (int) $merchantOverview['listed'] . '<span>条</span></b><small>已上架</small></div><div><b>' . (int) $merchantOverview['pending'] . '<span>条</span></b><small>待审核</small></div></div></section>';
echo '<div class="account-next"><div><b>入驻状态：' . CuiHtml::e((string) $merchantOverview['kyc_status']) . '</b><span>下一步：' . CuiHtml::e((string) $merchantOverview['next']['label']) . '</span></div><a class="btn btn-primary" href="' . Cui::url((string) $merchantOverview['next']['href']) . '">继续入驻 →</a></div>';

echo '<div class="service-grid">';
$cards = [
    ['认证与资质', '营业执照、KYC、开票资料', 'user', '/seller/kyc'],
    ['物料提报', '型号、参数、库存、图片', 'upload', '/seller/listings/new'],
    ['商家商城', '店铺展示、询价、成交', 'box', '/shop/hqb-industrial'],
    ['结算与对账', '订单、佣金、发票、回款', 'card', '/seller/settlements'],
];
foreach ($cards as [$t, $d, $ic, $u]) {
    echo '<a class="service-card" href="' . Cui::url($u) . '"><span class="service-icon">' . Cui::icon($ic) . '</span><h3>' . CuiHtml::e($t) . '</h3><p>' . CuiHtml::e($d) . '</p><span class="service-note">进入 →</span></a>';
}
echo '</div>';

echo '<section class="service-panel"><div class="section-head"><h3>入驻流程</h3><span>平台审核</span></div><div class="service-steps">';
$steps = [['01', '提交资料', '企业 / 联系人 / 资质'], ['02', 'KYC 审核', '主体 / 受益人 / 风险'], ['03', '提报物料', '参数 / 库存 / 图片'], ['04', '开店经营', '报价 / 成交 / 结算']];
foreach ($steps as [$n, $t, $d]) { echo '<div class="service-step"><span>' . $n . '</span><b>' . CuiHtml::e($t) . '</b><small>' . CuiHtml::e($d) . '</small></div>'; }
echo '</div></section>';

if ($onboardingTimeline !== []) {
    echo '<section class="service-panel"><div class="section-head"><h3>入驻里程碑</h3><span>店铺 / 认证 / 物料 · ' . count($onboardingTimeline) . ' 个节点</span></div>'
        . CuiTimeline::render($onboardingTimeline, ['label' => '商家入驻里程碑', 'order' => 'asc', 'density' => 'compact', 'searchable' => true])
        . '</section>';
}

echo '<section class="service-panel"><div class="section-head"><h3>商家权益</h3><span>与买家共赢</span></div><div class="dev-notes">';
$notes = [
    ['精准询价', '买家按品类/参数找到你，减少无效沟通。'],
    ['数据复用', '一次提报，复用品类、参数与图片。'],
    ['透明结算', '订单、佣金、结算单可追溯。'],
    ['服务支持', '认证、审核、售后由平台服务中台支撑。'],
];
foreach ($notes as [$k, $v]) { echo '<div><b>' . CuiHtml::e($k) . '</b><p>' . CuiHtml::e($v) . '</p></div>'; }
echo '</div></section>';
echo '<div class="account-tip">' . Cui::icon('alert') . ' 认证/审核为演示入口；正式入驻需提交真实资质并由人工审核。</div>';

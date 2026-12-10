<?php
declare(strict_types=1);
$orders = DemoData::orders();
$buyerFinance = null;
$buyerOverview = null;
$buyerTimeline = [];
if (Database::configured()) {
    try { $buyerFinance = (new PdoFinanceRepository(Database::pdo()))->buyerSummary(Auth::id()); } catch (Throwable) { $buyerFinance = null; }
    try { $buyerOverview = (new BuyerAccountOverviewService(Database::pdo()))->overview((int) (Auth::id() ?? 0)); } catch (Throwable) { $buyerOverview = null; }
    try { $buyerTimeline = (new BuyerActivityTimelineService(Database::pdo()))->timeline((int) (Auth::id() ?? 0), null, 20); } catch (Throwable) { $buyerTimeline = []; }
}

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '买家中心']]);
echo CuiPageHeader::render([
    'title' => '买家中心',
    'subtitle' => '项目、BOM、订单与信用，一处掌握；需要人工支持时随时进入服务中台。',
    'actions' => [
        CuiButton::render(['label' => '更换头像', 'icon' => 'camera', 'href' => '/account/avatar', 'variant' => 'primary']),
        CuiButton::render(['label' => '关注', 'icon' => 'box', 'href' => '/buyer/stores']),
        CuiButton::render(['label' => '我要卖', 'icon' => 'upload', 'href' => '/seller']),
        CuiButton::render(['label' => '联系卖家', 'icon' => 'chat', 'href' => '/messages?contact=seller']),
        CuiButton::render(['label' => '买家服务', 'icon' => 'chat', 'href' => '/support']),
        CuiButton::render(['label' => '消息中心', 'icon' => 'chat', 'href' => '/messages']),
        CuiButton::render(['label' => '财务总览', 'icon' => 'card', 'href' => '/finance?as=buyer']),
        CuiButton::render(['label' => '上传 BOM', 'icon' => 'upload', 'href' => '/bom', 'attrs' => ['class' => 'btn-bom']]),
        CuiButton::render(['label' => '服务与支持', 'icon' => 'file', 'href' => '/service']),
    ],
]);
echo CuiSectionSearch::render('account', '', '搜索我的需求 / 订单 / 支付 / 文件 / 通知');
if (Auth::check()) {
    $interactionType = 'buyer';
    $interactionId = (string) (Auth::id() ?? 0);
    $interactionReturn = '/account';
    require PLATFORM_PATH . '/views/components/interaction-bar.php';
}

if (Auth::check()) {
    $accountUser = Auth::user();
    $accountRoleKey = CuiRoleAvatar::roleForUser(Auth::role());
    $accountRoleLabel = CuiRoleAvatar::label($accountRoleKey);
    echo '<section class="account-identity">';
    echo '<a class="account-avatar-link" href="' . Cui::url('/account/avatar') . '" aria-label="更换头像">';
    echo CuiUserAvatar::render($accountUser, 'lg', (string) $accountUser['name']);
    echo '<span class="account-avatar-edit">' . Cui::icon('camera') . '</span></a>';
    echo '<div class="account-identity-copy"><b>' . CuiHtml::e((string) $accountUser['name']) . '</b><span>' . CuiHtml::e($accountRoleLabel) . ' · ' . CuiHtml::e((string) ($accountUser['account'] ?? '')) . '</span><a class="account-avatar-change" href="' . Cui::url('/account/avatar') . '">更换头像 →</a></div>';
    echo '</section>';
}
echo '<div class="kpis account-kpis">';
if (is_array($buyerOverview)) {
    echo CuiKpi::render((string) $buyerOverview['pending_demands'], '待完善需求', '审核前需补齐信息');
    echo CuiKpi::render((string) $buyerOverview['pending_quotes'], '待处理报价', '供应商已报价');
    echo CuiKpi::render((string) $buyerOverview['active_orders'], '进行中订单', '待确认/待收货');
    echo CuiKpi::render((string) $buyerOverview['pending_payments'], '待支付', '点击进入财务');
    echo '</div>';
    echo '<div class="account-next"><div><b>下一步：' . CuiHtml::e((string) $buyerOverview['next']['label']) . '</b>';
    if (($buyerOverview['latest_demand']['title'] ?? '') !== '') { echo '<span>最近需求：' . CuiHtml::e((string) $buyerOverview['latest_demand']['title']) . ' · ' . CuiHtml::e((string) ($buyerOverview['latest_demand']['status'] ?? '')) . '</span>'; }
    echo '</div><a class="btn btn-primary" href="' . Cui::url((string) $buyerOverview['next']['href']) . '">立即处理 →</a></div>';
} else {
    echo CuiKpi::render('128', 'BOM 表', '+12 本周');
    echo CuiKpi::render('4', '进行中项目', '2 个待报价');
    echo CuiKpi::render('12', '订单', '3 个待收货');
    echo CuiKpi::render('A', '买家信用', '履约良好');
    echo '</div>';
}

if (is_array($buyerFinance)) {
    $bf = $buyerFinance;
    echo '<section class="service-panel"><div class="section-head"><h3>我的累计财务</h3><span>付出 / 收获</span></div><div class="kpis"><div class="kpi"><b>¥' . number_format((float) $bf['paid'], 2) . '</b><span>累计已付</span><em>' . (int) $bf['orders'] . ' 单</em></div><div class="kpi"><b>¥' . number_format((float) $bf['outstanding'], 2) . '</b><span>待付/售后</span><em>' . (int) $bf['pending_orders'] . ' 单</em></div><div class="kpi"><b>¥' . number_format((float) $bf['refunds'], 2) . '</b><span>累计退款</span><em>退回</em></div><div class="kpi"><b>' . number_format((float) $bf['items']) . '</b><span>累计收获件数</span><em>' . (int) $bf['completed'] . ' 单完成</em></div></div><p><a class="btn btn-sm" href="' . Cui::url('/finance?as=buyer') . '">查看完整买家财务 →</a></p></section>';
}

if ($buyerTimeline !== []) {
    echo '<section class="service-panel"><div class="section-head"><h3>我的动态</h3><span>订单 / 支付 · 最近 ' . count($buyerTimeline) . ' 条</span></div>'
        . CuiTimeline::render($buyerTimeline, ['label' => '买家动态时间线', 'order' => 'desc', 'density' => 'compact', 'limit' => 15, 'searchable' => true])
        . '</section>';
}

echo '<section class="account-grid">';
echo '<a class="account-card" href="/bom"><span>' . Cui::icon('upload') . '</span><b>BOM 配单</b><small>上传、匹配、报价</small><i>→</i></a>';
echo '<a class="account-card" href="/orders/SO-20261124-0081"><span>' . Cui::icon('list') . '</span><b>我的订单</b><small>跟踪、对账、售后</small><i>→</i></a>';
echo '<a class="account-card" href="/search"><span>' . Cui::icon('search') . '</span><b>继续选型</b><small>21 品类、25,270 料号</small><i>→</i></a>';
echo '<a class="account-card" href="/customers"><span>' . Cui::icon('user') . '</span><b>客户与商机</b><small>客户档案/商机</small><i>→</i></a>';
echo '<a class="account-card" href="/service"><span>' . Cui::icon('file') . '</span><b>人工支持</b><small>30 分钟响应</small><i>→</i></a>';
echo '</section>';

$rows = [];
foreach (array_slice($orders, 0, 4) as $o) {
    $rows[] = [
        '<a href="' . Cui::url('/orders/' . $o['no']) . '"><b>' . CuiHtml::e($o['no']) . '</b></a>',
        CuiHtml::e($o['amount']),
        CuiBadge::render($o['status'], $o['kind']),
        CuiHtml::e($o['time']),
    ];
}
echo CuiCard::render(CuiCard::header('最近订单', '按时间倒序') . CuiTable::render(['订单号', '金额', '状态', '时间'], $rows));
echo '<div class="account-tip">' . Cui::icon('check') . ' 报价/库存为演示数据；正式交易以合同与对账单为准。</div>';

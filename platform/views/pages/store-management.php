<?php
declare(strict_types=1);

/** 店铺管理：商家/卖家的资料、公告、精选、经营指标与买家端预览。 */
$storeId = MerchantContext::storeId();
$service = Database::configured() ? new StoreManagementService(Database::pdo()) : null;
$store = $service !== null && $storeId !== null ? $service->find($storeId) : null;
$dash = ['listed' => 0, 'pending' => 0, 'rejected' => 0, 'draft' => 0, 'orders' => 0, 'pending_orders' => 0, 'reviews' => 0];
$announcements = [];
$featured = [];
$listings = [];
$recentOrders = [];
$reviews = [];
$promotions = [];
$staff = [];
$followState = ['count' => 0, 'following' => false];
$trend = [];
$reviewSummary = ['total' => 0, 'average' => 0.0, 'distribution' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]];
$finance = null;
$topMaterials = [];
$inventoryValue = ['items' => 0, 'units' => 0, 'value' => 0.0];
$kyc = null;
$actionItems = [];
$activityTimeline = [];
$merchantStores = MerchantContext::stores();
$reviewRepo = null;
$completeness = ['score' => 0, 'missing' => []];
$serviceTags = [];
if ($store !== null && $service !== null) {
    $dash = $service->dashboard($storeId);
    $announcements = $service->announcements($storeId);
    $featured = $service->featured($storeId);
    $listings = $service->listings($storeId);
    $recentOrders = $service->recentOrders($storeId);
    $reviewRepo = new PdoReviewRepository(Database::pdo());
    $reviews = $reviewRepo->forStore($storeId, 8);
    $promotions = $service->promotions($storeId);
    $staff = $service->staff($storeId);
    $followState = $service->followState($storeId, (int) (Auth::id() ?? 0));
    $trend = $service->orderTrend($storeId, 14);
    $reviewSummary = $service->reviewSummary($storeId);
    $finance = $service->financeSummary($storeId);
    $topMaterials = $service->topMaterials($storeId);
    $inventoryValue = $service->inventoryValue($storeId);
    $kyc = $service->kycStatus($storeId);
    $actionItems = $service->actionItems($storeId);
    $activityTimeline = $service->activityTimeline($storeId, 20);
    $completeness = $service->completeness($store);
    $serviceTags = $service->serviceTags($store);
}
$notice = Cui::flash('store_notice');
$error = Cui::flash('store_error');

echo '<style>
.store-manage{display:flex;flex-direction:column;gap:12px}
.store-health{display:flex;align-items:center;gap:14px;padding:14px 16px;border:1px solid #dbeafe;border-radius:14px;background:linear-gradient(110deg,#f8fbff,#f0fdfa)}
.store-health-ring{width:62px;height:62px;border-radius:50%;display:grid;place-items:center;background:conic-gradient(#1e3a8a var(--pct),#e2e8f0 0);flex:0 0 auto;position:relative}
.store-health-ring:after{content:"";position:absolute;inset:6px;border-radius:50%;background:#fff}
.store-health-ring b{position:relative;z-index:1;font-size:13px;color:#1e3a8a}
.store-health-copy{flex:1;min-width:0}.store-health-copy h2{margin:0;font-size:16px}.store-health-copy p{margin:3px 0 0;color:#64748b;font-size:11px;line-height:1.6}
.store-health-tags{display:flex;gap:5px;flex-wrap:wrap;margin-top:5px}.store-health-tags span{font-size:9.5px;padding:2px 7px;border-radius:999px;background:#eff6ff;color:#1e40af}
.store-grid{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(260px,.65fr);gap:12px;align-items:start}
.store-stack{display:flex;flex-direction:column;gap:12px;min-width:0}
.store-field-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
.store-field-grid .full{grid-column:1/-1}
.store-form-actions{display:flex;gap:7px;align-items:center;flex-wrap:wrap;margin-top:8px}
.store-preview{border:1px solid #e5e5ea;border-radius:14px;overflow:hidden;background:#fff}
.store-preview-banner{height:88px;background:linear-gradient(120deg,#0b1733,#1e3a8a,#0f766e);display:flex;align-items:flex-end;padding:10px 12px;color:#fff;font-weight:800;font-size:14px}
.store-preview-body{padding:12px}.store-preview-body h3{margin:0 0 3px;font-size:14px}.store-preview-body p{margin:0;color:#64748b;font-size:11px;line-height:1.6}
.store-preview-tags{display:flex;gap:4px;flex-wrap:wrap;margin-top:7px}.store-preview-tags span{font-size:9px;background:#ecfdf5;color:#047857;padding:2px 5px;border-radius:4px}
.store-announce{border-left:3px solid #f59e0b;background:#fffbeb;border-radius:8px;padding:8px 10px;font-size:11px;color:#92400e;margin-bottom:8px}
.store-feature-row{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:7px 0;border-bottom:1px dashed #eef2f7;font-size:11.5px}
.store-feature-row:last-child{border-bottom:0}
.store-feature-row b{font-weight:700}.store-feature-row span{color:#94a3b8;font-size:10px}
.store-trend{display:flex;align-items:flex-end;gap:3px;height:64px;padding:6px 0;border-bottom:1px solid #eef2f7}
.store-trend-bar{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;gap:2px;min-width:0}
.store-trend-bar span{width:100%;max-width:18px;border-radius:4px 4px 0 0;background:linear-gradient(180deg,#2563eb,#60a5fa)}
.store-trend-bar small{font-size:7.5px;color:#94a3b8;white-space:nowrap;transform:scale(.9)}
@media(max-width:900px){.store-grid{grid-template-columns:1fr}.store-field-grid{grid-template-columns:1fr}.store-health{align-items:flex-start}}
</style>';

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '卖家工作台', 'href' => '/seller'], ['label' => '店铺管理']]);
echo CuiPageHeader::render([
    'title' => '店铺管理',
    'subtitle' => '把店铺当成可经营的资产：资料、公告、服务承诺、精选物料和经营数据一处管理。',
    'actions' => [
        CuiButton::render(['label' => '预览店铺', 'icon' => 'box', 'href' => $store !== null ? '/shop/' . rawurlencode((string) $store['slug']) : '/shops']),
        CuiButton::render(['label' => '下载', 'icon' => 'file', 'href' => '/seller/store/report.csv']),
        CuiButton::render(['label' => '店铺订单', 'icon' => 'list', 'href' => '/seller/store/orders']),
        CuiButton::render(['label' => '店铺履约', 'icon' => 'box', 'href' => '/seller/store/fulfillment']),
        CuiButton::render(['label' => '店铺售后', 'icon' => 'alert', 'href' => '/seller/store/after-sales']),
        CuiButton::render(['label' => '店铺库存', 'icon' => 'box', 'href' => '/seller/store/inventory']),
        CuiButton::render(['label' => '店铺物料', 'icon' => 'list', 'href' => '/seller/store/listings']),
        CuiButton::render(['label' => '数据导出', 'icon' => 'file', 'href' => '/seller/store/exports']),
        CuiButton::render(['label' => '提报物料', 'variant' => 'primary', 'href' => '/seller/listings/new']),
        CuiButton::render(['label' => '卖家工作台', 'href' => '/seller']),
    ],
]);
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
if ($store === null) {
    header('Location: ' . Cui::url('/seller/kyc'));
    return;
}
$canWriteStore = MerchantContext::canWriteStore();
if (!$canWriteStore) { echo '<div class="alert alert-warn">当前为只读成员：可以查看店铺，但不能修改资料、公告、活动、库存或物料。</div>'; }

echo '<div class="store-manage">';
if (count($merchantStores) > 1) {
    echo '<form method="post" action="' . Cui::url('/seller/store/switch') . '" class="filter-bar" style="margin:0">' . Cui::csrfField() . '<span class="small muted">当前店铺：' . CuiHtml::e((string) $store['name']) . '</span><select class="input" name="store_id">';
    foreach ($merchantStores as $ms) {
        echo '<option value="' . (int) $ms['id'] . '"' . ((int) $ms['id'] === (int) $store['id'] ? ' selected' : '') . '>' . CuiHtml::e((string) $ms['name']) . '</option>';
    }
    echo '</select><button class="btn btn-sm" type="submit">切换店铺</button></form>';
}
echo '<section class="store-health"><div class="store-health-ring" style="--pct:' . (int) $completeness['score'] . '%"><b>' . (int) $completeness['score'] . '%</b></div><div class="store-health-copy"><h2>店铺完整度 · ' . CuiHtml::e((string) $store['name']) . '</h2><p>' . ($completeness['missing'] === [] ? '资料已完整，买家可以清楚了解你的供给能力与服务承诺。' : '还缺：' . CuiHtml::e(implode('、', $completeness['missing'])) . '。补齐后更容易获得询价与成交。') . '</p><div class="store-health-tags"><span>' . CuiBadge::render((string) $store['status'], in_array((string) $store['status'], ['active'], true) ? 'ok' : 'warn') . '</span>';
foreach ($service->trustBadges($store) as $badge) { echo '<span>' . CuiHtml::e((string) $badge['label']) . '</span>'; }
if ($kyc !== null) { echo '<span>KYC ' . CuiHtml::e((string) ($kyc['status'] ?? 'pending')) . '</span>'; }
echo '<span>信用 ' . CuiHtml::e((string) ($store['grade'] ?? 'NA')) . ' / ' . (int) ($store['score'] ?? 0) . '</span><span>关注 ' . (int) $followState['count'] . '</span><span>店铺 #' . (int) $store['id'] . '</span></div></div><a class="btn btn-sm" href="/shop/' . rawurlencode((string) $store['slug']) . '">买家视角 →</a></section>';

echo '<div class="kpis"><div class="kpi"><b>' . (int) $dash['listed'] . '</b><span>在售物料</span><em>可被搜索</em></div><div class="kpi"><b>' . (int) $dash['pending'] . '</b><span>待审核</span><em>提报中</em></div><div class="kpi"><b>' . (int) $dash['orders'] . '</b><span>累计订单</span><em>店铺维度</em></div><div class="kpi"><b>' . (int) $dash['reviews'] . '</b><span>评价</span><em>信用沉淀</em></div></div>';

if ($actionItems !== []) {
    $todoHtml = '<div class="filter-bar" style="margin:0">';
    foreach ($actionItems as $item) {
        $todoHtml .= '<a class="btn btn-sm" href="' . Cui::url($item['href']) . '">' . CuiHtml::e($item['label']) . ' <b>' . (int) $item['count'] . '</b></a>';
    }
    $todoHtml .= '</div>';
    echo CuiCard::render(CuiCard::header('店铺待办', count($actionItems) . ' 项') . $todoHtml);
}

$maxTrend = 0;
$trendAmount = 0.0;
$trendOrders = 0;
foreach ($trend as $day) { $maxTrend = max($maxTrend, (int) $day['count']); $trendAmount += (float) $day['amount']; $trendOrders += (int) $day['count']; }
$trendHtml = '<div class="store-trend">';
foreach ($trend as $day) {
    $height = $maxTrend > 0 ? max(2, (int) round(((int) $day['count'] / $maxTrend) * 44)) : 2;
    $trendHtml .= '<div class="store-trend-bar" title="' . CuiHtml::e((string) $day['date']) . ' · ' . (int) $day['count'] . ' 单"><span style="height:' . $height . 'px"></span><small>' . CuiHtml::e((string) $day['label']) . '</small></div>';
}
$trendHtml .= '</div>';
echo CuiCard::render(CuiCard::header('近 14 天订单趋势', $trendOrders . ' 单 · ¥' . number_format($trendAmount, 2)) . $trendHtml . '<p class="small muted" style="margin:4px 0 0">按订单创建日期聚合店铺订单；无订单日期显示为 0。</p>');

$reviewBars = '';
$reviewMax = max(1, ...array_values($reviewSummary['distribution']));
foreach ([5, 4, 3, 2, 1] as $star) {
    $count = (int) ($reviewSummary['distribution'][$star] ?? 0);
    $width = (int) round($count / $reviewMax * 100);
    $reviewBars .= '<div class="store-feature-row"><span style="width:42px">' . str_repeat('★', $star) . '</span><div style="flex:1;height:6px;background:#eef2f7;border-radius:3px;overflow:hidden"><i style="display:block;height:100%;width:' . $width . '%;background:#f59e0b"></i></div><b style="width:32px;text-align:right">' . $count . '</b></div>';
}
echo CuiCard::render(CuiCard::header('评价分布', number_format((float) $reviewSummary['average'], 2) . ' · ' . (int) $reviewSummary['total'] . ' 条') . $reviewBars);

$financeHtml = '<div class="kpis" style="margin:0"><div class="kpi"><b>¥' . number_format((float) ($finance['gross'] ?? 0), 2) . '</b><span>累计成交</span></div><div class="kpi"><b>¥' . number_format((float) ($finance['commission'] ?? 0) + (float) ($finance['service_fee'] ?? 0), 2) . '</b><span>平台费用</span></div><div class="kpi"><b>¥' . number_format((float) ($finance['net'] ?? 0), 2) . '</b><span>净额</span></div><div class="kpi"><b>¥' . number_format((float) ($finance['settle_pending'] ?? 0), 2) . '</b><span>待结算</span></div></div><p style="margin-top:6px"><a class="btn btn-sm" href="' . Cui::url('/finance?as=seller') . '">财务明细 →</a></p>';
echo CuiCard::render(CuiCard::header('店铺收益', '按店铺 org 归集') . $financeHtml);

$topHtml = '<div class="kpis" style="margin:0"><div class="kpi"><b>' . (int) $inventoryValue['items'] . '</b><span>在售物料</span></div><div class="kpi"><b>' . number_format((float) $inventoryValue['units']) . '</b><span>库存数量</span></div><div class="kpi"><b>¥' . number_format((float) $inventoryValue['value'], 2) . '</b><span>库存价值</span></div></div>';
foreach ($topMaterials as $material) {
    $topHtml .= '<div class="store-feature-row"><div><b>' . CuiHtml::e((string) ($material['part_number'] ?? '')) . '</b><span> · ' . CuiHtml::e((string) ($material['title'] ?? '')) . ' · 库存 ' . (int) ($material['quantity'] ?? 0) . ' · ¥' . number_format((float) ($material['price'] ?? 0), 2) . ' · ★' . number_format((float) ($material['avg_rating'] ?? 0), 1) . ' (' . (int) ($material['review_count'] ?? 0) . ')</span></div><b>¥' . number_format((float) ($material['price'] ?? 0) * (int) ($material['quantity'] ?? 0), 2) . '</b></div>';
}
if ($topMaterials === []) { $topHtml .= '<p class="hint">暂无在售物料。</p>'; }
echo CuiCard::render(CuiCard::header('物料表现', '按库存价值排序') . $topHtml);

if ($activityTimeline !== []) {
    echo CuiCard::render(CuiCard::header('店铺动态', count($activityTimeline) . ' 条 · 订单/售后/物流/评价/公告/活动') . CuiTimeline::render($activityTimeline, ['label' => '店铺动态时间线', 'order' => 'desc', 'density' => 'compact', 'limit' => 15, 'searchable' => true]));
}

echo '<div class="store-grid"><div class="store-stack">';
// 资料
$form = '<form method="post" action="' . Cui::url('/seller/store/profile') . '">' . Cui::csrfField();
$form .= '<div class="store-field-grid">';
$form .= '<div class="full">' . CuiField::render(['label' => '店铺名称', 'name' => 'name', 'value' => (string) $store['name'], 'required' => true]) . '</div>';
$form .= '<div class="full">' . CuiField::render(['label' => '店铺标语', 'name' => 'tagline', 'value' => (string) ($store['tagline'] ?? ''), 'placeholder' => '例如：工业连接器 · 原厂渠道 · 48 小时发货']) . '</div>';
$form .= '<div class="full">' . CuiField::render(['label' => '店铺简介', 'name' => 'description', 'type' => 'textarea', 'value' => (string) ($store['description'] ?? ''), 'rows' => 3]) . '</div>';
$form .= '<div>' . CuiField::render(['label' => 'Logo 地址', 'name' => 'logo', 'value' => (string) ($store['logo'] ?? ''), 'placeholder' => 'URL 或 /uploads/...']) . '</div>';
$form .= '<div>' . CuiField::render(['label' => '店铺横幅', 'name' => 'banner', 'value' => (string) ($store['banner'] ?? $store['profile_banner'] ?? ''), 'placeholder' => 'URL 或 /uploads/...']) . '</div>';
$form .= '<div>' . CuiField::render(['label' => '最小起订量', 'name' => 'min_order_qty', 'type' => 'number', 'value' => (string) ($store['min_order_qty'] ?? 1)]) . '</div>';
$form .= '<div>' . CuiField::render(['label' => '响应时效（小时）', 'name' => 'response_hours', 'type' => 'number', 'value' => (string) ($store['response_hours'] ?? 24)]) . '</div>';
$form .= '<div>' . CuiField::render(['label' => '休店模式', 'name' => 'vacation_mode', 'type' => 'select', 'value' => (string) ($store['vacation_mode'] ?? 0), 'options' => ['0' => '正常营业', '1' => '休假中']]) . '</div>';
$form .= '<div>' . CuiField::render(['label' => '休假结束日期', 'name' => 'vacation_until', 'type' => 'date', 'value' => (string) ($store['vacation_until'] ?? '')]) . '</div>';
$form .= '<div class="full">' . CuiField::render(['label' => '休假说明', 'name' => 'vacation_note', 'value' => (string) ($store['vacation_note'] ?? ''), 'placeholder' => '展示给买家的休假说明']) . '</div>';
$form .= '<div>' . CuiField::render(['label' => '低库存阈值', 'name' => 'low_stock_threshold', 'type' => 'number', 'value' => (string) ($store['low_stock_threshold'] ?? 10)]) . '</div>';
$form .= '<div>' . CuiField::render(['label' => '服务时间', 'name' => 'service_hours', 'value' => (string) ($store['service_hours'] ?? ''), 'placeholder' => '例如：周一至周五 9:00–18:00']) . '</div>';
$form .= '<div>' . CuiField::render(['label' => '服务电话', 'name' => 'service_phone', 'value' => (string) ($store['service_phone'] ?? ''), 'placeholder' => '展示给买家的联系电话']) . '</div>';
$form .= '<div class="full">' . CuiField::render(['label' => '服务标签', 'name' => 'service_tags', 'value' => (string) ($store['service_tags'] ?? ''), 'placeholder' => '原厂渠道、全检、支持 BOM 配单（逗号分隔）']) . '</div>';
$form .= '<div class="full">' . CuiField::render(['label' => '店铺公告', 'name' => 'announcement', 'type' => 'textarea', 'value' => (string) ($store['announcement'] ?? ''), 'rows' => 2, 'placeholder' => '展示在店铺首页的即时公告']) . '</div>';
$form .= '<div>' . CuiField::render(['label' => '发货政策', 'name' => 'shipping_policy', 'type' => 'textarea', 'value' => (string) ($store['shipping_policy'] ?? ''), 'rows' => 2]) . '</div>';
$form .= '<div>' . CuiField::render(['label' => '售后政策', 'name' => 'after_sales_policy', 'type' => 'textarea', 'value' => (string) ($store['after_sales_policy'] ?? ''), 'rows' => 2]) . '</div>';
$form .= '</div><div class="store-form-actions">' . CuiButton::render(['label' => '保存店铺资料', 'variant' => 'primary', 'type' => 'submit']) . '<span class="muted small">修改会记录 updated_by，不会删除历史数据。</span></div></form>';
echo CuiCard::render(CuiCard::header('店铺资料', '买家看到的店铺门面') . $form);

// 公告
$annHtml = '';
foreach (array_slice($announcements, 0, 5) as $a) {
    $annHtml .= '<div class="store-feature-row"><div><b>' . CuiHtml::e((string) ($a['title'] ?? '')) . '</b><span> · ' . CuiHtml::e((string) ($a['published_at'] ?? '')) . '</span></div>' . CuiBadge::render((string) ($a['status'] ?? ''), 'ok') . '<a class="btn btn-sm" href="' . Cui::url('/seller/store/announcement/edit?id=' . (int) $a['id']) . '">编辑</a> <form method="post" action="' . Cui::url('/seller/store/announcement/status') . '" style="display:inline">' . Cui::csrfField() . '<input type="hidden" name="announcement_id" value="' . (int) $a['id'] . '"><input type="hidden" name="status" value="' . ((string) ($a['status'] ?? '') === 'active' ? 'hidden' : 'active') . '"><button class="btn btn-sm" type="submit">' . ((string) ($a['status'] ?? '') === 'active' ? '隐藏' : '显示') . '</button></form></div>';
}
if ($annHtml === '') { $annHtml = '<p class="hint">暂无公告。发布一条公告，让买家知道交期、放假或新品信息。</p>'; }
$annForm = '<form method="post" action="' . Cui::url('/seller/store/announcement') . '">' . Cui::csrfField()
    . CuiField::render(['label' => '公告标题', 'name' => 'title', 'required' => true, 'placeholder' => '例如：春节交期安排'])
    . CuiField::render(['label' => '公告内容', 'name' => 'body', 'type' => 'textarea', 'rows' => 2])
    . CuiButton::render(['label' => '发布公告', 'variant' => 'primary', 'type' => 'submit'])
    . '</form>';
echo CuiCard::render(CuiCard::header('店铺公告', '经营动态') . $annHtml . $annForm);

$promoTypes = StoreManagementService::promotionTypes();
$promoHtml = '';
foreach ($promotions as $promo) {
    $promoHtml .= '<div class="store-feature-row"><div><b>' . CuiHtml::e((string) ($promo['title'] ?? '')) . '</b><span> · ' . CuiHtml::e($promoTypes[(string) ($promo['type'] ?? '')] ?? '采购活动') . ' · ' . CuiHtml::e((string) ($promo['benefit'] ?? '')) . ' · ' . CuiHtml::e((string) ($promo['start_at'] ?? '长期')) . ' → ' . CuiHtml::e((string) ($promo['end_at'] ?? '长期')) . '</span></div><form method="post" action="' . Cui::url('/seller/store/promotion/pause') . '" style="display:inline">' . Cui::csrfField() . '<input type="hidden" name="promotion_id" value="' . (int) $promo['id'] . '"><button class="btn btn-sm" type="submit">' . ((string) ($promo['status'] ?? '') === 'active' ? '暂停' : '恢复') . '</button></form></div>';
}
if ($promoHtml === '') { $promoHtml = '<p class="hint">还没有采购活动。用样品、批量价或发货保障降低买家决策成本。</p>'; }
$promoForm = '<form method="post" action="' . Cui::url('/seller/store/promotion') . '">' . Cui::csrfField()
    . '<div class="store-field-grid"><div class="full">' . CuiField::render(['label' => '活动标题', 'name' => 'title', 'required' => true, 'placeholder' => '例如：100 件起批量价']) . '</div>'
    . '<div>' . CuiField::render(['label' => '活动类型', 'name' => 'type', 'type' => 'select', 'options' => $promoTypes]) . '</div>'
    . '<div>' . CuiField::render(['label' => '优惠/保障', 'name' => 'benefit', 'placeholder' => '例如：9 折 / 免费样品']) . '</div>'
    . '<div class="full">' . CuiField::render(['label' => '活动说明', 'name' => 'description', 'type' => 'textarea', 'rows' => 2]) . '</div>'
    . '<div>' . CuiField::render(['label' => '起订数量', 'name' => 'threshold_qty', 'type' => 'number', 'value' => '0']) . '</div>'
    . '<div>' . CuiField::render(['label' => '开始时间', 'name' => 'start_at', 'type' => 'datetime-local']) . '</div>'
    . '<div>' . CuiField::render(['label' => '结束时间', 'name' => 'end_at', 'type' => 'datetime-local']) . '</div></div>'
    . CuiButton::render(['label' => '发布采购活动', 'variant' => 'primary', 'type' => 'submit'])
    . '</form>';
echo CuiCard::render(CuiCard::header('采购活动', count($promotions) . ' 条') . $promoHtml . $promoForm);

$roleLabels = ['owner' => '店主', 'manager' => '店长', 'operator' => '运营', 'viewer' => '只读'];
$staffHtml = '';
foreach ($staff as $member) {
    $staffHtml .= '<div class="store-feature-row"><div><b>' . CuiHtml::e((string) ($member['display_name'] ?? '成员')) . '</b><span> · ' . CuiHtml::e($roleLabels[(string) ($member['role'] ?? '')] ?? (string) $member['role']) . ' · ' . CuiHtml::e((string) ($member['email'] ?: $member['phone'] ?? '')) . ' · ' . CuiHtml::e((string) ($member['status'] ?? '')) . '</span></div><form method="post" action="' . Cui::url('/seller/store/staff-role') . '" style="display:inline-flex;gap:4px">' . Cui::csrfField() . '<input type="hidden" name="staff_id" value="' . (int) $member['id'] . '"><select class="input" name="role"><option value="operator"' . ((string) ($member['role'] ?? '') === 'operator' ? ' selected' : '') . '>运营</option><option value="manager"' . ((string) ($member['role'] ?? '') === 'manager' ? ' selected' : '') . '>店长</option><option value="viewer"' . ((string) ($member['role'] ?? '') === 'viewer' ? ' selected' : '') . '>只读</option></select><button class="btn btn-sm" type="submit">改角色</button></form><form method="post" action="' . Cui::url('/seller/store/staff') . '" style="display:inline">' . Cui::csrfField() . '<input type="hidden" name="staff_id" value="' . (int) $member['id'] . '"><input type="hidden" name="status" value="' . ((string) ($member['status'] ?? '') === 'active' ? 'disabled' : 'active') . '"><button class="btn btn-sm" type="submit">' . ((string) ($member['status'] ?? '') === 'active' ? '停用' : '启用') . '</button></form></div>';
}
if ($staffHtml === '') { $staffHtml = '<p class="hint">还没有店铺成员。添加店长/运营/只读成员，把店铺工作分给团队。</p>'; }
$staffForm = '<form method="post" action="' . Cui::url('/seller/store/staff') . '" class="filter-bar">' . Cui::csrfField()
    . '<input class="input" name="account" placeholder="成员邮箱或手机号" required>'
    . '<select class="input" name="role"><option value="operator">运营</option><option value="manager">店长</option><option value="viewer">只读</option></select>'
    . '<button class="btn btn-primary" type="submit">添加成员</button></form>';
echo CuiCard::render(CuiCard::header('店铺成员', count($staff) . ' 人') . $staffHtml . $staffForm);

// 精选
$featuredHtml = '';
$selectedIds = [];
foreach ($featured as $f) {
    $selectedIds[(int) $f['listing_id']] = true;
    $featuredHtml .= '<div class="store-feature-row"><div><b>' . CuiHtml::e((string) ($f['title'] ?? '')) . '</b><span> · ' . CuiHtml::e((string) ($f['part_number'] ?? '')) . ' · 排序 ' . (int) ($f['sort'] ?? 0) . '</span></div><form method="post" action="' . Cui::url('/seller/store/featured/hide') . '" style="display:inline">' . Cui::csrfField() . '<input type="hidden" name="listing_id" value="' . (int) $f['listing_id'] . '"><button class="btn btn-sm" type="submit">取消精选</button></form></div>';
}
if ($featuredHtml === '') { $featuredHtml = '<p class="hint">还没有精选物料。选 3–8 个优势物料，放到店铺首屏。</p>'; }
$options = '<option value="">选择本店已上架物料</option>';
foreach ($listings as $l) {
    if ((string) ($l['status'] ?? '') !== 'listed') { continue; }
    $options .= '<option value="' . (int) $l['id'] . '">' . CuiHtml::e((string) ($l['part_number'] ?? '') . ' · ' . (string) ($l['title'] ?? '')) . '</option>';
}
$featuredForm = '<form method="post" action="' . Cui::url('/seller/store/featured') . '" class="filter-bar">' . Cui::csrfField()
    . '<select class="input" name="listing_id" required>' . $options . '</select>'
    . '<input class="input" name="sort" type="number" value="0" placeholder="排序" style="width:80px">'
    . '<button class="btn btn-primary" type="submit">设为精选</button></form>';
echo CuiCard::render(CuiCard::header('店铺精选', count($featured) . ' 个') . $featuredHtml . $featuredForm);

$ordersHtml = '';
foreach ($recentOrders as $o) {
    $ordersHtml .= '<div class="store-feature-row"><div><b><a href="' . Cui::url('/orders/' . rawurlencode((string) $o['order_no'])) . '">' . CuiHtml::e((string) $o['order_no']) . '</a></b><span> · ' . CuiHtml::e((string) ($o['created_at'] ?? '')) . ' · ¥' . number_format((float) ($o['total'] ?? 0), 2) . '</span></div>' . CuiBadge::render((string) ($o['status'] ?? ''), in_array((string) ($o['status'] ?? ''), ['completed', 'received'], true) ? 'ok' : 'warn') . '</div>';
}
if ($ordersHtml === '') { $ordersHtml = '<p class="hint">还没有平台订单。订单产生后会在这里按店铺维度汇总。</p>'; }
echo CuiCard::render(CuiCard::header('最近订单', count($recentOrders) . ' 条 · 待处理 ' . (int) $dash['pending_orders']) . $ordersHtml . '<p style="margin-top:6px"><a class="btn btn-sm" href="' . Cui::url('/seller/store/orders') . '">查看店铺订单 →</a></p>');

$reviewsHtml = '';
foreach ($reviews as $review) {
    $rid = (int) $review['id'];
    $stars = str_repeat('★', (int) ($review['rating'] ?? 0)) . str_repeat('☆', 5 - (int) ($review['rating'] ?? 0));
    $replies = $reviewRepo !== null ? $reviewRepo->replies($rid) : [];
    $reviewsHtml .= '<div class="store-feature-row" style="align-items:flex-start"><div style="min-width:0"><b>' . CuiHtml::e((string) ($review['author_name'] ?? '买家')) . '</b> <span class="stars">' . $stars . '</span><div class="small muted">' . CuiHtml::e((string) ($review['material_name'] ?? '')) . ' · ' . CuiHtml::e(substr((string) ($review['created_at'] ?? ''), 0, 10)) . '</div><p style="margin:4px 0">' . CuiHtml::e((string) ($review['content'] ?? '')) . '</p>';
    foreach ($replies as $reply) {
        $reviewsHtml .= '<div class="small" style="background:#f8fafc;border-left:2px solid #93c5fd;padding:4px 7px;margin:3px 0">商家回复：' . CuiHtml::e((string) ($reply['content'] ?? '')) . '</div>';
    }
    $reviewsHtml .= '<form method="post" action="' . Cui::url('/seller/store/review-reply') . '" style="display:flex;gap:5px;margin-top:4px">' . Cui::csrfField() . '<input type="hidden" name="review_id" value="' . $rid . '"><input class="input" name="content" placeholder="回复买家，2–500 字" required maxlength="500"><button class="btn btn-sm" type="submit">回复</button></form></div></div>';
}
if ($reviewsHtml === '') { $reviewsHtml = '<p class="hint">暂无买家评价。完成交易后，买家评价会显示在这里，可直接回复。</p>'; }
echo CuiCard::render(CuiCard::header('买家评价', count($reviews) . ' 条 · 信任资产') . $reviewsHtml);
echo '</div>';

// 侧栏
echo '<div class="store-stack"><section class="store-preview"><div class="store-preview-banner">' . CuiHtml::e((string) ($store['tagline'] ?: $store['name'])) . '</div><div class="store-preview-body"><h3>' . CuiHtml::e((string) $store['name']) . '</h3><p>' . CuiHtml::e((string) ($store['description'] ?? '')) . '</p><div class="store-preview-tags">';
foreach ($serviceTags as $tag) { echo '<span>' . CuiHtml::e($tag) . '</span>'; }
echo '</div><p class="muted small" style="margin-top:8px">响应 &lt; ' . (int) ($store['response_hours'] ?? 24) . ' 小时 · 起订 ' . (int) ($store['min_order_qty'] ?? 1) . ' 件</p></div></section>';
if ((string) ($store['announcement'] ?? '') !== '') { echo '<div class="store-announce"><b>给买家的公告</b><br>' . CuiHtml::e((string) $store['announcement']) . '</div>'; }
echo CuiCard::render(CuiCard::header('买家服务承诺', '') . '<p class="small muted">' . CuiHtml::e((string) ($store['shipping_policy'] ?: '待补充发货政策')) . '</p><p class="small muted">' . CuiHtml::e((string) ($store['after_sales_policy'] ?: '待补充售后政策')) . '</p>');
echo CuiCard::render(CuiCard::header('经营下一步', '') . '<p class="small muted">' . ($completeness['missing'] === [] ? '资料完整，优先补充精选物料与公告。' : '先补齐：' . CuiHtml::e(implode('、', $completeness['missing']))) . '</p>' . CuiButton::render(['label' => '预览买家端', 'variant' => 'primary', 'href' => '/shop/' . rawurlencode((string) $store['slug'])]) . '</section>');
echo '</div></div></div>';

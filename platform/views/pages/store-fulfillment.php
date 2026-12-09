<?php
declare(strict_types=1);

/** 店铺履约：物流单、承运商、在途/签收、订单关联。 */
$storeId = MerchantContext::storeId();
$store = null;
$service = null;
if (Database::configured() && $storeId !== null) {
    $service = new StoreManagementService(Database::pdo());
    $store = $service->find($storeId);
}
if ($store === null) {
    header('Location: ' . Cui::url('/seller/kyc'));
    return;
}
$summary = $service->fulfillmentSummary($storeId);
$shipments = $service->shipments($storeId, 100);
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '卖家工作台', 'href' => '/seller'], ['label' => '店铺管理', 'href' => '/seller/store'], ['label' => '店铺履约']]);
echo CuiPageHeader::render([
    'title' => '店铺履约',
    'subtitle' => '按店铺维度查看物流单、承运商、运单号、在途与签收状态。',
    'actions' => [CuiButton::render(['label' => '店铺订单', 'icon' => 'list', 'href' => '/seller/store/orders']), CuiButton::render(['label' => '返回店铺管理', 'icon' => 'back', 'href' => '/seller/store'])],
]);
echo '<div class="kpis"><div class="kpi"><b>' . (int) $summary['shipments'] . '</b><span>物流单</span><em>全部</em></div><div class="kpi"><b>' . (int) $summary['in_transit'] . '</b><span>在途</span><em>需跟踪</em></div><div class="kpi"><b>' . (int) $summary['delivered'] . '</b><span>已签收</span><em>完成</em></div><div class="kpi"><b>' . (int) $summary['pending'] . '</b><span>待发货</span><em>需处理</em></div></div>';
if ($shipments === []) {
    echo CuiEmpty::render('暂无物流单', '订单发货后，承运商、运单号和轨迹会汇总到这里。', CuiButton::render(['label' => '查看店铺订单', 'href' => '/seller/store/orders']));
} else {
    $rows = [];
    foreach ($shipments as $s) {
        $rows[] = [
            '<a href="' . Cui::url('/orders/' . rawurlencode((string) $s['order_no'])) . '"><code>' . CuiHtml::e((string) $s['order_no']) . '</code></a>',
            CuiHtml::e((string) ($s['shipment_no'] ?? '')),
            CuiHtml::e((string) ($s['carrier'] ?? '')),
            CuiHtml::e((string) ($s['tracking_no'] ?? '')),
            CuiBadge::render((string) ($s['status'] ?? ''), in_array((string) ($s['status'] ?? ''), ['delivered', 'signed'], true) ? 'ok' : 'warn'),
            CuiHtml::e((string) ($s['shipped_at'] ?? '')),
            CuiHtml::e((string) ($s['delivered_at'] ?? '-')),
        ];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['订单号', '物流单', '承运商', '运单号', '状态', '发货时间', '签收时间'], $rows) . '</div>';
}
echo '<p class="hint">物流轨迹由 shipment_event 追加；履约页只做店铺聚合，不修改订单状态。</p>';

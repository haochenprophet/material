<?php
declare(strict_types=1);

/** 店铺数据导出中心：只读 CSV，不修改业务数据。 */
$storeId = MerchantContext::storeId();
$store = null;
$service = null;
$stats = ['orders' => 0, 'inventory' => 0, 'after_sales' => 0, 'reviews' => 0];
if (Database::configured() && $storeId !== null) {
    $service = new StoreManagementService(Database::pdo());
    $store = $service->find($storeId);
    if ($store !== null) {
        $stats['orders'] = (int) ($service->orderSummary($storeId)['total'] ?? 0);
        $stats['inventory'] = count($service->inventory($storeId, 200));
        $stats['after_sales'] = (int) ($service->afterSalesSummary($storeId)['total'] ?? 0);
        $stats['reviews'] = (int) ($service->reviewSummary($storeId)['total'] ?? 0);
    }
}
if ($store === null) {
    header('Location: ' . Cui::url('/seller/kyc'));
    return;
}
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '卖家工作台', 'href' => '/seller'], ['label' => '店铺管理', 'href' => '/seller/store'], ['label' => '数据导出']]);
echo CuiPageHeader::render([
    'title' => '数据导出',
    'subtitle' => '把店铺经营数据导出为 CSV，用于对账、补货、复盘和客户服务。',
    'actions' => [CuiButton::render(['label' => '返回店铺管理', 'icon' => 'back', 'href' => '/seller/store'])],
]);
$exports = [
    ['label' => '经营报表', 'desc' => '订单/售后/物流 KPI 与近 14 天趋势', 'href' => '/seller/store/report.csv', 'count' => $stats['orders'] . ' 单'],
    ['label' => '店铺订单', 'desc' => '订单号、状态、金额、支付与完成时间', 'href' => '/seller/store/orders.csv', 'count' => $stats['orders'] . ' 单'],
    ['label' => '店铺库存', 'desc' => 'MPN、物料、价格、库存、库存健康', 'href' => '/seller/store/inventory.csv', 'count' => $stats['inventory'] . ' 件'],
    ['label' => '店铺售后', 'desc' => '售后单、订单、类型、状态、申请/退款金额', 'href' => '/seller/store/after-sales.csv', 'count' => $stats['after_sales'] . ' 单'],
    ['label' => '买家评价', 'desc' => '评分、买家、物料、评价内容与时间', 'href' => '/seller/store/reviews.csv', 'count' => $stats['reviews'] . ' 条'],
];
echo '<div class="store-grid"><div class="store-stack">';
foreach ($exports as $export) {
    echo CuiCard::render(
        '<div class="store-feature-row" style="align-items:center"><div><b>' . CuiHtml::e($export['label']) . '</b><span> · ' . CuiHtml::e($export['desc']) . '</span></div><div style="display:flex;gap:6px;align-items:center"><span class="small muted">' . CuiHtml::e($export['count']) . '</span>' . CuiButton::render(['label' => '下载', 'icon' => 'file', 'href' => $export['href'], 'variant' => 'primary']) . '</div></div>'
    );
}
echo '</div><div class="store-stack">';
echo CuiCard::render(CuiCard::header('导出边界', '') . '<p class="small muted">只导出当前店铺上下文；需要 listing.view 权限；UTF-8 BOM；不包含买家电话、地址等敏感字段。</p><p class="small muted">CSV 只读，不改变订单、库存、售后、评价、活动或审核状态。</p>');
echo '</div></div>';

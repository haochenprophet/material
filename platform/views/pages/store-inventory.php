<?php
declare(strict_types=1);

/** 店铺库存：快速查看与更新本店物料库存。 */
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
$items = $service->inventory($storeId, 100);
$threshold = max(0, (int) ($store['low_stock_threshold'] ?? 10));
$totalStock = 0;
$lowStock = 0;
$soldOut = 0;
foreach ($items as $item) {
    $qty = (int) ($item['quantity'] ?? 0);
    $totalStock += $qty;
    if ($qty <= 0) { $soldOut++; } elseif ($qty < $threshold) { $lowStock++; }
}
$notice = Cui::flash('store_notice');
$error = Cui::flash('store_error');
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '卖家工作台', 'href' => '/seller'], ['label' => '店铺管理', 'href' => '/seller/store'], ['label' => '店铺库存']]);
echo CuiPageHeader::render([
    'title' => '店铺库存',
    'subtitle' => '只维护本店在售/暂停/售罄物料的可用数量；价格与上架状态仍走提报与审核流程。',
    'actions' => [CuiButton::render(['label' => '下载', 'icon' => 'file', 'href' => '/seller/store/inventory.csv']), CuiButton::render(['label' => '店铺订单', 'icon' => 'list', 'href' => '/seller/store/orders']), CuiButton::render(['label' => '返回店铺管理', 'icon' => 'back', 'href' => '/seller/store'])],
]);
if ($notice !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }
echo '<div class="kpis"><div class="kpi"><b>' . count($items) . '</b><span>库存物料</span><em>在售/暂停/售罄</em></div><div class="kpi"><b>' . number_format($totalStock) . '</b><span>总库存</span><em>数量合计</em></div><div class="kpi"><b>' . $lowStock . '</b><span>低库存</span><em>&lt;' . $threshold . ' 件</em></div><div class="kpi"><b>' . $soldOut . '</b><span>售罄</span><em>0 件</em></div></div>';
if ($items === []) {
    echo CuiEmpty::render('暂无库存数据', '提报物料并上架后，可以在这里维护库存。', CuiButton::render(['label' => '提报物料', 'href' => '/seller/listings/new']));
} else {
    $rows = [];
    foreach ($items as $item) {
        $qty = (int) ($item['quantity'] ?? 0);
        $rows[] = [
            '<code>' . CuiHtml::e((string) ($item['part_number'] ?? '')) . '</code>',
            CuiHtml::e((string) ($item['title'] ?? '')),
            '¥' . number_format((float) ($item['price'] ?? 0), 2),
            '<form method="post" action="' . Cui::url('/seller/store/inventory') . '" style="display:flex;gap:4px;align-items:center">' . Cui::csrfField() . '<input type="hidden" name="listing_id" value="' . (int) $item['id'] . '"><input class="input" type="number" min="0" name="quantity" value="' . $qty . '" style="width:90px"><button class="btn btn-sm" type="submit">保存</button></form>',
            CuiBadge::render((string) ($item['status'] ?? ''), in_array((string) ($item['status'] ?? ''), ['listed'], true) ? 'ok' : 'warn'),
            $qty <= 0 ? '<span class="badge badge-warn">售罄</span>' : ($qty < $threshold ? '<span class="badge badge-warn">低库存</span>' : '<span class="badge badge-ok">正常</span>'),
        ];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['MPN', '物料', '价格', '可用库存', '状态', '库存健康'], $rows) . '</div>';
}
echo '<p class="hint">库存修改只更新 listing.quantity，不改变上架状态、价格、审核结果或历史订单；低库存阈值 ' . $threshold . ' 件可在店铺资料中调整。</p>';

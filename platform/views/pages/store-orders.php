<?php
declare(strict_types=1);

/** 店铺订单：按店铺 org 聚合平台订单，支持状态筛选。 */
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
$status = trim((string) ($_GET['status'] ?? ''));
$summary = $service->orderSummary($storeId);
$orders = $service->orders($storeId, $status, 100);
$statusLabels = [
    '' => '全部',
    'pending_payment' => '待支付',
    'confirmed' => '已确认',
    'paid' => '已支付',
    'shipped' => '已发货',
    'received' => '已收货',
    'completed' => '已完成',
    'cancelled' => '已取消',
    'refunded' => '已退款',
];
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '卖家工作台', 'href' => '/seller'], ['label' => '店铺管理', 'href' => '/seller/store'], ['label' => '店铺订单']]);
echo CuiPageHeader::render([
    'title' => '店铺订单',
    'subtitle' => '按店铺维度聚合订单与履约状态，进入订单详情处理发货、物流和售后。',
    'actions' => [CuiButton::render(['label' => '下载', 'icon' => 'file', 'href' => '/seller/store/orders.csv']), CuiButton::render(['label' => '返回店铺管理', 'icon' => 'back', 'href' => '/seller/store']), CuiButton::render(['label' => '预览店铺', 'icon' => 'box', 'href' => '/shop/' . rawurlencode((string) $store['slug'])])],
]);
echo '<div class="kpis"><div class="kpi"><b>' . (int) $summary['total'] . '</b><span>店铺订单</span><em>全状态</em></div><div class="kpi"><b>¥' . number_format((float) $summary['gmv'], 2) . '</b><span>订单金额</span><em>累计</em></div><div class="kpi"><b>¥' . number_format((float) $summary['paid'], 2) . '</b><span>已付金额</span><em>累计</em></div><div class="kpi"><b>' . (int) (($summary['by_status']['pending_payment'] ?? 0) + ($summary['by_status']['paid'] ?? 0)) . '</b><span>待推进</span><em>支付/发货</em></div></div>';
echo '<div class="filter-bar" style="margin:8px 0">';
foreach ($statusLabels as $key => $label) {
    $active = $status === $key;
    echo '<a class="btn btn-sm' . ($active ? ' btn-primary' : '') . '" href="' . Cui::url('/seller/store/orders' . ($key !== '' ? '?status=' . rawurlencode($key) : '')) . '">' . CuiHtml::e($label) . '</a>';
}
echo '</div>';
if ($orders === []) {
    echo CuiEmpty::render('暂无店铺订单', '订单产生后会按店铺维度汇总到这里。', CuiButton::render(['label' => '返回店铺管理', 'href' => '/seller/store']));
} else {
    $rows = [];
    foreach ($orders as $o) {
        $rows[] = [
            '<a href="' . Cui::url('/orders/' . rawurlencode((string) $o['order_no'])) . '"><code>' . CuiHtml::e((string) $o['order_no']) . '</code></a>',
            CuiBadge::render((string) ($o['status'] ?? ''), in_array((string) ($o['status'] ?? ''), ['completed', 'received'], true) ? 'ok' : 'warn'),
            '¥' . number_format((float) ($o['total'] ?? 0), 2),
            '¥' . number_format((float) ($o['paid_amount'] ?? 0), 2),
            CuiHtml::e((string) ($o['created_at'] ?? '')),
            '<a class="link" href="' . Cui::url('/orders/' . rawurlencode((string) $o['order_no'])) . '">查看履约 →</a>',
        ];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['订单号', '状态', '订单金额', '已付', '创建时间', '操作'], $rows) . '</div>';
}
echo '<p class="hint">订单详情内含物流、支付、结算与交易闭环入口；店铺只做聚合视图，不复制订单业务逻辑。</p>';

<?php
declare(strict_types=1);

/** 店铺售后：按店铺 seller_code 聚合售后工单。 */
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
$summary = $service->afterSalesSummary($storeId);
$cases = $service->afterSales($storeId, $status, 100);
$labels = ['pending' => '待处理', 'reviewing' => '审核中', 'approved' => '已同意', 'rejected' => '已拒绝', 'refunded' => '已退款', 'closed' => '已关闭', 'cancelled' => '已取消'];
$typeLabels = ['return' => '退货', 'refund' => '退款', 'exchange' => '换货', 'repair' => '维修'];
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '卖家工作台', 'href' => '/seller'], ['label' => '店铺管理', 'href' => '/seller/store'], ['label' => '店铺售后']]);
echo CuiPageHeader::render([
    'title' => '店铺售后',
    'subtitle' => '按店铺 seller_code 聚合退货、退款、换货、维修工单；处理动作仍在本店售后详情中完成。',
    'actions' => [CuiButton::render(['label' => '店铺订单', 'icon' => 'list', 'href' => '/seller/store/orders']), CuiButton::render(['label' => '返回店铺管理', 'icon' => 'back', 'href' => '/seller/store'])],
]);
echo '<div class="kpis"><div class="kpi"><b>' . (int) $summary['total'] . '</b><span>售后工单</span><em>全部</em></div><div class="kpi"><b>' . (int) $summary['open'] . '</b><span>处理中</span><em>需跟进</em></div><div class="kpi"><b>' . (int) $summary['refunded'] . '</b><span>已退款</span><em>完成</em></div><div class="kpi"><b>¥' . number_format((float) $summary['amount'], 2) . '</b><span>申请金额</span><em>累计</em></div></div>';
echo '<div class="filter-bar" style="margin:8px 0"><a class="btn btn-sm' . ($status === '' ? ' btn-primary' : '') . '" href="' . Cui::url('/seller/store/after-sales') . '">全部</a>';
foreach ($labels as $key => $label) {
    echo '<a class="btn btn-sm' . ($status === $key ? ' btn-primary' : '') . '" href="' . Cui::url('/seller/store/after-sales?status=' . rawurlencode($key)) . '">' . CuiHtml::e($label) . '</a>';
}
echo '</div>';
if ($cases === []) {
    echo CuiEmpty::render('暂无售后工单', '买家发起退货/退款/换货/维修后，会按店铺维度汇总到这里。', CuiButton::render(['label' => '查看店铺订单', 'href' => '/seller/store/orders']));
} else {
    $rows = [];
    foreach ($cases as $case) {
        $rows[] = [
            '<a href="' . Cui::url('/buyer/after-sales?case_no=' . rawurlencode((string) $case['case_no'])) . '"><code>' . CuiHtml::e((string) $case['case_no']) . '</code></a>',
            CuiHtml::e((string) ($case['order_no'] ?? '')),
            CuiHtml::e($typeLabels[(string) ($case['type'] ?? '')] ?? (string) ($case['type'] ?? '')),
            CuiBadge::render((string) ($case['status'] ?? ''), in_array((string) ($case['status'] ?? ''), ['refunded', 'closed'], true) ? 'ok' : 'warn'),
            CuiHtml::e((string) ($case['priority'] ?? '')),
            '¥' . number_format((float) ($case['amount'] ?? 0), 2),
            CuiHtml::e((string) ($case['created_at'] ?? '')),
        ];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['售后单', '订单号', '类型', '状态', '优先级', '申请金额', '创建时间'], $rows) . '</div>';
}
echo '<p class="hint">售后状态机、事件和退款动作复用 M05 AfterSalesCaseService；店铺页只做店铺维度聚合。</p>';

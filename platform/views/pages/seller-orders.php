<?php
declare(strict_types=1);
$sellerId = (int) ($_GET['seller'] ?? 0);
$rows = [];
if (Database::configured()) {
    try {
        $rows = Database::pdo()->query('SELECT seller_id, buyer_name, order_no, status, total, updated_at FROM sc_seller_order_read ORDER BY id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable) {
        $rows = [];
    }
}
$data = SellerOrderPageData::build($rows, $sellerId);
$platformOrders = [];
$sellerOrg = null;
if (Database::configured()) {
    try {
        $sellerOrg = (new PdoFinanceRepository(Database::pdo()))->resolveSellerOrg((int) (Auth::id() ?? 0));
        if ($sellerOrg !== null) { $platformOrders = (new PdoSalesOrderRepository(Database::pdo()))->listForSeller($sellerOrg, 50); }
    } catch (Throwable) { $platformOrders = []; }
}
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '卖家工作台', 'href' => '/seller'], ['label' => '我的订单']]);
echo CuiPageHeader::render([
    'title' => '卖家订单',
    'subtitle' => '只读卖家订单读模型：按卖家聚合并脱敏买家信息，不直连买家分片。',
    'actions' => [CuiButton::render(['label' => '返回工作台', 'icon' => 'back', 'href' => '/seller'])],
]);
echo CuiSectionSearch::render('seller_orders', '', '搜索订单号 / 买家');
echo '<div class="kpis"><div class="kpi"><b>' . (int) $data['stats']['orders'] . '</b><span>订单</span><em>orders</em></div>'
    . '<div class="kpi"><b>¥' . number_format((float) $data['stats']['gmv'], 2) . '</b><span>GMV</span><em>合计</em></div>'
    . '<div class="kpi"><b>' . (int) $data['stats']['pending'] . '</b><span>待处理</span><em>pending</em></div>'
    . '<div class="kpi"><b>' . (int) $data['stats']['completed'] . '</b><span>已完成</span><em>completed</em></div></div>';
echo '<section class="service-panel"><div class="section-head"><h3>订单列表</h3><span>' . count($data['items']) . ' 条</span></div>';
if ($data['empty']) {
    echo '<p class="hint">' . CuiHtml::e($data['notice']) . '</p>';
} else {
    $tableRows = [];
    foreach ($data['items'] as $it) {
        $tableRows[] = [CuiHtml::e($it['order_no']), CuiHtml::e($it['buyer']), CuiHtml::e($it['status_label']), CuiHtml::e($it['total_text'])];
    }
    echo CuiTable::render(['订单号', '买家', '状态', '金额'], $tableRows);
}
echo '<p class="hint">边界：' . CuiHtml::e(implode('；', SellerOrderPageData::boundaries())) . '</p>';
echo '</section>';
if ($platformOrders !== []) {
    $poRows = [];
    foreach ($platformOrders as $po) {
        $poRows[] = ['<a href="' . Cui::url('/orders/' . rawurlencode((string) $po['order_no'])) . '"><code>' . CuiHtml::e((string) $po['order_no']) . '</code></a>', CuiHtml::e((string) ($po['status'] ?? '')), '¥' . number_format((float) ($po['total'] ?? 0), 2), '¥' . number_format((float) ($po['paid_amount'] ?? 0), 2), CuiHtml::e((string) ($po['created_at'] ?? ''))];
    }
    echo '<section class="service-panel"><div class="section-head"><h3>平台订单</h3><span>sales_order · seller org #' . (int) $sellerOrg . '</span></div>' . CuiTable::render(['订单号', '状态', '订单额', '已付', '创建时间'], $poRows) . '</section>';
} elseif ($sellerOrg === null) {
    echo '<p class="hint">当前账号未绑定商家企业，无法展示平台订单。</p>';
}

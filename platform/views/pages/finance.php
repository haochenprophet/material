<?php
declare(strict_types=1);
$as = (string) ($_GET['as'] ?? '');
if (!in_array($as, ['buyer', 'seller'], true)) {
    $as = in_array(Auth::role(), ['seller', 'merchant'], true) ? 'seller' : 'buyer';
}
$buyer = null; $seller = null; $orders = []; $settlements = []; $sellerOrg = null;
if (Database::configured()) {
    try {
        $repo = new PdoFinanceRepository(Database::pdo());
        if ($as === 'seller') {
            $sellerOrg = $repo->resolveSellerOrg((int) (Auth::id() ?? 0));
            if ($sellerOrg !== null) { $seller = $repo->sellerSummary($sellerOrg); $settlements = $repo->recentSettlements($sellerOrg); }
        } else {
            $buyer = $repo->buyerSummary(Auth::id(), 0);
            $orders = $repo->recentBuyerOrders(Auth::id(), 0);
        }
    } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '财务总览']]);
echo CuiPageHeader::render([
    'title' => '运营财务总览',
    'subtitle' => '订单累计、付出/收获、平台扣费、待结算与净收益，一页看清。',
    'actions' => [
        CuiButton::render(['label' => '买家视角', 'href' => '/finance?as=buyer', 'variant' => $as === 'buyer' ? 'primary' : 'default']),
        CuiButton::render(['label' => '卖家视角', 'href' => '/finance?as=seller', 'variant' => $as === 'seller' ? 'primary' : 'default']),
        CuiButton::render(['label' => '数据快照', 'href' => '/analytics', 'icon' => 'chart']),
    ],
]);
if (Auth::can('rnd.finance.view')) {
    echo '<p class="hint"><a href="' . Cui::url('/rnd/finance') . '">R&D finance (read-only)</a></p>';
}
if (!Auth::check()) {
    echo '<div class="alert alert-warn">请先登录，财务数据按当前账号/企业统计。<a href="' . Cui::url('/login?next=/finance') . '">去登录</a></div>';
}
if ($as === 'buyer') {
    $f = $buyer ?? ['orders'=>0,'order_total'=>0,'paid'=>0,'refunds'=>0,'outstanding'=>0,'completed'=>0,'pending_orders'=>0,'items'=>0,'avg_order'=>0];
    echo '<div class="kpis"><div class="kpi"><b>' . number_format((float)$f['order_total'],2) . '</b><span>累计订单金额</span><em>' . (int)$f['orders'] . ' 单</em></div><div class="kpi"><b>' . number_format((float)$f['paid'],2) . '</b><span>已支付</span><em>累计付出</em></div><div class="kpi"><b>' . number_format((float)$f['outstanding'],2) . '</b><span>待支付/售后</span><em>' . (int)$f['pending_orders'] . ' 单待付</em></div><div class="kpi"><b>' . number_format((float)$f['refunds'],2) . '</b><span>累计退款</span><em>已退回</em></div><div class="kpi"><b>' . number_format((float)$f['items']) . '</b><span>累计收获件数</span><em>' . (int)$f['completed'] . ' 单完成</em></div><div class="kpi"><b>' . number_format((float)$f['avg_order'],2) . '</b><span>平均单额</span><em>客单</em></div></div>';
    echo '<section class="service-panel"><div class="section-head"><h3>买家结论</h3><span>累计</span></div><p>你累计产生订单 <b>¥' . number_format((float)$f['order_total'],2) . '</b>，已付 <b>¥' . number_format((float)$f['paid'],2) . '</b>，待付/售后 <b>¥' . number_format((float)$f['outstanding'],2) . '</b>，退款 <b>¥' . number_format((float)$f['refunds'],2) . '</b>；已完成 <b>' . (int)$f['completed'] . '</b> 单，累计收获 <b>' . number_format((float)$f['items']) . '</b> 件。</p></section>';
    echo '<section class="service-panel"><div class="section-head"><h3>最近订单</h3><span>' . count($orders) . ' 条</span></div>';
    if ($orders === []) { echo '<p class="hint">暂无订单；下单后可在这里对账。</p>'; }
    else {
        $rows = [];
        foreach ($orders as $o) { $rows[] = [CuiHtml::e((string)$o['order_no']), CuiBadge::render((string)$o['status'], 'warn'), '¥' . number_format((float)$o['total'],2), '¥' . number_format((float)$o['paid_amount'],2), '¥' . number_format((float)$o['refund_amount'],2), CuiHtml::e((string)$o['created_at'])]; }
        echo CuiTable::render(['订单', '状态', '订单额', '已付', '退款', '时间'], $rows);
    }
    echo '</section>';
} else {
    if ($sellerOrg === null) {
        echo '<div class="alert alert-warn">当前账号未绑定商家企业（enterprise.org_id），无法汇总卖家订单；请先完成企业/商家绑定。</div>';
    }
    $s = $seller ?? ['orders'=>0,'gross'=>0,'paid'=>0,'refunds'=>0,'completed'=>0,'pending_orders'=>0,'settle_gross'=>0,'commission'=>0,'service_fee'=>0,'settle_refund'=>0,'net'=>0,'settled_paid'=>0,'settle_pending'=>0];
    echo '<div class="kpis"><div class="kpi"><b>' . number_format((float)$s['gross'],2) . '</b><span>累计成交额</span><em>' . (int)$s['orders'] . ' 单</em></div><div class="kpi"><b>' . number_format((float)$s['paid'],2) . '</b><span>累计收款</span><em>订单已付</em></div><div class="kpi"><b>' . number_format((float)$s['commission'],2) . '</b><span>平台佣金</span><em>成本</em></div><div class="kpi"><b>' . number_format((float)$s['service_fee'],2) . '</b><span>服务费</span><em>成本</em></div><div class="kpi"><b>' . number_format((float)$s['refunds'],2) . '</b><span>退款</span><em>扣减</em></div><div class="kpi"><b>' . number_format((float)$s['net'],2) . '</b><span>经营净额</span><em>结算后</em></div><div class="kpi"><b>' . number_format((float)$s['settled_paid'],2) . '</b><span>已结算</span><em>回款</em></div><div class="kpi"><b>' . number_format((float)$s['settle_pending'],2) . '</b><span>待结算</span><em>应收</em></div></div>';
    echo '<section class="service-panel"><div class="section-head"><h3>卖家结论</h3><span>累计</span></div><p>你累计成交 <b>¥' . number_format((float)$s['gross'],2) . '</b>，平台佣金/服务费 <b>¥' . number_format((float)$s['commission'] + (float)$s['service_fee'],2) . '</b>，退款 <b>¥' . number_format((float)$s['refunds'],2) . '</b>，经营净额 <b>¥' . number_format((float)$s['net'],2) . '</b>；已结算 <b>¥' . number_format((float)$s['settled_paid'],2) . '</b>，待结算 <b>¥' . number_format((float)$s['settle_pending'],2) . '</b>。</p></section>';
    echo '<section class="service-panel"><div class="section-head"><h3>最近结算</h3><span>' . count($settlements) . ' 条</span></div>';
    if ($settlements === []) { echo '<p class="hint">暂无结算单。</p>'; }
    else {
        $rows = [];
        foreach ($settlements as $x) { $rows[] = [CuiHtml::e((string)$x['settlement_no']), CuiBadge::render((string)$x['status'], 'warn'), '¥' . number_format((float)$x['gross_amount'],2), '¥' . number_format((float)$x['commission'],2), '¥' . number_format((float)$x['net_amount'],2), CuiHtml::e((string)$x['period_start']) . ' ~ ' . CuiHtml::e((string)$x['period_end'])]; }
        echo CuiTable::render(['结算单', '状态', '成交额', '佣金', '净额', '周期'], $rows);
    }
    echo '</section>';
}

<?php
declare(strict_types=1);
/** 卖家结算/发票：真实 settlement 数据；无数据/未绑定企业显示空态，不展示演示金额。 */
$rows = [];
$summary = null;
$sellerOrg = null;
$error = null;
if (Database::configured()) {
    try {
        $pdo = Database::pdo();
        $repo = new PdoFinanceRepository($pdo);
        $sellerOrg = $repo->resolveSellerOrg((int) (Auth::id() ?? 0));
        if ($sellerOrg !== null) {
            $rows = $repo->recentSettlements($sellerOrg, 20);
            $summary = $repo->sellerSummary($sellerOrg);
        }
    } catch (Throwable $e) { $error = UserError::message($e, '数据读取失败'); }
}
$paid = 0.0; $pending = 0.0; $commission = 0.0; $net = 0.0;
foreach ($rows as $r) {
    $gross = (float) ($r['gross_amount'] ?? 0);
    $commission += (float) ($r['commission'] ?? 0) + (float) ($r['service_fee'] ?? 0);
    $net += (float) ($r['net_amount'] ?? 0);
    if ((string) ($r['status'] ?? '') === 'paid') { $paid += $net; } else { $pending += $net; }
}
echo CuiBreadcrumb::render([['label' => '卖家工作台', 'href' => '/seller'], ['label' => '结算与发票']]);
echo CuiPageHeader::render([
    'title' => '结算与发票',
    'subtitle' => '真实 settlement 记录；T+7 结算，佣金/服务费/退款抵扣；无记录不展示演示金额。',
    'actions' => [
        CuiButton::render(['label' => '对账异议', 'href' => '/issues/new?source_channel=settlement&source_ref_type=settlement&title=' . rawurlencode('结算对账异议')]),
        CuiButton::render(['label' => '发票总览', 'href' => '/finance/invoices']),
        CuiButton::render(['label' => '卖家工作台', 'href' => '/seller']),
    ],
]);
if ($error !== null) { echo '<div class="alert alert-error" role="alert">结算读取失败：' . CuiHtml::e($error) . '</div>'; }
if (!Database::configured()) {
    echo '<div class="alert alert-info">演示模式未配置数据库，结算金额不展示。</div>';
} elseif ($sellerOrg === null) {
    echo '<div class="alert alert-warn">当前账号未绑定商家企业，无法查看结算归属；请完成商家认证或联系运营。</div>';
} else {
    echo '<div class="kpis">'
        . '<div class="kpi"><b>¥' . number_format($pending, 2) . '</b><span>待结算净额</span><em>未放款</em></div>'
        . '<div class="kpi"><b>¥' . number_format($paid, 2) . '</b><span>已放款净额</span><em>paid</em></div>'
        . '<div class="kpi"><b>¥' . number_format($commission, 2) . '</b><span>佣金/服务费</span></div>'
        . '<div class="kpi"><b>' . count($rows) . '</b><span>结算单</span><em>最近 20</em></div>'
        . '</div>';
}
echo '<div class="service-panel"><div class="section-head"><h2>结算单</h2><span>' . count($rows) . ' 条</span></div>';
if ($rows === []) {
    echo '<p class="hint">暂无结算记录。真实成交并完成结算后，这里会出现结算单、佣金、服务费与净额。</p>';
} else {
    $table = [];
    foreach ($rows as $r) {
        $status = (string) ($r['status'] ?? '');
        $table[] = [
            CuiHtml::e((string) ($r['settlement_no'] ?? '')),
            CuiHtml::e(substr((string) ($r['period_start'] ?? ''), 0, 10) . ' → ' . substr((string) ($r['period_end'] ?? ''), 0, 10)),
            '¥' . number_format((float) ($r['gross_amount'] ?? 0), 2),
            '¥' . number_format((float) ($r['commission'] ?? 0) + (float) ($r['service_fee'] ?? 0), 2),
            '¥' . number_format((float) ($r['refund_amount'] ?? 0), 2),
            '<b>¥' . number_format((float) ($r['net_amount'] ?? 0), 2) . '</b>',
            CuiBadge::render($status === 'paid' ? '已放款' : ($status === 'approved' ? '待放款' : $status), $status === 'paid' ? 'ok' : 'warn'),
        ];
    }
    echo CuiTable::render(['结算单号', '周期', '成交额', '佣金/服务费', '退款抵扣', '应结净额', '状态'], $table);
}
echo '<p class="hint">数据来源：settlement（按 seller_org_id 归属）；历史销售订单表与新结算表并存时，以财务确认口径为准。</p></div>';

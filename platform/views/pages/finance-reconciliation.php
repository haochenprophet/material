<?php
declare(strict_types=1);
/** 对账中心：PaymentReconciliation 只读结果 + 真实数据覆盖。 */
$data = ['findings' => [], 'summary' => ['critical' => 0, 'warning' => 0, 'ok' => true], 'counts' => ['orders' => 0, 'payments' => 0, 'refunds' => 0, 'settlements' => 0]];
$error = null;
if (Database::configured()) {
    try { $data = (new FinanceTracePageData(Database::pdo()))->reconciliation(500); } catch (Throwable $e) { $error = UserError::message($e, '数据读取失败'); }
}
$summary = $data['summary'];
echo CuiBreadcrumb::render([['label' => '财务中心', 'href' => '/finance'], ['label' => '对账中心']]);
echo CuiPageHeader::render([
    'title' => '对账中心',
    'subtitle' => '订单 × 支付 × 退款 × 结算；只读核对，不修改资金数据。',
    'actions' => [
        CuiButton::render(['label' => '财务报表', 'href' => '/finance/statements']),
        CuiButton::render(['label' => '发票总览', 'href' => '/finance/invoices']),
        CuiButton::render(['label' => '财务首页', 'href' => '/finance']),
    ],
]);
echo CuiSectionSearch::render('reconciliation', '', '搜索对账类型 / 状态 / 备注');
if ($error !== null) { echo '<div class="alert alert-error" role="alert">对账读取失败：' . CuiHtml::e($error) . '</div>'; }
echo '<div class="kpis">';
echo '<div class="kpi"><b>' . (int) $summary['critical'] . '</b><span>严重差异</span><em>critical</em></div>';
echo '<div class="kpi"><b>' . (int) $summary['warning'] . '</b><span>警告差异</span><em>warning</em></div>';
echo '<div class="kpi"><b>' . ($summary['ok'] ? 'OK' : '待处理') . '</b><span>对账结论</span><em>tolerance 0.01</em></div>';
echo '<div class="kpi"><b>' . (int) $data['counts']['orders'] . '</b><span>订单</span><em>sales_order</em></div>';
echo '<div class="kpi"><b>' . (int) $data['counts']['payments'] . '</b><span>支付</span><em>payment</em></div>';
echo '<div class="kpi"><b>' . (int) $data['counts']['settlements'] . '</b><span>结算行</span><em>settlement_line</em></div>';
echo '</div>';

$demandRecon = null;
if (Database::configured()) {
    try {
        $pdo = Database::pdo();
        $billing = $pdo->query("SELECT COUNT(*) c,COALESCE(SUM(amount),0) amt,COALESCE(SUM(paid_amount),0) paid FROM sc_demand_billing")->fetch(PDO::FETCH_ASSOC) ?: [];
        $gateway = $pdo->query("SELECT COUNT(*) c,SUM(CASE WHEN status='paid' THEN 1 ELSE 0 END) paid,SUM(CASE WHEN status='failed' THEN 1 ELSE 0 END) failed FROM sc_payment_gateway_order")->fetch(PDO::FETCH_ASSOC) ?: [];
        $bank = $pdo->query("SELECT SUM(CASE WHEN status='unmatched' THEN 1 ELSE 0 END) unmatched,SUM(CASE WHEN status='exception' THEN 1 ELSE 0 END) exceptions FROM sc_demand_bank_statement")->fetch(PDO::FETCH_ASSOC) ?: [];
        $match = $pdo->query("SELECT SUM(CASE WHEN status='mismatch' THEN 1 ELSE 0 END) mismatches,SUM(CASE WHEN status='incomplete' THEN 1 ELSE 0 END) incomplete FROM sc_demand_finance_match")->fetch(PDO::FETCH_ASSOC) ?: [];
        $demandRecon = ['billing' => $billing, 'gateway' => $gateway, 'bank' => $bank, 'match' => $match];
    } catch (Throwable) { $demandRecon = null; }
}
if ($demandRecon !== null) {
    echo '<div class="service-panel"><div class="section-head"><h2>需求交易对账</h2><span>账单 / 支付网关 / 银行流水 / 多单匹配</span></div>';
    echo '<div class="kpis">';
    echo '<div class="kpi"><b>' . Cui::money((float) ($demandRecon['billing']['amt'] ?? 0)) . '</b><span>需求账单金额</span><em>' . (int) ($demandRecon['billing']['c'] ?? 0) . ' 张</em></div>';
    echo '<div class="kpi"><b>' . Cui::money((float) ($demandRecon['billing']['paid'] ?? 0)) . '</b><span>账单已支付</span><em>支付回写</em></div>';
    echo '<div class="kpi"><b>' . (int) ($demandRecon['gateway']['paid'] ?? 0) . '</b><span>网关已支付</span><em>失败 ' . (int) ($demandRecon['gateway']['failed'] ?? 0) . '</em></div>';
    echo '<div class="kpi"><b>' . (int) ($demandRecon['bank']['unmatched'] ?? 0) . '</b><span>银行未匹配</span><em>差异 ' . (int) ($demandRecon['bank']['exceptions'] ?? 0) . '</em></div>';
    echo '<div class="kpi"><b>' . (int) ($demandRecon['match']['mismatches'] ?? 0) . '</b><span>多单金额不一致</span><em>不完整 ' . (int) ($demandRecon['match']['incomplete'] ?? 0) . '</em></div>';
    echo '</div><p><a class="btn btn-sm" href="' . Cui::url('/demands/finance') . '">打开需求财务对账 →</a></p></div>';
}
echo '<div class="service-panel"><div class="section-head"><h2>差异明细</h2><span>' . count($data['findings']) . ' 条</span></div>';
if ($data['findings'] === []) {
    echo '<p class="hint">当前数据未发现超付、重复支付、退款不匹配或结算净额差异。空库时这是正常的 0 基线，不代表已有真实交易。</p>';
} else {
    $rows = [];
    foreach ($data['findings'] as $f) {
        $order = (string) ($f['order_id'] ?? '');
        $rows[] = [
            CuiBadge::render((string) $f['severity'], $f['severity'] === 'critical' ? 'danger' : 'warn'),
            CuiHtml::e((string) $f['code']),
            CuiHtml::e($order),
            '¥' . number_format((float) ($f['amount'] ?? 0), 2),
            CuiHtml::e((string) ($f['message'] ?? '')),
            $order !== '' ? '<a class="btn btn-sm" href="' . Cui::url('/issues/new?source_channel=reconciliation&source_ref_type=order&source_ref_id=' . rawurlencode($order) . '&title=' . rawurlencode('对账差异 ' . $order)) . '">提问题</a>' : '',
        ];
    }
    echo CuiTable::render(['级别', '差异码', '订单', '金额', '说明', '处理'], $rows);
}
echo '</div>';
echo '<div class="service-panel"><div class="section-head"><h2>数据链路</h2><span>只读来源</span></div><ul class="hint"><li>订单：sales_order + sales_order_line</li><li>支付：payment</li><li>退款：refund</li><li>结算：settlement + settlement_line</li><li>对账引擎：PaymentReconciliation（容差 0.01）</li></ul></div>';

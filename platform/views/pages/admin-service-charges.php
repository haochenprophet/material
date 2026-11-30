<?php
declare(strict_types=1);
/** 质检/履约服务收入：独立账单，不混入商品订单金额。 */
$repo = null;
$rows = [];
$summary = ['count' => 0, 'amount' => 0.0, 'cost' => 0.0, 'margin' => 0.0];
$error = null;
if (Database::configured()) {
    try { $repo = new PdoServiceChargeRepository(Database::pdo()); $rows = $repo->list(100); $summary = $repo->summary(); } catch (Throwable $e) { $error = UserError::message($e, '数据读取失败'); }
}
$notice = Cui::flash('service_charge_notice');
$err = Cui::flash('service_charge_error');
$demandFees = ['commission' => 0.0, 'net' => 0.0];
if (Database::configured()) {
    try {
        $row = Database::pdo()->query("SELECT COALESCE(SUM(commission),0) commission,COALESCE(SUM(net_amount),0) net FROM sc_demand_settlement WHERE status='paid'")->fetch(PDO::FETCH_ASSOC) ?: [];
        $demandFees = ['commission' => (float) ($row['commission'] ?? 0), 'net' => (float) ($row['net'] ?? 0)];
    } catch (Throwable) {}
}
echo CuiBreadcrumb::render([['label' => '运营后台', 'href' => '/admin/orders'], ['label' => '服务收入']]);
echo CuiPageHeader::render(['title' => '质检 / 履约服务收入', 'subtitle' => '独立服务账单：QC、履约、仓储、物流。只记收入/成本，不修改订单金额。', 'actions' => [CuiButton::render(['label' => '盈利驾驶舱', 'href' => '/admin/profitability']), CuiButton::render(['label' => '财务总览', 'href' => '/finance'])]]);
echo CuiSectionSearch::render('charges', '', '搜索服务单号 / 订单号 / 类型');
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }
if ($notice !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($notice) . '</div>'; }
if ($err !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($err) . '</div>'; }
echo '<div class="kpis"><div class="kpi"><b>' . (int) $summary['count'] . '</b><span>服务单</span><em>billed</em></div><div class="kpi"><b>¥' . number_format((float) $summary['amount'], 2) . '</b><span>服务收入</span></div><div class="kpi"><b>¥' . number_format((float) $summary['cost'], 2) . '</b><span>直接成本</span></div><div class="kpi"><b>¥' . number_format((float) $summary['margin'], 2) . '</b><span>服务毛利</span></div><div class="kpi"><b>¥' . number_format($demandFees['commission'], 2) . '</b><span>需求佣金</span><em>已放款结算</em></div></div>';
echo '<div class="dev-columns"><section class="service-panel"><div class="section-head"><h2>新增服务单</h2><span>质量/履约独立收入</span></div>';
if (!Auth::can('admin.view')) { echo '<p class="hint">需要运营权限。</p>'; } else {
    echo '<form method="post" action="' . Cui::url('/admin/service-charges/create') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><label for="sc-order">订单号</label><input class="input" id="sc-order" name="order_no" placeholder="SO-... 选填"></div>';
    echo '<div class="filter-group"><label for="sc-type">类型</label><select class="input" id="sc-type" name="charge_type"><option value="quality">质检</option><option value="fulfillment">履约</option><option value="storage">仓储</option><option value="logistics">物流</option></select></div>';
    echo '<div class="filter-group"><label for="sc-amount">收入</label><input class="input" id="sc-amount" name="amount" type="number" min="0.01" step="0.01" required></div>';
    echo '<div class="filter-group"><label for="sc-cost">成本</label><input class="input" id="sc-cost" name="cost" type="number" min="0" step="0.01" value="0"></div>';
    echo '<div class="filter-group"><label for="sc-note">备注</label><input class="input" id="sc-note" name="note"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '保存服务单', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
}
echo '</section><section class="service-panel"><div class="section-head"><h2>服务单列表</h2><span>' . count($rows) . ' 条</span></div>';
if ($rows === []) { echo '<p class="hint">暂无服务账单；QA/履约服务按次记收入。</p>'; } else {
    $table = [];
    foreach ($rows as $r) { $table[] = [CuiHtml::e((string) $r['charge_no']), CuiHtml::e((string) ($r['order_no'] ?? '')), CuiHtml::e((string) $r['charge_type']), '¥' . number_format((float) $r['amount'], 2), '¥' . number_format((float) $r['cost'], 2), CuiBadge::render((string) $r['status'], 'ok')]; }
    echo CuiTable::render(['服务单', '订单', '类型', '收入', '成本', '状态'], $table);
}
echo '</section></div>';

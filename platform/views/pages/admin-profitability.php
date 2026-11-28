<?php
declare(strict_types=1);
/** 平台盈利驾驶舱：收入引擎、单位经济、阶段路线与真实基线。 */
$uid = Auth::check() ? (int) (Auth::id() ?? 0) : 0;
$role = Auth::role();
$snapshot = ['orders' => 0, 'gmv' => 0.0, 'paid_amount' => 0.0, 'refund_amount' => 0.0, 'active_rules' => 0, 'avg_rate' => 0.0, 'estimated_commission' => 0.0, 'source' => 'baseline', 'notice' => '数据库未配置'];
if (Database::configured()) {
    try { $snapshot = PlatformProfitability::snapshot(Database::pdo()); } catch (Throwable) { }
}
$gmv = max(1.0, (float) ($_GET['gmv'] ?? 10000));
$rate = max(0.0, min(0.2, (float) ($_GET['take_rate'] ?? ($snapshot['avg_rate'] > 0 ? $snapshot['avg_rate'] : 0.02))));
$calc = PlatformProfitability::unitEconomics($gmv, $rate);
echo CuiBreadcrumb::render([['label' => '运营后台', 'href' => '/admin/orders'], ['label' => '盈利驾驶舱']]);
echo CuiPageHeader::render([
    'title' => '盈利驾驶舱',
    'subtitle' => '从佣金、质检、履约、数据与金融拆解平台贡献毛利；当前基线明确标注，不伪造收入。',
    'actions' => [
        CuiButton::render(['label' => '佣金规则', 'href' => '/admin/commission']),
        CuiButton::render(['label' => '财务中心', 'href' => '/finance']),
        CuiButton::render(['label' => '商业模型', 'href' => '/developers']),
    ],
]);
echo '<div class="alert alert-info" role="status">' . CuiHtml::e($snapshot['notice']) . '</div>';
echo '<div class="kpis"><div class="kpi"><b>' . (int) $snapshot['orders'] . '</b><span>真实订单</span><em>sales_order</em></div><div class="kpi"><b>¥' . number_format((float) $snapshot['gmv'], 2) . '</b><span>订单总额</span><em>gross</em></div><div class="kpi"><b>' . ((float) $snapshot['avg_rate'] * 100) . '%</b><span>有效规则均费率</span><em>' . (int) $snapshot['active_rules'] . ' 条</em></div><div class="kpi"><b>¥' . number_format((float) $snapshot['estimated_commission'], 2) . '</b><span>估算佣金</span><em>规则估算</em></div></div>';
echo '<div class="kpis"><div class="kpi"><b>¥' . number_format((float) $snapshot['actual_commission'], 2) . '</b><span>实际佣金</span><em>' . (int) $snapshot['settlement_count'] . ' 张结算</em></div><div class="kpi"><b>¥' . number_format((float) $snapshot['service_fee'], 2) . '</b><span>实际服务费</span><em>settlement</em></div><div class="kpi"><b>¥' . number_format((float) $snapshot['net_settled'], 2) . '</b><span>已结净额</span><em>settlement</em></div><div class="kpi"><b>¥' . number_format((float) $snapshot['invoiced'], 2) . '</b><span>已开票</span><em>' . (int) $snapshot['invoice_count'] . ' 张</em></div><div class="kpi"><b>' . ((float) $snapshot['actual_take_rate'] * 100) . '%</b><span>实际 take rate</span><em>实际佣金/GMV</em></div><div class="kpi"><b>¥' . number_format((float) ($snapshot['service_charge_revenue'] ?? 0), 2) . '</b><span>质检/履约服务收入</span><em>' . (int) ($snapshot['service_charge_count'] ?? 0) . ' 单</em></div></div>';
echo '<section class="service-panel"><div class="section-head"><h2>单位经济试算</h2><span>可调假设 · 不写库</span></div>';
echo '<form method="get" action="' . Cui::url('/admin/profitability') . '" class="cat-filter">';
echo '<div class="filter-group"><span>单笔 GMV</span><input class="input" type="number" name="gmv" min="1" step="1" value="' . CuiHtml::e((string) $gmv) . '"></div>';
echo '<div class="filter-group"><span>佣金率</span><input class="input" type="number" name="take_rate" min="0" max="0.2" step="0.001" value="' . CuiHtml::e((string) $rate) . '"></div>';
echo '<button class="btn btn-primary" type="submit">重算</button></form>';
echo '<div class="kpis"><div class="kpi"><b>¥' . number_format((float) $calc['commission'], 2) . '</b><span>佣金收入</span></div><div class="kpi"><b>¥' . number_format((float) $calc['quality_margin'], 2) . '</b><span>质检毛利假设</span></div><div class="kpi"><b>¥' . number_format((float) $calc['fulfilment_margin'], 2) . '</b><span>履约毛利假设</span></div><div class="kpi"><b>¥' . number_format((float) $calc['payment_cost'], 2) . '</b><span>支付通道成本</span></div><div class="kpi"><b>¥' . number_format((float) $calc['contribution'], 2) . '</b><span>单笔贡献毛利</span></div><div class="kpi"><b>' . CuiHtml::e((string) $calc['contribution_rate']) . '%</b><span>贡献率</span></div></div>';
echo '<p class="hint">模型参数：质检收入 80 / 成本 50；履约收入 10 / 成本 6；支付费率 0.6%。均可在代码常量中调整，未写数据库。</p></section>';
echo '<section class="service-panel"><div class="section-head"><h2>收入引擎</h2><span>多赢生态：按结果收费，不靠信息不对称</span></div>';
$rows = [];
foreach (PlatformProfitability::revenueEngines() as $e) {
    $rows[] = [CuiHtml::e($e['name']), CuiHtml::e($e['value']), CuiHtml::e($e['pricing']), CuiBadge::render($e['priority'], $e['priority'] === 'P0' ? 'ok' : ($e['priority'] === 'P1' ? 'warn' : 'blue'))];
}
echo CuiTable::render(['收入引擎', '客户价值', '建议计费（规划）', '优先级'], $rows);
echo '</section>';
echo '<section class="service-panel"><div class="section-head"><h2>最优路线</h2><span>先验证供给与交易，再扩服务与金融</span></div><div class="dev-notes">';
foreach ([
    ['Phase 0', '物料主数据 + 规格书 + 真实 BOM/RFQ + 供应商准入；目标 100 物料 / 20 供应商 / 10 真实询价。'],
    ['Phase 1', '2–3 个品类试点：报价 → 订单 → 支付 → 质检 → 发货 → 对账；佣金 + 质检费。'],
    ['Phase 2', '结算/发票/账期/信用/价格指数/API；以复购与贡献毛利转正为门槛。'],
] as [$t, $d]) { echo '<div><b>' . CuiHtml::e($t) . '</b><p>' . CuiHtml::e($d) . '</p></div>'; }
echo '</div></section>';

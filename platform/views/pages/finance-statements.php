<?php
declare(strict_types=1);
$engine = new FinancialStatementsEngine();
$summary = $engine->income(0, 0, 0, 0);
$aging = $engine->aging([]);
$cash = $engine->cashFlow(0, 0, 0);
$budget = $engine->budgetVariance(0, 1);
if (Database::configured()) {
    try {
        $pdo = Database::pdo();
        $row = $pdo->query("SELECT COALESCE(SUM(total),0) revenue, COALESCE(SUM(paid_amount),0) paid, COUNT(*) n FROM sales_order WHERE status NOT IN ('cancelled')")->fetch(PDO::FETCH_ASSOC) ?: [];
        $revenue = (float) ($row['revenue'] ?? 0); $paid = (float) ($row['paid'] ?? 0);
        $settled = (float) $pdo->query("SELECT COALESCE(SUM(net_amount),0) FROM settlement WHERE status IN ('paid','reconciled')")->fetchColumn();
        $summary = $engine->income($revenue, 0, 0, 0.06);
        $cash = $engine->cashFlow($paid, 0, -$settled);
        $orders = $pdo->query("SELECT total,paid_amount,created_at FROM sales_order WHERE status NOT IN ('cancelled','completed') LIMIT 500")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $receivables = [];
        foreach ($orders as $o) {
            $due = (float) $o['total'] - (float) $o['paid_amount'];
            if ($due > 0) { $receivables[] = ['account' => 'order', 'amount' => $due, 'due_days' => max(0, (int) floor((time() - strtotime((string) $o['created_at'])) / 86400))]; }
        }
        $aging = $engine->aging($receivables);
    } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
echo CuiBreadcrumb::render([['label'=>'首页','href'=>'/'],['label'=>'财务中心','href'=>'/finance'],['label'=>'财务报表']]);
echo CuiPageHeader::render(['title'=>'财务报表','subtitle'=>'利润表、应收账龄、现金流、预算差异；数据来自销售订单与结算。','actions'=>[CuiButton::render(['label'=>'返回财务','href'=>'/finance']),CuiButton::render(['label'=>'导出 CSV','href'=>'/finance'])]]);
echo '<div class="kpis"><div class="kpi"><b>'.Cui::money($summary['revenue']).'</b><span>收入</span><em>利润表</em></div><div class="kpi"><b>'.Cui::money($summary['gross_profit']).'</b><span>毛利</span><em>'.($summary['gross_margin']*100).'%</em></div><div class="kpi"><b>'.Cui::money($summary['net_profit']).'</b><span>净利</span><em>税后</em></div><div class="kpi"><b>'.Cui::money($cash['net']).'</b><span>现金流净额</span><em>经营/投资/筹资</em></div></div>';
echo '<section class="service-panel"><div class="section-head"><h3>应收账龄</h3><span>AR aging</span></div><div class="grid3"><div class="mini"><b>'.Cui::money($aging['current']).'</b><span>未逾期</span></div><div class="mini"><b>'.Cui::money($aging['31_60']+$aging['61_90']).'</b><span>31–90 天</span></div><div class="mini"><b>'.Cui::money($aging['over_90']).'</b><span>90+ 天</span></div></div></section>';
echo '<section class="service-panel"><div class="section-head"><h3>利润表</h3><span>P&L</span></div>'.CuiTable::render(['科目','金额'],[['收入',Cui::money($summary['revenue'])],['毛利',Cui::money($summary['gross_profit'])],['税前利润',Cui::money($summary['ebt'])],['税',Cui::money($summary['tax'])],['净利润',Cui::money($summary['net_profit'])]],['caption'=>'利润表']).'</section>';
echo '<section class="service-panel"><div class="section-head"><h3>现金流</h3><span>Cash flow</span></div>'.CuiTable::render(['项目','金额'],[['经营',Cui::money($cash['operating'])],['投资',Cui::money($cash['investing'])],['筹资',Cui::money($cash['financing'])],['净额',Cui::money($cash['net'])]],['caption'=>'现金流']).'</section>';
echo '<section class="service-panel"><p class="hint">预算差异：'.Cui::money($budget['variance']).' / '.($budget['variance_pct']*100).'%</p><p class="hint">数据仅来自已持久化订单/结算；无真实交易时为零值。</p></section>';

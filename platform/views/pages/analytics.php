<?php
declare(strict_types=1);
if (!Auth::check()) { http_response_code(403); echo '<div class="alert alert-error">需要登录后查看运营数据。</div>'; return; }
$orders = []; $settlements = []; $snapshot = new AnalyticsSnapshot(); $summary = $snapshot->aggregate([], []); $daily = []; $topSellers = []; $topBuyers = [];
if (Database::configured()) {
    try {
        $pdo = Database::pdo();
        $orders = $pdo->query('SELECT o.total,o.paid_amount,o.refund_amount,o.status,o.buyer_user_id,o.seller_org_id,o.created_at,COALESCE((SELECT SUM(l.qty) FROM sales_order_line l WHERE l.order_id=o.id),0) AS qty FROM sales_order o ORDER BY o.id DESC LIMIT 5000')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $settlements = $pdo->query('SELECT net_amount,status FROM settlement ORDER BY id DESC LIMIT 5000')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $summary = $snapshot->aggregate($orders, $settlements);
        $daily = array_slice($snapshot->timeSeries($orders), -14);
        $topSellers = $snapshot->top($orders, 'seller_org_id', 5);
        $topBuyers = $snapshot->top($orders, 'buyer_user_id', 5);
    } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
echo CuiBreadcrumb::render([['label'=>'首页','href'=>'/'],['label'=>'数据快照']]);
echo CuiPageHeader::render(['title'=>'运营数据快照','subtitle'=>'订单、结算、环比、趋势与 Top 榜单；只读聚合，不展示买家隐私。','actions'=>[CuiButton::render(['label'=>'财务总览','href'=>'/finance']),CuiButton::render(['label'=>'线索与广告','href'=>'/leads'])]]);
echo CuiSectionSearch::render('analytics', '', '搜索运营事件 / 聚合对象 / 指标');
echo '<div class="kpis"><div class="kpi"><b>'.(int)$summary['orders'].'</b><span>订单</span><em>最近5000</em></div><div class="kpi"><b>¥'.number_format((float)$summary['gmv'],0).'</b><span>GMV</span><em>累计</em></div><div class="kpi"><b>¥'.number_format((float)$summary['paid'],0).'</b><span>已付</span><em>累计</em></div><div class="kpi"><b>'.(int)$summary['buyers'].'</b><span>买家</span><em>去重</em></div><div class="kpi"><b>'.(int)$summary['sellers'].'</b><span>卖家</span><em>去重</em></div><div class="kpi"><b>'.number_format((float)$summary['completion_rate']*100,1).'%</b><span>完成率</span><em>completed/orders</em></div></div>';
echo '<section class="service-panel"><div class="section-head"><h3>最近 14 天</h3><span>订单 / GMV</span></div>';
if($daily===[]){echo '<p class="hint">暂无订单数据。</p>';}else{$rows=[];foreach($daily as $d){$rows[]=[CuiHtml::e((string)$d['bucket']),(int)$d['orders'],'¥'.number_format((float)$d['gmv'],2)];}echo CuiTable::render(['日期','订单','GMV'],$rows);}
echo '</section>';
echo '<div class="grid-2"><section class="service-panel"><div class="section-head"><h3>Top 卖家</h3><span>按 GMV</span></div>';
if($topSellers===[]){echo '<p class="hint">暂无数据。</p>';}else{$rows=[];foreach($topSellers as $s){$rows[]=[CuiHtml::e((string)$s['id']),(int)$s['orders'],'¥'.number_format((float)$s['gmv'],2)];}echo CuiTable::render(['卖家ID','订单','GMV'],$rows);}
echo '</section><section class="service-panel"><div class="section-head"><h3>Top 买家</h3><span>按 GMV</span></div>';
if($topBuyers===[]){echo '<p class="hint">暂无数据。</p>';}else{$rows=[];foreach($topBuyers as $b){$rows[]=[CuiHtml::e((string)$b['id']),(int)$b['orders'],'¥'.number_format((float)$b['gmv'],2)];}echo CuiTable::render(['买家ID','订单','GMV'],$rows);}
echo '</section></div>';

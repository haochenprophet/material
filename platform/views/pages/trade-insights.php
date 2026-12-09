<?php
declare(strict_types=1);
/** 最近成交与近期交易物料统计：仅授权角色可见，单号/金额脱敏。 */
if (!Auth::check()) {
    header('Location: ' . Cui::url('/login?next=' . rawurlencode('/trade/insights')));
    return;
}
if (!Auth::can('trade.insight.view')) {
    http_response_code(403);
    echo CuiEmpty::render('无权查看', '交易洞察仅对授权角色开放。', CuiButton::render(['label' => '返回首页', 'href' => '/']));
    return;
}

$deals = [];
$materials = [];
$buyers = ['days' => 90, 'buyers' => 0, 'orders' => 0, 'repeat_buyers' => 0, 'segments' => []];
if (Database::configured()) {
    try {
        $service = new TradeInsightService(Database::pdo());
        $deals = $service->recentDeals(12);
        $materials = $service->materialStats(10);
        $buyers = $service->activeBuyers(90);
    } catch (Throwable) {}
}
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '交易洞察']]);
echo CuiPageHeader::render([
    'title' => '最近成交 · 近期交易物料',
    'subtitle' => '脱敏聚合视图：订单号与金额区间脱敏，不展示买卖双方身份和联系方式。',
    'actions' => [CuiButton::render(['label' => '活跃买家', 'icon' => 'user', 'href' => '/active-buyers']), CuiButton::render(['label' => '返回首页', 'icon' => 'home', 'href' => '/'])],
]);
echo '<div class="alert alert-info" role="note">权限边界：仅授权角色可查看；不输出买家/卖家名称、联系人、电话、邮箱、合同号、精确金额与单笔明细。</div>';
echo '<div class="kpis"><div class="kpi"><b>' . (int) $buyers['buyers'] . '</b><span>近 90 天活跃买家</span><em>聚合</em></div><div class="kpi"><b>' . count($deals) . '</b><span>最近成交样本</span><em>脱敏</em></div><div class="kpi"><b>' . count($materials) . '</b><span>近期物料品类</span><em>Top ' . count($materials) . '</em></div><div class="kpi"><b>' . (int) $buyers['orders'] . '</b><span>近 90 天订单</span><em>聚合</em></div></div>';

echo '<section class="service-panel"><div class="section-head"><h3>最近成交</h3><span>脱敏样本 · 金额区间</span></div>';
if ($deals === []) {
    echo '<p class="hint">暂无成交样本；接入真实订单后展示脱敏区间。</p>';
} else {
    $rows = [];
    foreach ($deals as $deal) {
        $rows[] = [
            '<code>' . CuiHtml::e((string) $deal['order_no']) . '</code>',
            CuiBadge::render((string) $deal['status'], 'muted'),
            CuiHtml::e((string) $deal['amount_band']),
            CuiHtml::e((string) $deal['created_at']),
        ];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['脱敏单号', '状态', '金额区间', '时间'], $rows) . '</div>';
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>近期交易物料统计</h3><span>按数量聚合 · 不含交易对手</span></div>';
if ($materials === []) {
    echo '<p class="hint">暂无物料成交统计；接入真实订单后展示聚合物料。</p>';
} else {
    $rows = [];
    foreach ($materials as $material) {
        $rows[] = [
            '<b>' . CuiHtml::e((string) ($material['part_number'] ?? '')) . '</b>',
            CuiHtml::e((string) ($material['material_name'] ?? '')),
            number_format((int) ($material['order_count'] ?? 0)),
            number_format((float) ($material['qty'] ?? 0), 2),
        ];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['物料编号', '物料名称', '订单数', '累计数量'], $rows) . '</div>';
}
echo '</section>';

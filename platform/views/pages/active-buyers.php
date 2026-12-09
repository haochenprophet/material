<?php
declare(strict_types=1);
/** 活跃买家：仅授权角色可见的脱敏聚合页面。 */
if (!Auth::check()) {
    header('Location: ' . Cui::url('/login?next=' . rawurlencode('/active-buyers')));
    return;
}
if (!Auth::can('trade.insight.view')) {
    http_response_code(403);
    echo CuiEmpty::render('无权查看', '活跃买家数据仅对授权角色开放。', CuiButton::render(['label' => '返回首页', 'href' => '/']));
    return;
}

$summary = ['days' => 90, 'buyers' => 0, 'orders' => 0, 'repeat_buyers' => 0, 'segments' => []];
if (Database::configured()) {
    try { $summary = (new TradeInsightService(Database::pdo()))->activeBuyers(90); } catch (Throwable) {}
}
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '活跃买家']]);
echo CuiPageHeader::render([
    'title' => '活跃买家',
    'subtitle' => '近 90 天平台口径的脱敏聚合；不展示买家身份、联系方式、单笔成交金额或具体订单明细。',
    'actions' => [CuiButton::render(['label' => '最近成交 / 物料统计', 'icon' => 'list', 'href' => '/trade/insights']), CuiButton::render(['label' => '返回首页', 'icon' => 'home', 'href' => '/'])],
]);
echo '<div class="alert alert-info" role="note">数据边界：仅授权角色可访问；页面只展示聚合数量与状态分布，不包含买家名称、联系人、电话、邮箱和单笔交易金额。</div>';
echo '<div class="kpis"><div class="kpi"><b>' . (int) $summary['buyers'] . '</b><span>活跃买家</span><em>近 ' . (int) $summary['days'] . ' 天</em></div><div class="kpi"><b>' . (int) $summary['orders'] . '</b><span>成交订单</span><em>聚合口径</em></div><div class="kpi"><b>' . (int) $summary['repeat_buyers'] . '</b><span>复购买家</span><em>≥ 2 单</em></div><div class="kpi"><b>' . ($summary['orders'] > 0 ? number_format((float) ($summary['orders'] / max(1, $summary['buyers'])), 2) : '0.00') . '</b><span>人均订单</span><em>聚合值</em></div></div>';
if (($summary['segments'] ?? []) === []) {
    echo CuiEmpty::render('暂无活跃买家数据', '当前没有近 90 天成交样本；接入真实交易后这里展示聚合分布。');
} else {
    $rows = [];
    foreach ((array) $summary['segments'] as $segment) {
        $rows[] = [CuiHtml::e((string) ($segment['label'] ?? 'unknown')), number_format((int) ($segment['count'] ?? 0)), number_format((int) $summary['buyers'] > 0 ? ((int) ($segment['count'] ?? 0) / (int) $summary['buyers'] * 100) : 0, 1) . '%'];
    }
    echo '<section class="service-panel"><div class="section-head"><h3>成交状态分布</h3><span>近 90 天 · 聚合</span></div>' . CuiTable::render(['状态', '订单数', '占比'], $rows) . '</section>';
}
echo '<p class="hint">如需查看最近成交区间与近期交易物料统计，请进入 <a href="' . Cui::url('/trade/insights') . '">交易洞察</a>。</p>';

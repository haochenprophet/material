<?php
declare(strict_types=1);
$readModel = [];
if (Database::configured()) {
    try {
        $rows = Database::pdo()->query('SELECT rfq_id, buyer_id, title, quote_count, best_price, total_qty, suppliers, updated_at FROM sc_rfq_quote_read ORDER BY updated_at DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $r) {
            $r['suppliers'] = is_string($r['suppliers'] ?? null) ? (json_decode($r['suppliers'], true) ?: []) : (array) ($r['suppliers'] ?? []);
            $readModel[] = $r;
        }
    } catch (Throwable) {
        $readModel = [];
    }
}
$data = QuoteComparisonPageData::build($readModel);
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '比价']]);
echo CuiPageHeader::render([
    'title' => '询价比价',
    'subtitle' => '按最优报价排序；页面只读需求-报价读模型，不跨分片查报价库。',
    'actions' => [CuiButton::render(['label' => '发布需求', 'icon' => 'plus', 'href' => '/enterprise', 'variant' => 'primary'])],
]);
echo '<div class="kpis"><div class="kpi"><b>' . (int) $data['stats']['total'] . '</b><span>需求</span><em>total</em></div>'
    . '<div class="kpi"><b>' . (int) $data['stats']['quoted'] . '</b><span>已报价</span><em>quoted</em></div>'
    . '<div class="kpi"><b>' . (int) $data['stats']['pending'] . '</b><span>待报价</span><em>pending</em></div></div>';
echo '<section class="service-panel"><div class="section-head"><h3>比价列表</h3><span>最优报价优先</span></div>';
if ($data['empty']) {
    echo '<p class="hint">' . CuiHtml::e($data['notice']) . '</p>';
} else {
    $tableRows = [];
    foreach ($data['items'] as $it) {
        $tableRows[] = [
            (int) $it['rfq_id'],
            CuiHtml::e($it['title']),
            (int) $it['quote_count'],
            (int) $it['supplier_count'],
            CuiHtml::e($it['best_price_text']),
            CuiBadge::render($it['status'], $it['status'] === 'quoted' ? 'ok' : 'warn'),
        ];
    }
    echo CuiTable::render(['RFQ', '需求', '报价数', '供应商数', '最优价', '状态'], $tableRows);
}
echo '<p class="hint">边界：' . CuiHtml::e(implode('；', QuoteComparisonPageData::boundaries())) . '</p>';
echo '</section>';

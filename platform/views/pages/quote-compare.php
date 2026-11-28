<?php
declare(strict_types=1);
/** RFQ 总览；比价/授标唯一主页面为 /buyer/comparisons。 */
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
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '询价总览']]);
echo CuiPageHeader::render([
    'title' => '询价比价',
    'subtitle' => 'RFQ 总览；含税总价、授标与合同请进入「比价与选择」唯一主页面。',
    'actions' => [
        CuiButton::render(['label' => '进入比价与选择', 'href' => '/buyer/comparisons', 'variant' => 'primary', 'icon' => 'search']),
        CuiButton::render(['label' => '创建 RFQ', 'href' => '/buyer/rfqs#rfq-create', 'icon' => 'plus']),
    ],
]);
echo '<div class="kpis"><div class="kpi"><b>' . (int) $data['stats']['total'] . '</b><span>需求</span><em>total</em></div>'
    . '<div class="kpi"><b>' . (int) $data['stats']['quoted'] . '</b><span>已报价</span><em>quoted</em></div>'
    . '<div class="kpi"><b>' . (int) $data['stats']['pending'] . '</b><span>待报价</span><em>pending</em></div></div>';
echo '<section class="service-panel"><div class="section-head"><h3>比价列表</h3><span>仅作 RFQ 总览</span></div>';
if ($data['empty']) {
    echo '<p class="hint">' . CuiHtml::e($data['notice']) . '</p>';
} else {
    $tableRows = [];
    foreach ($data['items'] as $it) {
        $rfq = rawurlencode((string) (int) $it['rfq_id']);
        $tableRows[] = [
            '<a href="' . Cui::url('/buyer/comparisons?rfq_no=' . $rfq) . '">#' . (int) $it['rfq_id'] . '</a>',
            CuiHtml::e($it['title']),
            (int) $it['quote_count'],
            (int) $it['supplier_count'],
            CuiHtml::e($it['best_price_text']),
            CuiBadge::render($it['status'], $it['status'] === 'quoted' ? 'ok' : 'warn'),
            '<a class="btn btn-sm" href="' . Cui::url('/buyer/comparisons?rfq_no=' . $rfq) . '">进入比价 →</a>',
        ];
    }
    echo CuiTable::render(['RFQ', '需求', '报价数', '供应商数', '最低单价（未含税）', '状态', '操作'], $tableRows);
}
echo '<p class="hint">本页不再把最低单价当作“最优价”；含税、MOQ、交期、账期与整单/拆单授标统一在比价与选择页处理。</p>';
echo '<p class="hint">边界：' . CuiHtml::e(implode('；', QuoteComparisonPageData::boundaries())) . '</p>';
echo '</section>';

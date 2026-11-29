<?php
declare(strict_types=1);
/** @var array<string,mixed> $model */
$model = $model ?? DemandDashboardService::emptyData();
$e = static fn (mixed $value): string => CuiHtml::e((string) $value);
$summary = $model['summary'] ?? [];
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '需求中心', 'href' => '/demands'], ['label' => '经营驾驶舱']]);
echo CuiPageHeader::render([
    'title' => '需求经营驾驶舱',
    'subtitle' => '平台级需求、报价、承接、合同、订单与转化率；按品类和最新需求下钻。',
    'actions' => [
        CuiButton::render(['label' => '需求广场', 'href' => '/demands']),
        CuiButton::render(['label' => '需求财务', 'href' => '/demands/finance']),
    ],
]);
if (($model['error'] ?? '') !== '') { echo '<div class="alert alert-error" role="alert">' . $e($model['error']) . '</div>'; }
$filters = $model['filters'] ?? [];
$exportQuery = http_build_query(array_filter(['from' => $filters['from'] ?? '', 'to' => $filters['to'] ?? '', 'category' => $filters['category'] ?? '', 'status' => $filters['status'] ?? '']));
echo '<form method="get" action="' . Cui::url('/demands/dashboard') . '" class="demand-inline-form demand-dashboard-filter">'
    . '<label class="filter-group"><span>开始日期</span><input class="input" type="date" name="from" value="' . $e($filters['from'] ?? '') . '"></label>'
    . '<label class="filter-group"><span>结束日期</span><input class="input" type="date" name="to" value="' . $e($filters['to'] ?? '') . '"></label>'
    . '<label class="filter-group"><span>品类</span><input class="input" name="category" value="' . $e($filters['category'] ?? '') . '" placeholder="connector"></label>'
    . '<label class="filter-group"><span>审核状态</span><select class="input" name="status"><option value="">全部</option><option value="pending"' . (($filters['status'] ?? '') === 'pending' ? ' selected' : '') . '>待审</option><option value="approved"' . (($filters['status'] ?? '') === 'approved' ? ' selected' : '') . '>已公开</option></select></label>'
    . CuiButton::render(['label' => '筛选', 'type' => 'submit'])
    . '<a class="btn" href="' . $e('/demands/dashboard/export' . ($exportQuery !== '' ? '?' . $exportQuery : '')) . '">导出 CSV</a></form>';
echo '<div class="kpis demand-kpis">';
$kpis = [
    ['需求总数', (int) ($summary['demand_count'] ?? 0), '审核通过 ' . (int) ($summary['approved'] ?? 0)],
    ['待审核', (int) ($summary['pending'] ?? 0), '公开中 ' . (int) ($summary['open'] ?? 0)],
    ['需求预算', Cui::money((float) ($summary['estimated_total'] ?? 0)), '打包价 ' . Cui::money((float) ($summary['package_total'] ?? 0))],
    ['报价数', (int) ($summary['quote_count'] ?? 0), '承接 ' . (int) ($summary['claim_count'] ?? 0)],
    ['合同数', (int) ($summary['contract_count'] ?? 0), '合同额 ' . Cui::money((float) ($summary['contract_amount'] ?? 0))],
    ['订单数', (int) ($summary['order_count'] ?? 0), '订单额 ' . Cui::money((float) ($summary['order_amount'] ?? 0))],
    ['需求→合同转化', number_format((float) ($summary['conversion_rate'] ?? 0), 2) . '%', '合同数/审核通过'],
    ['关闭需求', (int) ($summary['closed'] ?? 0), '可复盘'],
];
foreach ($kpis as $kpi) {
    echo '<div class="kpi"><b>' . $kpi[1] . '</b><span>' . $e($kpi[0]) . '</span><em>' . $e($kpi[2]) . '</em></div>';
}
echo '</div>';
echo '<div class="service-panel"><div class="section-head"><h2>品类需求</h2><span>按预算降序</span></div>';
if (($model['categories'] ?? []) === []) {
    echo CuiEmpty::render('暂无品类数据', '发布需求后自动汇总。');
} else {
    $rows = [];
    foreach ($model['categories'] as $row) {
        $rows[] = [$e($row['category_key'] ?: '未分类'), (int) $row['demand_count'], (int) $row['approved'], Cui::money((float) $row['estimated_total'])];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['品类', '需求数', '审核通过', '需求预算'], $rows) . '</div>';
}
echo '</div>';
echo '<div class="service-panel"><div class="section-head"><h2>最新需求</h2><span>最近 12 条</span></div>';
if (($model['recent'] ?? []) === []) {
    echo CuiEmpty::render('暂无需求', '');
} else {
    $rows = [];
    foreach ($model['recent'] as $row) {
        $rows[] = [$e($row['rfq_no']), $e($row['title']), $e($row['buyer_name']), CuiBadge::render((string) $row['review_status'], 'warn'), CuiBadge::render((string) $row['status'], 'warn'), Cui::money((float) $row['estimated_total']), $e($row['created_at'])];
    }
    echo '<div class="table-wrap">' . CuiTable::render(['需求编号', '标题', '发布方', '审核', '状态', '需求预算', '创建时间'], $rows) . '</div>';
}
echo '</div>';

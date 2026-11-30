<?php
declare(strict_types=1);
$summary = Database::configured() ? (new UniversalSearchEventLogger(Database::pdo()))->summary(30) : ['total' => 0, 'zero_rate' => 0.0, 'avg_latency' => 0.0, 'top_queries' => [], 'zero_queries' => [], 'by_scope' => []];
echo CuiBreadcrumb::render([['label' => '运营后台', 'href' => '/admin'], ['label' => '搜索洞察']]);
echo CuiPageHeader::render([
    'title' => '搜索洞察',
    'subtitle' => '近 30 天全站搜索：查询量、零结果率、平均耗时、热门词与零结果词，用数据迭代每个 scope。',
    'actions' => [CuiButton::render(['label' => '导出零结果词', 'icon' => 'download', 'href' => '/admin/search-insights/export']), CuiButton::render(['label' => '覆盖矩阵', 'icon' => 'list', 'href' => '/admin/search-coverage']), CuiButton::render(['label' => '全站搜索', 'icon' => 'search', 'href' => '/search/all'])],
]);
echo '<div class="kpis">'
    . '<div class="kpi"><b>' . (int) $summary['total'] . '</b><span>搜索次数</span><em>30 天</em></div>'
    . '<div class="kpi"><b>' . (int) ($summary['clicks'] ?? 0) . '</b><span>结果点击</span><em>click</em></div>'
    . '<div class="kpi"><b>' . CuiHtml::e((string) ($summary['ctr'] ?? 0)) . '%</b><span>点击率</span><em>CTR</em></div>'
    . '<div class="kpi"><b>' . CuiHtml::e((string) $summary['zero_rate']) . '%</b><span>零结果率</span><em>越低越好</em></div>'
    . '<div class="kpi"><b>' . CuiHtml::e((string) $summary['avg_latency']) . ' ms</b><span>平均耗时</span><em>服务端</em></div>'
    . '</div>';
$topRows = [];
foreach ((array) $summary['top_queries'] as $row) { $topRows[] = [CuiHtml::e((string) $row['query_text']), (int) $row['hits']]; }
echo '<section class="service-panel"><div class="section-head"><h2>热门搜索词</h2><span>Top 20</span></div>' . CuiTable::render(['关键词', '次数'], $topRows) . '</section>';
$zeroRows = [];
foreach ((array) $summary['zero_queries'] as $row) { $zeroRows[] = [CuiHtml::e((string) $row['query_text']), CuiHtml::e((string) $row['scope']), (int) $row['hits']]; }
echo '<section class="service-panel"><div class="section-head"><h2>零结果词</h2><span>优先补 provider / 词典</span></div>' . CuiTable::render(['关键词', 'scope', '次数'], $zeroRows) . '</section>';
$scopeRows = [];
foreach ((array) $summary['by_scope'] as $row) { $scopeRows[] = [CuiHtml::e((string) $row['scope']), (int) $row['hits'], CuiHtml::e((string) round((float) $row['avg_results'], 1))]; }
echo '<section class="service-panel"><div class="section-head"><h2>按范围</h2><span>使用分布</span></div>' . CuiTable::render(['scope', '次数', '平均结果'], $scopeRows) . '</section>';

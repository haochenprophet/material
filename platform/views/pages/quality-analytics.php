<?php
declare(strict_types=1);
/** 质量分析：sc_inspection / sc_inventory_lot 只读聚合；空库显示 N/A。 */
$summary = ['total' => 0, 'pass' => 0, 'fail' => 0, 'concession' => 0, 'rate' => null, 'defects' => [], 'lots' => []];
$error = null;
if (Database::configured()) {
    try { $summary = (new QualityPageData(Database::pdo()))->summary(1000); } catch (Throwable $e) { $error = $e->getMessage(); }
}
echo CuiBreadcrumb::render([['label' => '质检', 'href' => '/quality/analytics'], ['label' => '质量分析']]);
echo CuiPageHeader::render([
    'title' => '质量分析',
    'subtitle' => 'IQC 合格率、缺陷码 Top 10、批次状态；只读真实数据，不生成演示质量指标。',
    'actions' => [CuiButton::render(['label' => '质检任务', 'href' => '/qc/1']), CuiButton::render(['label' => '供应商评分', 'href' => '/suppliers'])],
]);
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }
echo '<div class="kpis">';
echo '<div class="kpi"><b>' . (int) $summary['total'] . '</b><span>检验记录</span><em>sc_inspection</em></div>';
echo '<div class="kpi"><b>' . (int) $summary['pass'] . '</b><span>合格</span></div>';
echo '<div class="kpi"><b>' . (int) $summary['fail'] . '</b><span>不合格</span></div>';
echo '<div class="kpi"><b>' . ($summary['rate'] === null ? 'N/A' : number_format((float) $summary['rate'], 1) . '%') . '</b><span>合格率</span><em>样本为 0 时 N/A</em></div>';
echo '<div class="kpi"><b>' . (int) $summary['concession'] . '</b><span>让步接收</span></div>';
echo '</div>';
echo '<div class="service-panel"><div class="section-head"><h2>缺陷码 Top 10</h2><span>' . count($summary['defects']) . ' 类</span></div>';
if ($summary['defects'] === []) {
    echo '<p class="hint">暂无不合格记录；空库时这是 0 基线，不代表质量水平。</p>';
} else {
    $rows = [];
    foreach ($summary['defects'] as $d) { $rows[] = [CuiHtml::e((string) $d['defect_code']), (int) $d['c']]; }
    echo CuiTable::render(['缺陷码', '次数'], $rows);
}
echo '</div>';
echo '<div class="service-panel"><div class="section-head"><h2>批次状态</h2><span>sc_inventory_lot</span></div>';
if ($summary['lots'] === []) {
    echo '<p class="hint">暂无批次数据。</p>';
} else {
    $rows = [];
    foreach ($summary['lots'] as $l) { $rows[] = [CuiHtml::e((string) $l['status']), (int) $l['c']]; }
    echo CuiTable::render(['批次状态', '数量'], $rows);
}
echo '</div>';

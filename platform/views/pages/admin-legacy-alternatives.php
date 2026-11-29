<?php
declare(strict_types=1);
$rows = [];
$error = null;
$totals = ['useful' => 0, 'useless' => 0];
if (Database::configured()) {
    try {
        $rows = (new LegacyAlternativeFeedbackService(Database::pdo()))->top(100);
        foreach ($rows as $row) { $totals['useful'] += (int) $row['useful']; $totals['useless'] += (int) $row['useless']; }
    } catch (Throwable $e) { $error = UserError::message($e, '反馈数据读取失败'); }
}
echo CuiBreadcrumb::render([['label' => '运营后台', 'href' => '/admin/orders'], ['label' => '替代反馈']]);
echo CuiPageHeader::render(['title' => '旧库替代反馈', 'subtitle' => '有用/无用聚合；反馈进入替代推荐排序。', 'actions' => [CuiButton::render(['label' => '旧库料号', 'href' => '/category/resistor/parts'])]]);
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }
echo '<div class="kpis"><div class="kpi"><b>' . count($rows) . '</b><span>反馈组合</span></div><div class="kpi"><b>' . (int) $totals['useful'] . '</b><span>有用</span></div><div class="kpi"><b>' . (int) $totals['useless'] . '</b><span>无用</span></div></div>';
if ($rows === []) { echo '<p class="hint">暂无反馈；客户在替代候选中点“有用/无用”后进入这里。</p>'; }
else {
    $table = [];
    foreach ($rows as $row) { $table[] = [CuiHtml::e((string) $row['source_part']), CuiHtml::e((string) $row['candidate_part']), (int) $row['useful'], (int) $row['useless'], (int) $row['net']]; }
    echo CuiTable::render(['来源料号', '候选料号', '有用', '无用', '净分'], $table);
}

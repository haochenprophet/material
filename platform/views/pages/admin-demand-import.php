<?php
declare(strict_types=1);
$quality = ['batches' => 0, 'rows' => 0, 'groups' => 0, 'created' => 0, 'duplicates' => 0, 'failed' => 0, 'error_rate' => 0.0, 'top_errors' => []];
$stats = ['queued' => 0, 'running' => 0, 'done' => 0, 'failed' => 0, 'cancelled' => 0, 'rows' => 0];
$jobs = [];
if (Database::configured()) {
    try {
        $pdo = Database::pdo();
        $quality = (new DemandImportAnalyticsService($pdo))->summary(0, 30);
        $jobService = new DemandImportJobService($pdo, new DemandCenterService(new PdoDemandCenterRepository($pdo)));
        $stats = $jobService->stats(0);
        $jobs = $jobService->recent(0, 30);
    } catch (Throwable) {}
}
echo CuiBreadcrumb::render([['label' => '运营后台', 'href' => '/admin'], ['label' => '需求导入质量']]);
echo CuiPageHeader::render(['title' => '需求导入质量', 'subtitle' => '全平台近 30 天：批次、行数、成功/重复/失败组、任务水位与高频错误。只读。', 'actions' => [CuiButton::render(['label' => '任务队列', 'icon' => 'list', 'href' => '/demands/import/jobs']), CuiButton::render(['label' => '运营后台', 'icon' => 'back', 'href' => '/admin'])]]);
echo '<div class="kpis">'
    . '<div class="kpi"><b>' . (int) $quality['batches'] . '</b><span>导入批次</span><em>30 天</em></div>'
    . '<div class="kpi"><b>' . number_format((int) $quality['rows']) . '</b><span>导入行数</span><em>30 天</em></div>'
    . '<div class="kpi"><b>' . (int) $quality['created'] . '</b><span>成功组</span><em>created</em></div>'
    . '<div class="kpi"><b>' . (int) $quality['duplicates'] . '</b><span>重复组</span><em>duplicate</em></div>'
    . '<div class="kpi"><b>' . (int) $quality['failed'] . '</b><span>失败组</span><em>failed</em></div>'
    . '<div class="kpi"><b>' . CuiHtml::e((string) $quality['error_rate']) . '%</b><span>组失败率</span><em>error rate</em></div>'
    . '</div>';
echo '<div class="kpis">'
    . '<div class="kpi"><b>' . (int) $stats['queued'] . '</b><span>排队</span><em>queued</em></div>'
    . '<div class="kpi"><b>' . (int) $stats['running'] . '</b><span>处理中</span><em>running</em></div>'
    . '<div class="kpi"><b>' . (int) $stats['done'] . '</b><span>完成</span><em>done</em></div>'
    . '<div class="kpi"><b>' . (int) $stats['failed'] . '</b><span>失败</span><em>failed</em></div>'
    . '<div class="kpi"><b>' . (int) ($stats['cancelled'] ?? 0) . '</b><span>取消</span><em>cancelled</em></div>'
    . '</div>';
$errorRows = [];
foreach ((array) $quality['top_errors'] as $error) { $errorRows[] = [CuiHtml::e((string) ($error['message'] ?? '')), (int) ($error['hits'] ?? 0)]; }
echo '<section class="service-panel"><div class="section-head"><h2>高频错误</h2><span>Top 10</span></div>' . CuiTable::render(['错误', '次数'], $errorRows) . '</section>';
$labels = ['queued' => '排队中', 'running' => '处理中', 'done' => '已完成', 'failed' => '失败', 'cancelled' => '已取消'];
$jobRows = [];
foreach ($jobs as $job) {
    $status = (string) ($job['status'] ?? '');
    $jobRows[] = [(int) ($job['id'] ?? 0), CuiHtml::e((string) ($job['filename'] ?? '')), CuiBadge::render($labels[$status] ?? $status, $status === 'done' ? 'ok' : ($status === 'failed' ? 'danger' : 'warn')), (int) ($job['attempts'] ?? 0), (int) ($job['total_rows'] ?? 0), CuiHtml::e((string) ($job['created_at'] ?? ''))];
}
echo '<section class="service-panel"><div class="section-head"><h2>最近任务</h2><span>' . count($jobRows) . ' 条</span></div>' . CuiTable::render(['#', '文件', '状态', '尝试', '行数', '创建时间'], $jobRows) . '</section>';

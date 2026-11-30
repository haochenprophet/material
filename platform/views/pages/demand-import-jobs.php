<?php
declare(strict_types=1);
$uid = (int) (Auth::id() ?? 0);
$jobs = [];
$stats = ['queued' => 0, 'running' => 0, 'done' => 0, 'failed' => 0, 'rows' => 0];
$quality = ['batches' => 0, 'rows' => 0, 'groups' => 0, 'created' => 0, 'duplicates' => 0, 'failed' => 0, 'error_rate' => 0.0, 'top_errors' => []];
if (Database::configured() && $uid > 0) {
    try {
        $pdo = Database::pdo();
        $jobService = new DemandImportJobService($pdo, new DemandCenterService(new PdoDemandCenterRepository($pdo)));
        $jobs = $jobService->recent($uid, 30);
        $stats = $jobService->stats($uid);
        $quality = (new DemandImportAnalyticsService($pdo))->summary($uid, 30);
    } catch (Throwable) {}
}
echo CuiBreadcrumb::render([['label' => '需求中心', 'href' => '/demands'], ['label' => '导入任务']]);
echo CuiPageHeader::render(['title' => '需求导入任务', 'subtitle' => '后台导入队列：queued / running / done / failed；失败可重试，不删除历史。', 'actions' => [CuiButton::render(['label' => '返回需求中心', 'icon' => 'back', 'href' => '/demands'])] 
]);
echo '<div class="kpis">'
    . '<div class="kpi"><b>' . (int) $stats['queued'] . '</b><span>排队中</span><em>queued</em></div>'
    . '<div class="kpi"><b>' . (int) $stats['running'] . '</b><span>处理中</span><em>running</em></div>'
    . '<div class="kpi"><b>' . (int) $stats['done'] . '</b><span>已完成</span><em>done</em></div>'
    . '<div class="kpi"><b>' . (int) $stats['failed'] . '</b><span>失败</span><em>failed</em></div>'
    . '<div class="kpi"><b>' . (int) ($stats['cancelled'] ?? 0) . '</b><span>已取消</span><em>cancelled</em></div>'
    . '<div class="kpi"><b>' . number_format((int) $stats['rows']) . '</b><span>已导行数</span><em>done rows</em></div>'
    . '</div>';
echo '<div class="kpis">'
    . '<div class="kpi"><b>' . (int) $quality['batches'] . '</b><span>导入批次</span><em>30 天</em></div>'
    . '<div class="kpi"><b>' . number_format((int) $quality['rows']) . '</b><span>导入行数</span><em>30 天</em></div>'
    . '<div class="kpi"><b>' . (int) $quality['created'] . '</b><span>成功组</span><em>created</em></div>'
    . '<div class="kpi"><b>' . (int) $quality['duplicates'] . '</b><span>重复组</span><em>duplicate</em></div>'
    . '<div class="kpi"><b>' . (int) $quality['failed'] . '</b><span>失败组</span><em>failed</em></div>'
    . '<div class="kpi"><b>' . CuiHtml::e((string) $quality['error_rate']) . '%</b><span>组失败率</span><em>error rate</em></div>'
    . '</div>';
$errorRows = [];
foreach ((array) $quality['top_errors'] as $error) { $errorRows[] = [CuiHtml::e((string) ($error['message'] ?? '')), (int) ($error['hits'] ?? 0)]; }
echo '<section class="service-panel"><div class="section-head"><h2>高频错误</h2><span>Top 10 · 30 天</span></div>' . CuiTable::render(['错误', '次数'], $errorRows) . '</section>';
$labels = ['queued' => '排队中', 'running' => '处理中', 'done' => '已完成', 'failed' => '失败', 'cancelled' => '已取消'];
$rows = [];
foreach ($jobs as $job) {
    $id = (int) $job['id'];
    $status = (string) $job['status'];
    $actions = '<a class="link" href="' . Cui::url('/demands?tab=mine&job_id=' . $id . '#import-job') . '">查看</a>';
    if ($status === 'queued' || $status === 'running') {
        $actions .= ' <form method="post" action="' . Cui::url('/demands/import/job/run') . '" class="demand-inline-form">' . Cui::csrfField() . '<input type="hidden" name="job_id" value="' . $id . '">' . CuiButton::render(['label' => '立即处理', 'type' => 'submit']) . '</form>';
    }
    if ($status === 'queued') {
        $actions .= ' <form method="post" action="' . Cui::url('/demands/import/job/cancel') . '" class="demand-inline-form">' . Cui::csrfField() . '<input type="hidden" name="job_id" value="' . $id . '">' . CuiButton::render(['label' => '取消', 'type' => 'submit']) . '</form>';
    }
    if ($status === 'failed') {
        if ((int) ($job['attempts'] ?? 0) >= 3) {
            $actions .= ' <span class="hint">重试次数已达上限</span>';
        } else {
            $actions .= ' <form method="post" action="' . Cui::url('/demands/import/job/retry') . '" class="demand-inline-form">' . Cui::csrfField() . '<input type="hidden" name="job_id" value="' . $id . '">' . CuiButton::render(['label' => '重试', 'type' => 'submit']) . '</form>';
        }
    }
    $rows[] = [$id, CuiHtml::e((string) $job['filename']), CuiBadge::render($labels[$status] ?? $status, $status === 'done' ? 'ok' : ($status === 'failed' ? 'danger' : 'warn')), (int) ($job['attempts'] ?? 0), (int) $job['total_rows'], CuiHtml::e((string) ($job['created_at'] ?? '')), $actions];
}
echo '<section class="service-panel"><div class="section-head"><h2>最近 30 个任务</h2><span>' . count($rows) . ' 条</span></div>' . CuiTable::render(['#', '文件', '状态', '尝试', '行数', '创建时间', '操作'], $rows) . '</section>';

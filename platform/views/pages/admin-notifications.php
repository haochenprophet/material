<?php
declare(strict_types=1);
/** 通知 outbox 运维：队列水位、失败样本、重试入口。只读展示，不直接删除。 */
$stats = ['pending' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
$rows = [];
$error = null;
if (Database::configured()) {
    try {
        $pdo = Database::pdo();
        $queue = new NotificationQueue($pdo);
        $stats = $queue->stats();
        $rows = $pdo->query('SELECT id,channel,template,recipient,status,attempts,last_error,created_at FROM sc_notification_outbox ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { $error = UserError::message($e, '数据读取失败'); }
}
$notice = Cui::flash('notification_notice');
echo CuiBreadcrumb::render([['label' => '运营后台', 'href' => '/admin/orders'], ['label' => '通知队列']]);
echo CuiPageHeader::render(['title' => '通知队列', 'subtitle' => 'outbox 水位、失败原因、重试；只改状态，不删除历史。', 'actions' => [CuiButton::render(['label' => '运营后台', 'href' => '/admin/orders'])]]);
echo CuiSectionSearch::render('notification_queue', '', '搜索收件人 / 主题 / 模板');
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }
if ($notice !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($notice) . '</div>'; }
echo '<form method="post" action="' . Cui::url('/admin/notifications/retry') . '" style="margin-bottom:12px">' . Cui::csrfField() . CuiButton::render(['label' => '重投失败通知', 'type' => 'submit']) . '</form>';
echo '<div class="kpis"><div class="kpi"><b>' . (int) ($stats['pending'] ?? 0) . '</b><span>待发送</span><em>pending</em></div><div class="kpi"><b>' . (int) ($stats['sent'] ?? 0) . '</b><span>已发送</span><em>sent</em></div><div class="kpi"><b>' . (int) ($stats['failed'] ?? 0) . '</b><span>失败</span><em>failed</em></div><div class="kpi"><b>' . (int) ($stats['skipped'] ?? 0) . '</b><span>跳过</span><em>skipped</em></div></div>';
if (Database::configured()) {
    try {
        $channelRows = Database::pdo()->query("SELECT channel,SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) pending,SUM(CASE WHEN status='sent' THEN 1 ELSE 0 END) sent,SUM(CASE WHEN status='failed' THEN 1 ELSE 0 END) failed FROM sc_notification_outbox GROUP BY channel ORDER BY channel")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $failureTop = Database::pdo()->query("SELECT channel,last_error,COUNT(*) c FROM sc_notification_outbox WHERE status='failed' GROUP BY channel,last_error ORDER BY c DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($channelRows !== []) {
            echo '<div class="grid-2"><div class="service-panel"><div class="section-head"><h3>通道健康</h3><span>按渠道</span></div>';
            $rowsCh = []; foreach ($channelRows as $c) { $rowsCh[] = [CuiHtml::e((string) $c['channel']), (int) $c['pending'], (int) $c['sent'], (int) $c['failed']]; }
            echo CuiTable::render(['渠道', '待发', '已发', '失败'], $rowsCh) . '</div>';
            echo '<div class="service-panel"><div class="section-head"><h3>失败 Top</h3><span>按错误聚合</span></div>';
            if ($failureTop === []) { echo '<p class="hint">暂无失败。</p>'; } else { $rowsF = []; foreach ($failureTop as $f) { $rowsF[] = [CuiHtml::e((string) $f['channel']), CuiHtml::e((string) ($f['last_error'] ?? '')), (int) $f['c']]; } echo CuiTable::render(['渠道', '错误', '次数'], $rowsF); }
            echo '</div></div>';
        } else {
            echo '<div class="grid-2"><div class="service-panel"><div class="section-head"><h3>通道健康</h3><span>按渠道</span></div><p class="hint">暂无通知数据。</p></div><div class="service-panel"><div class="section-head"><h3>失败 Top</h3><span>按错误聚合</span></div><p class="hint">暂无失败。</p></div></div>';
        }
    } catch (Throwable) {}
}
echo '<div class="service-panel"><div class="section-head"><h2>最近通知</h2><span>' . count($rows) . ' 条</span></div>';
if ($rows === []) {
    echo '<p class="hint">暂无通知；审核/告警事件会自动入队。</p>';
} else {
    $table = [];
    foreach ($rows as $r) {
        $table[] = ['#' . (int) $r['id'], CuiHtml::e((string) $r['channel']), CuiHtml::e((string) $r['template']), CuiHtml::e((string) ($r['recipient'] ?? '')), CuiBadge::render((string) $r['status'], (string) $r['status'] === 'sent' ? 'ok' : ((string) $r['status'] === 'failed' ? 'danger' : 'warn')), (int) $r['attempts'], CuiHtml::e((string) ($r['last_error'] ?? '')), CuiHtml::e((string) $r['created_at'])];
    }
    echo CuiTable::render(['ID', '渠道', '模板', '接收方', '状态', '尝试', '错误', '创建'], $table);
}
echo '<p class="hint">发送由 CLI worker 消费；页面不绕过队列直接发送。</p></div>';

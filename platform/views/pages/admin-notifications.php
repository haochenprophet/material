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
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }
if ($notice !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($notice) . '</div>'; }
echo '<form method="post" action="' . Cui::url('/admin/notifications/retry') . '" style="margin-bottom:12px">' . Cui::csrfField() . CuiButton::render(['label' => '重投失败通知', 'type' => 'submit']) . '</form>';
echo '<div class="kpis"><div class="kpi"><b>' . (int) ($stats['pending'] ?? 0) . '</b><span>待发送</span><em>pending</em></div><div class="kpi"><b>' . (int) ($stats['sent'] ?? 0) . '</b><span>已发送</span><em>sent</em></div><div class="kpi"><b>' . (int) ($stats['failed'] ?? 0) . '</b><span>失败</span><em>failed</em></div><div class="kpi"><b>' . (int) ($stats['skipped'] ?? 0) . '</b><span>跳过</span><em>skipped</em></div></div>';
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

<?php
declare(strict_types=1);
/** 问题追踪（单个问题）：可编辑 Trace 表格。 */
$uid = Auth::check() ? (int) (Auth::id() ?? 0) : 0;
$role = Auth::role();
$isAdmin = $role === 'admin';
$notice = Cui::flash('issue_notice');
$error = Cui::flash('issue_error');
$repo = Database::configured() ? new PdoIssueRepository(Database::pdo()) : null;
$issueId = (int) ($id ?? 0);
$issue = $repo !== null ? $repo->find($issueId) : null;
if ($issue === null || $repo === null || !$repo->canView($issue, $uid, $role)) {
    CuiPage::notFound('问题不存在或无权访问');
    return;
}
$hasTrace = $repo->hasTrace();
try { $repo->ensureTraceSeed($issueId, $uid); } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
$traceFilter = (string) ($_GET['trace'] ?? 'all');
if (!in_array($traceFilter, ['all', 'open', 'done', 'blocked', 'key'], true)) { $traceFilter = 'all'; }
$traceOrder = (string) ($_GET['trace_order'] ?? 'desc');
if (!in_array($traceOrder, ['asc', 'desc'], true)) { $traceOrder = 'desc'; }
$traces = $repo->filterTraces($repo->traces($issueId, true, $traceOrder), $traceFilter);
$traceSummary = $repo->traceSummary($issueId);
$traceBaseUrl = '/issues/' . $issueId . '/trace';
$closed = (string) $issue['state'] === 'closed';
$canEdit = $isAdmin || (int) $issue['reporter_user_id'] === $uid || (int) $issue['assignee_user_id'] === $uid || Auth::can('issue.create');
$editable = $canEdit && (!$closed || $isAdmin) && $hasTrace;
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '问题中心', 'href' => '/issues'], ['label' => (string) $issue['issue_no'], 'href' => '/issues/' . $issueId], ['label' => '问题追踪']]);
require_once PLATFORM_PATH . '/views/components/issue-tabs.php';
require PLATFORM_PATH . '/views/components/issue-subnav.php';
echo CuiPageHeader::render([
    'title' => '问题追踪 · ' . (string) $issue['issue_no'],
    'subtitle' => (string) $issue['title'] . ' · ' . $issue['status_label'] . ' · 以表格追踪行动项、决策、风险与证据，支持在线编辑。',
    'actions' => [
        CuiButton::render(['label' => '下载', 'icon' => 'file', 'href' => '/issues/' . $issueId . '/trace.csv']),
        CuiButton::render(['label' => '问题详情', 'href' => '/issues/' . $issueId]),
        CuiButton::render(['label' => '追踪与闭环', 'href' => '/issues/' . $issueId . '/track']),
        CuiButton::render(['label' => '所有问题追踪', 'href' => '/issues/trace']),
        CuiButton::render(['label' => '返回问题中心', 'href' => '/issues']),
    ],
]);
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
if (!$hasTrace) {
    echo '<div class="alert alert-warn" role="alert">Trace 表未初始化（090_issue_trace.sql 未应用）：当前只读展示，保存会被拒绝。请按迁移流程备份并应用后刷新。</div>';
}
if ($closed) {
    echo '<div class="alert alert-warn">问题已闭环：Trace 默认只读；管理员可继续编辑，或先在追踪页重新打开问题。</div>';
}
$timelineEvents = array_map([TimelineEvent::class, 'fromIssueTrace'], $traces);
$timelineHtml = CuiTimeline::render($timelineEvents, [
    'label' => '问题追踪时间线',
    'order' => $traceOrder,
    'searchable' => true,
    'empty_text' => '暂无 Trace 记录',
]);
?>
<div class="trace-workspace">
  <div class="trace-workspace-main">
    <?php require PLATFORM_PATH . '/views/components/issue-trace-table.php'; ?>
  </div>
  <aside class="trace-workspace-aside" aria-label="Trace 时间线侧栏">
    <details class="trace-timeline-panel">
      <summary class="trace-timeline-summary">
        <span class="trace-timeline-summary-kicker">按时间回看</span>
        <span class="trace-timeline-summary-title">Trace 时间线</span>
        <span class="trace-timeline-summary-meta"><?= count($timelineEvents) ?> 条 · <?= $traceOrder === 'asc' ? '正序' : '倒序' ?></span>
        <span class="trace-timeline-summary-action" aria-hidden="true">展开</span>
      </summary>
      <div class="trace-timeline-panel-body">
        <div class="trace-timeline-panel-head">
          <b>Trace 时间线</b>
          <span>行动、决策、风险与证据的时间视图</span>
        </div>
        <?= $timelineHtml ?>
      </div>
    </details>
  </aside>
</div>

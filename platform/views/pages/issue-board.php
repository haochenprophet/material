<?php
declare(strict_types=1);
/** 问题看板：按状态列展示，支持类型/角色/优先级/SLA/完整度筛选。 */
$uid = Auth::check() ? (int) (Auth::id() ?? 0) : 0;
$role = Auth::role();
$notice = Cui::flash('issue_notice');
$error = Cui::flash('issue_error');
$filters = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'type' => trim((string) ($_GET['type'] ?? '')),
    'scope' => trim((string) ($_GET['scope'] ?? '')),
    'priority' => trim((string) ($_GET['priority'] ?? '')),
    'assignee' => trim((string) ($_GET['assignee'] ?? '')),
    'sla' => trim((string) ($_GET['sla'] ?? '')),
    'completeness' => trim((string) ($_GET['completeness'] ?? '')),
    'status' => 'open',
];
$board = ['columns' => [], 'groups' => []];
$users = [];
$openTotal = 0;
$breached = 0;
if (Database::configured() && $uid > 0) {
    try {
        $repo = new PdoIssueRepository(Database::pdo());
        $board = $repo->boardForUser($uid, $role, $filters);
        $users = $repo->users();
        foreach ($board['groups'] as $rows) {
            $openTotal += count($rows);
            foreach ($rows as $row) { if ((string) ($row['sla_state'] ?? '') === 'breached') { $breached++; } }
        }
    } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '问题中心', 'href' => '/issues'], ['label' => '问题看板']]);
require_once PLATFORM_PATH . '/views/components/issue-tabs.php';
echo CuiPageHeader::render([
    'title' => '问题看板',
    'subtitle' => '按状态列追踪问题流转：待分诊 → 待处理 → 处理中 → 等待中 → 待验证 → 闭环。卡片可直接打开追踪页。',
    'actions' => [
        CuiButton::render(['label' => '提报问题', 'href' => '/issues/new', 'variant' => 'primary']),
        CuiButton::render(['label' => '问题列表', 'href' => '/issues']),
        CuiButton::render(['label' => '导出 CSV', 'href' => '/issues/export?status=open']),
    ],
]);
echo CuiSectionSearch::render('issues', '', '搜索问题编号 / 标题 / 5W2H / 备注');
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
if ($uid < 1) {
    echo '<section class="service-panel"><p class="hint">请先登录后使用问题看板。<a href="' . Cui::url('/login?next=/issues/board') . '">去登录</a></p></section>';
    return;
}
?>
<section class="service-panel issue-board-filter-panel">
  <div class="section-head"><h2>筛选</h2><span>看板只展示未关闭问题</span></div>
  <form method="get" action="<?= Cui::url('/issues/board') ?>" class="cat-filter">
    <div class="filter-group"><span>搜索</span><input class="input" name="q" value="<?= CuiHtml::e($filters['q']) ?>" placeholder="问题号/标题/描述"></div>
    <div class="filter-group"><span>类型</span><select class="input" name="type"><option value="">全部</option><?php foreach (PdoIssueRepository::TYPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['type'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></div>
    <div class="filter-group"><span>角色</span><select class="input" name="scope"><option value="">全部</option><?php foreach (PdoIssueRepository::SCOPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['scope'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></div>
    <div class="filter-group"><span>优先级</span><select class="input" name="priority"><option value="">全部</option><?php foreach (PdoIssueRepository::PRIORITIES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['priority'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></div>
    <div class="filter-group"><span>处理人</span><select class="input" name="assignee"><option value="">全部</option><option value="0"<?= $filters['assignee'] === '0' ? ' selected' : '' ?>>未分派</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"<?= $filters['assignee'] === (string) $u['id'] ? ' selected' : '' ?>><?= CuiHtml::e((string) $u['display_name']) ?></option><?php endforeach; ?></select></div>
    <div class="filter-group"><span>SLA</span><select class="input" name="sla"><option value="">全部</option><option value="breached"<?= $filters['sla'] === 'breached' ? ' selected' : '' ?>>已超时</option><option value="at_risk"<?= $filters['sla'] === 'at_risk' ? ' selected' : '' ?>>2 小时内到期</option></select></div>
    <div class="filter-group"><span>5W2H</span><select class="input" name="completeness"><option value="">全部</option><option value="missing"<?= $filters['completeness'] === 'missing' ? ' selected' : '' ?>>未填写</option><option value="incomplete"<?= $filters['completeness'] === 'incomplete' ? ' selected' : '' ?>>不完整</option><option value="complete"<?= $filters['completeness'] === 'complete' ? ' selected' : '' ?>>完整</option></select></div>
    <div class="filter-actions"><?= CuiButton::render(['label' => '筛选', 'variant' => 'primary', 'type' => 'submit']) ?><a class="btn" href="<?= Cui::url('/issues/board') ?>">重置</a></div>
  </form>
</section>

<div class="kpis issue-kpis issue-board-kpis">
  <div class="kpi"><b><?= $openTotal ?></b><span>看板内问题</span><em>open</em></div>
  <div class="kpi"><b><?= $breached ?></b><span>SLA 超时</span><em>breached</em></div>
  <div class="kpi"><b><?= count($board['columns']) ?></b><span>流程阶段</span><em>status</em></div>
</div>

<?php if ($openTotal === 0): ?>
  <section class="service-panel"><div class="issue-empty"><div class="issue-empty-icon" aria-hidden="true">🗂️</div><h3>看板暂时没有卡片</h3><p>调整筛选条件，或提报一个新问题。新问题会先进入「待分诊」列。</p><a class="btn btn-primary" href="<?= Cui::url('/issues/new') ?>">提报问题</a></div></section>
<?php else: ?>
<section class="service-panel">
  <div class="section-head"><h2>问题看板</h2><span>点击卡片进入追踪与闭环</span></div>
  <div class="issue-board">
    <?php foreach ($board['columns'] as $code => $label): $rows = $board['groups'][$code] ?? []; $isVerifying = $code === 'verifying'; ?>
      <div class="issue-board-col<?= $isVerifying ? ' is-verifying' : '' ?>">
        <h3><?= CuiHtml::e($label) ?><span><?= count($rows) ?></span></h3>
        <div class="issue-board-cards">
          <?php if ($rows === []): ?><p class="issue-board-empty">暂无</p><?php endif; ?>
          <?php foreach ($rows as $issue): ?>
            <a class="issue-board-card issue-priority-<?= CuiHtml::e((string) $issue['priority']) ?>" href="<?= Cui::url('/issues/' . (int) $issue['id'] . '/track') ?>">
              <small><?= CuiHtml::e((string) $issue['issue_no']) ?> · <?= CuiHtml::e((string) $issue['type_label']) ?></small>
              <b><?= CuiHtml::e((string) $issue['title']) ?></b>
              <span><?= CuiHtml::e((string) $issue['priority_label']) ?> · <?= CuiHtml::e((string) $issue['severity_label']) ?><?php if (($issue['w5h2_completeness'] ?? null) !== null): ?> · 5W2H <?= (int) $issue['w5h2_completeness'] ?>%<?php endif; ?><?php if (($issue['trace_total'] ?? 0) > 0): ?> · Trace <?= (int) $issue['trace_done'] ?>/<?= (int) $issue['trace_total'] ?><?php endif; ?></span>
              <?php if ((string) $issue['sla_state'] === 'breached'): ?><em>SLA 超时</em><?php elseif ((string) $issue['sla_state'] === 'at_risk'): ?><em class="is-risk">即将超时</em><?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

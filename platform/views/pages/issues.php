<?php
declare(strict_types=1);
/** Unified issue center: role-scoped list, intake, SLA, triage queue. */
$uid = Auth::check() ? (int) (Auth::id() ?? 0) : 0;
$role = Auth::role();
$notice = Cui::flash('issue_notice');
$error = Cui::flash('issue_error');
$filters = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'status' => trim((string) ($_GET['status'] ?? 'open')),
    'priority' => trim((string) ($_GET['priority'] ?? '')),
    'scope' => trim((string) ($_GET['scope'] ?? '')),
    'type' => trim((string) ($_GET['type'] ?? '')),
    'overdue' => (string) ($_GET['overdue'] ?? ''),
    'completeness' => trim((string) ($_GET['completeness'] ?? '')),
];
$sourceNames = ['web' => '站内', 'support' => '客户服务', 'comment' => '评论', 'message' => '消息', 'order' => '订单异常', 'qc' => '质检', 'bom' => 'BOM/项目', 'api' => 'API'];
$view = (string) ($_GET['view'] ?? 'list') === 'board' ? 'board' : 'list';
$issues = [];
$summary = ['total' => 0, 'open' => 0, 'triage' => 0, 'overdue' => 0, 'closed' => 0];
$todos = [];
if (Database::configured() && $uid > 0) {
    try {
        $repo = new PdoIssueRepository(Database::pdo());
        $issues = $repo->listForUser($uid, $role, $filters);
        $summary = $repo->summary($uid, $role);
        $todos = $repo->todos($uid);
    } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '问题中心']]);
require_once PLATFORM_PATH . '/views/components/issue-tabs.php';
echo CuiPageHeader::render([
    'title' => '问题中心',
    'subtitle' => '买家、卖家、商家、企业与平台问题统一进单、分诊、分派、SLA 跟踪和闭环；所有变更留痕。',
    'actions' => [
        CuiButton::render(['label' => '提报问题', 'href' => '/issues/new', 'variant' => 'primary']),
        CuiButton::render(['label' => '问题看板', 'href' => '/issues/board']),
        CuiButton::render(['label' => '问题报告', 'href' => '/issues/report']),
        CuiButton::render(['label' => '导出 CSV', 'href' => '/issues/export']),
        CuiButton::render(['label' => '客户服务', 'href' => '/support']),
    ],
]);
echo CuiSectionSearch::render('issues', '', '搜索问题编号 / 标题 / 描述');
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
if ($uid < 1) {
    echo '<section class="service-panel"><p class="hint">请先登录后使用问题中心。<a href="' . Cui::url('/login?next=/issues') . '">去登录</a></p></section>';
    return;
}

$kpiActive = [
    'open' => $filters['status'] === 'open' && $filters['overdue'] !== '1' && $filters['completeness'] === '',
    'triage' => $filters['status'] === 'triage',
    'overdue' => $filters['overdue'] === '1',
    'closed' => $filters['status'] === 'closed',
    'all' => $filters['status'] === '' && $filters['overdue'] !== '1' && $filters['completeness'] === '',
];
echo '<div class="kpis issue-kpis" id="issueKpis">';
echo '<a class="kpi' . ($kpiActive['open'] ? ' is-active' : '') . '" href="' . Cui::url('/issues?status=open') . '"' . ($kpiActive['open'] ? ' aria-current="page"' : '') . '><b>' . (int) $summary['open'] . '</b><span>待处理</span><em>open</em></a>';
echo '<a class="kpi' . ($kpiActive['triage'] ? ' is-active' : '') . '" href="' . Cui::url('/issues?status=triage') . '"' . ($kpiActive['triage'] ? ' aria-current="page"' : '') . '><b>' . (int) $summary['triage'] . '</b><span>待分诊</span><em>triage</em></a>';
echo '<a class="kpi' . ($kpiActive['overdue'] ? ' is-active' : '') . '" href="' . Cui::url('/issues?overdue=1') . '"' . ($kpiActive['overdue'] ? ' aria-current="page"' : '') . '><b>' . (int) $summary['overdue'] . '</b><span>SLA 超时</span><em>overdue</em></a>';
echo '<a class="kpi' . ($kpiActive['closed'] ? ' is-active' : '') . '" href="' . Cui::url('/issues?status=closed') . '"' . ($kpiActive['closed'] ? ' aria-current="page"' : '') . '><b>' . (int) $summary['closed'] . '</b><span>已闭环</span><em>closed</em></a>';
echo '<a class="kpi' . ($kpiActive['all'] ? ' is-active' : '') . '" href="' . Cui::url('/issues?status=') . '"' . ($kpiActive['all'] ? ' aria-current="page"' : '') . '><b>' . (int) $summary['total'] . '</b><span>问题总数</span><em>all</em></a>';
echo '</div>';
$quickChips = [
    ['label' => '未关闭', 'href' => '/issues', 'active' => $filters['status'] === 'open' && $filters['overdue'] !== '1' && $filters['completeness'] === ''],
    ['label' => '待分诊', 'href' => '/issues?status=triage', 'active' => $filters['status'] === 'triage'],
    ['label' => '处理中', 'href' => '/issues?status=in_progress', 'active' => $filters['status'] === 'in_progress'],
    ['label' => '待验证', 'href' => '/issues?status=verifying', 'active' => $filters['status'] === 'verifying'],
    ['label' => 'SLA 超时', 'href' => '/issues?overdue=1', 'active' => $filters['overdue'] === '1'],
    ['label' => '5W2H 待补齐', 'href' => '/issues?completeness=incomplete', 'active' => $filters['completeness'] !== ''],
];
echo '<nav class="issue-quick-filters" aria-label="问题快捷筛选">';
foreach ($quickChips as $chip) {
    echo '<a class="chip' . ($chip['active'] ? ' active' : '') . '" href="' . Cui::url($chip['href']) . '"' . ($chip['active'] ? ' aria-current="page"' : '') . '>' . CuiHtml::e($chip['label']) . '</a>';
}
echo '</nav>';
$savedViews = isset($repo) ? $repo->savedViews($uid) : [];
?>
<style>
.issue-filter-trigger{display:inline-flex;align-items:center;gap:5px;border:1px solid #cfe5ff;background:#f0f7ff;color:#0066cc;cursor:pointer}
.issue-filter-trigger .ic{width:13px;height:13px}
.issue-filter-trigger:hover{background:#e8f2ff;border-color:#93c5fd}
.issue-filter-dialog{position:fixed;inset:0;margin:auto;width:min(940px,calc(100vw - 24px));max-height:88vh;padding:0;border:1px solid #dbe3ee;border-radius:20px;background:#fff;color:#0f172a;box-shadow:0 30px 90px rgba(15,23,42,.35);overflow:hidden}
.issue-filter-dialog:not([open]){display:none}
.issue-filter-dialog[open]{display:flex;flex-direction:column}
.issue-filter-dialog::backdrop{background:rgba(15,23,42,.42);backdrop-filter:blur(3px)}
.issue-filter-dialog-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:18px 20px 14px;border-bottom:1px solid #e5e5ea;background:linear-gradient(120deg,#fff,#f8fbff)}
.issue-filter-dialog-head h2{margin:2px 0 3px;font-size:20px;letter-spacing:-.3px}
.issue-filter-dialog-head p{margin:0;color:#6e6e73;font-size:11.5px}
.issue-filter-kicker{font-size:9.5px;font-weight:900;letter-spacing:.1em;text-transform:uppercase;color:#0066cc}
.issue-filter-close{display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;width:34px;height:34px;padding:0;border:1px solid #dbe3ee;border-radius:50%;background:#fff;color:#475569;cursor:pointer}
.issue-filter-close:hover{background:#f1f5f9;color:#0f172a}
.issue-filter-close .ic{width:16px;height:16px}
.issue-filter-dialog-body{flex:1 1 auto;min-height:0;overflow-y:auto;background:#fbfdff}
.issue-filter-dialog .service-panel{border:0;border-radius:0;box-shadow:none;margin:0;padding:17px 20px;background:transparent}
.issue-filter-dialog .issue-saved-views{border-bottom:1px solid #e5e5ea}
.issue-filter-dialog .section-head h2{font-size:15px}
.issue-filter-dialog-foot{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:12px 20px;border-top:1px solid #e5e5ea;background:#fff;flex-wrap:wrap}
.issue-filter-dialog-foot span{color:#6e6e73;font-size:11px}
.issue-filter-dialog-foot .btn{min-width:88px}
body.issue-filter-open{overflow:hidden}
@media(max-width:640px){.issue-filter-dialog{width:calc(100vw - 12px);max-height:92vh;border-radius:16px}.issue-filter-dialog-head,.issue-filter-dialog .service-panel,.issue-filter-dialog-foot{padding-left:14px;padding-right:14px}.issue-filter-dialog .filter-group{min-width:0}.issue-filter-dialog .issue-saved-view-form{display:grid;grid-template-columns:1fr 1fr}.issue-filter-dialog .issue-saved-view-form .filter-group{min-width:0}.issue-filter-dialog .cat-filter{display:grid;grid-template-columns:1fr 1fr;gap:8px}.issue-filter-dialog .cat-filter .filter-group{min-width:0}.issue-filter-dialog .cat-filter .filter-actions{grid-column:1/-1}.issue-filter-dialog .cat-filter .filter-actions .btn{flex:1}}
</style>
<dialog class="issue-filter-dialog" id="issueFilterDialog" aria-labelledby="issueFilterTitle">
  <div class="issue-filter-dialog-head">
    <div><span class="issue-filter-kicker">问题中心</span><h2 id="issueFilterTitle">问题筛选</h2><p>保存视图与组合条件；执行筛选或保存视图后自动关闭。</p></div>
    <button type="button" class="issue-filter-close" data-issue-filter-close aria-label="关闭问题筛选"><?= Cui::icon('close') ?></button>
  </div>
  <div class="issue-filter-dialog-body">
    <section class="service-panel issue-saved-views">
      <div class="section-head"><h2>我的筛选视图</h2><span>保存当前条件，下次一键回到同一视图</span></div>
      <?php if ($savedViews !== []): ?>
        <div class="issue-saved-view-list">
          <?php foreach ($savedViews as $saved): $savedQuery = http_build_query(array_filter($saved['filters'] ?? [], static fn ($v): bool => trim((string) $v) !== '')); ?>
            <a class="chip" href="<?= Cui::url('/issues' . ($savedQuery !== '' ? '?' . $savedQuery : '')) ?>"><?= CuiHtml::e((string) $saved['name']) ?></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <form method="post" action="<?= Cui::url('/issues') ?>" class="issue-saved-view-form" data-issue-filter-submit>
        <?= Cui::csrfField() ?><input type="hidden" name="action" value="save_view">
        <input type="hidden" name="filters_json" value="<?= CuiHtml::e((string) json_encode($filters, JSON_UNESCAPED_UNICODE)) ?>">
        <div class="filter-group"><span>视图名称</span><input class="input" name="name" maxlength="80" required placeholder="如：我的高优超时问题"></div>
        <div class="filter-group"><span>可见性</span><select class="input" name="visibility"><option value="private">仅自己</option><option value="shared">团队可见</option></select></div>
        <button class="btn btn-sm" type="submit">保存当前视图</button>
      </form>
    </section>
    <section class="service-panel issue-filter-panel">
      <div class="section-head"><h2>筛选</h2><span>列表支持角色范围过滤</span></div>
      <form method="get" action="<?= Cui::url('/issues') ?>" class="cat-filter" data-issue-filter-submit>
        <div class="filter-group"><span>搜索</span><input class="input" name="q" value="<?= CuiHtml::e($filters['q']) ?>" placeholder="问题号/标题/描述"></div>
        <div class="filter-group"><span>状态</span><select class="input" name="status"><option value="open"<?= $filters['status'] === 'open' ? ' selected' : '' ?>>未关闭</option><option value="triage"<?= $filters['status'] === 'triage' ? ' selected' : '' ?>>待分诊</option><option value="in_progress"<?= $filters['status'] === 'in_progress' ? ' selected' : '' ?>>处理中</option><option value="closed"<?= $filters['status'] === 'closed' ? ' selected' : '' ?>>已关闭</option><option value=""<?= $filters['status'] === '' ? ' selected' : '' ?>>全部</option></select></div>
        <div class="filter-group"><span>优先级</span><select class="input" name="priority"><option value="">全部</option><?php foreach (PdoIssueRepository::PRIORITIES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['priority'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></div>
        <div class="filter-group"><span>角色</span><select class="input" name="scope"><option value="">全部</option><?php foreach (PdoIssueRepository::SCOPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['scope'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></div>
        <div class="filter-group"><span>类型</span><select class="input" name="type"><option value="">全部</option><?php foreach (PdoIssueRepository::TYPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['type'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></div>
        <label class="check-line"><input type="checkbox" name="overdue" value="1"<?= $filters['overdue'] === '1' ? ' checked' : '' ?>> 只看 SLA 超时</label>
        <div class="filter-actions"><?= CuiButton::render(['label' => '筛选', 'variant' => 'primary', 'type' => 'submit']) ?><a class="btn" href="<?= Cui::url('/issues') ?>">重置</a></div>
      </form>
    </section>
  </div>
  <div class="issue-filter-dialog-foot">
    <span>筛选或保存后自动关闭，可按 Esc 或点击遮罩关闭。</span>
    <button type="button" class="btn" data-issue-filter-close>取消</button>
  </div>
</dialog>
<script nonce="<?= CuiHtml::e(Cui::cspNonce()) ?>">
(function () {
  var dialog = document.getElementById('issueFilterDialog');
  if (!dialog) { return; }
  var trigger = document.querySelector('[data-issue-filter-open]');
  function openDialog() {
    if (typeof dialog.showModal === 'function') { dialog.showModal(); }
    else { dialog.setAttribute('open', 'open'); }
    document.body.classList.add('issue-filter-open');
    var q = dialog.querySelector('input[name="q"]');
    if (q) { setTimeout(function () { q.focus(); }, 60); }
  }
  function focusContent() {
    var target = document.querySelector('.issue-board-section:not(.issue-hidden), .issue-list-section:not(.issue-hidden)');
    if (target) {
      target.setAttribute('tabindex', '-1');
      target.focus({ preventScroll: true });
      target.scrollIntoView({ block: 'start', behavior: 'smooth' });
      return;
    }
    if (trigger) { trigger.focus(); }
  }
  function closeDialog() {
    if (typeof dialog.close === 'function' && dialog.open) { dialog.close(); }
    else { dialog.removeAttribute('open'); }
    document.body.classList.remove('issue-filter-open');
    focusContent();
  }
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-issue-filter-open]')) { e.preventDefault(); openDialog(); return; }
    if (e.target.closest('[data-issue-filter-close]')) { e.preventDefault(); closeDialog(); }
  });
  dialog.addEventListener('click', function (e) { if (e.target === dialog) { closeDialog(); } });
  dialog.addEventListener('close', function () { document.body.classList.remove('issue-filter-open'); focusContent(); });
  dialog.querySelectorAll('form[data-issue-filter-submit]').forEach(function (form) {
    form.addEventListener('submit', function () { closeDialog(); });
  });
})();
</script>

  <div class="issue-view-toggle"><a class="btn btn-sm" href="<?= Cui::url('/issues?view=list') ?>">列表</a><a class="btn btn-sm" href="<?= Cui::url('/issues?view=board') ?>">看板</a></div>
<section class="service-panel issue-list-section<?= $view === 'board' ? ' issue-hidden' : '' ?>">
  <div class="section-head"><h2><?= (int) count($issues) ?> 个问题</h2><span>按状态、优先级、SLA 排序</span></div>
  <?php if ($issues === []): ?>
    <div class="issue-empty"><div class="issue-empty-icon" aria-hidden="true">🧭</div><h3>还没有匹配的问题</h3><p>调整筛选条件，或前往「提报问题」页提交一个新问题。买家、卖家、商家、企业都使用同一套问题主干。</p><a class="btn btn-primary" href="<?= Cui::url('/issues/new') ?>">提报问题</a></div>
  <?php else: ?>
    <form method="post" action="<?= Cui::url('/issues') ?>" class="issue-bulk-form">
      <?= Cui::csrfField() ?><input type="hidden" name="action" value="bulk_update">
      <div class="issue-bulk-bar">
        <b>批量处理</b>
        <select class="input" name="status_code"><option value="">选择状态</option><option value="todo">待处理</option><option value="in_progress">处理中</option><option value="waiting">等待中</option><option value="verifying">待验证</option><option value="done">已完成</option></select>
        <input class="input" name="note" placeholder="批量操作备注（可选）" maxlength="200">
        <button class="btn btn-sm btn-primary" type="submit">应用到选中问题</button>
        <span class="hint">仅管理员；勾选左侧问题后操作</span>
      </div>
    <div class="issue-list">
      <?php foreach ($issues as $issue): ?>
        <article class="issue-row issue-priority-<?= CuiHtml::e((string) $issue['priority']) ?>">
          <label class="issue-bulk-check"><input type="checkbox" name="bulk_ids[]" value="<?= (int) $issue['id'] ?>" aria-label="<?= te('issue.select', ['no' => (string) $issue['issue_no']]) ?>"></label>
          <div class="issue-row-main">
            <div class="issue-row-head">
              <a class="issue-no" href="<?= Cui::url('/issues/' . (int) $issue['id']) ?>"><?= CuiHtml::e((string) $issue['issue_no']) ?></a>
              <?= CuiBadge::render((string) $issue['status_label'], $issue['state'] === 'closed' ? 'ok' : ((string) $issue['status_code'] === 'triage' ? 'warn' : 'blue')) ?>
              <?= CuiBadge::render((string) $issue['priority_label'], $issue['priority'] === 'urgent' || $issue['priority'] === 'high' ? 'danger' : 'warn') ?>
              <?= CuiBadge::render((string) $issue['severity_label'], $issue['severity'] === 'S1' ? 'danger' : 'warn') ?>
              <?php if ($issue['sla_state'] === 'breached'): ?><span class="issue-sla is-breached">SLA 超时</span><?php elseif ($issue['sla_state'] === 'at_risk'): ?><span class="issue-sla is-risk">即将超时</span><?php endif; ?>
            </div>
            <a class="issue-title" href="<?= Cui::url('/issues/' . (int) $issue['id']) ?>"><?= CuiHtml::e((string) $issue['title']) ?></a>
            <div class="issue-meta">
              <span><?= CuiHtml::e((string) $issue['type_label']) ?></span>
              <span><?= CuiHtml::e((string) $issue['scope_label']) ?></span>
              <span>来源 <?= CuiHtml::e($sourceNames[(string) $issue['source_channel']] ?? (string) $issue['source_channel']) ?></span>
              <span>更新 <?= CuiHtml::e((string) $issue['updated_at']) ?></span>
              <?php if (($issue['w5h2_completeness'] ?? null) !== null): ?><span class="issue-w5h2-chip">5W2H <?= (int) $issue['w5h2_completeness'] ?>%</span><span class="issue-mini-bar" role="img" aria-label="<?= te('issue.w5h2_completeness', ['p' => (int) $issue['w5h2_completeness']]) ?>"><i style="width:<?= max(0, min(100, (int) $issue['w5h2_completeness'])) ?>%"></i></span><?php endif; ?>
              <?php if (($issue['trace_total'] ?? 0) > 0): ?><span class="issue-trace-chip">Trace <?= (int) $issue['trace_done'] ?>/<?= (int) $issue['trace_total'] ?><?= (int) $issue['trace_blocked'] > 0 ? ' · 阻塞 ' . (int) $issue['trace_blocked'] : '' ?></span><?php endif; ?>
              <?php if ($issue['assignee_user_id']): ?><span>处理人 #<?= (int) $issue['assignee_user_id'] ?></span><?php else: ?><span class="issue-unassigned">未分派</span><?php endif; ?>
            </div>
            <?php if (($issue['labels'] ?? []) !== []): ?><div class="issue-labels"><?php foreach ($issue['labels'] as $label): ?><span><?= CuiHtml::e((string) $label) ?></span><?php endforeach; ?></div><?php endif; ?>
          </div>
          <div class="issue-row-side">
            <span class="issue-sla-label">SLA</span><b class="<?= $issue['sla_state'] === 'breached' ? 'is-breached' : '' ?>"><?= CuiHtml::e((string) ($issue['sla_due_at'] ?? '—')) ?></b>
            <a class="btn btn-sm" href="<?= Cui::url('/issues/' . (int) $issue['id'] . '/track') ?>">追踪</a>
            <a class="btn btn-sm" href="<?= Cui::url('/issues/' . (int) $issue['id']) ?>">处理</a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    </form>
  <?php endif; ?>
</section>

<?php if ($view === 'board'): ?>
<?php
$boardColumns = ['triage' => '待分诊', 'todo' => '待处理', 'in_progress' => '处理中', 'waiting' => '等待中', 'verifying' => '待验证', 'done' => '已解决'];
$boardGroups = array_fill_keys(array_keys($boardColumns), []);
foreach ($issues as $issue) {
    $code = (string) $issue['status_code'];
    if (isset($boardGroups[$code])) { $boardGroups[$code][] = $issue; }
}
?>
<section class="service-panel issue-board-section">
  <div class="section-head"><h2>问题看板</h2><span>按状态列 · 点击卡片进入详情</span></div>
  <div class="issue-board">
    <?php foreach ($boardColumns as $code => $label): ?>
      <div class="issue-board-col">
        <h3><?= CuiHtml::e($label) ?><span><?= count($boardGroups[$code]) ?></span></h3>
        <div class="issue-board-cards">
          <?php if ($boardGroups[$code] === []): ?><p class="issue-board-empty">暂无</p><?php endif; ?>
          <?php foreach ($boardGroups[$code] as $issue): ?>
            <a class="issue-board-card issue-priority-<?= CuiHtml::e((string) $issue['priority']) ?>" href="<?= Cui::url('/issues/' . (int) $issue['id']) ?>">
              <small><?= CuiHtml::e((string) $issue['issue_no']) ?></small>
              <b><?= CuiHtml::e((string) $issue['title']) ?></b>
              <span><?= CuiHtml::e((string) $issue['priority_label']) ?> · <?= CuiHtml::e((string) $issue['severity_label']) ?></span>
              <?php if ($issue['sla_state'] === 'breached'): ?><em>SLA 超时</em><?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<?php if ($todos !== []): ?>
<section class="service-panel">
  <div class="section-head"><h2>我的待办</h2><span><?= count($todos) ?> 条</span></div>
  <div class="issue-todos">
    <?php foreach ($todos as $todo): ?>
      <form method="post" action="<?= Cui::url('/issues') ?>" class="issue-todo">
        <?= Cui::csrfField() ?><input type="hidden" name="action" value="todo_done"><input type="hidden" name="todo_id" value="<?= (int) $todo['id'] ?>">
        <button class="btn btn-sm" type="submit">完成</button>
        <a href="<?= Cui::url('/issues/' . (int) ($todo['issue_id'] ?? 0)) ?>"><?= CuiHtml::e((string) ($todo['issue_no'] ?? '问题 #' . (int) ($todo['issue_id'] ?? 0))) ?></a>
        <span><?= CuiHtml::e((string) ($todo['title'] ?? '')) ?></span>
      </form>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<script nonce="<?= CuiHtml::e(Cui::cspNonce()) ?>" id="issueKpiDynamic">
(function () {
  function bindKpis() {
    var cards = document.querySelectorAll('#issueKpis a.kpi');
    cards.forEach(function (card) {
      if (card.dataset.kpiBound === '1') { return; }
      card.dataset.kpiBound = '1';
      card.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return; }
        var url = card.getAttribute('href');
        if (!url) { return; }
        event.preventDefault();
        cards.forEach(function (item) {
          item.classList.add('is-loading');
          item.setAttribute('aria-busy', 'true');
        });
        fetch(url, { headers: { 'X-Requested-With': 'fetch' } })
          .then(function (response) {
            if (!response.ok) { throw new Error('http'); }
            return response.text();
          })
          .then(function (html) {
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var fresh = doc.querySelector('.app-main');
            var main = document.querySelector('.app-main');
            if (!fresh || !main) { throw new Error('dom'); }
            main.innerHTML = fresh.innerHTML;
            window.history.pushState({}, '', url);
            bindKpis();
            window.scrollTo({ top: 0, behavior: 'smooth' });
          })
          .catch(function () { window.location.href = url; });
      });
    });
  }
  document.addEventListener('DOMContentLoaded', bindKpis);
  bindKpis();
  window.addEventListener('popstate', function () { window.location.reload(); });
})();
</script>

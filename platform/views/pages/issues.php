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
$prefillTitle = trim((string) ($_GET['title'] ?? ''));
$prefillDescription = trim((string) ($_GET['description'] ?? ''));
$prefillSource = trim((string) ($_GET['source_channel'] ?? 'web'));
$prefillRefType = trim((string) ($_GET['source_ref_type'] ?? 'manual'));
$prefillRefId = trim((string) ($_GET['source_ref_id'] ?? ''));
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
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
if ($uid < 1) {
    echo '<section class="service-panel"><p class="hint">请先登录后使用问题中心。<a href="' . Cui::url('/login?next=/issues') . '">去登录</a></p></section>';
    return;
}

echo '<div class="kpis issue-kpis">';
echo '<a class="kpi" href="' . Cui::url('/issues?status=open') . '"><b>' . (int) $summary['open'] . '</b><span>待处理</span><em>open</em></a>';
echo '<a class="kpi" href="' . Cui::url('/issues?status=triage') . '"><b>' . (int) $summary['triage'] . '</b><span>待分诊</span><em>triage</em></a>';
echo '<a class="kpi" href="' . Cui::url('/issues?overdue=1') . '"><b>' . (int) $summary['overdue'] . '</b><span>SLA 超时</span><em>overdue</em></a>';
echo '<a class="kpi" href="' . Cui::url('/issues?status=closed') . '"><b>' . (int) $summary['closed'] . '</b><span>已闭环</span><em>closed</em></a>';
echo '<a class="kpi" href="' . Cui::url('/issues?status=') . '"><b>' . (int) $summary['total'] . '</b><span>问题总数</span><em>all</em></a>';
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
?>
<section class="service-panel issue-intake" id="new-issue">
  <div class="section-head"><h2>提交问题</h2><span>统一入口 · 自动生成问题号 · SLA 从提交开始</span></div>
  <form method="post" action="<?= Cui::url('/issues') ?>" class="issue-create-form">
    <?= Cui::csrfField() ?>
    <input type="hidden" name="action" value="create">
    <input type="hidden" name="client_token" value="<?= bin2hex(random_bytes(16)) ?>">
    <div class="form2">
      <label class="field"><span>问题类型</span><select class="input" name="issue_type"><?php foreach (PdoIssueRepository::TYPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
      <label class="field"><span>来源角色</span><select class="input" name="scope_type"><?php foreach (PdoIssueRepository::SCOPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $role === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
      <label class="field field-wide"><span>标题</span><input class="input" name="title" required maxlength="200" value="<?= CuiHtml::e($prefillTitle) ?>" placeholder="一句话描述问题，例如：订单 SO-20261124-0081 交付延迟"></label>
<label class="field field-wide"><span>详细描述</span><textarea class="input" name="description" rows="4" required placeholder="发生了什么、影响范围、期望处理方式；可附订单号/批次号/物料号。"><?= CuiHtml::e($prefillDescription) ?></textarea></label>
      <label class="field"><span>优先级</span><select class="input" name="priority"><option value="normal">普通</option><option value="high">高</option><option value="urgent">紧急</option><option value="low">低</option></select></label>
      <label class="field"><span>严重度</span><select class="input" name="severity"><option value="S3">S3 一般</option><option value="S2">S2 严重</option><option value="S1">S1 致命</option><option value="S4">S4 轻微</option></select></label>
      <label class="field"><span>来源渠道</span><select class="input" name="source_channel"><option value="web"<?= $prefillSource === "web" ? " selected" : "" ?>>站内提交</option><option value="support"<?= $prefillSource === "support" ? " selected" : "" ?>>客户服务</option><option value="comment"<?= $prefillSource === "comment" ? " selected" : "" ?>>评论</option><option value="message"<?= $prefillSource === "message" ? " selected" : "" ?>>消息</option><option value="order"<?= $prefillSource === "order" ? " selected" : "" ?>>订单异常</option><option value="qc"<?= $prefillSource === "qc" ? " selected" : "" ?>>质检</option><option value="bom"<?= $prefillSource === "bom" ? " selected" : "" ?>>BOM/项目</option><option value="api"<?= $prefillSource === "api" ? " selected" : "" ?>>API/系统</option></select></label>
      <label class="field"><span>关联对象编号</span><input class="input" name="source_ref_id" value="<?= CuiHtml::e($prefillRefId) ?>" placeholder="订单号 / 工单号 / 评论 ID（可选）"></label>
      <input type="hidden" name="source_ref_type" value="<?= CuiHtml::e($prefillRefType) ?>">
      <label class="field field-wide"><span>标签</span><input class="input" name="labels" placeholder="多个标签用逗号分隔，如：交付,批次,供应商"></label>
    </div>
    <div class="filter-actions"><?= CuiButton::render(['label' => '提交问题', 'variant' => 'primary', 'type' => 'submit']) ?></div>
  </form>
</section>

<section class="service-panel issue-filter-panel">
  <div class="section-head"><h2>筛选</h2><span>列表支持角色范围过滤</span></div>
  <form method="get" action="<?= Cui::url('/issues') ?>" class="cat-filter">
    <div class="filter-group"><span>搜索</span><input class="input" name="q" value="<?= CuiHtml::e($filters['q']) ?>" placeholder="问题号/标题/描述"></div>
    <div class="filter-group"><span>状态</span><select class="input" name="status"><option value="open"<?= $filters['status'] === 'open' ? ' selected' : '' ?>>未关闭</option><option value="triage"<?= $filters['status'] === 'triage' ? ' selected' : '' ?>>待分诊</option><option value="in_progress"<?= $filters['status'] === 'in_progress' ? ' selected' : '' ?>>处理中</option><option value="closed"<?= $filters['status'] === 'closed' ? ' selected' : '' ?>>已关闭</option><option value=""<?= $filters['status'] === '' ? ' selected' : '' ?>>全部</option></select></div>
    <div class="filter-group"><span>优先级</span><select class="input" name="priority"><option value="">全部</option><?php foreach (PdoIssueRepository::PRIORITIES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['priority'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></div>
    <div class="filter-group"><span>角色</span><select class="input" name="scope"><option value="">全部</option><?php foreach (PdoIssueRepository::SCOPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['scope'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></div>
    <div class="filter-group"><span>类型</span><select class="input" name="type"><option value="">全部</option><?php foreach (PdoIssueRepository::TYPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['type'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></div>
    <label class="check-line"><input type="checkbox" name="overdue" value="1"<?= $filters['overdue'] === '1' ? ' checked' : '' ?>> 只看 SLA 超时</label>
    <div class="filter-actions"><?= CuiButton::render(['label' => '筛选', 'variant' => 'primary', 'type' => 'submit']) ?><a class="btn" href="<?= Cui::url('/issues') ?>">重置</a></div>
  </form>
</section>

  <div class="issue-view-toggle"><a class="btn btn-sm" href="<?= Cui::url('/issues?view=list') ?>">列表</a><a class="btn btn-sm" href="<?= Cui::url('/issues?view=board') ?>">看板</a></div>
<section class="service-panel issue-list-section<?= $view === 'board' ? ' issue-hidden' : '' ?>">
  <div class="section-head"><h2><?= (int) count($issues) ?> 个问题</h2><span>按状态、优先级、SLA 排序</span></div>
  <?php if ($issues === []): ?>
    <div class="issue-empty"><div class="issue-empty-icon" aria-hidden="true">🧭</div><h3>还没有匹配的问题</h3><p>调整筛选条件，或在上方提交一个新问题。买家、卖家、商家、企业都使用同一套问题主干。</p><a class="btn btn-primary" href="#new-issue">提交问题</a></div>
  <?php else: ?>
    <div class="issue-list">
      <?php foreach ($issues as $issue): ?>
        <article class="issue-row issue-priority-<?= CuiHtml::e((string) $issue['priority']) ?>">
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
              <?php if (($issue['w5h2_completeness'] ?? null) !== null): ?><span class="issue-w5h2-chip">5W2H <?= (int) $issue['w5h2_completeness'] ?>%</span><span class="issue-mini-bar" role="img" aria-label="5W2H 完整度 <?= (int) $issue['w5h2_completeness'] ?>%"><i style="width:<?= max(0, min(100, (int) $issue['w5h2_completeness'])) ?>%"></i></span><?php endif; ?>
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

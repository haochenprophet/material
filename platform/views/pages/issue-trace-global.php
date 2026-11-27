<?php
declare(strict_types=1);
/** 问题追踪（全局）：选择问题后直接编辑 Trace 表格。 */
$uid = Auth::check() ? (int) (Auth::id() ?? 0) : 0;
$role = Auth::role();
$isAdmin = $role === 'admin';
$notice = Cui::flash('issue_notice');
$error = Cui::flash('issue_error');
$repo = Database::configured() ? new PdoIssueRepository(Database::pdo()) : null;
$issues = [];
$traceStats = [];
if ($repo !== null && $uid > 0) {
    try {
        $issues = $repo->listForUser($uid, $role, ['status' => ''], 300);
        $hasTraceTable = $repo->hasTrace();
        if ($hasTraceTable && $issues !== []) {
            // 历史问题补建首条 Trace，保证"所有提报的问题"都出现在追踪列表（幂等）。
            $repo->ensureTraceSeeds(array_map(static fn (array $r): int => (int) $r['id'], $issues), $uid);
        }
        $traceStats = $hasTraceTable ? $repo->traceStatsMap(array_map(static fn (array $r): int => (int) $r['id'], $issues)) : [];
    } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
$selectedId = (int) ($_GET['issue'] ?? 0);
$selected = null;
if ($repo !== null && $selectedId > 0) {
    $candidate = $repo->find($selectedId);
    if ($candidate !== null && $repo->canView($candidate, $uid, $role)) { $selected = $candidate; }
}
if ($selected === null && $issues !== []) {
    $selected = $issues[0];
    $selectedId = (int) $selected['id'];
}
$hasTrace = $repo !== null && $repo->hasTrace();
$traceFilter = (string) ($_GET['trace'] ?? 'all');
if (!in_array($traceFilter, ['all', 'open', 'done', 'blocked', 'key'], true)) { $traceFilter = 'all'; }
$traceOrder = (string) ($_GET['trace_order'] ?? 'desc');
if (!in_array($traceOrder, ['asc', 'desc'], true)) { $traceOrder = 'desc'; }
$traces = $selected !== null ? $repo->filterTraces($repo->traces($selectedId, true, $traceOrder), $traceFilter) : [];
$traceSummary = $selected !== null ? $repo->traceSummary($selectedId) : ['total' => 0, 'open' => 0, 'done' => 0, 'blocked' => 0, 'key' => 0, 'voided' => 0];
$traceBaseUrl = '/issues/trace?issue=' . $selectedId;
$closed = $selected !== null && (string) $selected['state'] === 'closed';
$canEdit = $selected !== null && ($isAdmin || (int) $selected['reporter_user_id'] === $uid || (int) $selected['assignee_user_id'] === $uid || Auth::can('issue.create'));
$editable = $canEdit && (!$closed || $isAdmin) && $hasTrace;
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '问题中心', 'href' => '/issues'], ['label' => '问题追踪']]);
require_once PLATFORM_PATH . '/views/components/issue-tabs.php';
echo CuiPageHeader::render([
    'title' => '问题追踪',
    'subtitle' => '按问题维护 Trace 表：NO. / Timeline / What Item / Type / Trace / Status / Who Leading / When Target / Stage / Level / Key / Why do this / How to do / Remark，可直接在线编辑。',
    'actions' => [
        CuiButton::render(['label' => '问题看板', 'href' => '/issues/board']),
        CuiButton::render(['label' => '问题报告', 'href' => '/issues/report']),
        CuiButton::render(['label' => '提报问题', 'href' => '/issues/new']),
    ],
]);
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
if ($uid < 1) {
    echo '<section class="service-panel"><p class="hint">请先登录后使用问题追踪。<a href="' . Cui::url('/login?next=/issues/trace') . '">去登录</a></p></section>';
    return;
}
if ($issues === []) {
    echo '<section class="service-panel"><div class="issue-empty"><div class="issue-empty-icon" aria-hidden="true">📋</div><h3>暂无可追踪的问题</h3><p>先提报一个问题，或在问题中心确认当前账号可见范围。</p><a class="btn btn-primary" href="' . Cui::url('/issues/new') . '">提报问题</a></div></section>';
    return;
}
if (!$hasTrace) {
    echo '<div class="alert alert-warn" role="alert">Trace 表未初始化（090_issue_trace.sql 未应用）：当前只读展示，保存会被拒绝。</div>';
}
$selectedReturnUrl = $selected !== null
    ? '/issues/trace?issue=' . $selectedId . ($traceFilter !== 'all' ? '&trace=' . $traceFilter : '') . ($traceOrder === 'asc' ? '&trace_order=asc' : '')
    : '/issues/trace';
?>
<section class="service-panel trace-overview">
  <div class="section-head"><h2>全部问题一览</h2><span>共 <?= count($issues) ?> 个可见问题 · 点 ISS 进入详情，返回仍回到问题追踪表</span></div>
  <div class="trace-overview-wrap">
    <table class="trace-overview-table">
      <thead>
        <tr><th>ISS</th><th>标题</th><th>状态</th><th>Trace 完成</th><th>阻塞</th><th>5W2H</th><th>更新时间</th><th>操作</th></tr>
      </thead>
      <tbody>
        <?php foreach (array_slice($issues, 0, 50) as $candidate): $cid = (int) $candidate['id']; $stat = $traceStats[$cid] ?? ['total' => 0, 'done' => 0, 'blocked' => 0]; $rowReturn = '/issues/trace?issue=' . $cid . ($traceFilter !== 'all' ? '&trace=' . $traceFilter : '') . ($traceOrder === 'asc' ? '&trace_order=asc' : ''); $detailUrl = '/issues/' . $cid . '?from=trace&return=' . rawurlencode($rowReturn); ?>
          <tr>
            <td><a href="<?= Cui::url($detailUrl) ?>"><?= CuiHtml::e((string) $candidate['issue_no']) ?></a></td>
            <td><a href="<?= Cui::url($detailUrl) ?>"><?= CuiHtml::e(mb_substr((string) $candidate['title'], 0, 60)) ?></a></td>
            <td><?= CuiBadge::render((string) $candidate['status_label'], $candidate['state'] === 'closed' ? 'ok' : ((string) $candidate['status_code'] === 'triage' ? 'warn' : 'blue')) ?></td>
            <td><?= (int) $stat['done'] ?>/<?= (int) $stat['total'] ?></td>
            <td><?= (int) $stat['blocked'] ?></td>
            <td><?= (int) ($candidate['w5h2_completeness'] ?? 0) ?>%</td>
            <td><?= CuiHtml::e((string) $candidate['updated_at']) ?></td>
            <td class="trace-overview-actions"><a href="<?= Cui::url($rowReturn) ?>">打开追踪</a><a href="<?= Cui::url($detailUrl) ?>">详情</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if (count($issues) > 50): ?><p class="hint">共 <?= count($issues) ?> 个问题，列表仅展示前 50 个；可用下方下拉框搜索/切换。</p><?php endif; ?>
</section>
<section class="service-panel trace-issue-meta">
  <div class="trace-issue-picker-wrap">
    <form method="get" action="<?= Cui::url('/issues/trace') ?>" class="trace-issue-picker">
      <label for="traceIssueSelect">选择问题</label>
      <select id="traceIssueSelect" class="input" name="issue">
        <?php foreach ($issues as $candidate): $cid = (int) $candidate['id']; $stat = $traceStats[$cid] ?? null; ?>
          <option value="<?= $cid ?>"<?= $cid === $selectedId ? ' selected' : '' ?>>
            <?= CuiHtml::e((string) $candidate['issue_no']) ?> · <?= CuiHtml::e(mb_substr((string) $candidate['title'], 0, 40)) ?><?php if ($stat !== null): ?>（Trace <?= (int) $stat['done'] ?>/<?= (int) $stat['total'] ?>）<?php endif; ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-primary" type="submit">切换问题</button>
      <?php if ($traceFilter !== 'all'): ?><input type="hidden" name="trace" value="<?= CuiHtml::e($traceFilter) ?>"><?php endif; ?>
      <?php if ($traceOrder === 'asc'): ?><input type="hidden" name="trace_order" value="asc"><?php endif; ?>
      <a class="btn" href="<?= Cui::url('/issues?status=') ?>">问题中心</a>
    </form>
    <p class="hint">共 <?= count($issues) ?> 个可见问题；切换问题后保存只影响当前问题。作废为软删除，可恢复。</p>
  </div>
  <?php if ($selected !== null): ?>
    <div class="trace-issue-facts">
      <a class="trace-issue-no" href="<?= Cui::url('/issues/' . $selectedId . '?from=trace&return=' . rawurlencode($selectedReturnUrl)) ?>"><?= CuiHtml::e((string) $selected['issue_no']) ?></a>
      <b><?= CuiHtml::e((string) $selected['title']) ?></b>
      <?= CuiBadge::render((string) $selected['status_label'], $selected['state'] === 'closed' ? 'ok' : ((string) $selected['status_code'] === 'triage' ? 'warn' : 'blue')) ?>
      <?= CuiBadge::render((string) $selected['priority_label'], $selected['priority'] === 'urgent' || $selected['priority'] === 'high' ? 'danger' : 'warn') ?>
      <span>5W2H <?= (int) ($selected['w5h2_completeness'] ?? 0) ?>%</span>
      <span>更新 <?= CuiHtml::e((string) $selected['updated_at']) ?></span>
      <a href="<?= Cui::url('/issues/' . $selectedId . '/track') ?>">5W2H 追踪</a>
      <a href="<?= Cui::url('/issues/' . $selectedId . '?from=trace&return=' . rawurlencode($selectedReturnUrl)) ?>">问题详情</a>
    </div>
  <?php endif; ?>
</section>
<?php if ($selected !== null): ?>
  <?php $issue = $selected; // 共享 Trace 表格组件入参 ?>
  <?php $traceReturnUrl = $selectedReturnUrl; ?>
  <?php require PLATFORM_PATH . '/views/components/issue-trace-table.php'; ?>
<?php endif; ?>

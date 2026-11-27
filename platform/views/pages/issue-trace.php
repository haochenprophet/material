<?php
declare(strict_types=1);
/** 问题 Trace：可编辑的追踪 / 行动计划表。 */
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
$traces = $repo->traces($issueId);
$summary = $repo->traceSummary($issueId);
$closed = (string) $issue['state'] === 'closed';
$canEdit = $isAdmin || (int) $issue['reporter_user_id'] === $uid || (int) $issue['assignee_user_id'] === $uid || Auth::can('issue.create');
$editable = $canEdit && (!$closed || $isAdmin) && $hasTrace;
$dt = static function ($value): string {
    $raw = trim((string) $value);
    if ($raw === '') { return ''; }
    $ts = strtotime($raw);
    return $ts === false ? '' : date('Y-m-d\TH:i', $ts);
};
$statusLabels = PdoIssueRepository::TRACE_STATUSES;
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '问题中心', 'href' => '/issues'], ['label' => (string) $issue['issue_no'], 'href' => '/issues/' . $issueId], ['label' => '问题 Trace']]);
require_once PLATFORM_PATH . '/views/components/issue-tabs.php';
require_once PLATFORM_PATH . '/views/components/issue-subnav.php';
echo CuiPageHeader::render([
    'title' => '问题 Trace · ' . (string) $issue['issue_no'],
    'subtitle' => (string) $issue['title'] . ' · ' . $issue['status_label'] . ' · 用表格追踪行动项、决策、风险与证据，支持在线编辑。',
    'actions' => [
        CuiButton::render(['label' => '问题详情', 'href' => '/issues/' . $issueId]),
        CuiButton::render(['label' => '追踪与闭环', 'href' => '/issues/' . $issueId . '/track']),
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
?>
<div class="kpis issue-kpis trace-kpis">
  <div class="kpi"><b><?= (int) $summary['total'] ?></b><span>Trace 行数</span><em>total</em></div>
  <div class="kpi"><b><?= (int) $summary['open'] ?></b><span>未完成</span><em>open</em></div>
  <div class="kpi"><b><?= (int) $summary['done'] ?></b><span>已完成</span><em>done</em></div>
  <div class="kpi"><b><?= (int) $summary['blocked'] ?></b><span>阻塞</span><em>blocked</em></div>
  <div class="kpi"><b><?= (int) $summary['key'] ?></b><span>关键项</span><em>key</em></div>
</div>

<section class="service-panel trace-panel">
  <div class="section-head">
    <h2>Trace 表</h2>
    <span>NO. 自动编号 · 作废为软删除（可恢复）· 不物理删除 · <?= $editable ? '可编辑' : '只读' ?></span>
  </div>
  <?php if (!$hasTrace): ?>
    <div class="issue-empty"><h3>Trace 表尚未创建</h3><p>请先应用 090_issue_trace.sql（仅新增 sc_issue_trace，不删改数据）。</p></div>
  <?php elseif (!$editable): ?>
    <p class="hint">当前账号只读：只有管理员、提报人、处理人或具备 issue.create 权限的成员可以编辑。</p>
  <?php endif; ?>

  <?php if ($hasTrace): ?>
  <?php $wrap = $editable ? '<form method="post" action="' . Cui::url('/issues') . '" id="traceForm">' . Cui::csrfField() . '<input type="hidden" name="action" value="save_trace"><input type="hidden" name="issue_id" value="' . $issueId . '">' : '<div>'; ?>
  <?= $wrap ?>
    <div class="trace-table-wrap">
      <table class="trace-table" id="traceTable">
        <thead>
          <tr>
            <th class="trace-col-no">NO.</th>
            <th>Timeline<span>时间点</span></th>
            <th class="trace-col-what">What Item<span>事项 *</span></th>
            <th>Type<span>类型</span></th>
            <th>Trace<span>证据/链接/单号</span></th>
            <th>Status<span>状态</span></th>
            <th>Who Leading<span>负责人</span></th>
            <th>When Target<span>目标时间</span></th>
            <th>Stage<span>阶段</span></th>
            <th>Level<span>层级</span></th>
            <th class="trace-col-key">Key<span>关键</span></th>
            <th>Why do this<span>为什么做</span></th>
            <th>How to do<span>怎么做</span></th>
            <th>Remark<span>备注</span></th>
          </tr>
        </thead>
        <tbody id="traceRows">
          <?php if ($traces === []): ?>
            <tr class="trace-empty-row"><td colspan="14">还没有 Trace 行。点击下方「添加一行」开始记录行动项、决策、风险与证据。</td></tr>
          <?php endif; ?>
          <?php foreach ($traces as $i => $row): $voided = !empty($row['voided_at']); ?>
            <tr class="trace-row<?= $voided ? ' is-void' : '' ?>" data-row>
              <td class="trace-col-no"><span class="trace-no"><?= $i + 1 ?></span><input type="hidden" name="rows[<?= $i ?>][id]" value="<?= (int) $row['id'] ?>"></td>
              <td><input class="input" type="datetime-local" name="rows[<?= $i ?>][timeline_at]" value="<?= CuiHtml::e($dt($row['timeline_at'])) ?>"<?= $editable ? '' : ' disabled' ?>></td>
              <td class="trace-col-what"><textarea class="input" name="rows[<?= $i ?>][what_item]" rows="2" maxlength="500" placeholder="要做什么"<?= $editable ? ' required' : ' disabled' ?>><?= CuiHtml::e((string) $row['what_item']) ?></textarea></td>
              <td><select class="input" name="rows[<?= $i ?>][item_type]"<?= $editable ? '' : ' disabled' ?>><?php foreach (PdoIssueRepository::TRACE_TYPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === (string) $row['item_type'] ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
              <td><input class="input" name="rows[<?= $i ?>][trace_ref]" maxlength="500" value="<?= CuiHtml::e((string) ($row['trace_ref'] ?? '')) ?>" placeholder="单号 / 链接 / 证据"<?= $editable ? '' : ' disabled' ?>></td>
              <td><select class="input" name="rows[<?= $i ?>][status]"<?= $editable ? '' : ' disabled' ?>><?php foreach ($statusLabels as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === (string) $row['status'] ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
              <td><input class="input" name="rows[<?= $i ?>][who_leading]" maxlength="200" value="<?= CuiHtml::e((string) ($row['who_leading'] ?? '')) ?>" placeholder="负责人"<?= $editable ? '' : ' disabled' ?>></td>
              <td><input class="input" type="datetime-local" name="rows[<?= $i ?>][when_target]" value="<?= CuiHtml::e($dt($row['when_target'])) ?>"<?= $editable ? '' : ' disabled' ?>></td>
              <td><select class="input" name="rows[<?= $i ?>][stage]"<?= $editable ? '' : ' disabled' ?>><option value="">—</option><?php foreach (PdoIssueRepository::TRACE_STAGES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === (string) ($row['stage'] ?? '') ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
              <td><select class="input" name="rows[<?= $i ?>][trace_level]"<?= $editable ? '' : ' disabled' ?>><option value="">—</option><?php foreach (PdoIssueRepository::TRACE_LEVELS as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === (string) ($row['trace_level'] ?? '') ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
              <td class="trace-col-key"><input type="checkbox" name="rows[<?= $i ?>][is_key]" value="1"<?= (int) ($row['is_key'] ?? 0) === 1 ? ' checked' : '' ?><?= $editable ? '' : ' disabled' ?> aria-label="关键项"></td>
              <td><textarea class="input" name="rows[<?= $i ?>][why_do]" rows="2" maxlength="4000" placeholder="为什么做"<?= $editable ? '' : ' disabled' ?>><?= CuiHtml::e((string) ($row['why_do'] ?? '')) ?></textarea></td>
              <td><textarea class="input" name="rows[<?= $i ?>][how_do]" rows="2" maxlength="4000" placeholder="怎么做"<?= $editable ? '' : ' disabled' ?>><?= CuiHtml::e((string) ($row['how_do'] ?? '')) ?></textarea></td>
              <td><input class="input" name="rows[<?= $i ?>][remark]" maxlength="1000" value="<?= CuiHtml::e((string) ($row['remark'] ?? '')) ?>" placeholder="备注"<?= $editable ? '' : ' disabled' ?>></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($editable): ?>
      <template id="traceRowTpl">
        <tr class="trace-row is-new" data-row>
          <td class="trace-col-no"><span class="trace-no">__no__</span><input type="hidden" name="rows[__i__][id]" value="0"><button type="button" class="trace-remove" data-remove aria-label="移除未保存行" title="移除未保存行">×</button></td>
          <td><input class="input" type="datetime-local" name="rows[__i__][timeline_at]"></td>
          <td class="trace-col-what"><textarea class="input" name="rows[__i__][what_item]" rows="2" maxlength="500" placeholder="要做什么"></textarea></td>
          <td><select class="input" name="rows[__i__][item_type]"><?php foreach (PdoIssueRepository::TRACE_TYPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
          <td><input class="input" name="rows[__i__][trace_ref]" maxlength="500" placeholder="单号 / 链接 / 证据"></td>
          <td><select class="input" name="rows[__i__][status]"><?php foreach ($statusLabels as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
          <td><input class="input" name="rows[__i__][who_leading]" maxlength="200" placeholder="负责人"></td>
          <td><input class="input" type="datetime-local" name="rows[__i__][when_target]"></td>
          <td><select class="input" name="rows[__i__][stage]"><option value="">—</option><?php foreach (PdoIssueRepository::TRACE_STAGES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
          <td><select class="input" name="rows[__i__][trace_level]"><option value="">—</option><?php foreach (PdoIssueRepository::TRACE_LEVELS as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
          <td class="trace-col-key"><input type="checkbox" name="rows[__i__][is_key]" value="1" aria-label="关键项"></td>
          <td><textarea class="input" name="rows[__i__][why_do]" rows="2" maxlength="4000" placeholder="为什么做"></textarea></td>
          <td><textarea class="input" name="rows[__i__][how_do]" rows="2" maxlength="4000" placeholder="怎么做"></textarea></td>
          <td><input class="input" name="rows[__i__][remark]" maxlength="1000" placeholder="备注"></td>
        </tr>
      </template>
      <div class="trace-actions">
        <button class="btn" type="button" id="traceAddRow">＋ 添加一行</button>
        <button class="btn btn-primary" type="submit">保存 Trace</button>
        <span class="hint">作废 = 把 Status 改为「作废」，行会保留并可恢复；保存后行号按当前顺序重排。</span>
      </div>
    <?php endif; ?>
  <?= $editable ? '</form>' : '</div>' ?>
  <?php endif; ?>
</section>

<?php if ($editable): ?>
<script nonce="<?= CuiHtml::e(Cui::cspNonce()) ?>">
(function () {
  var table = document.getElementById('traceTable');
  var tbody = document.getElementById('traceRows');
  var tpl = document.getElementById('traceRowTpl');
  var addBtn = document.getElementById('traceAddRow');
  if (!table || !tbody || !tpl || !addBtn) { return; }
  var nextIndex = <?= (int) (count($traces) + 1000) ?>;

  function emptyRow() {
    var empty = tbody.querySelector('.trace-empty-row');
    if (empty) { empty.parentNode.removeChild(empty); }
  }
  function renumber() {
    var rows = tbody.querySelectorAll('tr[data-row]');
    rows.forEach(function (row, i) {
      var no = row.querySelector('.trace-no');
      if (no) { no.textContent = String(i + 1); }
    });
  }
  addBtn.addEventListener('click', function () {
    emptyRow();
    var html = tpl.innerHTML.replace(/__i__/g, String(nextIndex)).replace(/__no__/g, String(tbody.querySelectorAll('tr[data-row]').length + 1));
    nextIndex += 1;
    var temp = document.createElement('tbody');
    temp.innerHTML = html.trim();
    var row = temp.querySelector('tr');
    if (!row) { return; }
    tbody.appendChild(row);
    renumber();
    var first = row.querySelector('[name$="[what_item]"]');
    if (first) { first.focus(); }
  });
  tbody.addEventListener('click', function (event) {
    var btn = event.target.closest('[data-remove]');
    if (!btn) { return; }
    var row = btn.closest('tr[data-row]');
    if (row) { row.parentNode.removeChild(row); renumber(); }
  });
})();
</script>
<?php endif; ?>

<?php
declare(strict_types=1);
/**
 * 可编辑 Trace 表格（共享组件）。
 * 入参：$issue、$traces、$traceSummary、$editable、$hasTrace
 * 被 /issues/{id}/trace 与 /issues/trace 复用。
 */
$issueId = (int) ($issue['id'] ?? 0);
$traces = is_array($traces ?? null) ? $traces : [];
$traceSummary = is_array($traceSummary ?? null) ? $traceSummary : ['total' => 0, 'open' => 0, 'done' => 0, 'blocked' => 0, 'key' => 0, 'voided' => 0];
$hasTrace = (bool) ($hasTrace ?? true);
$editable = (bool) ($editable ?? false);
$dt = static function ($value): string {
    $raw = trim((string) $value);
    if ($raw === '') { return ''; }
    $ts = strtotime($raw);
    return $ts === false ? '' : date('Y-m-d\TH:i', $ts);
};
$statusLabels = PdoIssueRepository::TRACE_STATUSES;
$traceFilter = (string) ($traceFilter ?? 'all');
if (!in_array($traceFilter, ['all', 'open', 'done', 'blocked', 'key'], true)) { $traceFilter = 'all'; }
$traceOrder = (string) ($traceOrder ?? 'desc');
if (!in_array($traceOrder, ['asc', 'desc'], true)) { $traceOrder = 'desc'; }
$traceIsAsc = $traceOrder === 'asc';
$traceBaseUrl = (string) ($traceBaseUrl ?? ('/issues/' . $issueId . '/trace'));
$traceQuery = static function (array $params) use ($traceBaseUrl): string {
    $sep = str_contains($traceBaseUrl, '?') ? '&' : '?';
    return $traceBaseUrl . ($params === [] ? '' : $sep . http_build_query($params));
};
$traceFilterUrl = static function (string $filter) use ($traceQuery, $traceOrder): string {
    $params = [];
    if ($filter !== 'all') { $params['trace'] = $filter; }
    if ($traceOrder === 'asc') { $params['trace_order'] = 'asc'; }
    return $traceQuery($params);
};
$traceOrderUrl = static function () use ($traceQuery, $traceFilter, $traceOrder): string {
    $params = [];
    if ($traceFilter !== 'all') { $params['trace'] = $traceFilter; }
    $params['trace_order'] = $traceOrder === 'asc' ? 'desc' : 'asc';
    return $traceQuery($params);
};
$traceCurrentParams = [];
if ($traceFilter !== 'all') { $traceCurrentParams['trace'] = $traceFilter; }
if ($traceOrder === 'asc') { $traceCurrentParams['trace_order'] = 'asc'; }
$traceCurrentUrl = $traceQuery($traceCurrentParams);
$issueDetailUrl = '/issues/' . $issueId . '?from=trace&return=' . rawurlencode($traceCurrentUrl);
$traceFilterLabels = ['all' => '全部行', 'open' => '未完成', 'done' => '已完成', 'blocked' => '阻塞', 'key' => '关键项'];
?>
<div class="kpis issue-kpis trace-kpis">
  <a class="kpi<?= $traceFilter === 'all' ? ' is-active' : '' ?>" href="<?= Cui::url($traceFilterUrl('all')) ?>"<?= $traceFilter === 'all' ? ' aria-current="page"' : '' ?>><b><?= (int) $traceSummary['total'] ?></b><span>Trace 行数</span><em>total</em></a>
  <a class="kpi<?= $traceFilter === 'open' ? ' is-active' : '' ?>" href="<?= Cui::url($traceFilterUrl('open')) ?>"<?= $traceFilter === 'open' ? ' aria-current="page"' : '' ?>><b><?= (int) $traceSummary['open'] ?></b><span>未完成</span><em>open</em></a>
  <a class="kpi<?= $traceFilter === 'done' ? ' is-active' : '' ?>" href="<?= Cui::url($traceFilterUrl('done')) ?>"<?= $traceFilter === 'done' ? ' aria-current="page"' : '' ?>><b><?= (int) $traceSummary['done'] ?></b><span>已完成</span><em>done</em></a>
  <a class="kpi<?= $traceFilter === 'blocked' ? ' is-active' : '' ?>" href="<?= Cui::url($traceFilterUrl('blocked')) ?>"<?= $traceFilter === 'blocked' ? ' aria-current="page"' : '' ?>><b><?= (int) $traceSummary['blocked'] ?></b><span>阻塞</span><em>blocked</em></a>
  <a class="kpi<?= $traceFilter === 'key' ? ' is-active' : '' ?>" href="<?= Cui::url($traceFilterUrl('key')) ?>"<?= $traceFilter === 'key' ? ' aria-current="page"' : '' ?>><b><?= (int) $traceSummary['key'] ?></b><span>关键项</span><em>key</em></a>
</div>
<div class="trace-filter-bar">
  <span>当前筛选：<b><?= CuiHtml::e($traceFilterLabels[$traceFilter]) ?></b> · 顺序：<b><?= $traceIsAsc ? '正序（小号在上）' : '倒序（大号在上）' ?></b> · <?= count($traces) ?> 行</span>
  <?php if ($traceFilter !== 'all'): ?><a class="btn btn-sm" href="<?= Cui::url($traceFilterUrl('all')) ?>">清除筛选</a><?php endif; ?>
  <span class="hint">点击上方数字卡片可按「未完成 / 已完成 / 阻塞 / 关键项」独立筛选 Trace 列表。</span>
</div>

<section class="service-panel trace-panel">
  <?php $wrap = $editable ? '<form method="post" action="' . Cui::url('/issues') . '" id="traceForm">' . Cui::csrfField() . '<input type="hidden" name="action" value="save_trace"><input type="hidden" name="issue_id" value="' . $issueId . '"><input type="hidden" name="trace_filter" value="' . CuiHtml::e($traceFilter) . '"><input type="hidden" name="trace_order" value="' . CuiHtml::e($traceOrder) . '">' . (!empty($traceReturnUrl) ? '<input type="hidden" name="return" value="' . CuiHtml::e((string) $traceReturnUrl) . '">' : '') : '<div>'; ?>
  <?= $wrap ?>
  <div class="trace-section-head">
    <div class="trace-title">
      <h2>问题追踪表</h2>
      <span>NO. 按当前顺序自动编号 · 作废为软删除（可恢复）· 不物理删除 · <?= $editable ? '可编辑' : '只读' ?></span>
    </div>
    <?php if ($editable): ?>
      <div class="trace-head-actions">
        <a class="btn" href="<?= Cui::url($traceOrderUrl()) ?>" title="切换全部行顺序"><?= $traceIsAsc ? '↓ 切换为倒序' : '↑ 切换为正序' ?></a>
        <button class="btn" type="button" id="traceAddRow">＋ 添加追踪项</button>
        <button class="btn btn-primary" type="submit">保存追踪</button>
      </div>
    <?php endif; ?>
  </div>
  <?php if (!$hasTrace): ?>
    <div class="issue-empty"><h3>问题追踪表尚未创建</h3><p>请先应用 090_issue_trace.sql（仅新增 sc_issue_trace，不删改数据）。</p></div>
  <?php elseif (!$editable): ?>
    <p class="hint">当前账号只读：只有管理员、提报人、处理人或具备 issue.create 权限的成员可以编辑。</p>
  <?php endif; ?>

  <?php if ($hasTrace): ?>
    <div class="trace-table-wrap">
      <table class="trace-table" id="traceTable">
        <thead>
          <tr>
            <th class="trace-col-no">NO.</th>
            <th class="trace-col-iss">ISS<span>问题单</span></th>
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
            <tr class="trace-empty-row"><td colspan="15"><?= $traceFilter === 'all' ? '还没有追踪项。点击右上角「＋ 添加追踪项」开始记录行动项、决策、风险与证据。' : '当前筛选（' . CuiHtml::e($traceFilterLabels[$traceFilter]) . '）下暂无追踪项。' ?></td></tr>
          <?php endif; ?>
          <?php foreach ($traces as $i => $row): $voided = !empty($row['voided_at']); ?>
            <tr class="trace-row<?= $voided ? ' is-void' : '' ?>" data-row>
              <td class="trace-col-no"><span class="trace-no"><?= $traceIsAsc ? $i + 1 : count($traces) - $i ?></span><input type="hidden" name="rows[<?= $i ?>][id]" value="<?= (int) $row['id'] ?>"></td>
              <td class="trace-col-iss"><a class="trace-iss-link" href="<?= Cui::url($issueDetailUrl) ?>" title="打开 <?= CuiHtml::e((string) ($issue['issue_no'] ?? '')) ?> 问题详情；返回后回到追踪表"><?= CuiHtml::e((string) ($issue['issue_no'] ?? '')) ?> ↗</a></td>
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
          <td class="trace-col-iss"><a class="trace-iss-link" href="<?= Cui::url($issueDetailUrl) ?>" title="打开 <?= CuiHtml::e((string) ($issue['issue_no'] ?? '')) ?> 问题详情；返回后回到追踪表"><?= CuiHtml::e((string) ($issue['issue_no'] ?? '')) ?> ↗</a></td>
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
      <p class="hint trace-foot-hint">提示：新增追踪项默认显示在最上方（列表倒序）；作废 = 把 Status 改为「作废」，行会保留并可恢复；保存后行号按当前顺序重排。</p>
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
  var nextNo = <?= (int) (count($traces) + 1) ?>;
  var ascending = <?= $traceIsAsc ? 'true' : 'false' ?>;

  function emptyRow() {
    var empty = tbody.querySelector('.trace-empty-row');
    if (empty) { empty.parentNode.removeChild(empty); }
  }
  addBtn.addEventListener('click', function () {
    emptyRow();
    var html = tpl.innerHTML.replace(/__i__/g, String(nextIndex)).replace(/__no__/g, String(nextNo));
    nextIndex += 1;
    nextNo += 1;
    var temp = document.createElement('tbody');
    temp.innerHTML = html.trim();
    var row = temp.querySelector('tr');
    if (!row) { return; }
    if (ascending) { tbody.appendChild(row); } else { tbody.insertBefore(row, tbody.firstChild); }
    var first = row.querySelector('[name$="[what_item]"]');
    if (first) { first.focus(); }
  });
  tbody.addEventListener('click', function (event) {
    var btn = event.target.closest('[data-remove]');
    if (!btn) { return; }
    var row = btn.closest('tr[data-row]');
    if (row) { row.parentNode.removeChild(row); }
  });
})();
</script>
<?php endif; ?>

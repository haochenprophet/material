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
$traceOptionalColumns = [
    'timeline' => 'Timeline',
    'type' => 'Type',
    'trace' => 'Trace',
    'status' => 'Status',
    'who' => 'Who Leading',
    'when' => 'When Target',
    'stage' => 'Stage',
    'level' => 'Level',
    'key' => 'Key',
    'why' => 'Why do this',
    'how' => 'How to do',
    'remark' => 'Remark',
];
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
      <div class="trace-column-toolbar">
        <button class="btn btn-sm" type="button" id="traceColumnToggle" aria-expanded="false" aria-controls="traceColumnPanel">列设置 ▾</button>
        <span class="trace-column-count" id="traceColumnCount"></span>
        <div class="trace-column-panel" id="traceColumnPanel" role="group" aria-label="选择要显示的列" hidden>
          <?php foreach ($traceOptionalColumns as $colKey => $colLabel): ?>
            <label><input type="checkbox" data-col="<?= CuiHtml::e($colKey) ?>" checked> <?= CuiHtml::e($colLabel) ?></label>
          <?php endforeach; ?>
          <div class="trace-column-actions">
            <button class="btn btn-sm" type="button" id="traceColumnAll">全选</button>
            <button class="btn btn-sm" type="button" id="traceColumnDefault">恢复默认</button>
          </div>
        </div>
      </div>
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
    <div class="trace-row-filters" id="traceRowFilters" aria-label="追踪表行筛选">
      <label><span>类型</span><select class="input" data-trace-filter="type"><option value="">全部</option><?php foreach (PdoIssueRepository::TRACE_TYPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
      <label><span>状态</span><select class="input" data-trace-filter="status"><option value="">全部</option><?php foreach ($statusLabels as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
      <label><span>阶段</span><select class="input" data-trace-filter="stage"><option value="">全部</option><?php foreach (PdoIssueRepository::TRACE_STAGES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
      <label><span>层级</span><select class="input" data-trace-filter="level"><option value="">全部</option><?php foreach (PdoIssueRepository::TRACE_LEVELS as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
      <label><span>关键</span><select class="input" data-trace-filter="key"><option value="">全部</option><option value="1">关键项</option><option value="0">非关键</option></select></label>
      <label><span>负责人</span><input class="input" data-trace-filter="who" placeholder="按负责人筛选"></label>
      <label class="trace-filter-search"><span>搜索</span><input class="input" data-trace-filter="q" placeholder="事项 / 证据 / 备注 / 为什么 / 怎么做"></label>
      <button class="btn btn-sm" type="button" id="traceFilterClear">清除筛选</button>
      <span class="trace-filter-count" id="traceFilterCount"></span>
    </div>
    <div class="trace-table-wrap">
      <table class="trace-table" id="traceTable">
        <thead>
          <tr>
            <th class="trace-col-no">NO.</th>
            <th class="trace-col-iss">ISS<span>问题单</span></th>
            <th class="trace-col-timeline">Timeline<span>时间点</span></th>
            <th class="trace-col-what">What Item<span>事项 *</span></th>
            <th class="trace-col-type">Type<span>类型</span></th>
            <th class="trace-col-trace">Trace<span>证据/链接/单号</span></th>
            <th class="trace-col-status">Status<span>状态</span></th>
            <th class="trace-col-who">Who Leading<span>负责人</span></th>
            <th class="trace-col-when">When Target<span>目标时间</span></th>
            <th class="trace-col-stage">Stage<span>阶段</span></th>
            <th class="trace-col-level">Level<span>层级</span></th>
            <th class="trace-col-key">Key<span>关键</span></th>
            <th class="trace-col-why">Why do this<span>为什么做</span></th>
            <th class="trace-col-how">How to do<span>怎么做</span></th>
            <th class="trace-col-remark">Remark<span>备注</span></th>
          </tr>
        </thead>
        <tbody id="traceRows">
          <?php if ($traces === []): ?>
            <tr class="trace-empty-row"><td colspan="15"><?= $traceFilter === 'all' ? '还没有追踪项。点击右上角「＋ 添加追踪项」开始记录行动项、决策、风险与证据。' : '当前筛选（' . CuiHtml::e($traceFilterLabels[$traceFilter]) . '）下暂无追踪项。' ?></td></tr>
          <?php endif; ?>
          <?php foreach ($traces as $i => $row): $voided = !empty($row['voided_at']); $rowNo = $traceIsAsc ? $i + 1 : count($traces) - $i; $rowText = mb_strtolower(trim(implode(' ', array_filter([(string) $row['what_item'], (string) ($row['trace_ref'] ?? ''), (string) ($row['remark'] ?? ''), (string) ($row['why_do'] ?? ''), (string) ($row['how_do'] ?? '')])))); ?>
            <tr class="trace-row<?= $voided ? ' is-void' : '' ?>" data-row data-status="<?= CuiHtml::e((string) $row['status']) ?>" data-type="<?= CuiHtml::e((string) $row['item_type']) ?>" data-stage="<?= CuiHtml::e((string) ($row['stage'] ?? '')) ?>" data-level="<?= CuiHtml::e((string) ($row['trace_level'] ?? '')) ?>" data-key="<?= (int) ($row['is_key'] ?? 0) === 1 ? '1' : '0' ?>" data-who="<?= CuiHtml::e(mb_strtolower((string) ($row['who_leading'] ?? ''))) ?>" data-text="<?= CuiHtml::e($rowText) ?>">
              <td class="trace-col-no"><span class="trace-no"><?= $rowNo ?></span><input type="hidden" name="rows[<?= $i ?>][id]" value="<?= (int) $row['id'] ?>"></td>
              <td class="trace-col-iss"><a class="trace-iss-link" href="<?= Cui::url($issueDetailUrl) ?>" title="<?= te('issue.trace.open_issue', ['no' => (string) ($issue['issue_no'] ?? '')]) ?>"><?= CuiHtml::e((string) ($issue['issue_no'] ?? '')) ?> ↗</a></td>
              <td class="trace-col-timeline"><input class="input" type="datetime-local" name="rows[<?= $i ?>][timeline_at]" value="<?= CuiHtml::e($dt($row['timeline_at'])) ?>" aria-label="Timeline <?= te('issue.trace.row', ['n' => $rowNo]) ?>" title="Timeline 时间点"<?= $editable ? '' : ' disabled' ?>></td>
              <td class="trace-col-what"><textarea class="input trace-what" name="rows[<?= $i ?>][what_item]" rows="2" maxlength="500" placeholder="要做什么（必填）" aria-label="What Item <?= te('issue.trace.row_required', ['n' => $rowNo]) ?>" data-autogrow<?= $editable ? ' required' : ' disabled' ?>><?= CuiHtml::e((string) $row['what_item']) ?></textarea></td>
              <td class="trace-col-type"><select class="input" name="rows[<?= $i ?>][item_type]" aria-label="Type <?= te('issue.trace.row', ['n' => $rowNo]) ?>"<?= $editable ? '' : ' disabled' ?>><?php foreach (PdoIssueRepository::TRACE_TYPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === (string) $row['item_type'] ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
              <td class="trace-col-trace"><input class="input" name="rows[<?= $i ?>][trace_ref]" maxlength="500" value="<?= CuiHtml::e((string) ($row['trace_ref'] ?? '')) ?>" placeholder="单号 / 链接 / 证据" aria-label="Trace <?= te('issue.trace.row_trace_ref', ['n' => $rowNo]) ?>"<?= $editable ? '' : ' disabled' ?>></td>
              <td class="trace-col-status"><select class="input trace-status-select" name="rows[<?= $i ?>][status]" aria-label="Status <?= te('issue.trace.row', ['n' => $rowNo]) ?>"<?= $editable ? '' : ' disabled' ?>><?php foreach ($statusLabels as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === (string) $row['status'] ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
              <td class="trace-col-who"><input class="input" name="rows[<?= $i ?>][who_leading]" maxlength="200" value="<?= CuiHtml::e((string) ($row['who_leading'] ?? '')) ?>" placeholder="负责人" aria-label="Who Leading 第 <?= $rowNo ?> 行"<?= $editable ? '' : ' disabled' ?>></td>
              <td class="trace-col-when"><input class="input" type="datetime-local" name="rows[<?= $i ?>][when_target]" value="<?= CuiHtml::e($dt($row['when_target'])) ?>" aria-label="When Target <?= te('issue.trace.row', ['n' => $rowNo]) ?>" title="When Target 目标时间"<?= $editable ? '' : ' disabled' ?>></td>
              <td class="trace-col-stage"><select class="input" name="rows[<?= $i ?>][stage]" aria-label="Stage <?= te('issue.trace.row', ['n' => $rowNo]) ?>"<?= $editable ? '' : ' disabled' ?>><option value="">—</option><?php foreach (PdoIssueRepository::TRACE_STAGES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === (string) ($row['stage'] ?? '') ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
              <td class="trace-col-level"><select class="input" name="rows[<?= $i ?>][trace_level]" aria-label="Level <?= te('issue.trace.row', ['n' => $rowNo]) ?>"<?= $editable ? '' : ' disabled' ?>><option value="">—</option><?php foreach (PdoIssueRepository::TRACE_LEVELS as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $k === (string) ($row['trace_level'] ?? '') ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
              <td class="trace-col-key"><input class="trace-key-check" type="checkbox" name="rows[<?= $i ?>][is_key]" value="1"<?= (int) ($row['is_key'] ?? 0) === 1 ? ' checked' : '' ?><?= $editable ? '' : ' disabled' ?> aria-label="<?= te('issue.trace.field_key', ['n' => $rowNo]) ?>" title="标记关键项"></td>
              <td class="trace-col-why"><textarea class="input" name="rows[<?= $i ?>][why_do]" rows="2" maxlength="4000" placeholder="为什么做" aria-label="Why do this <?= te('issue.trace.row', ['n' => $rowNo]) ?>" data-autogrow<?= $editable ? '' : ' disabled' ?>><?= CuiHtml::e((string) ($row['why_do'] ?? '')) ?></textarea></td>
              <td class="trace-col-how"><textarea class="input" name="rows[<?= $i ?>][how_do]" rows="2" maxlength="4000" placeholder="怎么做" aria-label="How to do <?= te('issue.trace.row', ['n' => $rowNo]) ?>" data-autogrow<?= $editable ? '' : ' disabled' ?>><?= CuiHtml::e((string) ($row['how_do'] ?? '')) ?></textarea></td>
              <td class="trace-col-remark"><input class="input" name="rows[<?= $i ?>][remark]" maxlength="1000" value="<?= CuiHtml::e((string) ($row['remark'] ?? '')) ?>" placeholder="备注" aria-label="Remark <?= te('issue.trace.row', ['n' => $rowNo]) ?>"<?= $editable ? '' : ' disabled' ?>></td>
            </tr>
          <?php endforeach; ?>
          <tr id="traceFilterEmpty" class="trace-empty-row" hidden><td colspan="15">没有符合筛选条件的追踪项。</td></tr>
        </tbody>
      </table>
    </div>
    <?php if ($editable): ?>
      <template id="traceRowTpl">
        <tr class="trace-row is-new" data-row data-status="todo" data-type="action" data-stage="" data-level="" data-key="0" data-who="" data-text="">
          <td class="trace-col-no"><span class="trace-no">__no__</span><input type="hidden" name="rows[__i__][id]" value="0"><button type="button" class="trace-remove" data-remove aria-label="移除未保存行" title="移除未保存行">×</button></td>
          <td class="trace-col-iss"><a class="trace-iss-link" href="<?= Cui::url($issueDetailUrl) ?>" title="<?= te('issue.trace.open_issue', ['no' => (string) ($issue['issue_no'] ?? '')]) ?>"><?= CuiHtml::e((string) ($issue['issue_no'] ?? '')) ?> ↗</a></td>
          <td class="trace-col-timeline"><input class="input" type="datetime-local" name="rows[__i__][timeline_at]" aria-label="新追踪项 Timeline" title="Timeline 时间点"></td>
          <td class="trace-col-what"><textarea class="input trace-what" name="rows[__i__][what_item]" rows="2" maxlength="500" placeholder="要做什么（必填）" aria-label="新追踪项 What Item（必填）" data-autogrow></textarea></td>
          <td class="trace-col-type"><select class="input" name="rows[__i__][item_type]" aria-label="新追踪项 Type"><?php foreach (PdoIssueRepository::TRACE_TYPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
          <td class="trace-col-trace"><input class="input" name="rows[__i__][trace_ref]" maxlength="500" placeholder="单号 / 链接 / 证据" aria-label="新追踪项 Trace 证据或编号"></td>
          <td class="trace-col-status"><select class="input trace-status-select" name="rows[__i__][status]" aria-label="新追踪项 Status"><?php foreach ($statusLabels as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
          <td class="trace-col-who"><input class="input" name="rows[__i__][who_leading]" maxlength="200" placeholder="负责人" aria-label="新追踪项 Who Leading"></td>
          <td class="trace-col-when"><input class="input" type="datetime-local" name="rows[__i__][when_target]" aria-label="新追踪项 When Target" title="When Target 目标时间"></td>
          <td class="trace-col-stage"><select class="input" name="rows[__i__][stage]" aria-label="新追踪项 Stage"><option value="">—</option><?php foreach (PdoIssueRepository::TRACE_STAGES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
          <td class="trace-col-level"><select class="input" name="rows[__i__][trace_level]" aria-label="新追踪项 Level"><option value="">—</option><?php foreach (PdoIssueRepository::TRACE_LEVELS as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></td>
          <td class="trace-col-key"><input class="trace-key-check" type="checkbox" name="rows[__i__][is_key]" value="1" aria-label="<?= te('issue.trace.new_key') ?>" title="标记关键项"></td>
          <td class="trace-col-why"><textarea class="input" name="rows[__i__][why_do]" rows="2" maxlength="4000" placeholder="为什么做" aria-label="新追踪项 Why do this" data-autogrow></textarea></td>
          <td class="trace-col-how"><textarea class="input" name="rows[__i__][how_do]" rows="2" maxlength="4000" placeholder="怎么做" aria-label="新追踪项 How to do" data-autogrow></textarea></td>
          <td class="trace-col-remark"><input class="input" name="rows[__i__][remark]" maxlength="1000" placeholder="备注" aria-label="新追踪项 Remark"></td>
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

  function fitTextarea(el) {
    if (!el) { return; }
    var prevHeight = el.style.height;
    var prevMin = el.style.minHeight;
    var prevMax = el.style.maxHeight;
    // 固定高度 textarea 的 scrollHeight 至少等于客户区高度，先临时解除高度约束再量真实内容高度。
    el.style.paddingTop = '0px';
    el.style.paddingBottom = '0px';
    el.style.height = 'auto';
    el.style.minHeight = '0px';
    el.style.maxHeight = 'none';
    var content = Math.max(0, el.scrollHeight);
    el.style.height = prevHeight;
    el.style.minHeight = prevMin;
    el.style.maxHeight = prevMax;
    var box = el.clientHeight || 96;
    var pad = 10;
    if (content + pad * 2 < box) {
      pad = Math.max(pad, Math.round((box - content) / 2));
    }
    el.style.paddingTop = pad + 'px';
    el.style.paddingBottom = pad + 'px';
  }
  function bindRow(row) {
    if (!row) { return; }
    row.querySelectorAll('[data-autogrow]').forEach(function (el) {
      el.addEventListener('input', function () { fitTextarea(el); });
      fitTextarea(el);
    });
    var status = row.querySelector('.trace-status-select');
    if (status) {
      status.addEventListener('change', function () { row.dataset.status = status.value; });
    }
  }
  tbody.querySelectorAll('tr[data-row]').forEach(bindRow);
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
    bindRow(row);
    try { row.dispatchEvent(new CustomEvent('trace:row-changed', { bubbles: true })); } catch (e) { /* ignore */ }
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
<script nonce="<?= CuiHtml::e(Cui::cspNonce()) ?>" id="traceColumnSettings">
(function () {
  var table = document.getElementById('traceTable');
  var toggle = document.getElementById('traceColumnToggle');
  var panel = document.getElementById('traceColumnPanel');
  if (!table || !toggle || !panel) { return; }
  var boxes = Array.prototype.slice.call(panel.querySelectorAll('input[data-col]'));
  var widths = { timeline: 180, type: 96, trace: 160, status: 110, who: 140, when: 180, stage: 96, level: 96, key: 52, why: 220, how: 220, remark: 200 };
  var fixedWidth = 54 + 150 + 300;
  var storageKey = 'dsh.trace.columns.v1';
  function defaultKeys() {
    return window.innerWidth < 900
      ? ['timeline', 'type', 'trace', 'status', 'who', 'when', 'key']
      : Object.keys(widths);
  }
  function readStored() {
    try {
      var raw = localStorage.getItem(storageKey);
      var parsed = raw ? JSON.parse(raw) : null;
      if (Array.isArray(parsed)) {
        return parsed.filter(function (key) { return Object.prototype.hasOwnProperty.call(widths, key); });
      }
    } catch (e) { /* ignore */ }
    return defaultKeys();
  }
  function apply(keys) {
    var total = fixedWidth;
    boxes.forEach(function (box) {
      var on = keys.indexOf(box.dataset.col) >= 0;
      box.checked = on;
    });
    Object.keys(widths).forEach(function (key) {
      var on = keys.indexOf(key) >= 0;
      table.querySelectorAll('.trace-col-' + key).forEach(function (el) { el.hidden = !on; });
      if (on) { total += widths[key]; }
    });
    table.style.minWidth = total + 'px';
    var count = document.getElementById('traceColumnCount');
    if (count) { count.textContent = '显示 ' + keys.length + '/' + boxes.length + ' 列'; }
    try { localStorage.setItem(storageKey, JSON.stringify(keys)); } catch (e) { /* ignore */ }
  }
  function closePanel() {
    panel.hidden = true;
    toggle.setAttribute('aria-expanded', 'false');
  }
  toggle.addEventListener('click', function () {
    panel.hidden = !panel.hidden;
    toggle.setAttribute('aria-expanded', String(!panel.hidden));
  });
  boxes.forEach(function (box) {
    box.addEventListener('change', function () {
      apply(boxes.filter(function (item) { return item.checked; }).map(function (item) { return item.dataset.col; }));
    });
  });
  var allBtn = document.getElementById('traceColumnAll');
  if (allBtn) { allBtn.addEventListener('click', function () { apply(Object.keys(widths)); }); }
  var defaultBtn = document.getElementById('traceColumnDefault');
  if (defaultBtn) { defaultBtn.addEventListener('click', function () { apply(defaultKeys()); }); }
  document.addEventListener('click', function (event) {
    if (!panel.hidden && !panel.contains(event.target) && event.target !== toggle) { closePanel(); }
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') { closePanel(); }
  });
  apply(readStored());
})();
</script>
<script nonce="<?= CuiHtml::e(Cui::cspNonce()) ?>" id="traceRowFilter">
(function () {
  var tbody = document.getElementById('traceRows');
  if (!tbody) { return; }
  var controls = Array.prototype.slice.call(document.querySelectorAll('[data-trace-filter]'));
  var countEl = document.getElementById('traceFilterCount');
  var emptyRow = document.getElementById('traceFilterEmpty');
  function selected(name) {
    var el = document.querySelector('[data-trace-filter="' + name + '"]');
    return el ? String(el.value || '').trim() : '';
  }
  function field(row, name) {
    var el = row.querySelector('[name$="[' + name + ']"]');
    if (!el) { return ''; }
    if (el.type === 'checkbox') { return el.checked ? '1' : '0'; }
    return String(el.value || '');
  }
  function sync(row) {
    row.dataset.type = field(row, 'item_type');
    row.dataset.status = field(row, 'status');
    row.dataset.stage = field(row, 'stage');
    row.dataset.level = field(row, 'trace_level');
    row.dataset.key = field(row, 'is_key') === '1' ? '1' : '0';
    row.dataset.who = field(row, 'who_leading').toLowerCase();
    row.dataset.text = [field(row, 'what_item'), field(row, 'trace_ref'), field(row, 'remark'), field(row, 'why_do'), field(row, 'how_do')].join(' ').toLowerCase();
  }
  function apply() {
    var filters = {
      type: selected('type'),
      status: selected('status'),
      stage: selected('stage'),
      level: selected('level'),
      key: selected('key'),
      who: selected('who').toLowerCase(),
      q: selected('q').toLowerCase()
    };
    var rows = tbody.querySelectorAll('tr[data-row]');
    var shown = 0;
    Array.prototype.forEach.call(rows, function (row) {
      if (!row.getAttribute('data-type')) { sync(row); }
      var ok = true;
      if (filters.type && row.dataset.type !== filters.type) { ok = false; }
      if (filters.status && row.dataset.status !== filters.status) { ok = false; }
      if (filters.stage && row.dataset.stage !== filters.stage) { ok = false; }
      if (filters.level && row.dataset.level !== filters.level) { ok = false; }
      if (filters.key === '1' && row.dataset.key !== '1') { ok = false; }
      if (filters.key === '0' && row.dataset.key === '1') { ok = false; }
      if (filters.who && (row.dataset.who || '').indexOf(filters.who) < 0) { ok = false; }
      if (filters.q && (row.dataset.text || '').indexOf(filters.q) < 0) { ok = false; }
      row.hidden = !ok;
      if (ok) { shown++; }
    });
    if (countEl) { countEl.textContent = '显示 ' + shown + ' / ' + rows.length + ' 行'; }
    if (emptyRow) { emptyRow.hidden = shown > 0 || rows.length === 0; }
  }
  controls.forEach(function (el) {
    el.addEventListener('input', apply);
    el.addEventListener('change', apply);
  });
  var clearBtn = document.getElementById('traceFilterClear');
  if (clearBtn) {
    clearBtn.addEventListener('click', function () {
      controls.forEach(function (el) { el.value = ''; });
      apply();
    });
  }
  tbody.addEventListener('input', function (event) {
    var row = event.target.closest('tr[data-row]');
    if (row) { sync(row); apply(); }
  });
  tbody.addEventListener('change', function (event) {
    var row = event.target.closest('tr[data-row]');
    if (row) { sync(row); apply(); }
  });
  document.addEventListener('trace:row-changed', function (event) {
    var row = event.target.closest && event.target.closest('tr[data-row]');
    if (row) { sync(row); apply(); }
  });
  apply();
})();
</script>

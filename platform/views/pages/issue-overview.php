<?php
declare(strict_types=1);
/** 全部问题一览：问题维度总览 + Trace/5W2H 进度，统一进入详情或追踪表。 */
$uid = Auth::check() ? (int) (Auth::id() ?? 0) : 0;
$role = Auth::role();
$notice = Cui::flash('issue_notice');
$error = Cui::flash('issue_error');
$repo = Database::configured() ? new PdoIssueRepository(Database::pdo()) : null;
$filters = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'status' => trim((string) ($_GET['status'] ?? '')),
    'type' => trim((string) ($_GET['type'] ?? '')),
    'scope' => trim((string) ($_GET['scope'] ?? '')),
    'priority' => trim((string) ($_GET['priority'] ?? '')),
    'trace' => trim((string) ($_GET['trace'] ?? 'all')),
    'w5h2' => trim((string) ($_GET['w5h2'] ?? '')),
    'sort' => trim((string) ($_GET['sort'] ?? 'updated')),
];
$statusOptions = ['open' => '未关闭', 'closed' => '已关闭'];
foreach (PdoIssueRepository::STATUSES as $code => $meta) { $statusOptions[$code] = (string) $meta[0]; }
$traceFilterLabels = ['all' => '全部', 'none' => '无 Trace', 'done' => 'Trace 已完成', 'blocked' => 'Trace 阻塞', 'key' => '含关键项'];
$w5h2Labels = ['' => '全部', 'missing' => '未填 5W2H', 'incomplete' => '5W2H 不完整', 'complete' => '5W2H 完整'];
$sortLabels = ['updated' => '最近更新', 'priority' => '优先级', 'trace' => 'Trace 完成率', 'blocked' => 'Trace 阻塞数', 'w5h2' => '5W2H 完整度'];
$rows = [];
$agg = ['total' => 0, 'open' => 0, 'closed' => 0, 'no_trace' => 0, 'trace_total' => 0, 'trace_done' => 0, 'blocked' => 0, 'key' => 0, 'sum_w5h2' => 0];
if ($repo !== null && $uid > 0) {
    try {
        $issues = $repo->listForUser($uid, $role, ['status' => ''], 500);
        $hasTrace = $repo->hasTrace();
        if ($hasTrace && $issues !== []) {
            $repo->ensureTraceSeeds(array_map(static fn (array $r): int => (int) $r['id'], $issues), $uid);
        }
        $stats = $hasTrace ? $repo->traceStatsMap(array_map(static fn (array $r): int => (int) $r['id'], $issues)) : [];
        foreach ($issues as $issue) {
            $id = (int) $issue['id'];
            $stat = $stats[$id] ?? ['total' => 0, 'done' => 0, 'blocked' => 0, 'key' => 0];
            $issue['trace_total'] = (int) $stat['total'];
            $issue['trace_done'] = (int) $stat['done'];
            $issue['trace_blocked'] = (int) $stat['blocked'];
            $issue['trace_key'] = (int) $stat['key'];
            $issue['trace_rate'] = $issue['trace_total'] > 0 ? (int) round($issue['trace_done'] / $issue['trace_total'] * 100) : 0;
            $rows[] = $issue;
            $agg['total']++;
            if ((string) $issue['state'] === 'closed') { $agg['closed']++; } else { $agg['open']++; }
            if ($issue['trace_total'] === 0) { $agg['no_trace']++; }
            $agg['trace_total'] += $issue['trace_total'];
            $agg['trace_done'] += $issue['trace_done'];
            $agg['blocked'] += $issue['trace_blocked'];
            $agg['key'] += $issue['trace_key'];
            $agg['sum_w5h2'] += (int) ($issue['w5h2_completeness'] ?? 0);
        }
    } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
$filtered = array_values(array_filter($rows, static function (array $row) use ($filters): bool {
    if ($filters['q'] !== '') {
        $q = $filters['q'];
        if (mb_stripos((string) $row['issue_no'], $q) === false && mb_stripos((string) $row['title'], $q) === false) { return false; }
    }
    if ($filters['status'] === 'open' || $filters['status'] === 'closed') {
        if ((string) $row['state'] !== $filters['status']) { return false; }
    } elseif ($filters['status'] !== '' && (string) $row['status_code'] !== $filters['status']) { return false; }
    if ($filters['type'] !== '' && (string) $row['issue_type'] !== $filters['type']) { return false; }
    if ($filters['scope'] !== '' && (string) $row['scope_type'] !== $filters['scope']) { return false; }
    if ($filters['priority'] !== '' && (string) $row['priority'] !== $filters['priority']) { return false; }
    switch ($filters['trace']) {
        case 'none': if ((int) $row['trace_total'] !== 0) { return false; } break;
        case 'done': if ((int) $row['trace_total'] === 0 || (int) $row['trace_done'] < (int) $row['trace_total']) { return false; } break;
        case 'blocked': if ((int) $row['trace_blocked'] <= 0) { return false; } break;
        case 'key': if ((int) $row['trace_key'] <= 0) { return false; } break;
    }
    $w5 = (int) ($row['w5h2_completeness'] ?? 0);
    if ($filters['w5h2'] === 'missing' && $w5 !== 0) { return false; }
    if ($filters['w5h2'] === 'incomplete' && ($w5 <= 0 || $w5 >= 100)) { return false; }
    if ($filters['w5h2'] === 'complete' && $w5 < 100) { return false; }
    return true;
}));
$priorityRank = ['urgent' => 4, 'high' => 3, 'normal' => 2, 'low' => 1];
usort($filtered, static function (array $a, array $b) use ($filters, $priorityRank): int {
    switch ($filters['sort']) {
        case 'priority': $cmp = ($priorityRank[(string) $b['priority']] ?? 0) <=> ($priorityRank[(string) $a['priority']] ?? 0); break;
        case 'trace': $cmp = (int) $b['trace_rate'] <=> (int) $a['trace_rate']; break;
        case 'blocked': $cmp = (int) $b['trace_blocked'] <=> (int) $a['trace_blocked']; break;
        case 'w5h2': $cmp = (int) ($b['w5h2_completeness'] ?? 0) <=> (int) ($a['w5h2_completeness'] ?? 0); break;
        default: $cmp = strcmp((string) $b['updated_at'], (string) $a['updated_at']);
    }
    return $cmp !== 0 ? $cmp : ((int) $b['id'] <=> (int) $a['id']);
});
$selfQuery = array_filter($filters, static fn ($v): bool => $v !== '' && $v !== 'all' && $v !== 'updated');
$selfUrl = '/issues/overview' . ($selfQuery === [] ? '' : '?' . http_build_query($selfQuery));
$traceRateAll = (int) $agg['trace_total'] > 0 ? (int) round($agg['trace_done'] / $agg['trace_total'] * 100) : 0;
$avgW5h2 = (int) $agg['total'] > 0 ? (int) round($agg['sum_w5h2'] / $agg['total']) : 0;
$kpiActive = [
    'all' => $filters['status'] === '' && $filters['trace'] === 'all' && $filters['w5h2'] === '',
    'open' => $filters['status'] === 'open',
    'closed' => $filters['status'] === 'closed',
    'none' => $filters['trace'] === 'none',
    'blocked' => $filters['trace'] === 'blocked',
];
$kpiUrl = static function (array $params): string {
    $query = array_filter($params, static fn ($v): bool => $v !== '' && $v !== 'all');
    return '/issues/overview' . ($query === [] ? '' : '?' . http_build_query($query));
};
echo '<div class="issue-overview-page">';
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '问题中心', 'href' => '/issues'], ['label' => '全部问题一览']]);
require_once PLATFORM_PATH . '/views/components/issue-tabs.php';
echo CuiPageHeader::render([
    'title' => '全部问题一览',
    'subtitle' => '问题维度总览：状态、优先级、Trace 进度、5W2H 完整度与更新时间；点 ISS 进详情，点「打开追踪」进该问题的 Trace 表。',
    'actions' => [
        CuiButton::render(['label' => '问题看板', 'href' => '/issues/board']),
        CuiButton::render(['label' => '问题追踪', 'href' => '/issues/trace']),
        CuiButton::render(['label' => '提报问题', 'href' => '/issues/new']),
    ],
]);
echo CuiSectionSearch::render('issues', '', '搜索问题编号 / 标题 / 5W2H / 备注');
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
if ($uid < 1) {
    echo '<section class="service-panel"><p class="hint">请先登录后查看全部问题一览。<a href="' . Cui::url('/login?next=/issues/overview') . '">去登录</a></p></section>';
    return;
}
?>
<div class="kpis issue-kpis overview-kpis">
  <a class="kpi<?= $kpiActive['all'] ? ' is-active' : '' ?>" href="<?= Cui::url($kpiUrl([])) ?>"<?= $kpiActive['all'] ? ' aria-current="page"' : '' ?>><b><?= (int) $agg['total'] ?></b><span>全部问题</span><em>all</em></a>
  <a class="kpi<?= $kpiActive['open'] ? ' is-active' : '' ?>" href="<?= Cui::url($kpiUrl(['status' => 'open'])) ?>"<?= $kpiActive['open'] ? ' aria-current="page"' : '' ?>><b><?= (int) $agg['open'] ?></b><span>未关闭</span><em>open</em></a>
  <a class="kpi<?= $kpiActive['closed'] ? ' is-active' : '' ?>" href="<?= Cui::url($kpiUrl(['status' => 'closed'])) ?>"<?= $kpiActive['closed'] ? ' aria-current="page"' : '' ?>><b><?= (int) $agg['closed'] ?></b><span>已关闭</span><em>closed</em></a>
  <a class="kpi<?= $kpiActive['none'] ? ' is-active' : '' ?>" href="<?= Cui::url($kpiUrl(['trace' => 'none'])) ?>"<?= $kpiActive['none'] ? ' aria-current="page"' : '' ?>><b><?= (int) $agg['no_trace'] ?></b><span>无 Trace</span><em>none</em></a>
  <a class="kpi<?= $kpiActive['blocked'] ? ' is-active' : '' ?>" href="<?= Cui::url($kpiUrl(['trace' => 'blocked'])) ?>"<?= $kpiActive['blocked'] ? ' aria-current="page"' : '' ?>><b><?= (int) $agg['blocked'] ?></b><span>Trace 阻塞</span><em>blocked</em></a>
  <div class="kpi"><b><?= $traceRateAll ?>%</b><span>Trace 完成率</span><em>trace</em></div>
  <div class="kpi"><b><?= $avgW5h2 ?>%</b><span>5W2H 均分</span><em>w5h2</em></div>
  <div class="kpi"><b><?= (int) $agg['key'] ?></b><span>关键追踪项</span><em>key</em></div>
</div>

<section class="service-panel">
  <div class="section-head"><h2>筛选与排序</h2><span>共 <?= count($filtered) ?> / <?= count($rows) ?> 个问题<?= count($rows) > 200 ? '（表格最多显示前 200 个）' : '' ?></span></div>
  <form method="get" action="<?= Cui::url('/issues/overview') ?>" class="issue-overview-filters">
    <div class="issue-overview-filter-fields">
    <label class="field"><span>搜索</span><input class="input" name="q" value="<?= CuiHtml::e($filters['q']) ?>" placeholder="ISS 号 / 标题"></label>
    <label class="field"><span>状态</span><select class="input" name="status"><option value="">全部</option><?php foreach ($statusOptions as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['status'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>类型</span><select class="input" name="type"><option value="">全部</option><?php foreach (PdoIssueRepository::TYPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['type'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>角色</span><select class="input" name="scope"><option value="">全部</option><?php foreach (PdoIssueRepository::SCOPES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['scope'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>优先级</span><select class="input" name="priority"><option value="">全部</option><?php foreach (PdoIssueRepository::PRIORITIES as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['priority'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>Trace</span><select class="input" name="trace"><?php foreach ($traceFilterLabels as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['trace'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>5W2H</span><select class="input" name="w5h2"><?php foreach ($w5h2Labels as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['w5h2'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>排序</span><select class="input" name="sort"><?php foreach ($sortLabels as $k => $v): ?><option value="<?= CuiHtml::e($k) ?>"<?= $filters['sort'] === $k ? ' selected' : '' ?>><?= CuiHtml::e($v) ?></option><?php endforeach; ?></select></label>
    </div>
    <div class="filter-actions"><?= CuiButton::render(['label' => '筛选', 'variant' => 'primary', 'type' => 'submit']) ?><a class="btn" href="<?= Cui::url('/issues/overview') ?>">重置</a></div>
  </form>
</section>

<section class="service-panel">
  <div class="section-head"><h2>问题清单</h2><span>ISS · 标题 · 状态 · 优先级 · Trace · 5W2H · 操作</span></div>
  <?php if ($filtered === []): ?>
    <div class="issue-empty"><div class="issue-empty-icon" aria-hidden="true">🧭</div><h3>没有匹配的问题</h3><p>调整筛选条件，或去提报新问题。</p><a class="btn btn-primary" href="<?= Cui::url('/issues/new') ?>">提报问题</a></div>
  <?php else: ?>
    <div class="trace-overview-wrap">
      <table class="trace-overview-table overview-table">
        <thead>
          <tr><th>ISS</th><th>标题</th><th>类型 / 角色</th><th>状态</th><th>优先级</th><th>Trace 进度</th><th>阻塞</th><th>关键</th><th>5W2H</th><th>更新时间</th><th>操作</th></tr>
        </thead>
        <tbody>
          <?php foreach (array_slice($filtered, 0, 200) as $row): $rid = (int) $row['id']; $detailUrl = '/issues/' . $rid . '?from=overview&return=' . rawurlencode($selfUrl); $traceUrl = '/issues/trace?issue=' . $rid; ?>
            <tr>
              <td><a class="overview-iss" href="<?= Cui::url($detailUrl) ?>"><?= CuiHtml::e((string) $row['issue_no']) ?></a></td>
              <td><a href="<?= Cui::url($detailUrl) ?>"><?= CuiHtml::e(mb_substr((string) $row['title'], 0, 60)) ?></a></td>
              <td><?= CuiHtml::e((string) $row['type_label']) ?> / <?= CuiHtml::e((string) $row['scope_label']) ?></td>
              <td><?= CuiBadge::render((string) $row['status_label'], (string) $row['state'] === 'closed' ? 'ok' : ((string) $row['status_code'] === 'triage' ? 'warn' : 'blue')) ?></td>
              <td><?= CuiBadge::render((string) $row['priority_label'], (string) $row['priority'] === 'urgent' || (string) $row['priority'] === 'high' ? 'danger' : 'warn') ?><br><small><?= CuiHtml::e((string) $row['severity_label']) ?></small></td>
              <td class="overview-cell-trace">
                <div class="overview-trace-row"><span><?= (int) $row['trace_done'] ?>/<?= (int) $row['trace_total'] ?> · <?= (int) $row['trace_rate'] ?>%</span><span class="issue-mini-bar" role="img" aria-label="<?= te('issue.trace_rate', ['p' => (int) $row['trace_rate']]) ?>"><i style="width:<?= max(0, min(100, (int) $row['trace_rate'])) ?>%"></i></span></div>
              </td>
              <td class="<?= (int) $row['trace_blocked'] > 0 ? 'overview-warn' : 'overview-muted' ?>"><?= (int) $row['trace_blocked'] ?></td>
              <td class="overview-muted"><?= (int) $row['trace_key'] ?></td>
              <td class="overview-cell-w5h2"><span class="issue-mini-bar" role="img" aria-label="<?= te('issue.w5h2_completeness', ['p' => (int) ($row['w5h2_completeness'] ?? 0)]) ?>"><i style="width:<?= max(0, min(100, (int) ($row['w5h2_completeness'] ?? 0))) ?>%"></i></span> <?= (int) ($row['w5h2_completeness'] ?? 0) ?>%</td>
              <td><?= CuiHtml::e((string) $row['updated_at']) ?></td>
              <td class="trace-overview-actions"><a href="<?= Cui::url($traceUrl) ?>">打开追踪</a><a href="<?= Cui::url($detailUrl) ?>">详情</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php echo '</div>'; ?>

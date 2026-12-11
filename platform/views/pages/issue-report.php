<?php
declare(strict_types=1);
/** 问题报告：5W2H 驱动的问题结构、SLA、闭环质量与趋势。 */
$uid = Auth::check() ? (int) (Auth::id() ?? 0) : 0;
$role = Auth::role();
$days = max(1, min(365, (int) ($_GET['days'] ?? 30)));
$notice = Cui::flash('issue_notice');
$error = Cui::flash('issue_error');
$report = null;
$dailyMetrics = [];
if (Database::configured() && $uid > 0) {
    try {
        $repo = new PdoIssueRepository(Database::pdo());
        $report = $repo->reportForUser($uid, $role, $days);
        $dailyMetrics = $repo->dailyMetrics(14);
    } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
$typeLabels = PdoIssueRepository::TYPES;
$scopeLabels = PdoIssueRepository::SCOPES;
$priorityLabels = PdoIssueRepository::PRIORITIES;
$statusLabels = [];
foreach (PdoIssueRepository::STATUSES as $code => $meta) { $statusLabels[$code] = (string) $meta[0]; }
$channelLabels = ['web' => '站内', 'support' => '客户服务', 'comment' => '评论', 'message' => '消息', 'order' => '订单异常', 'qc' => '质检', 'bom' => 'BOM/项目', 'api' => 'API/系统'];
$dims = [
    'by_type' => ['问题类型', $typeLabels],
    'by_scope' => ['提报角色', $scopeLabels],
    'by_channel' => ['来源渠道', $channelLabels],
    'by_priority' => ['优先级', $priorityLabels],
    'by_status' => ['当前状态', $statusLabels],
];
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '问题中心', 'href' => '/issues'], ['label' => '问题报告']]);
require_once PLATFORM_PATH . '/views/components/issue-tabs.php';
echo CuiPageHeader::render([
    'title' => '问题报告',
    'subtitle' => '最近 ' . $days . ' 天：问题结构（5W2H）、SLA 健康度、闭环质量与趋势。数据按当前账号可见范围统计。',
    'actions' => [
        CuiButton::render(['label' => '问题中心', 'href' => '/issues']),
        CuiButton::render(['label' => '问题看板', 'href' => '/issues/board']),
        CuiButton::render(['label' => '导出 CSV', 'href' => '/issues/export']),
    ],
]);
echo CuiSectionSearch::render('issues', '', '搜索问题编号 / 标题 / 5W2H / 备注');
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
if ($uid < 1) {
    echo '<section class="service-panel"><p class="hint">请先登录后查看问题报告。<a href="' . Cui::url('/login?next=/issues/report') . '">去登录</a></p></section>';
    return;
}
$rangeLinks = '';
foreach ([7, 30, 90, 180] as $d) {
    $rangeLinks .= '<a class="btn btn-sm' . ($d === $days ? ' btn-primary' : '') . '" href="' . Cui::url('/issues/report?days=' . $d) . '">' . $d . ' 天</a>';
}
if ($report === null) {
    echo '<section class="service-panel"><div class="issue-empty"><h3>暂无报告数据</h3><p>数据库未连接或当前范围没有可统计的问题。</p><a class="btn btn-primary" href="' . Cui::url('/issues/new') . '">提报问题</a></div></section>';
    return;
}
?>
<?php
$reportMetric = trim((string) ($_GET['metric'] ?? ''));
$reportMetricMeta = [
    'total' => ['label' => '问题总数', 'sub' => '最近可见的全部问题', 'kind' => 'all', 'filter' => [], 'issues' => '/issues?status='],
    'open' => ['label' => '未关闭', 'sub' => '当前仍未关闭的问题', 'kind' => 'all', 'filter' => ['status' => 'open'], 'issues' => '/issues?status=open'],
    'closed' => ['label' => '已闭环', 'sub' => '最近周期内已闭环的问题', 'kind' => 'all', 'filter' => ['status' => 'closed'], 'issues' => '/issues?status=closed'],
    'overdue' => ['label' => 'SLA 超时', 'sub' => '已超过 SLA 截止时间的问题', 'kind' => 'all', 'filter' => ['overdue' => '1'], 'issues' => '/issues?overdue=1'],
    'w5h2' => ['label' => '5W2H 平均完整度', 'sub' => '完整度低于 100% 的问题', 'kind' => 'w5h2_incomplete', 'filter' => [], 'issues' => '/issues?completeness=incomplete'],
    'closure' => ['label' => '闭环质量均分', 'sub' => '闭环质量低于 100% 的问题', 'kind' => 'closure_incomplete', 'filter' => [], 'issues' => '/issues?status=verifying'],
    'gap' => ['label' => '未填 5W2H', 'sub' => '5W2H 完整度为 0 的问题', 'kind' => 'missing', 'filter' => ['completeness' => 'missing'], 'issues' => '/issues?completeness=missing'],
    'reopen' => ['label' => '重开问题', 'sub' => '重开次数大于 0 的问题', 'kind' => 'reopened', 'filter' => [], 'issues' => '/issues?status='],
    'trace' => ['label' => 'Trace 行数', 'sub' => '已有 Trace 行的问题', 'kind' => 'trace_any', 'filter' => [], 'issues' => '/issues/trace'],
    'trace_rate' => ['label' => 'Trace 完成率', 'sub' => 'Trace 尚未全部完成的问题', 'kind' => 'trace_incomplete', 'filter' => [], 'issues' => '/issues/trace'],
    'trace_blocked' => ['label' => 'Trace 阻塞', 'sub' => '存在阻塞 Trace 项的问题', 'kind' => 'trace_blocked', 'filter' => [], 'issues' => '/issues/trace?trace=blocked'],
    'trace_key' => ['label' => 'Trace 关键项', 'sub' => '存在关键 Trace 项的问题', 'kind' => 'trace_key', 'filter' => [], 'issues' => '/issues/trace?trace=key'],
];
if (!isset($reportMetricMeta[$reportMetric])) { $reportMetric = ''; }
$reportMetricUrl = fn (string $key): string => Cui::url('/issues/report?days=' . $days . '&metric=' . $key) . '#metric-detail';
?>
<div class="issue-report-range"><?= $rangeLinks ?></div>
<?php
$renderReportKpi = static function (string $key, string $value, string $label, string $code) use ($report, $reportMetric, $reportMetricUrl): string {
    $active = $reportMetric === $key;
    return '<a class="kpi issue-report-kpi' . ($active ? ' is-active' : '') . '" href="' . $reportMetricUrl($key) . '"' . ($active ? ' aria-current="true"' : '') . '>'
        . '<b>' . CuiHtml::e($value) . '</b><span>' . CuiHtml::e($label) . '</span><em>' . CuiHtml::e($code) . '</em>'
        . '<i class="issue-report-kpi-go" aria-hidden="true">→</i></a>';
};
?>
<div class="kpis issue-kpis issue-report-kpis">
  <?= $renderReportKpi('total', (string) (int) $report['total'], '问题总数', 'total') ?>
  <?= $renderReportKpi('open', (string) (int) $report['open'], '未关闭', 'open') ?>
  <?= $renderReportKpi('closed', (string) (int) $report['closed'], '已闭环', 'closed') ?>
  <?= $renderReportKpi('overdue', (string) (int) $report['overdue'], 'SLA 超时', 'overdue') ?>
  <?= $renderReportKpi('w5h2', (int) $report['avg_completeness'] . '%', '5W2H 平均完整度', 'w5h2') ?>
  <?= $renderReportKpi('closure', (int) $report['avg_closure_quality'] . '%', '闭环质量均分', 'closure') ?>
  <?= $renderReportKpi('gap', (string) (int) $report['missing_w5h2'], '未填 5W2H', 'gap') ?>
  <?= $renderReportKpi('reopen', (string) (int) $report['reopened'], '重开问题', 'reopen') ?>
  <?= $renderReportKpi('trace', (string) (int) $report['trace_total'], 'Trace 行数', 'trace') ?>
  <?= $renderReportKpi('trace_rate', (int) $report['trace_done_rate'] . '%', 'Trace 完成率', 'trace') ?>
  <?= $renderReportKpi('trace_blocked', (string) (int) $report['trace_blocked'], 'Trace 阻塞', 'trace') ?>
  <?= $renderReportKpi('trace_key', (string) (int) $report['trace_key'], 'Trace 关键项', 'trace') ?>
</div>
<?php if ($reportMetric !== ''): $metric = $reportMetricMeta[$reportMetric]; $metricKind = $metric['kind']; $metricRows = $repo->listForUser($uid, $role, (array) $metric['filter'], 5000); $metricCutoff = strtotime('-' . $days . ' days'); $metricIds = array_map(static fn (array $r): int => (int) $r['id'], $metricRows); $metricW = $repo->w5h2Map($metricIds); $metricRows = array_values(array_filter($metricRows, static function (array $row) use ($metricKind, $metricW, $metricCutoff): bool { $created = strtotime((string) ($row['created_at'] ?? '')); if ($metricCutoff > 0 && $created > 0 && $created < $metricCutoff) { return false; } $id = (int) $row['id']; $w = $metricW[$id] ?? []; $comp = (int) ($w['completeness'] ?? $row['w5h2_completeness'] ?? 0); $closure = (int) ($w['closure_quality'] ?? 0); $traceTotal = (int) ($row['trace_total'] ?? 0); $traceDone = (int) ($row['trace_done'] ?? 0); $traceBlocked = (int) ($row['trace_blocked'] ?? 0); $traceKey = (int) ($row['trace_key'] ?? 0); return match ($metricKind) { 'w5h2_incomplete' => $comp < 100, 'closure_incomplete' => $closure < 100, 'missing' => $comp === 0, 'reopened' => (int) ($row['reopen_count'] ?? 0) > 0, 'trace_any' => $traceTotal > 0, 'trace_incomplete' => $traceTotal > 0 && $traceDone < $traceTotal, 'trace_blocked' => $traceBlocked > 0, 'trace_key' => $traceKey > 0, default => true }; })); ?>
<section class="service-panel issue-report-metric" id="metric-detail">
  <div class="section-head">
    <h2><?= CuiHtml::e($metric['label']) ?> · 对应问题</h2>
    <span>最近 <?= (int) $days ?> 天 · <?= count($metricRows) ?> 个问题</span>
    <a class="btn btn-sm" href="<?= Cui::url('/issues/report?days=' . (int) $days) ?>">收起明细</a>
  </div>
  <p class="hint"><?= CuiHtml::e($metric['sub']) ?>。点击问题号或标题进入详情，或继续在问题中心筛选。</p>
  <?php if ($metricRows === []): ?>
    <div class="issue-empty"><h3>当前指标没有匹配问题</h3><p>可以调整统计周期，或前往问题中心查看全部问题。</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="data-table issue-report-metric-table">
      <thead><tr><th>问题号</th><th>标题</th><th>状态</th><th>SLA</th><th>5W2H</th><th>Trace</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($metricRows as $row): $rowId = (int) $row['id']; $rowW = $metricW[$rowId] ?? []; $rowComp = (int) ($rowW['completeness'] ?? $row['w5h2_completeness'] ?? 0); $rowTotal = (int) ($row['trace_total'] ?? 0); $rowDone = (int) ($row['trace_done'] ?? 0); $rowBlocked = (int) ($row['trace_blocked'] ?? 0); $rowKey = (int) ($row['trace_key'] ?? 0); ?>
        <tr>
          <td><a class="issue-report-metric-no" href="<?= Cui::url('/issues/' . $rowId) ?>"><?= CuiHtml::e((string) $row['issue_no']) ?></a></td>
          <td><a class="issue-report-metric-title" href="<?= Cui::url('/issues/' . $rowId) ?>"><?= CuiHtml::e((string) $row['title']) ?></a><small><?= CuiHtml::e((string) ($row['type_label'] ?? '')) ?> · <?= CuiHtml::e((string) ($row['scope_label'] ?? '')) ?></small></td>
          <td><span class="badge<?= (string) ($row['state'] ?? '') === 'closed' ? ' badge-ok' : ((string) ($row['status_code'] ?? '') === 'triage' ? ' badge-warn' : ' badge-blue') ?>"><?= CuiHtml::e((string) ($row['status_label'] ?? '')) ?></span></td>
          <td><?= !empty($row['sla_due_at']) ? CuiHtml::e((string) $row['sla_due_at']) : '—' ?></td>
          <td><b><?= $rowComp ?>%</b></td>
          <td><?php if ($rowTotal === 0): ?>—<?php else: ?><?= $rowDone ?>/<?= $rowTotal ?><?php if ($rowBlocked > 0): ?><span class="issue-report-trace-bad">阻塞 <?= $rowBlocked ?></span><?php endif; ?><?php if ($rowKey > 0): ?><span class="issue-report-trace-key">关键 <?= $rowKey ?></span><?php endif; ?><?php endif; ?></td>
          <td><a class="btn btn-sm" href="<?= Cui::url('/issues/' . $rowId) ?>">打开</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
  <div class="filter-actions"><a class="btn btn-sm" href="<?= Cui::url((string) $metric['issues']) ?>">在问题中心继续筛选</a></div>
</section>
<?php endif; ?>
<?php $dailyAll = array_values(array_filter($dailyMetrics, static fn (array $m): bool => (string) ($m['scope_key'] ?? '') === 'all' && (string) ($m['issue_type'] ?? '') === 'all')); ?>
<section class="service-panel">
  <div class="section-head"><h2>日指标预聚合</h2><span>最近 14 天 · 打开/关闭/超时/首响/解决</span></div>
  <?php if ($dailyAll === []): ?>
    <p class="hint">尚无预聚合指标。运行 <code>php bin/issue-metrics-rebuild.php</code> 生成；问题报告不依赖它，实时统计仍可用。</p>
  <?php else: ?>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>日期</th><th>打开</th><th>关闭</th><th>超时</th><th>首响(h)</th><th>解决(h)</th><th>CSAT</th><th>Trace</th></tr></thead><tbody>
    <?php foreach ($dailyAll as $m): ?><tr><td><?= CuiHtml::e((string) $m['metric_day']) ?></td><td><?= (int) $m['opened_count'] ?></td><td><?= (int) $m['closed_count'] ?></td><td><?= (int) $m['overdue_count'] ?></td><td><?= $m['avg_first_response_hours'] === null ? '—' : CuiHtml::e((string) $m['avg_first_response_hours']) ?></td><td><?= $m['avg_resolution_hours'] === null ? '—' : CuiHtml::e((string) $m['avg_resolution_hours']) ?></td><td><?= $m['csat_avg'] === null ? '—' : CuiHtml::e((string) $m['csat_avg']) ?></td><td><?= (int) $m['trace_done'] ?>/<?= (int) $m['trace_total'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</section>

<section class="service-panel">
  <div class="section-head"><h2>Trace 执行</h2><span>行动项完成率 <?= (int) $report['trace_done_rate'] ?>% · 阻塞 <?= (int) $report['trace_blocked'] ?> · 关键 <?= (int) $report['trace_key'] ?></span></div>
  <div class="issue-progress" role="img" aria-label="<?= te('issue.trace_rate', ['p' => (int) $report['trace_done_rate']]) ?>"><span style="width:<?= max(0, min(100, (int) $report['trace_done_rate'])) ?>%"></span></div>
  <p class="hint">Trace 行数 <?= (int) $report['trace_total'] ?>；完成 <?= (int) $report['trace_done'] ?>。报告与问题详情、Trace 表格、列表/看板使用同一套数据，改完 Trace 后刷新即可看到最新完成率。</p>
  <div class="filter-actions"><a class="btn btn-sm" href="<?= Cui::url('/issues/board') ?>">去看板</a><a class="btn btn-sm" href="<?= Cui::url('/issues/export') ?>">导出 CSV（含 Trace 统计）</a></div>
</section>

<section class="service-panel">
  <div class="section-head"><h2>5W2H 完整度</h2><span>目标：提报 ≥ 3 维，处理 ≥ 4 维，闭环 = 7 维 + 根因/纠正/预防/验证</span></div>
  <div class="issue-progress" role="img" aria-label="<?= te('issue.w5h2_avg', ['p' => (int) $report['avg_completeness']]) ?>">
    <span style="width:<?= (int) $report['avg_completeness'] ?>%"></span>
  </div>
  <p class="hint">平均完整度 <?= (int) $report['avg_completeness'] ?>%；未填 5W2H 问题 <?= (int) $report['missing_w5h2'] ?> 个。进入处理页补齐画像，可降低返工与误分派。</p>
</section>

<section class="service-panel">
  <div class="section-head"><h2>问题结构</h2><span>按类型、角色、渠道、优先级、状态拆解</span></div>
  <div class="issue-report-grid">
    <?php foreach ($dims as $key => [$title, $labels]): ?>
      <div class="issue-report-card">
        <h3><?= CuiHtml::e($title) ?></h3>
        <?php $rows = (array) ($report[$key] ?? []); arsort($rows); $max = $rows === [] ? 0 : max($rows); ?>
        <?php if ($rows === []): ?><p class="hint">暂无数据</p><?php endif; ?>
        <?php foreach ($rows as $code => $count): ?>
          <div class="issue-bar-row"><span><?= CuiHtml::e($labels[(string) $code] ?? (string) $code) ?></span><div class="issue-bar"><i style="width:<?= $max > 0 ? (int) round((int) $count / $max * 100) : 0 ?>%"></i></div><b><?= (int) $count ?></b></div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="service-panel">
  <div class="section-head"><h2>创建趋势</h2><span>按天统计（最近 <?= $days ?> 天）</span></div>
  <?php $daily = (array) ($report['daily'] ?? []); $maxDay = $daily === [] ? 0 : max($daily); ?>
  <?php if ($daily === []): ?><p class="hint">暂无趋势数据</p><?php else: ?>
    <div class="issue-trend">
      <?php foreach ($daily as $day => $count): ?>
        <div class="issue-trend-col" title="<?= CuiHtml::e((string) $day) ?>：<?= (int) $count ?>">
          <i style="height:<?= $maxDay > 0 ? max(4, (int) round((int) $count / $maxDay * 100)) : 4 ?>%"></i>
          <span><?= CuiHtml::e(substr((string) $day, 5)) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section class="service-panel">
  <div class="section-head"><h2>导出与复盘</h2><span>导出包含 5W2H 七维与闭环四要素，可直接用于周会/复盘</span></div>
  <p class="hint">CSV 字段：问题号、类型、角色、标题、状态、优先级、严重度、SLA、处理人、来源、5W2H、根因、纠正/预防措施、验证结果。</p>
  <div class="filter-actions"><a class="btn btn-primary" href="<?= Cui::url('/issues/export') ?>">导出全部可见问题</a><a class="btn" href="<?= Cui::url('/issues/board') ?>">去看板</a></div>
</section>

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
<div class="issue-report-range"><?= $rangeLinks ?></div>
<div class="kpis issue-kpis">
  <div class="kpi"><b><?= (int) $report['total'] ?></b><span>问题总数</span><em>total</em></div>
  <div class="kpi"><b><?= (int) $report['open'] ?></b><span>未关闭</span><em>open</em></div>
  <div class="kpi"><b><?= (int) $report['closed'] ?></b><span>已闭环</span><em>closed</em></div>
  <div class="kpi"><b><?= (int) $report['overdue'] ?></b><span>SLA 超时</span><em>overdue</em></div>
  <div class="kpi"><b><?= (int) $report['avg_completeness'] ?>%</b><span>5W2H 平均完整度</span><em>w5h2</em></div>
  <div class="kpi"><b><?= (int) $report['avg_closure_quality'] ?>%</b><span>闭环质量均分</span><em>closure</em></div>
  <div class="kpi"><b><?= (int) $report['missing_w5h2'] ?></b><span>未填 5W2H</span><em>gap</em></div>
  <div class="kpi"><b><?= (int) $report['reopened'] ?></b><span>重开问题</span><em>reopen</em></div>
  <div class="kpi"><b><?= (int) $report['trace_total'] ?></b><span>Trace 行数</span><em>trace</em></div>
  <div class="kpi"><b><?= (int) $report['trace_done_rate'] ?>%</b><span>Trace 完成率</span><em>trace</em></div>
  <div class="kpi"><b><?= (int) $report['trace_blocked'] ?></b><span>Trace 阻塞</span><em>trace</em></div>
  <div class="kpi"><b><?= (int) $report['trace_key'] ?></b><span>Trace 关键项</span><em>trace</em></div>
</div>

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

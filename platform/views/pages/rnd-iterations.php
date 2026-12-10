<?php
declare(strict_types=1);

/**
 * 研发迭代管理（/rnd/iterations）。
 *
 * 数据入口统一走 RndPageData::engine()：数据库可用时读仓储，否则回退演示数据。
 * 页面展示迭代容量 / 计划 / 完成（来自 iterationReport）与新建、状态迁移入口；
 * 新建/迁移由 Router 处理，结果通过 rnd_notice / rnd_error 回显。
 */

$loaded = RndPageData::engine();
$engine = $loaded['engine'];
$isDemo = (bool) ($loaded['demo'] ?? false);
$notice = Cui::flash('rnd_notice');
$error = Cui::flash('rnd_error');

// 迭代状态中文标签（引擎只提供迁移表，展示标签在本页维护）。
$iterationStatusLabels = [
    'planned' => '计划中',
    'active' => '进行中',
    'closed' => '已关闭',
    'cancelled' => '已取消',
];

// 项目字典：列表展示与新建表单下拉共用。
$projects = $engine->projects();
$projectNames = [];
$projectOptions = [];
foreach ($projects as $project) {
    $projectId = (string) ($project['id'] ?? '');
    if ($projectId === '') {
        continue;
    }
    $projectName = (string) ($project['name'] ?? $projectId);
    $projectNames[$projectId] = $projectName;
    $projectNo = trim((string) ($project['project_no'] ?? ''));
    $projectOptions[$projectId] = $projectNo !== '' ? $projectName . ' · ' . $projectNo : $projectName;
}

// 每个迭代取一次报告：容量/计划来自迭代本体，完成/剩余来自 iterationReport。
$iterations = $engine->iterations();
$iterationReports = [];
$capacityTotal = 0.0;
$plannedTotal = 0.0;
$completedTotal = 0.0;
$activeCount = 0;
foreach ($iterations as $iteration) {
    $iterationId = (string) ($iteration['id'] ?? '');
    $capacityTotal += (float) ($iteration['capacity_points'] ?? 0);
    $plannedTotal += (float) ($iteration['planned_points'] ?? 0);
    if ((string) ($iteration['status'] ?? '') === 'active') {
        $activeCount++;
    }
    try {
        $iterationReports[$iterationId] = $engine->iterationReport($iterationId);
    } catch (Throwable) {
        // 单条报告异常时降级为 0，保证整页仍可渲染。
        $iterationReports[$iterationId] = [
            'committed' => 0.0,
            'completed' => 0.0,
            'remaining' => 0.0,
            'open_requirements' => 0,
            'open_defects' => 0,
            'velocity' => 0.0,
            'can_close' => false,
            'blockers' => [],
        ];
    }
    $completedTotal += (float) ($iterationReports[$iterationId]['completed'] ?? 0);
}

// 迭代状态 badge 配色：statusKind 的 info 映射到既有 badge-blue，避免出现未定义样式类。
$badgeKind = static function (string $status): string {
    $kind = RndPageData::statusKind($status);
    return $kind === 'info' ? 'blue' : $kind;
};

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '研发管理', 'href' => '/rnd'],
    ['label' => '迭代管理'],
]);
require PLATFORM_PATH . '/views/components/rnd-tabs.php';
echo CuiPageHeader::render([
    'title' => '迭代管理',
    'subtitle' => '迭代按 计划中 → 进行中 → 已关闭 推进；容量、计划点、完成点与阻塞项一屏可见。',
    'actions' => [
        CuiButton::render(['label' => '需求池', 'href' => '/rnd/requirements']),
        CuiButton::render(['label' => '发布管理', 'href' => '/rnd/releases']),
        CuiButton::render(['label' => '研发度量', 'href' => '/rnd/metrics']),
    ],
]);
if ($notice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($error !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>';
}
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';

echo '<div class="kpis">';
echo CuiKpi::render((string) count($iterations), '迭代总数', '全部项目');
echo CuiKpi::render((string) $activeCount, '进行中迭代', 'active');
echo CuiKpi::render(number_format($plannedTotal, 1), '计划点合计', '容量 ' . number_format($capacityTotal, 1));
echo CuiKpi::render(number_format($completedTotal, 1), '已完成点合计', '按迭代报告汇总');
echo '</div>';

// 新建迭代：字段名与 Router 契约保持一致。
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>新建迭代</h2><span>写入需要登录且具备 rnd.manage 权限 · 新建迭代默认进入计划中</span></div>';
echo '<form method="post" action="' . Cui::url('/rnd/iterations') . '" class="cat-filter">';
echo Cui::csrfField() . '<input type="hidden" name="return" value="/rnd/iterations">';
echo '<div class="filter-group"><span>所属项目</span><select class="input" name="project_id" required>';
foreach ($projectOptions as $projectId => $projectLabel) {
    echo '<option value="' . CuiHtml::e($projectId) . '">' . CuiHtml::e($projectLabel) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>迭代名称</span><input class="input" name="name" required maxlength="120" placeholder="如 Sprint 9 · 稳定性"></div>';
echo '<div class="filter-group"><span>迭代目标</span>';
$richName='goal'; $richValue=''; $richPlaceholder='本次迭代要达成的结果'; $richRows=2; $richIssueId=0; $richFieldKey=''; $richDisabled=false; $richNoUpload=true; require PLATFORM_PATH . '/views/components/rich-editor.php';
echo '</div>';
echo '<div class="filter-group"><span>容量点数</span><input class="input" name="capacity_points" type="number" min="0" step="0.5" value="20"></div>';
echo '<div class="filter-group"><span>开始日期</span><input class="input" name="start_date" type="date"></div>';
echo '<div class="filter-group"><span>结束日期</span><input class="input" name="end_date" type="date"></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '创建迭代', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>';
echo '</section>';

// 迭代列表：每行按当前状态给出 ITERATION_TRANSITIONS 中的合法下一状态按钮。
$iterationAlerts = [];
$rows = [];
foreach ($iterations as $iteration) {
    $iterationId = (string) ($iteration['id'] ?? '');
    $status = (string) ($iteration['status'] ?? '');
    $projectId = (string) ($iteration['project_id'] ?? '');
    $report = $iterationReports[$iterationId] ?? [];
    $committed = (float) ($report['committed'] ?? 0);
    $completed = (float) ($report['completed'] ?? 0);
    $remaining = (float) ($report['remaining'] ?? max(0, (float) ($iteration['planned_points'] ?? 0) - $completed));
    $blockers = is_array($report['blockers'] ?? null) ? $report['blockers'] : [];
    $warnings = is_array($report['warnings'] ?? null) ? $report['warnings'] : [];
    if ($blockers !== [] || $warnings !== []) {
        $iterationAlerts[] = ['iteration' => $iteration, 'blockers' => $blockers, 'warnings' => $warnings];
    }
    $percent = $committed > 0 ? (int) round(min(100, max(0, $completed / $committed * 100))) : 0;

    $progressHtml = '<span class="issue-mini-bar" role="img" aria-label="完成 ' . $percent . '%"><i style="width:' . $percent . '%"></i></span> '
        . '<span>' . CuiHtml::e(number_format($completed, 1)) . ' 点（' . $percent . '%）</span>'
        . '<br><span class="hint">剩余 ' . CuiHtml::e(number_format($remaining, 1)) . ' 点'
        . ((int) ($report['open_requirements'] ?? 0) > 0 ? ' · 未完成需求 ' . (int) ($report['open_requirements'] ?? 0) : '')
        . ((int) ($report['open_defects'] ?? 0) > 0 ? ' · 未关闭缺陷 ' . (int) ($report['open_defects'] ?? 0) : '')
        . '</span>';
    if ($blockers !== []) {
        $progressHtml .= '<br>' . CuiBadge::render('阻塞 ' . count($blockers), 'fail');
    }

    $transitionHtml = '';
    foreach ((array) (RndDeliveryEngine::ITERATION_TRANSITIONS[$status] ?? []) as $toStatus) {
        $toStatus = (string) $toStatus;
        $transitionHtml .= '<form method="post" action="' . Cui::url('/rnd/iterations/transition') . '">'
            . Cui::csrfField() . '<input type="hidden" name="return" value="/rnd/iterations">'
            . '<input type="hidden" name="id" value="' . CuiHtml::e($iterationId) . '">'
            . '<input type="hidden" name="to" value="' . CuiHtml::e($toStatus) . '">'
            . CuiButton::render(['label' => '→ ' . ($iterationStatusLabels[$toStatus] ?? $toStatus), 'size' => 'sm', 'type' => 'submit'])
            . '</form>';
    }
    if ($transitionHtml === '') {
        $transitionHtml = '<span class="hint">终态 · 无可迁移</span>';
    } else {
        $transitionHtml = '<div class="filter-actions">' . $transitionHtml . '</div>';
    }

    $goal = trim((string) ($iteration['goal'] ?? ''));
    $nameCell = '<b>' . CuiHtml::e((string) ($iteration['name'] ?? $iterationId)) . '</b>'
        . ($goal !== '' ? '<br><span class="hint">' . RichText::html($goal) . '</span>' : '');
    $range = implode(' ~ ', array_filter([
        trim((string) ($iteration['start_date'] ?? '')),
        trim((string) ($iteration['end_date'] ?? '')),
    ], static fn (string $dateValue): bool => $dateValue !== ''));

    $rows[] = [
        CuiHtml::e((string) ($iteration['iteration_no'] ?? $iterationId)),
        CuiHtml::e($projectNames[$projectId] ?? $projectId),
        ['html' => $nameCell],
        ['html' => CuiBadge::render($iterationStatusLabels[$status] ?? $status, $badgeKind($status))],
        CuiHtml::e(number_format((float) ($iteration['capacity_points'] ?? 0), 1)),
        CuiHtml::e(number_format((float) ($iteration['planned_points'] ?? 0), 1)),
        ['html' => $progressHtml],
        CuiHtml::e($range !== '' ? $range : '—'),
        ['html' => $transitionHtml],
    ];
}

echo '<section class="service-panel">';
echo '<div class="section-head"><h2>迭代列表</h2><span>共 ' . count($iterations) . ' 个迭代 · 进行中 ' . $activeCount . ' 个</span></div>';
echo CuiTable::render(
    ['迭代号', '项目', '名称 / 目标', '状态', '容量', '计划点', '完成进度', '起止日期', '状态迁移'],
    $rows,
    ['empty' => '暂无迭代，可在上方创建第一个迭代并安排容量。']
);
echo '</section>';

// 有阻塞项或告警时单独列区，提示迭代不可直接关闭。
if ($iterationAlerts !== []) {
    echo '<section class="service-panel">';
    echo '<div class="section-head"><h2>迭代阻塞与告警</h2><span>存在阻塞项时迭代不满足关闭条件</span></div>';
    foreach ($iterationAlerts as $iterationAlert) {
        $iteration = $iterationAlert['iteration'];
        echo '<div class="section-head"><h3>' . CuiHtml::e((string) ($iteration['iteration_no'] ?? '')) . ' · ' . CuiHtml::e((string) ($iteration['name'] ?? '')) . '</h3>'
            . '<span>阻塞 ' . count($iterationAlert['blockers']) . ' · 告警 ' . count($iterationAlert['warnings']) . '</span></div>';
        foreach ($iterationAlert['blockers'] as $blocker) {
            echo '<div class="alert alert-error" role="status">' . CuiHtml::e((string) $blocker) . '</div>';
        }
        foreach ($iterationAlert['warnings'] as $warning) {
            echo '<div class="alert alert-info" role="status">' . CuiHtml::e((string) $warning) . '</div>';
        }
    }
    echo '</section>';
}

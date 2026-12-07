<?php
declare(strict_types=1);

/**
 * 研发度量（/rnd/metrics）。
 *
 * 数据入口统一走 RndPageData::engine()：数据库可用时读仓储，否则回退演示数据。
 * 页面汇总 metrics() 的 velocity / throughput / defect_density / WIP / 发布就绪，
 * 并展示阶段漏斗（各阶段项目数与需求数）、需求状态分布、发布就绪统计与风险清单。
 */

$loaded = RndPageData::engine();
$engine = $loaded['engine'];
$isDemo = (bool) ($loaded['demo'] ?? false);
$notice = Cui::flash('rnd_notice');
$error = Cui::flash('rnd_error');

$metrics = $engine->metrics();
$projects = $engine->projects();
$requirements = $engine->requirements();
$releases = $engine->releases();

// 项目字典与「项目 → 阶段」映射：阶段漏斗按需求所属项目的阶段归集需求。
$projectNames = [];
$projectStage = [];
foreach ($projects as $project) {
    $projectId = (string) ($project['id'] ?? '');
    if ($projectId === '') {
        continue;
    }
    $projectNames[$projectId] = (string) ($project['name'] ?? $projectId);
    $projectStage[$projectId] = (string) ($project['stage'] ?? '');
}

// 阶段漏斗：阶段顺序以引擎 STAGES 为准，中文标签取 STAGE_LABELS。
$stageCodes = [];
$stageLabels = [];
foreach (RndDeliveryEngine::STAGES as $key => $value) {
    $stageCode = is_int($key) ? (string) $value : (string) $key;
    $stageCodes[] = $stageCode;
    $stageLabels[$stageCode] = is_int($key)
        ? (string) (RndDeliveryEngine::STAGE_LABELS[$stageCode] ?? $stageCode)
        : (string) $value;
}
$projectCountByStage = array_fill_keys($stageCodes, 0);
foreach ($projects as $project) {
    $stage = (string) ($project['stage'] ?? '');
    if (isset($projectCountByStage[$stage])) {
        $projectCountByStage[$stage]++;
    }
}
$requirementCountByStage = array_fill_keys($stageCodes, 0);
foreach ($requirements as $requirement) {
    $stage = $projectStage[(string) ($requirement['project_id'] ?? '')] ?? '';
    if (isset($requirementCountByStage[$stage])) {
        $requirementCountByStage[$stage]++;
    }
}
$requirementTotal = count($requirements);

// 需求状态分布：状态常量兼容「代码列表 / 代码 => 标签」两种写法。
$requirementStatusOptions = [];
foreach (RndDeliveryEngine::REQ_STATUSES as $key => $value) {
    if (is_int($key)) {
        $requirementStatusOptions[(string) $value] = RndPageData::requirementStatusLabel((string) $value);
    } else {
        $requirementStatusOptions[(string) $key] = (string) $value;
    }
}
$requirementCountByStatus = array_fill_keys(array_keys($requirementStatusOptions), 0);
foreach ($requirements as $requirement) {
    $status = (string) ($requirement['status'] ?? '');
    if (isset($requirementCountByStatus[$status])) {
        $requirementCountByStatus[$status]++;
    }
}

// 发布就绪统计：逐发布读取 releaseReadiness，汇总就绪数、平均分与阻断/警告。
$releaseStatusLabels = [
    'draft' => '草稿',
    'testing' => '测试中',
    'approved' => '已批准',
    'released' => '已发布',
    'cancelled' => '已取消',
];
$releaseReadiness = [];
$readyCount = 0;
$blockerTotal = 0;
$warningTotal = 0;
$scoreTotal = 0;
foreach ($releases as $release) {
    $releaseId = (string) ($release['id'] ?? '');
    try {
        $readiness = $engine->releaseReadiness($releaseId);
    } catch (Throwable) {
        $readiness = ['ready' => false, 'score' => 0, 'blockers' => ['就绪度计算失败，请检查发布数据'], 'warnings' => []];
    }
    $readiness['blockers'] = is_array($readiness['blockers'] ?? null) ? $readiness['blockers'] : [];
    $readiness['warnings'] = is_array($readiness['warnings'] ?? null) ? $readiness['warnings'] : [];
    $releaseReadiness[$releaseId] = $readiness;
    if (!empty($readiness['ready'])) {
        $readyCount++;
    }
    $blockerTotal += count($readiness['blockers']);
    $warningTotal += count($readiness['warnings']);
    $scoreTotal += (int) ($readiness['score'] ?? 0);
}
$averageScore = $releases !== [] ? (int) round($scoreTotal / count($releases)) : 0;

// 风险清单来自 dashboard()：标记阻断级风险，便于度量页直接暴露交付风险。
$dashboard = $engine->dashboard();
$risks = is_array($dashboard['risks'] ?? null) ? $dashboard['risks'] : [];
$riskTypeLabels = [
    'blocker_defect' => '阻断缺陷',
    'critical_defect' => '严重缺陷',
    'overdue_requirement' => '需求逾期',
    'gate_missing' => '阶段门缺失',
    'release_blocked' => '发布未就绪',
    'release' => '发布风险',
    'gate' => '阶段门',
    'requirement' => '需求风险',
    'iteration' => '迭代风险',
    'project' => '项目风险',
];
$highRiskCount = 0;
foreach ($risks as $risk) {
    $level = (string) ($risk['level'] ?? '');
    $type = (string) ($risk['type'] ?? '');
    if (in_array($level, ['blocker', 'critical', 'high', 'risk'], true) || $type === 'blocker_defect') {
        $highRiskCount++;
    }
}

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '研发管理', 'href' => '/rnd'],
    ['label' => '研发度量'],
]);
require PLATFORM_PATH . '/views/components/rnd-tabs.php';
echo CuiPageHeader::render([
    'title' => '研发度量',
    'subtitle' => 'velocity、吞吐量、缺陷密度、WIP、阶段漏斗与发布就绪度，用于评估研发节奏与交付风险。',
    'actions' => [
        CuiButton::render(['label' => '研发驾驶舱', 'href' => '/rnd']),
        CuiButton::render(['label' => '需求池', 'href' => '/rnd/requirements']),
        CuiButton::render(['label' => '缺陷管理', 'href' => '/rnd/defects']),
    ],
]);
if ($notice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($error !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>';
}
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';

// 核心度量 KPI：两行四列，口径与 RndDeliveryEngine::metrics() 一致。
echo '<div class="kpis">';
echo CuiKpi::render(number_format((float) ($metrics['velocity'] ?? 0), 1), '交付速率 velocity', '点 / 迭代');
echo CuiKpi::render((string) (int) ($metrics['throughput'] ?? 0), '吞吐量 throughput', '已交付需求');
echo CuiKpi::render(number_format((float) ($metrics['defect_density'] ?? 0), 2), '缺陷密度 defect density', '缺陷 / 需求');
echo CuiKpi::render((string) (int) ($metrics['wip'] ?? 0), '在制品 WIP', '进行中需求');
echo '</div>';
echo '<div class="kpis">';
echo CuiKpi::render(
    (string) (int) ($metrics['release_ready'] ?? 0) . ' / ' . (string) (int) ($metrics['release_total'] ?? 0),
    '发布就绪',
    '可发布 / 总数'
);
echo CuiKpi::render(
    (string) (int) ($metrics['requirements'] ?? 0),
    '需求总数',
    '已发布 ' . (int) ($metrics['released_requirements'] ?? 0)
);
echo CuiKpi::render(
    (string) (int) ($metrics['open_defects'] ?? 0),
    '未关闭缺陷',
    '阻断 ' . (int) ($metrics['blocker_defects'] ?? 0) . ' / 严重 ' . (int) ($metrics['critical_defects'] ?? 0)
);
echo CuiKpi::render(
    (string) (int) ($metrics['overdue_requirements'] ?? 0),
    '超期需求',
    '按截止日期'
);
echo '</div>';

// 阶段漏斗：同一阶段的项目数与需求数并排，需求占比用既有 issue-mini-bar 展示。
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>阶段漏斗</h2><span>项目阶段 ' . count($projects) . ' 个项目 · ' . $requirementTotal . ' 条需求</span></div>';
$stageRows = [];
foreach ($stageCodes as $stageCode) {
    $stageRequirementCount = (int) ($requirementCountByStage[$stageCode] ?? 0);
    $stagePercent = $requirementTotal > 0 ? (int) round($stageRequirementCount / $requirementTotal * 100) : 0;
    $stageRows[] = [
        CuiHtml::e($stageLabels[$stageCode]),
        CuiHtml::e((string) (int) ($projectCountByStage[$stageCode] ?? 0)),
        CuiHtml::e((string) $stageRequirementCount),
        ['html' => '<span class="issue-mini-bar" role="img" aria-label="需求占比 ' . $stagePercent . '%"><i style="width:' . $stagePercent . '%"></i></span> ' . $stagePercent . '%'],
    ];
}
echo CuiTable::render(['阶段', '项目数', '需求数', '需求占比'], $stageRows, ['empty' => '暂无阶段数据。']);
echo '</section>';

// 需求状态分布：按 REQ_STATUSES 顺序展示，便于识别需求积压位置。
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>需求状态分布</h2><span>需求总数 ' . $requirementTotal . ' 条</span></div>';
$statusRows = [];
foreach ($requirementStatusOptions as $statusCode => $statusLabel) {
    $statusCount = (int) ($requirementCountByStatus[$statusCode] ?? 0);
    $statusPercent = $requirementTotal > 0 ? (int) round($statusCount / $requirementTotal * 100) : 0;
    $statusRows[] = [
        CuiHtml::e($statusLabel),
        CuiHtml::e((string) $statusCount),
        ['html' => '<span class="issue-mini-bar" role="img" aria-label="需求占比 ' . $statusPercent . '%"><i style="width:' . $statusPercent . '%"></i></span> ' . $statusPercent . '%'],
    ];
}
echo CuiTable::render(['需求状态', '需求数', '占比'], $statusRows, ['empty' => '暂无需求数据。']);
echo '</section>';

// 发布就绪统计：汇总 + 逐发布 score，阻断/警告数量一览。
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>发布就绪统计</h2><span>共 ' . count($releases) . ' 个发布 · 阻断项 ' . $blockerTotal . ' · 警告 ' . $warningTotal . '</span></div>';
echo '<div class="stats">';
echo CuiStat::render((string) $readyCount, '就绪发布');
echo CuiStat::render((string) max(0, count($releases) - $readyCount), '未就绪发布');
echo CuiStat::render((string) $averageScore, '平均就绪分');
echo '</div>';
$releaseRows = [];
foreach ($releases as $release) {
    $releaseId = (string) ($release['id'] ?? '');
    $status = (string) ($release['status'] ?? '');
    $readiness = $releaseReadiness[$releaseId] ?? ['ready' => false, 'score' => 0, 'blockers' => [], 'warnings' => []];
    $ready = !empty($readiness['ready']);
    $releaseRows[] = [
        CuiHtml::e((string) ($release['version'] ?? $releaseId)) . ' · ' . CuiHtml::e((string) ($release['name'] ?? '')),
        CuiHtml::e($projectNames[(string) ($release['project_id'] ?? '')] ?? (string) ($release['project_id'] ?? '')),
        CuiHtml::e($releaseStatusLabels[$status] ?? $status),
        CuiHtml::e((int) ($readiness['score'] ?? 0) . ' / 100'),
        ['html' => CuiBadge::render($ready ? '可发布' : '未就绪', $ready ? 'ok' : 'fail')],
        CuiHtml::e((string) count($readiness['blockers'])) . ' 阻断 / ' . CuiHtml::e((string) count($readiness['warnings'])) . ' 警告',
    ];
}
echo CuiTable::render(['发布', '项目', '状态', '就绪分', '结果', '阻断 / 警告'], $releaseRows, ['empty' => '暂无发布数据。']);
echo '</section>';

// 风险清单：dashboard() 的 risks 直接展示，阻断级/高风险优先标注。
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>风险清单（含阻断）</h2><span>共 ' . count($risks) . ' 项 · 阻断 / 高风险 ' . $highRiskCount . ' 项</span></div>';
if ($risks === []) {
    echo '<p class="hint">暂无风险项：需求、缺陷、阶段门与发布检查均未发现阻断级问题。</p>';
} else {
    $levelLabels = ['blocker' => '阻断', 'critical' => '严重', 'high' => '高', 'medium' => '中', 'low' => '低'];
    $riskRows = [];
    foreach ($risks as $risk) {
        $level = (string) ($risk['level'] ?? '');
        $type = (string) ($risk['type'] ?? '');
        $isBlocker = in_array($level, ['blocker', 'critical', 'high', 'risk'], true) || $type === 'blocker_defect';
        $riskRows[] = [
            ['html' => CuiBadge::render($levelLabels[$level] ?? ($level !== '' ? $level : '提示'), $isBlocker ? 'fail' : 'warn')],
            CuiHtml::e($riskTypeLabels[$type] ?? $type),
            CuiHtml::e($projectNames[(string) ($risk['project_id'] ?? '')] ?? (string) ($risk['project_id'] ?? '—')),
            CuiHtml::e((string) ($risk['message'] ?? '')),
        ];
    }
    echo CuiTable::render(['等级', '类型', '项目', '风险说明'], $riskRows, ['empty' => '暂无风险项。']);
}
echo '</section>';

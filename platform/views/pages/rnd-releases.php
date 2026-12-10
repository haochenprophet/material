<?php
declare(strict_types=1);

/**
 * 研发发布管理（/rnd/releases）。
 *
 * 数据入口统一走 RndPageData::engine()：数据库可用时读仓储，否则回退演示数据。
 * 页面展示发布列表、releaseReadiness 的 score / blockers / warnings，以及新建与状态迁移入口；
 * 新建/迁移由 Router 处理，结果通过 rnd_notice / rnd_error 回显。
 */

$loaded = RndPageData::engine();
$engine = $loaded['engine'];
$isDemo = (bool) ($loaded['demo'] ?? false);
$notice = Cui::flash('rnd_notice');
$error = Cui::flash('rnd_error');

// 发布状态中文标签（引擎只提供迁移表，展示标签在本页维护）。
$releaseStatusLabels = [
    'draft' => '草稿',
    'testing' => '测试中',
    'approved' => '已批准',
    'released' => '已发布',
    'cancelled' => '已取消',
];

// 阶段门字典：新建表单下拉与列表展示共用，中文标签使用引擎的 STAGE_LABELS。
$gateOptions = [];
foreach (RndDeliveryEngine::STAGES as $key => $value) {
    $gateCode = is_int($key) ? (string) $value : (string) $key;
    $gateOptions[$gateCode] = is_int($key)
        ? (string) (RndDeliveryEngine::STAGE_LABELS[$gateCode] ?? $gateCode)
        : (string) $value;
}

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

// 每个发布取一次就绪度报告：score / blockers / warnings 直接来自 releaseReadiness。
$releases = $engine->releases();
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
        // 单条就绪度异常时降级为未就绪，保证整页仍可渲染。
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

// 状态 badge 配色：statusKind 的 info 映射到既有 badge-blue，避免出现未定义样式类。
$badgeKind = static function (string $status): string {
    $kind = RndPageData::statusKind($status);
    return $kind === 'info' ? 'blue' : $kind;
};

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '研发管理', 'href' => '/rnd'],
    ['label' => '发布管理'],
]);
require PLATFORM_PATH . '/views/components/rnd-tabs.php';
echo CuiPageHeader::render([
    'title' => '发布管理',
    'subtitle' => '发布按 草稿 → 测试 → 批准 → 发布 推进；就绪度综合需求状态、阻断/严重缺陷与阶段门评审。',
    'actions' => [
        CuiButton::render(['label' => '迭代管理', 'href' => '/rnd/iterations']),
        CuiButton::render(['label' => '缺陷管理', 'href' => '/rnd/defects']),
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
echo CuiKpi::render((string) count($releases), '发布总数', '全部项目');
echo CuiKpi::render((string) $readyCount, '就绪发布', 'ready');
echo CuiKpi::render((string) $averageScore, '平均就绪分', '满分 100');
echo CuiKpi::render((string) $blockerTotal, '阻断项合计', '警告 ' . $warningTotal);
echo '</div>';

// 新建发布：字段名与 Router 契约保持一致。
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>新建发布</h2><span>写入需要登录且具备 rnd.manage 权限 · 新建发布默认进入草稿</span></div>';
echo '<form method="post" action="' . Cui::url('/rnd/releases') . '" class="cat-filter">';
echo Cui::csrfField() . '<input type="hidden" name="return" value="/rnd/releases">';
echo '<div class="filter-group"><span>所属项目</span><select class="input" name="project_id" required>';
foreach ($projectOptions as $projectId => $projectLabel) {
    echo '<option value="' . CuiHtml::e($projectId) . '">' . CuiHtml::e($projectLabel) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>版本</span><input class="input" name="version" required maxlength="40" placeholder="如 v1.2.0"></div>';
echo '<div class="filter-group"><span>发布名称</span><input class="input" name="name" required maxlength="120" placeholder="如 多协议增强"></div>';
echo '<div class="filter-group"><span>阶段门</span><select class="input" name="gate">';
foreach ($gateOptions as $gateCode => $gateLabel) {
    echo '<option value="' . CuiHtml::e($gateCode) . '">' . CuiHtml::e($gateLabel) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>计划日期</span><input class="input" name="planned_date" type="date"></div>';
echo '<div class="filter-group"><span>备注</span>';
$richName='notes'; $richValue=''; $richPlaceholder='发布范围、已知风险、回滚方案'; $richRows=2; $richIssueId=0; $richFieldKey=''; $richDisabled=false; $richNoUpload=true; require PLATFORM_PATH . '/views/components/rich-editor.php';
echo '</div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '创建发布', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>';
echo '</section>';

// 发布列表：每行按当前状态给出 RELEASE_TRANSITIONS 中的合法下一状态按钮。
$rows = [];
foreach ($releases as $release) {
    $releaseId = (string) ($release['id'] ?? '');
    $status = (string) ($release['status'] ?? '');
    $projectId = (string) ($release['project_id'] ?? '');
    $releaseGate = (string) ($release['gate'] ?? '');
    $readiness = $releaseReadiness[$releaseId] ?? ['ready' => false, 'score' => 0, 'blockers' => [], 'warnings' => []];
    $blockers = $readiness['blockers'];
    $warnings = $readiness['warnings'];

    $transitionHtml = '';
    foreach ((array) (RndDeliveryEngine::RELEASE_TRANSITIONS[$status] ?? []) as $toStatus) {
        $toStatus = (string) $toStatus;
        $transitionHtml .= '<form method="post" action="' . Cui::url('/rnd/releases/transition') . '">'
            . Cui::csrfField() . '<input type="hidden" name="return" value="/rnd/releases">'
            . '<input type="hidden" name="id" value="' . CuiHtml::e($releaseId) . '">'
            . '<input type="hidden" name="to" value="' . CuiHtml::e($toStatus) . '">'
            . CuiButton::render(['label' => '→ ' . ($releaseStatusLabels[$toStatus] ?? $toStatus), 'size' => 'sm', 'type' => 'submit'])
            . '</form>';
    }
    if ($transitionHtml === '') {
        $transitionHtml = '<span class="hint">终态 · 无可迁移</span>';
    } else {
        $transitionHtml = '<div class="filter-actions">' . $transitionHtml . '</div>';
    }

    $ready = !empty($readiness['ready']);
    $scoreCell = '<b>' . (int) ($readiness['score'] ?? 0) . '</b>/100<br>'
        . CuiBadge::render($ready ? '可发布' : '未就绪', $ready ? 'ok' : 'fail');
    $versionCell = '<b>' . CuiHtml::e((string) ($release['version'] ?? '')) . '</b>'
        . '<br><span class="hint">' . CuiHtml::e((string) ($release['name'] ?? '')) . '</span>';
    $blockerCell = $blockers === []
        ? '<span class="hint">无</span>'
        : CuiBadge::render((string) count($blockers) . ' 项', 'fail');
    $warningCell = $warnings === []
        ? '<span class="hint">无</span>'
        : CuiBadge::render((string) count($warnings) . ' 项', 'warn');

    $rows[] = [
        CuiHtml::e((string) ($release['release_no'] ?? $releaseId)),
        CuiHtml::e($projectNames[$projectId] ?? $projectId),
        ['html' => $versionCell],
        ['html' => CuiBadge::render($releaseStatusLabels[$status] ?? $status, $badgeKind($status))],
        CuiHtml::e($gateOptions[$releaseGate] ?? (RndDeliveryEngine::STAGE_LABELS[$releaseGate] ?? $releaseGate)),
        CuiHtml::e(trim((string) ($release['planned_date'] ?? '')) !== '' ? (string) $release['planned_date'] : '—'),
        ['html' => $scoreCell],
        ['html' => $blockerCell],
        ['html' => $warningCell],
        ['html' => $transitionHtml],
    ];
}

echo '<section class="service-panel">';
echo '<div class="section-head"><h2>发布列表</h2><span>共 ' . count($releases) . ' 个发布 · 就绪 ' . $readyCount . ' 个 · 平均分 ' . $averageScore . '</span></div>';
echo CuiTable::render(
    ['发布号', '项目', '版本 / 名称', '状态', '阶段门', '计划日期', '就绪分', '阻断', '警告', '状态迁移'],
    $rows,
    ['empty' => '暂无发布，可在上方创建第一个发布并检查就绪度。']
);
echo '</section>';

// 就绪度明细：逐发布展示 score / blockers / warnings，便于发布前逐项确认。
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>发布就绪度明细</h2><span>需求未验证、阻断/严重缺陷未关闭、门评审未通过都会形成阻断项</span></div>';
if ($releases === []) {
    echo '<p class="hint">暂无发布记录；创建发布后在此查看就绪度明细。</p>';
} else {
    foreach ($releases as $release) {
        $releaseId = (string) ($release['id'] ?? '');
        $readiness = $releaseReadiness[$releaseId] ?? ['ready' => false, 'score' => 0, 'blockers' => [], 'warnings' => []];
        $ready = !empty($readiness['ready']);
        echo '<div class="section-head"><h3>' . CuiHtml::e((string) ($release['version'] ?? $releaseId)) . ' · ' . CuiHtml::e((string) ($release['name'] ?? '')) . '</h3>'
            . '<span>就绪分 ' . (int) ($readiness['score'] ?? 0) . '/100 · '
            . CuiBadge::render($ready ? '可发布' : '未就绪', $ready ? 'ok' : 'fail')
            . '</span></div>';
        if (!empty($readiness['blockers'])) {
            echo '<div class="alert alert-error" role="status"><b>阻断项（' . count($readiness['blockers']) . '）</b>：'
                . CuiHtml::e(implode('；', array_map('strval', $readiness['blockers']))) . '</div>';
        }
        if (!empty($readiness['warnings'])) {
            echo '<div class="alert alert-info" role="status"><b>警告（' . count($readiness['warnings']) . '）</b>：'
                . CuiHtml::e(implode('；', array_map('strval', $readiness['warnings']))) . '</div>';
        }
        if (empty($readiness['blockers']) && empty($readiness['warnings'])) {
            echo '<p class="hint">无阻断项与警告，发布检查通过。</p>';
        }
    }
}
echo '</section>';

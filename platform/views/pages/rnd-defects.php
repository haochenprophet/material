<?php
declare(strict_types=1);

/**
 * 研发缺陷管理（/rnd/defects）。
 *
 * 数据入口统一走 RndPageData::engine()：数据库可用时读仓储，否则回退演示数据。
 * 页面提供按严重级聚合的 KPI、缺陷列表、新建缺陷与缺陷状态迁移入口；
 * 新建/迁移由 Router 处理，结果通过 rnd_notice / rnd_error 回显。
 */

$loaded = RndPageData::engine();
$engine = $loaded['engine'];
$isDemo = (bool) ($loaded['demo'] ?? false);
$notice = Cui::flash('rnd_notice');
$error = Cui::flash('rnd_error');

// 引擎常量可能为「代码列表」或「代码 => 标签」，统一整理成代码 => 中文（严重级中文用 RndPageData）。
$severityOptions = [];
foreach (RndDeliveryEngine::SEVERITIES as $key => $value) {
    if (is_int($key)) {
        $severityOptions[(string) $value] = RndPageData::severityLabel((string) $value);
    } else {
        $severityOptions[(string) $key] = (string) $value;
    }
}

// 项目与需求字典：项目下拉、关联需求展示共用。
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
$requirementNames = [];
foreach ($engine->requirements() as $requirement) {
    $requirementId = (string) ($requirement['id'] ?? '');
    if ($requirementId !== '') {
        $requirementNames[$requirementId] = (string) ($requirement['title'] ?? $requirementId);
    }
}

// 严重级计数：全部缺陷与未关闭缺陷分开统计，KPI 同时展示规模与存量。
$defects = $engine->defects();
$severityCounts = array_fill_keys(array_keys($severityOptions), 0);
$severityOpenCounts = array_fill_keys(array_keys($severityOptions), 0);
$openDefects = 0;
foreach ($defects as $defect) {
    $severity = (string) ($defect['severity'] ?? '');
    $status = (string) ($defect['status'] ?? '');
    $isOpen = !in_array($status, ['closed', 'rejected'], true);
    if (isset($severityCounts[$severity])) {
        $severityCounts[$severity]++;
        if ($isOpen) {
            $severityOpenCounts[$severity]++;
        }
    }
    if ($isOpen) {
        $openDefects++;
    }
}

// 状态/严重级 badge 配色：statusKind 的 info 映射到既有 badge-blue，避免出现未定义样式类。
$badgeKind = static function (string $status): string {
    $kind = RndPageData::statusKind($status);
    return $kind === 'info' ? 'blue' : $kind;
};
$severityKind = static function (string $severity): string {
    return match ($severity) {
        'blocker', 'critical' => 'fail',
        'major' => 'warn',
        'minor' => 'blue',
        default => '',
    };
};

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '研发管理', 'href' => '/rnd'],
    ['label' => '缺陷管理'],
]);
require PLATFORM_PATH . '/views/components/rnd-tabs.php';
echo CuiPageHeader::render([
    'title' => '缺陷管理',
    'subtitle' => '缺陷按 待处理 → 分诊 → 修复 → 验证 → 关闭 闭环；阻断/严重级缺陷会阻断发布就绪度。',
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

// 顶部按严重级统计 KPI（每张卡片同时给出未关闭存量）。
echo '<div class="kpis">';
foreach ($severityOptions as $severityCode => $severityLabel) {
    echo CuiKpi::render(
        (string) (int) ($severityCounts[$severityCode] ?? 0),
        $severityLabel . ' 缺陷',
        '未关闭 ' . (int) ($severityOpenCounts[$severityCode] ?? 0)
    );
}
echo '</div>';

// 新建缺陷：字段名与 Router 契约保持一致。
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>新建缺陷</h2><span>写入需要登录且具备 rnd.manage 权限 · 提交后回到缺陷管理</span></div>';
echo '<form method="post" action="' . Cui::url('/rnd/defects') . '" class="cat-filter">';
echo Cui::csrfField() . '<input type="hidden" name="return" value="/rnd/defects">';
echo '<div class="filter-group"><span>所属项目</span><select class="input" name="project_id" required>';
foreach ($projectOptions as $projectId => $projectLabel) {
    echo '<option value="' . CuiHtml::e($projectId) . '">' . CuiHtml::e($projectLabel) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>标题</span><input class="input" name="title" required maxlength="160" placeholder="一句话描述缺陷现象"></div>';
echo '<div class="filter-group"><span>严重级</span><select class="input" name="severity">';
foreach ($severityOptions as $severityCode => $severityLabel) {
    echo '<option value="' . CuiHtml::e($severityCode) . '">' . CuiHtml::e($severityLabel) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>负责人</span><input class="input" name="owner" maxlength="80" placeholder="负责人姓名"></div>';
echo '<div class="filter-group"><span>发现版本</span><input class="input" name="found_in_release" maxlength="40" placeholder="如 v1.0.0-rc1"></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '创建缺陷', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>';
echo '</section>';

// 缺陷列表：每行按当前状态给出 DEFECT_TRANSITIONS 中的合法下一状态按钮。
$rows = [];
foreach ($defects as $defect) {
    $defectId = (string) ($defect['id'] ?? '');
    $status = (string) ($defect['status'] ?? '');
    $severity = (string) ($defect['severity'] ?? '');
    $projectId = (string) ($defect['project_id'] ?? '');
    $requirementId = (string) ($defect['requirement_id'] ?? '');

    $transitionHtml = '';
    foreach ((array) (RndDeliveryEngine::DEFECT_TRANSITIONS[$status] ?? []) as $toStatus) {
        $toStatus = (string) $toStatus;
        $transitionHtml .= '<form method="post" action="' . Cui::url('/rnd/defects/transition') . '">'
            . Cui::csrfField() . '<input type="hidden" name="return" value="/rnd/defects">'
            . '<input type="hidden" name="id" value="' . CuiHtml::e($defectId) . '">'
            . '<input type="hidden" name="to" value="' . CuiHtml::e($toStatus) . '">'
            . CuiButton::render(['label' => '→ ' . RndPageData::defectStatusLabel($toStatus), 'size' => 'sm', 'type' => 'submit'])
            . '</form>';
    }
    if ($transitionHtml === '') {
        $transitionHtml = '<span class="hint">终态 · 无可迁移</span>';
    } else {
        $transitionHtml = '<div class="filter-actions">' . $transitionHtml . '</div>';
    }

    $foundInRelease = trim((string) ($defect['found_in_release'] ?? ''));
    $resolvedInRelease = trim((string) ($defect['resolved_in_release'] ?? ''));
    $releaseCell = $foundInRelease !== '' ? $foundInRelease : '—';
    if ($resolvedInRelease !== '') {
        $releaseCell = '<span>' . CuiHtml::e($foundInRelease !== '' ? $foundInRelease : '—') . '</span><br><span class="hint">修复于 ' . CuiHtml::e($resolvedInRelease) . '</span>';
    } else {
        $releaseCell = CuiHtml::e($releaseCell);
    }

    $rows[] = [
        CuiHtml::e((string) ($defect['defect_no'] ?? $defectId)),
        CuiHtml::e($projectNames[$projectId] ?? $projectId),
        CuiHtml::e((string) ($defect['title'] ?? '')),
        CuiHtml::e($requirementNames[$requirementId] ?? '—'),
        ['html' => CuiBadge::render(RndPageData::severityLabel($severity), $severityKind($severity))],
        ['html' => CuiBadge::render(RndPageData::defectStatusLabel($status), $badgeKind($status))],
        CuiHtml::e((string) ($defect['owner'] ?? '—')),
        ['html' => $releaseCell],
        ['html' => $transitionHtml],
    ];
}

echo '<section class="service-panel">';
echo '<div class="section-head"><h2>缺陷列表</h2><span>共 ' . count($defects) . ' 条 · 未关闭 ' . $openDefects . ' 条</span></div>';
echo CuiTable::render(
    ['缺陷号', '项目', '标题', '关联需求', '严重级', '状态', '负责人', '发现 / 修复版本', '状态迁移'],
    $rows,
    ['empty' => '暂无缺陷记录，可在上方新建缺陷；新建后从「待处理」开始分诊。']
);
echo '</section>';

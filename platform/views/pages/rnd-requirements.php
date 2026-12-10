<?php
declare(strict_types=1);

/**
 * 研发需求池（/rnd/requirements）。
 *
 * 数据入口统一走 RndPageData::engine()：数据库可用时读仓储，否则回退演示数据。
 * 本页只负责展示、筛选与迁移入口；新建/迁移由 Router 处理，结果通过 rnd_notice / rnd_error 回显。
 * 所有动态输出经 CuiHtml::e() 或 Cui* 组件转义。
 */

$loaded = RndPageData::engine();
$engine = $loaded['engine'];
$isDemo = (bool) ($loaded['demo'] ?? false);
$notice = Cui::flash('rnd_notice');
$error = Cui::flash('rnd_error');

// 引擎状态常量可能是「代码列表」或「代码 => 标签」两种写法，统一整理成代码 => 中文。
$statusOptions = [];
foreach (RndDeliveryEngine::REQ_STATUSES as $key => $value) {
    if (is_int($key)) {
        $statusOptions[(string) $value] = RndPageData::requirementStatusLabel((string) $value);
    } else {
        $statusOptions[(string) $key] = (string) $value;
    }
}
$priorityOptions = [];
foreach (RndDeliveryEngine::PRIORITIES as $key => $value) {
    if (is_int($key)) {
        $priorityOptions[(string) $value] = RndPageData::priorityLabel((string) $value);
    } else {
        $priorityOptions[(string) $key] = (string) $value;
    }
}

// GET 筛选：状态/优先级非法取值统一归零，避免回显脏数据。
$filters = [
    'status' => trim((string) ($_GET['status'] ?? '')),
    'priority' => trim((string) ($_GET['priority'] ?? '')),
];
if (!isset($statusOptions[$filters['status']])) {
    $filters['status'] = '';
}
if (!isset($priorityOptions[$filters['priority']])) {
    $filters['priority'] = '';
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

// 需求列表与状态计数（计数基于全量，筛选只影响表格行）。
$requirements = $engine->requirements();
$statusCounts = array_fill_keys(array_keys($statusOptions), 0);
foreach ($requirements as $requirement) {
    $statusCode = (string) ($requirement['status'] ?? '');
    if (isset($statusCounts[$statusCode])) {
        $statusCounts[$statusCode]++;
    }
}
$filtered = array_values(array_filter($requirements, static function (array $requirement) use ($filters): bool {
    if ($filters['status'] !== '' && (string) ($requirement['status'] ?? '') !== $filters['status']) {
        return false;
    }
    if ($filters['priority'] !== '' && (string) ($requirement['priority'] ?? '') !== $filters['priority']) {
        return false;
    }
    return true;
}));

// 保留当前筛选条件的站内地址：状态 chips 切换时保留优先级，反之亦然。
$listUrl = static function (array $overrides = []) use ($filters): string {
    $query = array_merge($filters, $overrides);
    $query = array_filter($query, static fn ($value): bool => (string) $value !== '');
    return '/rnd/requirements' . ($query === [] ? '' : '?' . http_build_query($query));
};

$metrics = $engine->metrics();

// 状态/严重级 badge 配色：statusKind 的 info 映射到既有 badge-blue，避免出现未定义样式类。
$badgeKind = static function (string $status): string {
    $kind = RndPageData::statusKind($status);
    return $kind === 'info' ? 'blue' : $kind;
};

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '研发管理', 'href' => '/rnd'],
    ['label' => '需求池'],
]);
require PLATFORM_PATH . '/views/components/rnd-tabs.php';
echo CuiPageHeader::render([
    'title' => '需求池',
    'subtitle' => '需求按 草稿 → 评审 → 批准 → 开发 → 验证 → 发布 闭环推进；支持按状态、优先级筛选，并逐条给出合法迁移动作。',
    'actions' => [
        CuiButton::render(['label' => '缺陷管理', 'href' => '/rnd/defects']),
        CuiButton::render(['label' => '迭代管理', 'href' => '/rnd/iterations']),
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
echo CuiKpi::render((string) count($requirements), '需求总数', '全部项目');
echo CuiKpi::render((string) ($statusCounts['review'] ?? 0), '评审中', '待评审决策');
echo CuiKpi::render((string) ($statusCounts['in_dev'] ?? 0), '开发中', '正在实现');
echo CuiKpi::render((string) (($statusCounts['verified'] ?? 0) + ($statusCounts['released'] ?? 0)), '已验证 / 已发布', '可进入发布');
echo '</div>';

// 筛选面板：表单 + 状态快捷 chips；chips 切换时保留优先级条件。
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>筛选需求</h2><span>筛选条件写入地址栏，可收藏或分享</span></div>';
echo '<form method="get" action="' . Cui::url('/rnd/requirements') . '" class="cat-filter">';
echo '<div class="filter-group"><span>状态</span><select class="input" name="status">';
echo '<option value="">全部状态</option>';
foreach ($statusOptions as $statusCode => $statusLabel) {
    echo '<option value="' . CuiHtml::e($statusCode) . '"' . ($filters['status'] === $statusCode ? ' selected' : '') . '>' . CuiHtml::e($statusLabel) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>优先级</span><select class="input" name="priority">';
echo '<option value="">全部优先级</option>';
foreach ($priorityOptions as $priorityCode => $priorityLabel) {
    echo '<option value="' . CuiHtml::e($priorityCode) . '"' . ($filters['priority'] === $priorityCode ? ' selected' : '') . '>' . CuiHtml::e($priorityLabel) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '筛选', 'variant' => 'primary', 'type' => 'submit']) . '<a class="btn" href="' . Cui::url('/rnd/requirements') . '">重置</a></div>';
echo '</form>';

$chips = [[
    'label' => '全部 ' . count($requirements),
    'href' => $listUrl(['status' => '']),
    'active' => $filters['status'] === '',
]];
foreach ($statusOptions as $statusCode => $statusLabel) {
    $chips[] = [
        'label' => $statusLabel . ' ' . (int) ($statusCounts[$statusCode] ?? 0),
        'href' => $listUrl(['status' => $statusCode]),
        'active' => $filters['status'] === $statusCode,
    ];
}
echo CuiChips::render($chips);
echo '</section>';

// 新建需求：字段名与 Router 契约保持一致。
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>新建需求</h2><span>写入需要登录且具备 rnd.manage 权限 · 提交后回到需求池</span></div>';
echo '<form method="post" action="' . Cui::url('/rnd/requirements') . '" class="cat-filter">';
echo Cui::csrfField() . '<input type="hidden" name="return" value="/rnd/requirements">';
echo '<div class="filter-group"><span>所属项目</span><select class="input" name="project_id" required>';
foreach ($projectOptions as $projectId => $projectLabel) {
    echo '<option value="' . CuiHtml::e($projectId) . '">' . CuiHtml::e($projectLabel) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>标题</span><input class="input" name="title" required maxlength="160" placeholder="一句话说明需求"></div>';
echo '<div class="filter-group"><span>优先级</span><select class="input" name="priority">';
foreach ($priorityOptions as $priorityCode => $priorityLabel) {
    echo '<option value="' . CuiHtml::e($priorityCode) . '">' . CuiHtml::e($priorityLabel) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>负责人</span><input class="input" name="owner" maxlength="80" placeholder="负责人姓名"></div>';
echo '<div class="filter-group"><span>估算点数</span><input class="input" name="estimate_points" type="number" min="0" step="0.5" value="3"></div>';
echo '<div class="filter-group"><span>验收标准</span>';
$richName='acceptance_criteria'; $richValue=''; $richPlaceholder='可验证的验收口径'; $richRows=2; $richIssueId=0; $richFieldKey=''; $richDisabled=false; $richNoUpload=true; require PLATFORM_PATH . '/views/components/rich-editor.php';
echo '</div>';
echo '<div class="filter-group"><span>截止日期</span><input class="input" name="due_date" type="date"></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '创建需求', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>';
echo '</section>';

// 需求列表：每行按当前状态给出 REQ_TRANSITIONS 中的合法下一状态按钮。
$rows = [];
foreach ($filtered as $requirement) {
    $requirementId = (string) ($requirement['id'] ?? '');
    $status = (string) ($requirement['status'] ?? '');
    $priority = (string) ($requirement['priority'] ?? '');
    $projectId = (string) ($requirement['project_id'] ?? '');

    $transitionHtml = '';
    foreach ((array) (RndDeliveryEngine::REQ_TRANSITIONS[$status] ?? []) as $toStatus) {
        $toStatus = (string) $toStatus;
        $transitionHtml .= '<form method="post" action="' . Cui::url('/rnd/requirements/transition') . '">'
            . Cui::csrfField() . '<input type="hidden" name="return" value="/rnd/requirements">'
            . '<input type="hidden" name="id" value="' . CuiHtml::e($requirementId) . '">'
            . '<input type="hidden" name="to" value="' . CuiHtml::e($toStatus) . '">'
            . CuiButton::render(['label' => '→ ' . RndPageData::requirementStatusLabel($toStatus), 'size' => 'sm', 'type' => 'submit'])
            . '</form>';
    }
    if ($transitionHtml === '') {
        $transitionHtml = '<span class="hint">终态 · 无可迁移</span>';
    } else {
        $transitionHtml = '<div class="filter-actions">' . $transitionHtml . '</div>';
    }

    $points = $requirement['estimate_points'] ?? null;
    $priorityKind = match ($priority) {
        'p0' => 'fail',
        'p1' => 'warn',
        'p2' => 'blue',
        default => '',
    };

    $rows[] = [
        CuiHtml::e((string) ($requirement['req_no'] ?? $requirementId)),
        CuiHtml::e($projectNames[$projectId] ?? $projectId),
        CuiHtml::e((string) ($requirement['title'] ?? '')),
        ['html' => CuiBadge::render(RndPageData::priorityLabel($priority), $priorityKind)],
        ['html' => CuiBadge::render(RndPageData::requirementStatusLabel($status), $badgeKind($status))],
        CuiHtml::e((string) ($requirement['owner'] ?? '—')),
        CuiHtml::e($points === null || $points === '' ? '—' : (string) $points),
        CuiHtml::e((string) ($requirement['due_date'] ?? '—')),
        ['html' => $transitionHtml],
    ];
}

echo '<section class="service-panel">';
echo '<div class="section-head"><h2>需求列表</h2><span>共 ' . count($requirements) . ' 条 · 筛选后 ' . count($filtered) . ' 条</span></div>';
echo CuiTable::render(
    ['需求号', '项目', '标题', '优先级', '状态', '负责人', '点数', '截止', '状态迁移'],
    $rows,
    ['empty' => '没有符合筛选条件的需求，可调整筛选或在上方新建需求。']
);
echo '</section>';

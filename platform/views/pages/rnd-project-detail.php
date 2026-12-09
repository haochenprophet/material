<?php
declare(strict_types=1);
/**
 * 研发项目详情（GET /rnd/projects/{id}）。
 *
 * 数据入口 RndPageData::engine()：有库读仓储，无库回退演示数据并提示。
 * 深链不存在时渲染 CuiEmpty 并返回项目列表；所有动态输出经 CuiHtml::e() 转义。
 */

$rndLoaded = RndPageData::engine();
$rndEngine = $rndLoaded['engine'];

// 路由参数兼容：数据库自增 ID（如 1）与演示数据字符串 ID（如 1/2/3）都可能出现；
// 先保留原始值用于精确匹配，再按页面约定做 (int) 强转。
$rndRawId = (string) ($id ?? '');
$id = (int) ($id ?? 0);

$rndProject = null;
try {
    if ($rndRawId !== '') {
        $rndProject = $rndEngine->project($rndRawId);
    }
} catch (InvalidArgumentException) {
    $rndProject = null;
}
if ($rndProject === null && $id > 0) {
    try {
        $rndProject = $rndEngine->project((string) $id);
    } catch (InvalidArgumentException) {
        $rndProject = null;
    }
}
if ($rndProject === null) {
    // 先查项目列表兜底：演示数据用 1/2/3，数据库用自增数字，两种口径都可命中。
    foreach ($rndEngine->projects() as $rndCandidate) {
        $rndCandidateId = (string) ($rndCandidate['id'] ?? '');
        if ($rndCandidateId !== '' && ($rndCandidateId === $rndRawId || ($id > 0 && $rndCandidateId === (string) $id))) {
            $rndProject = $rndCandidate;
            break;
        }
        if ($id > 0 && preg_match('/(\d+)$/', $rndCandidateId, $rndDigits) === 1 && (int) $rndDigits[1] === $id) {
            $rndProject = $rndCandidate;
            break;
        }
    }
    if ($rndProject !== null) {
        try {
            // 列表项可能缺少 stage_label / health，再取一次完整项目视图。
            $rndProject = $rndEngine->project((string) ($rndProject['id'] ?? ''));
        } catch (InvalidArgumentException) {
            // 保留列表项，缺失字段按默认值展示。
        }
    }
}

$rndNotice = Cui::flash('rnd_notice');
$rndError = Cui::flash('rnd_error');
$rndDemo = ($rndLoaded['demo'] ?? false) === true;

if (!is_array($rndProject) || $rndProject === []) {
    echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '研发管理'], ['label' => '研发项目', 'href' => '/rnd/projects'], ['label' => '项目不存在']]);
    require PLATFORM_PATH . '/views/components/rnd-tabs.php';
    if ($rndNotice !== null) {
        echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($rndNotice) . '</div>';
    }
    if ($rndError !== null) {
        echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($rndError) . '</div>';
    }
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';
    echo CuiEmpty::render(
        '项目不存在',
        '请从研发项目列表进入，或确认项目编号是否正确。',
        CuiButton::render(['label' => '返回研发项目', 'icon' => 'back', 'href' => '/rnd/projects'])
    );
    return;
}

$rndTypeLabels = ['npi' => 'NPI 新产品导入', 'ipd' => 'IPD 集成产品开发', 'platform' => '平台建设', 'prestudy' => '预研'];
$rndStageLabels = RndDeliveryEngine::STAGE_LABELS;
$rndProjectStatusLabels = ['active' => '进行中', 'paused' => '已暂停', 'closed' => '已关闭'];
$rndProjectStatusKinds = ['active' => 'ok', 'paused' => 'warn', 'closed' => 'blue'];
$rndIterationStatusLabels = ['planned' => '计划中', 'active' => '进行中', 'closed' => '已关闭', 'cancelled' => '已取消'];
$rndIterationStatusKinds = ['planned' => 'blue', 'active' => 'ok', 'closed' => '', 'cancelled' => 'warn'];
$rndReleaseStatusLabels = ['draft' => '草稿', 'testing' => '测试中', 'approved' => '已批准', 'released' => '已发布', 'cancelled' => '已取消'];
$rndReleaseStatusKinds = ['draft' => 'blue', 'testing' => 'warn', 'approved' => 'ok', 'released' => 'ok', 'cancelled' => 'warn'];
$rndLevelLabels = ['healthy' => '健康', 'watch' => '关注', 'risk' => '风险'];
$rndLevelKinds = ['healthy' => 'ok', 'watch' => 'warn', 'risk' => 'fail'];
$rndGateStatusLabels = ['approved' => '已通过', 'rejected' => '已驳回', 'pending' => '待评审', 'missing' => '未评审'];
$rndGateStatusKinds = ['approved' => 'ok', 'rejected' => 'fail', 'pending' => 'warn', 'missing' => ''];
$rndSeverityKinds = ['blocker' => 'fail', 'critical' => 'fail', 'major' => 'warn', 'minor' => 'blue'];
$rndPriorityKinds = ['p0' => 'fail', 'p1' => 'warn', 'p2' => 'blue', 'p3' => ''];
$rndEntityLabels = ['project' => '项目', 'requirement' => '需求', 'defect' => '缺陷', 'iteration' => '迭代', 'release' => '发布', 'gate' => '阶段门'];
$rndActionLabels = ['created' => '创建', 'started' => '启动', 'updated' => '更新', 'approved' => '通过', 'rejected' => '驳回', 'closed' => '关闭', 'verified' => '验证通过', 'verifying' => '验证中', 'fixing' => '修复中', 'triage' => '分诊中', 'released' => '已发布'];

/** 状态 → 徽标色（RndPageData::statusKind 的 info 映射到既有 badge-blue）。 */
$rndKind = static function (string $status): string {
    $kind = RndPageData::statusKind($status);
    return $kind === 'info' ? 'blue' : $kind;
};
/** 数组 → 可读文本（阻断项 / 提示项）。 */
$rndJoin = static function (mixed $items): string {
    if (!is_array($items) || $items === []) {
        return '—';
    }
    return implode('；', array_map(static fn ($item): string => (string) $item, $items));
};
/** 金额（分 → 元）。 */
$rndMoney = static function (int $cents): string {
    return '¥' . number_format($cents / 100, 2);
};
$rndCanViewFinance = RndVisibilityPolicy::canViewAllFinance(Auth::role());
/** 事件时间：完整日期取「月-日 时:分」。 */
$rndTimeLabel = static function (string $at): string {
    $at = trim($at);
    if ($at === '') {
        return '—';
    }
    return strlen($at) >= 16 ? substr($at, 5, 11) : $at;
};

// ---- 项目基础信息 ----
$rndProjectId = (string) ($rndProject['id'] ?? '');
$rndProjectNo = (string) ($rndProject['project_no'] ?? $rndProjectId);
$rndProjectName = (string) ($rndProject['name'] ?? '研发项目');
$rndProjectType = (string) ($rndProject['project_type'] ?? '');
$rndProjectStage = (string) ($rndProject['stage'] ?? '');
$rndProjectStatus = (string) ($rndProject['status'] ?? 'active');
$rndOwner = (string) ($rndProject['owner'] ?? '');
$rndStartDate = (string) ($rndProject['start_date'] ?? '');
$rndTargetDate = (string) ($rndProject['target_date'] ?? '');
$rndBudget = (int) ($rndProject['budget_cents'] ?? 0);
$rndSpent = (int) ($rndProject['spent_cents'] ?? 0);
$rndBudgetPct = $rndBudget > 0 ? (int) round($rndSpent / $rndBudget * 100) : 0;
$rndStageText = (string) ($rndProject['stage_label'] ?? ($rndStageLabels[$rndProjectStage] ?? $rndProjectStage));
$rndTypeText = $rndTypeLabels[$rndProjectType] ?? ($rndProjectType !== '' ? strtoupper($rndProjectType) : '—');
$rndStatusText = $rndProjectStatusLabels[$rndProjectStatus] ?? $rndProjectStatus;

$rndHealth = is_array($rndProject['health'] ?? null) ? $rndProject['health'] : [];
if ($rndHealth === []) {
    try {
        $rndHealth = $rndEngine->projectHealth($rndProjectId);
    } catch (Throwable) {
        $rndHealth = [];
    }
}
$rndHealthScore = (int) ($rndHealth['score'] ?? 0);
$rndHealthLevel = (string) ($rndHealth['level'] ?? '');

// ---- 明细集合（引擎契约：传入项目 ID 过滤） ----
$rndRequirements = $rndEngine->requirements($rndProjectId);
$rndDefects = $rndEngine->defects($rndProjectId);
$rndIterations = $rndEngine->iterations($rndProjectId);
$rndReleases = $rndEngine->releases($rndProjectId);
$rndTimeline = $rndEngine->timeline($rndProjectId);

// 迭代 / 发布名称索引（需求行只存 ID）。
$rndIterationNames = [];
foreach ($rndEngine->iterations() as $rndIterationRow) {
    $rndIterationNames[(string) ($rndIterationRow['id'] ?? '')] = (string) ($rndIterationRow['name'] ?? $rndIterationRow['iteration_no'] ?? '');
}
$rndReleaseNames = [];
foreach ($rndEngine->releases() as $rndReleaseRow) {
    $rndReleaseNames[(string) ($rndReleaseRow['id'] ?? '')] = (string) ($rndReleaseRow['version'] ?? $rndReleaseRow['name'] ?? '');
}

// ---- 阶段门就绪度（五个阶段） ----
$rndGateData = [];
$rndGateReadyCount = 0;
foreach (array_keys($rndStageLabels) as $rndStage) {
    try {
        $rndGate = $rndEngine->gateReadiness($rndProjectId, (string) $rndStage);
    } catch (Throwable) {
        $rndGate = [];
    }
    $rndGateStatus = (string) ($rndGate['status'] ?? 'missing');
    $rndGateReady = !empty($rndGate['ready']);
    if ($rndGateReady) {
        $rndGateReadyCount++;
    }
    $rndGateData[] = [
        'label' => (string) ($rndStageLabels[$rndStage] ?? $rndStage),
        'status' => $rndGateStatus,
        'ready' => $rndGateReady,
        'blockers' => $rndJoin($rndGate['blockers'] ?? []),
        'warnings' => $rndJoin($rndGate['warnings'] ?? []),
    ];
}

// ---- 发布就绪度 ----
$rndReleaseData = [];
$rndReleaseReadyCount = 0;
foreach ($rndReleases as $rndRelease) {
    try {
        $rndReadiness = $rndEngine->releaseReadiness((string) ($rndRelease['id'] ?? ''));
    } catch (Throwable) {
        $rndReadiness = [];
    }
    $rndReady = !empty($rndReadiness['ready']);
    if ($rndReady) {
        $rndReleaseReadyCount++;
    }
    $rndReleaseData[] = [
        'release' => $rndRelease,
        'ready' => $rndReady,
        'score' => (int) ($rndReadiness['score'] ?? 0),
        'blockers' => $rndJoin($rndReadiness['blockers'] ?? []),
    ];
}

// ---- 需求/缺陷统计（KPI 用） ----
$rndReleasedRequirements = 0;
foreach ($rndRequirements as $rndRequirementRow) {
    if (in_array((string) ($rndRequirementRow['status'] ?? ''), ['verified', 'released'], true)) {
        $rndReleasedRequirements++;
    }
}
$rndOpenDefectCount = 0;
$rndBlockerDefectCount = 0;
foreach ($rndDefects as $rndDefectRow) {
    if (!in_array((string) ($rndDefectRow['status'] ?? ''), ['closed', 'rejected'], true)) {
        $rndOpenDefectCount++;
        if ((string) ($rndDefectRow['severity'] ?? '') === 'blocker') {
            $rndBlockerDefectCount++;
        }
    }
}
$rndActiveIterationCount = 0;
foreach ($rndIterations as $rndIterationRow) {
    if ((string) ($rndIterationRow['status'] ?? '') === 'active') {
        $rndActiveIterationCount++;
    }
}

// 面包屑需要项目名称，先解析后再输出。
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '研发管理'], ['label' => '研发项目', 'href' => '/rnd/projects'], ['label' => $rndProjectName]]);
require PLATFORM_PATH . '/views/components/rnd-tabs.php';
echo CuiPageHeader::render([
    'title' => $rndProjectName,
    'subtitle' => $rndProjectNo . ' · ' . $rndTypeText . ' · 负责人 ' . ($rndOwner !== '' ? $rndOwner : '未指派'),
    'meta' => CuiBadge::render($rndStageText, 'blue') . ' ' . CuiBadge::render($rndStatusText, $rndProjectStatusKinds[$rndProjectStatus] ?? ''),
    'actions' => [
        CuiButton::render(['label' => '返回项目列表', 'icon' => 'back', 'href' => '/rnd/projects']),
        CuiButton::render(['label' => '研发驾驶舱', 'icon' => 'home', 'href' => '/rnd']),
    ],
]);
if ($rndNotice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($rndNotice) . '</div>';
}
if ($rndError !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($rndError) . '</div>';
}
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';

// ---- 项目 KPI ----
$rndHealthLabel = $rndLevelLabels[$rndHealthLevel] ?? ($rndHealthLevel !== '' ? $rndHealthLevel : '未知');
$rndHealthBadge = CuiBadge::render($rndHealthLabel, $rndLevelKinds[$rndHealthLevel] ?? 'warn');
echo '<div class="kpis">';
echo CuiKpi::render((string) $rndHealthScore, '健康分', $rndHealthLabel);
echo CuiKpi::render((string) count($rndRequirements), '需求数', '已验证/发布 ' . $rndReleasedRequirements . ' 条');
echo CuiKpi::render((string) $rndOpenDefectCount, '未关闭缺陷', '阻断 ' . $rndBlockerDefectCount . ' 条');
echo CuiKpi::render((string) count($rndIterations), '迭代数', '进行中 ' . $rndActiveIterationCount . ' 个');
echo '</div>';

// ---- 项目概览 ----
echo '<section class="service-panel"><div class="section-head"><h3>项目概览</h3><span>编号 ' . CuiHtml::e($rndProjectNo) . ' · 健康度 ' . $rndHealthBadge . '</span></div>';
echo '<div class="kv">';
$rndOverview = [
    ['项目编号', $rndProjectNo],
    ['项目类型', $rndTypeText],
    ['当前阶段', $rndStageText],
    ['项目状态', $rndStatusText],
    ['项目负责人', $rndOwner !== '' ? $rndOwner : '未指派'],
    ['起止日期', ($rndStartDate !== '' ? $rndStartDate : '—') . ' ~ ' . ($rndTargetDate !== '' ? $rndTargetDate : '—')],
    ['预算使用', $rndCanViewFinance ? $rndMoney($rndSpent) . ' / ' . $rndMoney($rndBudget) . '（' . $rndBudgetPct . '%）' : 'Restricted'],
    ['健康分', $rndHealthScore . ' 分（' . $rndHealthLabel . '）'],
];
foreach ($rndOverview as $rndOverviewItem) {
    echo '<b>' . CuiHtml::e((string) $rndOverviewItem[0]) . '</b><span>' . CuiHtml::e((string) $rndOverviewItem[1]) . '</span>';
}
echo '</div></section>';

// ---- 阶段门评审 ----
$rndGateRows = [];
foreach ($rndGateData as $rndGateItem) {
    $rndGateStatus = (string) $rndGateItem['status'];
    $rndGateRows[] = [
        CuiHtml::e((string) $rndGateItem['label']),
        CuiBadge::render($rndGateStatusLabels[$rndGateStatus] ?? $rndGateStatus, $rndGateStatusKinds[$rndGateStatus] ?? ''),
        CuiBadge::render($rndGateItem['ready'] ? '已就绪' : '未就绪', $rndGateItem['ready'] ? 'ok' : 'warn'),
        CuiHtml::e((string) $rndGateItem['blockers']),
        CuiHtml::e((string) $rndGateItem['warnings']),
    ];
}
echo '<section class="service-panel"><div class="section-head"><h3>阶段门评审</h3><span>' . $rndGateReadyCount . '/' . count($rndGateData) . ' 个阶段门已就绪 · ' . CuiHtml::e(implode(' → ', array_values($rndStageLabels))) . '</span></div>';
echo CuiTable::render(['阶段', '评审状态', '就绪度', '阻断项', '提示项'], $rndGateRows, ['empty' => '暂无阶段门评审记录。']) . '</section>';

// ---- 需求清单 ----
$rndRequirementRows = [];
foreach ($rndRequirements as $rndRequirement) {
    $rndReqStatus = (string) ($rndRequirement['status'] ?? '');
    $rndPriority = (string) ($rndRequirement['priority'] ?? '');
    $rndRequirementRows[] = [
        CuiHtml::e((string) ($rndRequirement['req_no'] ?? '')),
        CuiHtml::e((string) ($rndRequirement['title'] ?? '')),
        CuiBadge::render(RndPageData::priorityLabel($rndPriority), $rndPriorityKinds[$rndPriority] ?? ''),
        CuiBadge::render(RndPageData::requirementStatusLabel($rndReqStatus), $rndKind($rndReqStatus)),
        CuiHtml::e((string) ($rndRequirement['owner'] ?? '—')),
        CuiHtml::e($rndIterationNames[(string) ($rndRequirement['iteration_id'] ?? '')] ?? '—'),
        CuiHtml::e($rndReleaseNames[(string) ($rndRequirement['release_id'] ?? '')] ?? '—'),
        CuiHtml::e((string) (($rndRequirement['due_date'] ?? '') !== '' ? $rndRequirement['due_date'] : '—')),
    ];
}
echo '<section class="service-panel"><div class="section-head"><h3>需求清单</h3><span>' . count($rndRequirements) . ' 条需求 · 优先级 / 状态 / 迭代 / 发布 / 截止</span></div>';
echo CuiTable::render(
    ['需求号', '标题', '优先级', '状态', '负责人', '迭代', '发布', '截止'],
    $rndRequirementRows,
    ['empty' => '该项目暂无需求；可在需求池新建并关联项目。']
) . '</section>';

// ---- 缺陷清单 ----
$rndDefectRows = [];
foreach ($rndDefects as $rndDefect) {
    $rndSeverity = (string) ($rndDefect['severity'] ?? '');
    $rndDefectStatus = (string) ($rndDefect['status'] ?? '');
    $rndDefectRows[] = [
        CuiHtml::e((string) ($rndDefect['defect_no'] ?? '')),
        CuiHtml::e((string) ($rndDefect['title'] ?? '')),
        CuiBadge::render(RndPageData::severityLabel($rndSeverity), $rndSeverityKinds[$rndSeverity] ?? ''),
        CuiBadge::render(RndPageData::defectStatusLabel($rndDefectStatus), $rndKind($rndDefectStatus)),
        CuiHtml::e((string) ($rndDefect['owner'] ?? '—')),
        CuiHtml::e((string) (($rndDefect['found_in_release'] ?? '') !== '' ? $rndDefect['found_in_release'] : '—')),
    ];
}
echo '<section class="service-panel"><div class="section-head"><h3>缺陷清单</h3><span>' . count($rndDefects) . ' 条缺陷 · 未关闭 ' . $rndOpenDefectCount . ' 条</span></div>';
echo CuiTable::render(['缺陷号', '标题', '严重级', '状态', '负责人', '发现版本'], $rndDefectRows, ['empty' => '该项目暂无缺陷记录。']) . '</section>';

// ---- 迭代表 ----
$rndIterationRows = [];
foreach ($rndIterations as $rndIteration) {
    $rndIterationStatus = (string) ($rndIteration['status'] ?? '');
    $rndCapacity = (float) ($rndIteration['capacity_points'] ?? 0);
    $rndPlanned = (float) ($rndIteration['planned_points'] ?? 0);
    $rndIterationRows[] = [
        CuiHtml::e((string) ($rndIteration['iteration_no'] ?? '')),
        CuiHtml::e((string) ($rndIteration['name'] ?? '')),
        CuiBadge::render($rndIterationStatusLabels[$rndIterationStatus] ?? $rndIterationStatus, $rndIterationStatusKinds[$rndIterationStatus] ?? ''),
        CuiHtml::e(number_format($rndCapacity, 1)),
        CuiHtml::e(number_format($rndPlanned, 1)),
        CuiHtml::e((string) (($rndIteration['start_date'] ?? '') !== '' ? $rndIteration['start_date'] : '—') . ' ~ ' . (string) (($rndIteration['end_date'] ?? '') !== '' ? $rndIteration['end_date'] : '—')),
    ];
}
echo '<section class="service-panel"><div class="section-head"><h3>迭代计划</h3><span>' . count($rndIterations) . ' 个迭代 · 容量 / 计划点数 / 起止日期</span></div>';
echo CuiTable::render(['迭代号', '名称', '状态', '容量', '计划', '起止'], $rndIterationRows, ['empty' => '该项目暂无迭代计划。']) . '</section>';

// ---- 发布就绪度 ----
$rndReleaseRows = [];
foreach ($rndReleaseData as $rndReleaseItem) {
    $rndRelease = $rndReleaseItem['release'];
    $rndReleaseStatus = (string) ($rndRelease['status'] ?? '');
    $rndReleaseRows[] = [
        CuiHtml::e((string) ($rndRelease['version'] ?? '')),
        CuiHtml::e((string) ($rndRelease['name'] ?? '')),
        CuiBadge::render($rndReleaseStatusLabels[$rndReleaseStatus] ?? $rndReleaseStatus, $rndReleaseStatusKinds[$rndReleaseStatus] ?? ''),
        CuiBadge::render($rndReleaseItem['ready'] ? '就绪' : '未就绪', $rndReleaseItem['ready'] ? 'ok' : 'warn'),
        CuiHtml::e((string) (int) $rndReleaseItem['score'] . ' / 100'),
        CuiHtml::e((string) $rndReleaseItem['blockers']),
        CuiHtml::e((string) (($rndRelease['planned_date'] ?? '') !== '' ? $rndRelease['planned_date'] : '—')),
    ];
}
echo '<section class="service-panel"><div class="section-head"><h3>发布就绪度</h3><span>' . $rndReleaseReadyCount . '/' . count($rndReleaseData) . ' 个发布就绪 · 阻断项来自需求与缺陷检查</span></div>';
echo CuiTable::render(['版本', '名称', '状态', '就绪', '分数', '阻断项', '计划日期'], $rndReleaseRows, ['empty' => '该项目暂无发布计划。']) . '</section>';

// ---- 时间线 ----
$rndProjectEvents = array_slice($rndTimeline, 0, 20);
echo '<section class="service-panel"><div class="section-head"><h3>项目时间线</h3><span>最近 ' . count($rndProjectEvents) . ' 条留痕 · 倒序</span></div>';
if ($rndProjectEvents === []) {
    echo '<p class="hint">暂无事件；需求 / 缺陷 / 迭代 / 发布 / 阶段门变更会自动留痕。</p>';
} else {
    foreach ($rndProjectEvents as $rndEvent) {
        $rndEntity = (string) ($rndEvent['entity_type'] ?? '');
        $rndAction = (string) ($rndEvent['action'] ?? '');
        echo '<div class="bom-line"><span class="no">' . CuiHtml::e($rndTimeLabel((string) ($rndEvent['created_at'] ?? ''))) . '</span>'
            . '<div class="grow"><b>' . CuiHtml::e((string) ($rndEvent['message'] ?? '')) . '</b>'
            . '<small>' . CuiHtml::e(($rndEntityLabels[$rndEntity] ?? $rndEntity) . ' · ' . (string) ($rndEvent['actor'] ?? '系统')) . '</small></div>'
            . CuiBadge::render($rndActionLabels[$rndAction] ?? $rndAction, $rndKind($rndAction)) . '</div>';
    }
}
echo '</section>';

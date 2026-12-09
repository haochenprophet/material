<?php
declare(strict_types=1);
/**
 * 研发程序驾驶舱（GET /rnd/programs/{id}）。
 *
 * 数据入口 RndProgramPageData::engine()：有库读仓储，无库回退 4 行业演示程序。
 * 展示：程序头 / 九阶段步进 / 当前阶段门禁就绪度与签核、提交与决策表单 /
 * 16×9 职能矩阵 / 当前阶段交付物与状态更新 / 系统融合深链 / 时间线。
 * 深链不存在时渲染 CuiEmpty 并返回程序列表；全部动态输出经 CuiHtml::e() 转义。
 */

$rndLoaded = RndProgramPageData::engine();
$rndProgramEngine = $rndLoaded['engine'];
$rndIntegration = (array) ($rndLoaded['integration'] ?? []);

// 路由参数：保留原始值用于精确匹配，同时按页面约定 (int) 强转。
$rndRawId = (string) ($id ?? '');
$id = (int) ($id ?? 0);
$rndProgram = null;
try {
    if ($rndRawId !== '') {
        $rndProgram = $rndProgramEngine->program($rndRawId);
    }
} catch (InvalidArgumentException) {
    $rndProgram = null;
}
if ($rndProgram === null && $id > 0) {
    try {
        $rndProgram = $rndProgramEngine->program((string) $id);
    } catch (InvalidArgumentException) {
        $rndProgram = null;
    }
}
if ($rndProgram === null) {
    // 先查程序列表兜底：兼容数据库自增 ID 与演示数据字符串 ID。
    foreach ($rndProgramEngine->programs() as $rndCandidate) {
        $rndCandidateId = (string) ($rndCandidate['id'] ?? '');
        if ($rndCandidateId !== '' && ($rndCandidateId === $rndRawId || ($id > 0 && $rndCandidateId === (string) $id))) {
            $rndProgram = $rndCandidate;
            break;
        }
        if ($id > 0 && preg_match('/(\d+)$/', $rndCandidateId, $rndDigits) === 1 && (int) $rndDigits[1] === $id) {
            $rndProgram = $rndCandidate;
            break;
        }
    }
    if ($rndProgram !== null) {
        try {
            $rndProgram = $rndProgramEngine->program((string) ($rndProgram['id'] ?? ''));
        } catch (InvalidArgumentException) {
            // 保留列表项，缺失标签按模板兜底。
        }
    }
}

$rndNotice = Cui::flash('rnd_notice');
$rndError = Cui::flash('rnd_error');
$rndWarning = Cui::flash('rnd_warning');
$rndOldInput = Cui::flash('rnd_old_input');
$rndOldInput = is_string($rndOldInput) ? json_decode($rndOldInput, true) : null;
if (!is_array($rndOldInput)) {
    $rndOldInput = [];
}

// 无数据/未知程序：空态 + 返回列表。
if (!is_array($rndProgram) || $rndProgram === []) {
    http_response_code(404);
    echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '研发管理'], ['label' => '研发程序', 'href' => '/rnd/programs'], ['label' => '程序不存在']]);
    require PLATFORM_PATH . '/views/components/rnd-program-tabs.php';
    if ($rndNotice !== null) {
        echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($rndNotice) . '</div>';
    }
    if ($rndError !== null) {
        echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($rndError) . '</div>';
    }
    require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';
    echo '<h1>程序不存在</h1>';
    echo CuiEmpty::render(
        '程序不存在',
        '请从研发程序列表进入，或确认程序编号是否正确。',
        CuiButton::render(['label' => '返回研发程序', 'icon' => 'back', 'href' => '/rnd/programs'])
    );
    return;
}

$rndProgramId = (string) ($rndProgram['id'] ?? '');
$rndMembers = RndProgramPageData::members((int) $rndProgramId);
$rndCanManage = Auth::can('rnd.manage');
$rndIndustry = (string) ($rndProgram['industry'] ?? '');
$rndProgramNo = (string) ($rndProgram['program_no'] ?? $rndProgramId);
$rndProgramName = (string) ($rndProgram['name'] ?? '研发程序');
$rndProductType = (string) ($rndProgram['product_type'] ?? '');
$rndCustomer = (string) ($rndProgram['customer'] ?? '');
$rndPmOwner = (string) ($rndProgram['pm_owner'] ?? '');
$rndProgramStatus = (string) ($rndProgram['status'] ?? 'active');
$rndCurrentPhase = (string) ($rndProgram['current_phase'] ?? 'rfi');
$rndStartDate = (string) ($rndProgram['start_date'] ?? '');
$rndTargetDate = (string) ($rndProgram['target_date'] ?? '');
$rndOverdueDays = 0;
if ($rndProgramStatus === 'active' && $rndTargetDate !== '' && strtotime($rndTargetDate) !== false
    && strtotime($rndTargetDate) < strtotime(date('Y-m-d'))) {
    $rndOverdueDays = (int) floor((strtotime(date('Y-m-d')) - strtotime($rndTargetDate)) / 86400);
}
$rndBudget = (int) ($rndProgram['budget_cents'] ?? 0);
$rndSpent = (int) ($rndProgram['spent_cents'] ?? 0);
$rndBudgetPct = $rndBudget > 0 ? (int) round($rndSpent / $rndBudget * 100) : 0;
$rndCanViewBudget = Auth::check() && Auth::role() === 'admin';
$rndLinkedProjectId = (int) ($rndProgram['project_id'] ?? 0);
$rndDescription = (string) ($rndProgram['description'] ?? '');
$rndIndustryLabel = RndIndustryTemplates::industryLabel($rndIndustry);
$rndCurrentPhaseLabel = (string) ($rndProgram['current_phase_label'] ?? RndIndustryTemplates::phaseLabel($rndCurrentPhase, $rndIndustry));
$rndStatusLabels = ['active' => '进行中', 'paused' => '已暂停', 'closed' => '已关闭'];
$rndStatusKinds = ['active' => 'ok', 'paused' => 'warn', 'closed' => 'blue'];
$rndHealthLabels = ['healthy' => '健康', 'watch' => '关注', 'risk' => '风险'];
$rndHealthKinds = ['healthy' => 'ok', 'watch' => 'warn', 'risk' => 'fail'];
$rndPhaseStatusLabels = ['locked' => '未解锁', 'not_started' => '未开始', 'in_progress' => '进行中', 'gate_review' => '门禁评审', 'approved' => '已通过', 'rejected' => '已驳回'];
$rndPhaseStatusKinds = ['locked' => '', 'not_started' => '', 'in_progress' => 'warn', 'gate_review' => 'blue', 'approved' => 'ok', 'rejected' => 'fail'];
$rndDisciplineStatusLabels = ['na' => '不适用', 'not_started' => '未开始', 'in_progress' => '进行中', 'review' => '评审中', 'approved' => '已通过'];
$rndDisciplineStatusKinds = ['na' => '', 'not_started' => '', 'in_progress' => 'warn', 'review' => 'blue', 'approved' => 'ok'];
$rndDeliverableStatusLabels = ['draft' => '草稿', 'review' => '评审中', 'approved' => '已通过', 'released' => '已发布', 'waived' => '已豁免'];
$rndDeliverableStatusKinds = ['draft' => '', 'review' => 'blue', 'approved' => 'ok', 'released' => 'ok', 'waived' => 'warn'];
$rndEntityLabels = ['program' => '程序', 'phase' => '阶段', 'deliverable' => '交付物', 'review' => '阶段门', 'discipline' => '职能'];
$rndActionLabels = ['created' => '创建', 'approved' => '通过', 'rejected' => '驳回', 'submitted' => '提交', 'updated' => '更新', 'closed' => '关闭', 'started' => '启动'];
$rndTypeLabels = RndIndustryTemplates::DELIVERABLE_TYPES;

/** 阶段中文标签（按行业别名）。 */
$rndPhaseLabelOf = static function (array $phase) use ($rndIndustry): string {
    $code = (string) ($phase['phase'] ?? '');
    return RndIndustryTemplates::phaseLabel($code, $rndIndustry);
};
/** 事件时间：完整日期取「月-日 时:分」。 */
$rndTimeLabel = static function (string $at): string {
    $at = trim($at);
    if ($at === '') {
        return '—';
    }
    return strlen($at) >= 16 ? substr($at, 5, 11) : $at;
};
/** 金额（分 → 元）。 */
$rndMoney = static function (int $cents): string {
    return '¥' . number_format($cents / 100, 2);
};
/** 职能矩阵单元格：状态徽标（未参与阶段显示 —）。 */
$rndMatrixCell = static function (string $status) use ($rndDisciplineStatusLabels, $rndDisciplineStatusKinds): string {
    if ($status === 'na' || $status === '') {
        return '<span class="tiny">—</span>';
    }
    $short = ['not_started' => '未开始', 'in_progress' => '进行', 'review' => '评审', 'approved' => '通过'][$status] ?? $status;
    return CuiBadge::render($short, $rndDisciplineStatusKinds[$status] ?? '');
};

$rndPhases = $rndProgramEngine->phases($rndProgramId);
$rndProgress = $rndProgramEngine->phaseProgress($rndProgramId);
$rndMatrix = $rndProgramEngine->matrix($rndProgramId);
$rndTimeline = $rndProgramEngine->timeline($rndProgramId);
try {
    $rndGate = $rndProgramEngine->gateReadiness($rndProgramId, $rndCurrentPhase);
} catch (Throwable) {
    $rndGate = [];
}
$rndCurrentDeliverables = $rndProgramEngine->deliverables($rndProgramId, $rndCurrentPhase);

// ---- v2.1 ODM Final Design Item（DVT/PVT/MP）：引擎新接口优先，缺失时回退 PageData 扁平清单 ----
$rndFinalItemStatusLabels = ['not_started' => '未开始', 'in_progress' => '进行中', 'ready' => '就绪', 'verified' => '已认证', 'waived' => '已豁免'];
$rndFinalItemStatusKinds = ['not_started' => '', 'in_progress' => 'warn', 'ready' => 'blue', 'verified' => 'ok', 'waived' => 'warn'];
$rndFinalItems = [];
if (method_exists($rndProgramEngine, 'finalItems')) {
    try {
        $rndFinalItems = $rndProgramEngine->finalItems($rndProgramId);
    } catch (Throwable) {
        $rndFinalItems = [];
    }
}
if ($rndFinalItems === []) {
    foreach ((array) ($rndLoaded['final_items'] ?? []) as $rndFinalItemRow) {
        if ((string) ($rndFinalItemRow['program_id'] ?? '') === $rndProgramId) {
            $rndFinalItems[] = $rndFinalItemRow;
        }
    }
}
$rndFinalItemsByStage = [];
foreach (RndIndustryTemplates::FINAL_ITEM_STAGES as $rndFinalStageKey) {
    $rndFinalItemsByStage[$rndFinalStageKey] = [];
}
foreach ($rndFinalItems as $rndFinalItemRow) {
    $rndFinalStageKey = (string) ($rndFinalItemRow['stage'] ?? '');
    if ($rndFinalStageKey !== '') {
        $rndFinalItemsByStage[$rndFinalStageKey][] = $rndFinalItemRow;
    }
}
/** Final Item 阶段就绪度：优先引擎 finalItemReadiness，缺失时按契约口径回退计算。 */
$rndFinalItemReadinessOf = static function (string $programId, string $stage) use ($rndProgramEngine, $rndFinalItems): array {
    if (method_exists($rndProgramEngine, 'finalItemReadiness')) {
        try {
            $readiness = $rndProgramEngine->finalItemReadiness($programId, $stage);
            if (is_array($readiness) && $readiness !== []) {
                return $readiness;
            }
        } catch (Throwable) {
            // 回退页面计算
        }
    }
    $blockers = [];
    $warnings = [];
    $required = 0;
    $verified = 0;
    $open = 0;
    foreach ($rndFinalItems as $item) {
        if ((string) ($item['stage'] ?? '') !== $stage || (int) ($item['is_block_gate'] ?? 0) !== 1) {
            continue;
        }
        $required++;
        $status = (string) ($item['status'] ?? 'not_started');
        if ($status === 'verified') {
            $verified++;
        } elseif ($status === 'waived') {
            $warnings[] = 'Final Item「' . (string) ($item['name'] ?? '') . '」已豁免';
        } else {
            $open++;
            $blockers[] = 'Final Item 未闭环：' . (string) ($item['name'] ?? '') . '（' . RndProgramPageData::finalItemStatusLabel($status) . '）';
        }
    }
    return [
        'ready' => $blockers === [],
        'required' => $required,
        'verified' => $verified,
        'open' => $open,
        'blockers' => $blockers,
        'warnings' => $warnings,
        'score' => max(0, 100 - count($blockers) * 10 - count($warnings) * 5),
    ];
};
$rndFinalReadiness = in_array($rndCurrentPhase, RndIndustryTemplates::FINAL_ITEM_STAGES, true)
    ? $rndFinalItemReadinessOf($rndProgramId, $rndCurrentPhase)
    : [];
/** 程序级 Final Item 摘要：优先引擎 finalItemSummary，缺失时页面兜底。 */
$rndFinalItemSummary = [];
if (method_exists($rndProgramEngine, 'finalItemSummary')) {
    try {
        $rndFinalItemSummary = $rndProgramEngine->finalItemSummary($rndProgramId);
    } catch (Throwable) {
        $rndFinalItemSummary = [];
    }
}
if ($rndFinalItemSummary === []) {
    $rndFinalSummaryTotal = count($rndFinalItems);
    $rndFinalSummaryVerified = 0;
    $rndFinalSummaryWaived = 0;
    $rndFinalSummaryOpen = 0;
    $rndFinalSummaryBlocking = 0;
    foreach ($rndFinalItems as $rndFinalItemRow) {
        $rndFinalItemStatus = (string) ($rndFinalItemRow['status'] ?? 'not_started');
        if ($rndFinalItemStatus === 'verified') {
            $rndFinalSummaryVerified++;
        } elseif ($rndFinalItemStatus === 'waived') {
            $rndFinalSummaryWaived++;
        } else {
            $rndFinalSummaryOpen++;
            if ((int) ($rndFinalItemRow['is_block_gate'] ?? 0) === 1) {
                $rndFinalSummaryBlocking++;
            }
        }
    }
    $rndFinalItemSummary = [
        'total' => $rndFinalSummaryTotal,
        'verified' => $rndFinalSummaryVerified,
        'open' => $rndFinalSummaryOpen,
        'waived' => $rndFinalSummaryWaived,
        'blocking' => $rndFinalSummaryBlocking,
        'completion' => $rndFinalSummaryTotal > 0 ? (int) round($rndFinalSummaryVerified / $rndFinalSummaryTotal * 100) : 0,
    ];
}
$rndHealth = is_array($rndProgram['health'] ?? null) ? $rndProgram['health'] : [];
if ($rndHealth === []) {
    try {
        $rndHealth = $rndProgramEngine->programHealth($rndProgramId);
    } catch (Throwable) {
        $rndHealth = [];
    }
}
$rndHealthScore = (int) ($rndHealth['score'] ?? 0);
$rndHealthLevel = (string) ($rndHealth['level'] ?? '');
$rndGateScore = (int) ($rndGate['score'] ?? 0);
$rndGateReady = !empty($rndGate['ready']);
$rndGateBlockers = is_array($rndGate['blockers'] ?? null) ? $rndGate['blockers'] : [];
$rndGateWarnings = is_array($rndGate['warnings'] ?? null) ? $rndGate['warnings'] : [];
$rndSignoffs = is_array($rndGate['signoffs'] ?? null) ? $rndGate['signoffs'] : ['qa' => false, 'dqa' => false, 'ca' => false];
$rndCurrentPhaseRow = null;
foreach ($rndPhases as $rndPhaseRow) {
    if ((string) ($rndPhaseRow['phase'] ?? '') === $rndCurrentPhase) {
        $rndCurrentPhaseRow = $rndPhaseRow;
        break;
    }
}
$rndCurrentPhaseStatus = (string) ($rndCurrentPhaseRow['status'] ?? 'in_progress');
$rndSignoffAccounts = [];
$rndSignoffPolicy = null;
if ($rndCurrentPhaseStatus === 'gate_review' && Database::configured() && $rndProgramId > 0) {
    try {
        $rndSignoffAccounts = RndProgramPageData::signoffAccounts($rndProgramId, $rndCurrentPhase);
        $rndSignoffPolicy = RndSignoffPolicy::evaluate($rndCurrentPhase, $rndSignoffAccounts, (string) (Auth::user()['account'] ?? ''));
    } catch (Throwable) {
        $rndSignoffAccounts = [];
        $rndSignoffPolicy = null;
    }
}
$rndRequiredCount = 0;
foreach ($rndCurrentDeliverables as $rndDeliverableRow) {
    if ((int) ($rndDeliverableRow['is_required'] ?? 0) === 1) {
        $rndRequiredCount++;
    }
}

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '研发管理'], ['label' => '研发程序', 'href' => '/rnd/programs'], ['label' => $rndProgramName]]);
require PLATFORM_PATH . '/views/components/rnd-program-tabs.php';
echo CuiPageHeader::render([
    'title' => $rndProgramName,
    'subtitle' => $rndProgramNo . ' · ' . $rndIndustryLabel . ' · ' . RndProgramPageData::productTypeLabel($rndProductType) . ' · PM ' . ($rndPmOwner !== '' ? $rndPmOwner : '待指派'),
    'meta' => CuiBadge::render($rndCurrentPhaseLabel, 'blue') . ' ' . CuiBadge::render($rndStatusLabels[$rndProgramStatus] ?? $rndProgramStatus, $rndStatusKinds[$rndProgramStatus] ?? ''),
    'actions' => [
        CuiButton::render(['label' => '返回程序列表', 'icon' => 'back', 'href' => '/rnd/programs']),
        CuiButton::render(['label' => 'Function matrix', 'icon' => 'box', 'href' => '/rnd/disciplines?program_id=' . (int) $rndProgramId]),
        CuiButton::render(['label' => '系统集成', 'icon' => 'box', 'href' => '/rnd/integration']),
    ],
]);
if ($rndNotice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($rndNotice) . '</div>';
}
if ($rndError !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($rndError) . '</div>';
}
if ($rndWarning !== null) {
    echo '<div class="alert alert-warn" role="status">' . CuiHtml::e($rndWarning) . '</div>';
}
if ($rndOverdueDays > 0) {
    echo '<div class="alert alert-warn" role="status">Overdue by ' . $rndOverdueDays . ' days. <a href="' . Cui::url('/rnd/programs?overdue=1') . '">View overdue programs</a></div>';
}
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';

// ---- 程序 KPI ----
echo '<div class="kpis">';
echo CuiKpi::render((string) $rndHealthScore, '健康分', $rndHealthLabels[$rndHealthLevel] ?? '—');
echo CuiKpi::render((string) (int) ($rndProgress['percent'] ?? 0) . '%', '九阶段进度', '已批准 ' . count((array) ($rndProgress['approved'] ?? [])) . ' / 9');
echo CuiKpi::render((string) $rndGateScore . ' 分', '当前门禁评分', $rndGateReady ? '就绪' : '阻断');
echo CuiKpi::render((string) count($rndCurrentDeliverables), '当前阶段交付物', '必需 ' . $rndRequiredCount . ' 项');
echo '</div>';

// ---- 程序概览 ----
echo '<section class="service-panel"><div class="section-head"><h3>程序概览</h3><span>' . CuiHtml::e($rndIndustryLabel . ' · ' . $rndCurrentPhaseLabel) . '</span></div>';
echo '<div class="kv">';
$rndProjectLink = $rndLinkedProjectId > 0
    ? '<a href="' . Cui::url('/projects/' . $rndLinkedProjectId) . '">#' . $rndLinkedProjectId . '</a>'
    : '未关联';
$rndOverview = [
    ['程序编号', $rndProgramNo],
    ['行业', $rndIndustryLabel],
    ['产品形态', RndProgramPageData::productTypeLabel($rndProductType)],
    ['客户', $rndCustomer !== '' ? $rndCustomer : '—'],
    ['项目经理', $rndPmOwner !== '' ? $rndPmOwner : '待指派'],
    ['程序状态', $rndStatusLabels[$rndProgramStatus] ?? $rndProgramStatus],
    ['起止日期', ($rndStartDate !== '' ? $rndStartDate : '—') . ' ~ ' . ($rndTargetDate !== '' ? $rndTargetDate : '—')],
    ['预算使用', $rndCanViewBudget ? ($rndMoney($rndSpent) . ' / ' . $rndMoney($rndBudget) . '（' . $rndBudgetPct . '%）') : '—'],
    ['健康分', $rndHealthScore . ' 分（' . ($rndHealthLabels[$rndHealthLevel] ?? '—') . '）'],
];
foreach ($rndOverview as $rndOverviewItem) {
    echo '<b>' . CuiHtml::e((string) $rndOverviewItem[0]) . '</b><span>' . CuiHtml::e((string) $rndOverviewItem[1]) . '</span>';
}
echo '<b>关联项目</b><span>' . $rndProjectLink . '</span>';
echo '</div>';
if ($rndDescription !== '') {
    echo '<p class="hint">' . CuiHtml::e($rndDescription) . '</p>';
}
echo '</section>';

// ---- 程序成员（F3 own 基础；只读列表 + admin/rd 添加） ----
echo '<section class="service-panel"><div class="section-head"><h2>Program members</h2><span>' . count($rndMembers) . ' member(s)</span></div>';
if ($rndMembers === []) {
    echo '<p class="hint">No members yet; own-scope finance/data stays fail-closed until membership is added.</p>';
} else {
    $rndMemberRows = [];
    foreach ($rndMembers as $rndMember) {
        $rndMemberRows[] = ['#' . (int) ($rndMember['user_id'] ?? 0), CuiHtml::e((string) ($rndMember['member_role'] ?? 'member')), CuiHtml::e((string) ($rndMember['created_at'] ?? ''))];
    }
    echo CuiTable::render(['User', 'Role', 'Added at'], $rndMemberRows, ['caption' => 'Program members']);
}
if (Auth::can('rnd.member.manage')) {
    if (RndF3Signoff::signed()) {
        echo '<form method="post" action="' . Cui::url('/rnd/programs/member') . '" class="cat-filter" style="margin-top:10px">' . Cui::csrfField();
        echo '<input type="hidden" name="program_id" value="' . (int) $rndProgramId . '">';
        echo '<div class="filter-group"><label for="rnd-member-user">User ID</label><input class="input" id="rnd-member-user" name="user_id" type="number" min="1" required></div>';
        echo '<div class="filter-group"><label for="rnd-member-role">Role</label><select class="input" id="rnd-member-role" name="member_role"><option value="member">member</option><option value="observer">observer</option></select></div>';
        echo '<div class="filter-actions">' . CuiButton::render(['label' => 'Add member', 'type' => 'submit']) . '</div></form>';
        echo '<form method="post" action="' . Cui::url('/rnd/programs/member/revoke') . '" class="cat-filter" style="margin-top:10px">' . Cui::csrfField();
        echo '<input type="hidden" name="program_id" value="' . (int) $rndProgramId . '">';
        echo '<div class="filter-group"><label for="rnd-member-revoke-user">User ID</label><input class="input" id="rnd-member-revoke-user" name="user_id" type="number" min="1" required></div>';
        echo '<div class="filter-actions">' . CuiButton::render(['label' => 'Revoke member (soft)', 'type' => 'submit']) . '</div></form>';
    } else {
        echo '<p class="hint">Member management is locked until all F3 visibility decisions are signed.</p>';
    }
}
echo '</section>';

// ---- 九阶段步进 ----
echo '<section class="service-panel"><div class="section-head"><h3>九阶段门禁</h3><span>RFI → RFQ → KO → EVT → DVT → PVT → MVT → MP → EOL · 当前 ' . CuiHtml::e($rndCurrentPhaseLabel) . '</span></div>';
echo '<div class="service-steps">';
foreach ($rndPhases as $rndPhaseRow) {
    $rndPhaseCode = (string) ($rndPhaseRow['phase'] ?? '');
    $rndPhaseStatus = (string) ($rndPhaseRow['status'] ?? 'not_started');
    $rndPhaseIsCurrent = $rndPhaseCode === $rndCurrentPhase;
    echo '<div class="service-step' . ($rndPhaseIsCurrent ? ' sc-current' : '') . '"><span>' . (int) ($rndPhaseRow['seq'] ?? 0) . '</span>'
        . '<b>' . CuiHtml::e($rndPhaseLabelOf($rndPhaseRow)) . '</b>'
        . '<small>' . CuiBadge::render($rndPhaseStatusLabels[$rndPhaseStatus] ?? $rndPhaseStatus, $rndPhaseStatusKinds[$rndPhaseStatus] ?? '') . '</small></div>';
}
echo '</div>';
echo '<p class="hint">阶段进度 ' . (int) ($rndProgress['percent'] ?? 0) . '%（已批准 ' . count((array) ($rndProgress['approved'] ?? [])) . ' / ' . count($rndPhases) . '）'
    . ((bool) ($rndProgress['delayed'] ?? false) ? ' · 存在延期阶段，请关注健康度扣分' : '')
    . '<span class="issue-mini-bar" role="img" aria-label="阶段进度 ' . (int) ($rndProgress['percent'] ?? 0) . '%"><i style="width:' . max(0, min(100, (int) ($rndProgress['percent'] ?? 0))) . '%"></i></span></p>';
echo '</section>';

// ---- 当前阶段门禁就绪度 ----
echo '<section class="service-panel"><div class="section-head"><h3>当前阶段门禁</h3><span>' . CuiHtml::e($rndCurrentPhaseLabel) . ' · 评分 ' . $rndGateScore . ' / 100 · ' . ($rndGateReady ? '已就绪' : '存在阻断项') . '</span></div>';
echo '<p>' . CuiBadge::render($rndGateReady ? '门禁就绪' : '门禁阻断', $rndGateReady ? 'ok' : 'fail')
    . ' ' . CuiBadge::render('QA 签核 ' . (($rndSignoffs['qa'] ?? false) ? '已签' : '未签'), (($rndSignoffs['qa'] ?? false) ? 'ok' : 'warn'))
    . ' ' . CuiBadge::render('DQA 签核 ' . (($rndSignoffs['dqa'] ?? false) ? '已签' : '未签'), (($rndSignoffs['dqa'] ?? false) ? 'ok' : 'warn'))
    . ' ' . CuiBadge::render('CA 签核 ' . (($rndSignoffs['ca'] ?? false) ? '已签' : '未签'), (($rndSignoffs['ca'] ?? false) ? 'ok' : 'warn'))
    . ' ' . CuiBadge::render('阶段状态 ' . ($rndPhaseStatusLabels[$rndCurrentPhaseStatus] ?? $rndCurrentPhaseStatus), $rndPhaseStatusKinds[$rndCurrentPhaseStatus] ?? '')
    . '</p>';
if ($rndGateBlockers !== []) {
    foreach ($rndGateBlockers as $rndIndex => $rndBlocker) {
        echo '<div class="bom-line"><span class="no">' . ($rndIndex + 1) . '</span><div class="grow"><b>' . CuiHtml::e((string) $rndBlocker) . '</b><small>阻断项 · 必须闭环后才能通过阶段门</small></div>' . CuiBadge::render('阻断', 'fail') . '</div>';
    }
} else {
    echo '<p class="hint">当前无门禁阻断项，可提交评审并签核批准。</p>';
}
if ($rndGateWarnings !== []) {
    echo '<p class="hint">提示项：' . CuiHtml::e(implode('；', array_map(static fn ($item): string => (string) $item, $rndGateWarnings))) . '</p>';
}

// v2.1：Final Design Item 清单门禁（DVT/PVT/MP 阶段）
if ($rndFinalReadiness !== []) {
    $rndFinalGateReady = !empty($rndFinalReadiness['ready']);
    $rndFinalGateBlockers = is_array($rndFinalReadiness['blockers'] ?? null) ? $rndFinalReadiness['blockers'] : [];
    $rndFinalGateWarnings = is_array($rndFinalReadiness['warnings'] ?? null) ? $rndFinalReadiness['warnings'] : [];
    echo '<div class="section-head"><h3>Final Item 清单门禁</h3><span>' . (int) ($rndFinalReadiness['verified'] ?? 0) . '/' . (int) ($rndFinalReadiness['required'] ?? 0) . ' 项已认证 · 评分 ' . (int) ($rndFinalReadiness['score'] ?? 0) . ' / 100</span></div>';
    echo '<p>' . CuiBadge::render($rndFinalGateReady ? '清单就绪' : '清单阻断', $rndFinalGateReady ? 'ok' : 'fail')
        . ' ' . CuiBadge::render('已认证 ' . (int) ($rndFinalReadiness['verified'] ?? 0), 'ok')
        . ' ' . CuiBadge::render('未闭环 ' . (int) ($rndFinalReadiness['open'] ?? 0), ((int) ($rndFinalReadiness['open'] ?? 0)) > 0 ? 'warn' : '')
        . ' ' . CuiBadge::render('豁免 ' . count($rndFinalGateWarnings), count($rndFinalGateWarnings) > 0 ? 'warn' : '') . '</p>';
    // 去重：引擎新版 gateReadiness 可能已把 final item 阻断计入上方门禁阻断列表。
    $rndGateBlockerText = implode(' ', array_map(static fn ($item): string => (string) $item, $rndGateBlockers));
    $rndFinalShownBlockers = [];
    foreach ($rndFinalGateBlockers as $rndFinalBlocker) {
        $rndFinalBlocker = (string) $rndFinalBlocker;
        if ($rndFinalBlocker !== '' && str_contains($rndGateBlockerText, $rndFinalBlocker)) {
            continue;
        }
        $rndFinalShownBlockers[] = $rndFinalBlocker;
    }
    if ($rndFinalShownBlockers === [] && (int) ($rndFinalReadiness['open'] ?? 0) > 0) {
        echo '<p class="hint">清单未闭环项已计入上方门禁阻断；可在下方「ODM Final Design Item」区更新状态与证据。</p>';
    } else {
        foreach ($rndFinalShownBlockers as $rndFinalIndex => $rndFinalBlocker) {
            echo '<div class="bom-line"><span class="no">F' . ($rndFinalIndex + 1) . '</span><div class="grow"><b>' . CuiHtml::e($rndFinalBlocker) . '</b><small>Final Item 阻断 · 需 verified 或豁免后才能通过阶段门</small></div>' . CuiBadge::render('清单阻断', 'fail') . '</div>';
        }
    }
    if ($rndFinalGateWarnings !== []) {
        echo '<p class="hint">清单提示：' . CuiHtml::e(implode('；', array_map(static fn ($item): string => (string) $item, $rndFinalGateWarnings))) . '</p>';
    }
}

if ($rndCanManage) {
// 提交评审表单（POST /rnd/programs/submit）。
echo '<form method="post" action="' . Cui::url('/rnd/programs/submit') . '" class="cat-filter">' . Cui::csrfField();
echo '<input type="hidden" name="program_id" value="' . CuiHtml::e($rndProgramId) . '">';
echo '<input type="hidden" name="phase" value="' . CuiHtml::e($rndCurrentPhase) . '">';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '提交门禁评审', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>';
}

// 独立签核（仅 gate_review；POST /rnd/programs/signoff）。
if (($rndCurrentPhaseRow['status'] ?? '') === 'gate_review') {
    if ($rndSignoffPolicy !== null && ($rndSignoffPolicy['required'] ?? []) !== []) {
        $rndSignoffSummary = '<div class="hint">Signoff status: ';
        foreach ((array) $rndSignoffPolicy['required'] as $rndSignoffRole) {
            $rndSignoffSummary .= strtoupper((string) $rndSignoffRole) . '='
                . (isset($rndSignoffAccounts[$rndSignoffRole]) ? CuiHtml::e((string) $rndSignoffAccounts[$rndSignoffRole]) : 'missing') . '; ';
        }
        $rndSignoffSummary .= ($rndSignoffPolicy['ok'] ?? false) ? 'ready' : ('issues=' . count((array) ($rndSignoffPolicy['issues'] ?? [])));
        $rndSignoffSummary .= '</div>';
        echo $rndSignoffSummary;
    }
    $rndSignoffForm = '<form method="post" action="' . Cui::url('/rnd/programs/signoff') . '" class="cat-filter">' . Cui::csrfField();
    $rndSignoffForm .= '<input type="hidden" name="program_id" value="' . CuiHtml::e($rndProgramId) . '">';
    $rndSignoffForm .= '<input type="hidden" name="phase" value="' . CuiHtml::e($rndCurrentPhase) . '">';
    $rndSignoffForm .= '<input type="hidden" name="return" value="' . CuiHtml::e('/rnd/programs/' . $rndProgramId) . '">';
    $rndSignoffForm .= '<div class="filter-group"><span>签核角色</span><select class="input" name="role" aria-label="Signoff role">';
    foreach ((array) (RndProgramEngine::SIGN_OFF_REQUIREMENTS[$rndCurrentPhase] ?? []) as $rndSignoffRole) {
        $rndSignoffForm .= '<option value="' . CuiHtml::e($rndSignoffRole) . '">' . CuiHtml::e(strtoupper($rndSignoffRole)) . '</option>';
    }
    $rndSignoffForm .= '</select></div>';
    $rndSignoffForm .= '<div class="filter-actions">' . CuiButton::render(['label' => '记录签核', 'type' => 'submit']) . '</div></form>';
    echo $rndSignoffForm;
}
// 决策表单（POST /rnd/programs/decide）。
if ($rndCanManage) {
echo '<form method="post" action="' . Cui::url('/rnd/programs/decide') . '" class="cat-filter">' . Cui::csrfField();
echo '<input type="hidden" name="program_id" value="' . CuiHtml::e($rndProgramId) . '">';
echo '<input type="hidden" name="phase" value="' . CuiHtml::e($rndCurrentPhase) . '">';
echo '<label class="filter-group"><span>评审人</span><input class="input" name="reviewer" maxlength="80" required aria-label="Reviewer" value="' . CuiHtml::e('研发评审委员会') . '"></label>';
echo '<label class="filter-group"><span>评审意见</span><input class="input" name="note" maxlength="200" aria-label="Decision note" placeholder="通过/驳回原因（可选）" value="' . CuiHtml::e((string) ($rndOldInput['note'] ?? '')) . '"></label>';
if (($rndOldInput['decision'] ?? '') !== '') {
    echo '<p class="hint">Previous decision was not applied: ' . CuiHtml::e((string) $rndOldInput['decision']) . ' (note kept below).</p>';
}
echo '<label class="check-line"><input type="checkbox" name="signoff_qa" value="1"' . (($rndSignoffs['qa'] ?? false) ? ' checked' : '') . '> QA 签核</label>';
echo '<label class="check-line"><input type="checkbox" name="signoff_dqa" value="1"' . (($rndSignoffs['dqa'] ?? false) ? ' checked' : '') . '> DQA 签核</label>';
echo '<label class="check-line"><input type="checkbox" name="signoff_ca" value="1"' . (($rndSignoffs['ca'] ?? false) ? ' checked' : '') . '> CA 签核</label>';
echo '<div class="filter-actions">'
    . CuiButton::render(['label' => '批准', 'variant' => 'primary', 'type' => 'submit', 'attrs' => ['name' => 'decision', 'value' => 'approved', 'data-confirm' => 'Confirm R&D gate approval?']])
    . CuiButton::render(['label' => '驳回', 'type' => 'submit', 'attrs' => ['name' => 'decision', 'value' => 'rejected', 'data-confirm' => 'Confirm R&D gate rejection?']])
    . '</div>';
echo '</form>';
echo '<p class="hint">决策操作需登录 + CSRF + rnd.manage；批准后程序自动推进到下一未批准阶段，EOL 批准后程序关闭。</p>';
} else {
    echo '<p class="hint">Read-only role: decision form is hidden.</p>';
}
echo '</section>';

// ---- 迭代 3 / 9b：产品卓越门禁（只读；按密级可见性脱敏）----
$rndExcellenceSecrecy = null;
$rndExcellenceRestricted = false;
if (class_exists('RndExcellencePageData')) {
    try {
        $rndExcellenceSecrecy = RndExcellencePageData::assessmentSecrecy($rndProgramId);
        if ($rndExcellenceSecrecy !== null) {
            $rndExcellenceRestricted = !RndExcellencePageData::canViewSecrecy($rndExcellenceSecrecy);
        }
    } catch (Throwable $e) {
        $rndExcellenceSecrecy = null;
        $rndExcellenceRestricted = false;
    }
}
$rndExcellenceScore = [];
if (!$rndExcellenceRestricted && class_exists('RndExcellencePageData')) {
    try {
        $rndExcellenceScore = RndExcellencePageData::programScore($rndProgramId);
    } catch (Throwable $e) {
        $rndExcellenceScore = [];
    }
}
echo '<section class="service-panel"><div class="section-head"><h3>产品卓越门禁</h3><span>Jobs 五透镜 · 只读（维护入口：产品卓越工作台）</span></div>';
if ($rndExcellenceRestricted) {
    // 迭代 9b：跨页密级泄漏修复——仅显示受限徽标与入口，不渲染任何评分/阻断/DRI 详情。
    $rndExcellenceSecrecyLabel = class_exists('RndExcellencePageData')
        ? RndExcellencePageData::secrecyLabel((string) $rndExcellenceSecrecy)
        : ['public' => '公开', 'internal' => '内部', 'confidential' => '机密', 'secret' => '绝密'][(string) $rndExcellenceSecrecy] ?? '未知';
    echo '<p>' . CuiBadge::render('密级受限（' . CuiHtml::e((string) $rndExcellenceSecrecyLabel) . '）', 'warn') . '</p>';
    echo '<p class="hint">当前账号无权查看该程序卓越评估详情，请前往产品卓越工作台提交/查看具备权限的内容。</p>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '前往产品卓越工作台', 'icon' => 'scan', 'href' => '/rnd/excellence']) . '</div>';
} else {
$rndExcellenceUnassessed = $rndExcellenceScore === [] || !empty($rndExcellenceScore['unassessed']);
if ($rndExcellenceUnassessed) {
    echo '<p>' . CuiBadge::render('未提交评估', 'warn') . ' ' . CuiBadge::render('DRI 深度覆盖 0/5', 'warn') . '</p>';
    echo '<p class="hint">暂无产品卓越评估数据（程序尚未提交卓越评估，或迁移 131 未应用）。请前往产品卓越工作台提交 Vision/Craft/Demo/Claim 与 DRI 深度（阶段门/检查项/任务/风险/决策）评估，提交后本面板展示门禁评分与阻断。</p>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '前往产品卓越工作台', 'icon' => 'scan', 'href' => '/rnd/excellence']) . '</div>';
} else {
    $rndExcellenceLevel = (string) ($rndExcellenceScore['level'] ?? 'unassessed');
    $rndExcellenceLevelLabels = ['excellent' => '卓越', 'strong' => '优秀', 'watch' => '关注', 'risk' => '风险', 'unassessed' => '未评估'];
    $rndExcellenceLevelKinds = ['excellent' => 'ok', 'strong' => 'blue', 'watch' => 'warn', 'risk' => 'fail', 'unassessed' => ''];
    $rndExcellenceLensLabels = ['focus' => 'Focus 专注', 'craft' => 'Craft 匠心', 'ownership' => 'Ownership 端到端', 'accountability' => 'Accountability 责任', 'ship' => 'Ship 交付'];
    $rndExcellenceLenses = is_array($rndExcellenceScore['lenses'] ?? null) ? $rndExcellenceScore['lenses'] : [];
    $rndExcellenceBlockers = is_array($rndExcellenceScore['blockers'] ?? null) ? $rndExcellenceScore['blockers'] : [];
    $rndExcellenceWarnings = is_array($rndExcellenceScore['warnings'] ?? null) ? $rndExcellenceScore['warnings'] : [];
    echo '<p>' . CuiBadge::render('总分 ' . (int) ($rndExcellenceScore['score'] ?? 0) . ' 分', 'blue')
        . ' ' . CuiBadge::render($rndExcellenceLevelLabels[$rndExcellenceLevel] ?? $rndExcellenceLevel, $rndExcellenceLevelKinds[$rndExcellenceLevel] ?? '')
        . ' ' . CuiButton::render(['label' => '产品卓越工作台', 'href' => '/rnd/excellence', 'size' => 'sm'])
        . '</p>';
    echo '<div class="stats">';
    foreach ($rndExcellenceLensLabels as $rndExcellenceLensCode => $rndExcellenceLensLabel) {
        $rndExcellenceLensValue = $rndExcellenceLenses[$rndExcellenceLensCode] ?? null;
        echo CuiStat::render($rndExcellenceLensValue === null ? '—' : (string) (int) round((float) $rndExcellenceLensValue), $rndExcellenceLensLabel);
    }
    echo '</div>';
    // 迭代 5：DRI 深度覆盖提示（只读，不新增写表单）
    $rndExcellenceDriCoverage = ['covered' => 0, 'total' => 5, 'missing' => [], 'percent' => 0];
    try {
        $rndExcellenceDriCoverage = RndExcellencePageData::driCoverage(RndExcellencePageData::assessmentFor($rndProgramId));
    } catch (Throwable $e) {
        $rndExcellenceDriCoverage = ['covered' => 0, 'total' => 5, 'missing' => [], 'percent' => 0];
    }
    echo '<p>' . CuiBadge::render(
        'DRI 深度覆盖 ' . (int) $rndExcellenceDriCoverage['covered'] . '/' . (int) $rndExcellenceDriCoverage['total'],
        $rndExcellenceDriCoverage['covered'] === $rndExcellenceDriCoverage['total'] ? 'ok' : 'warn'
    ) . '</p>';
    if ($rndExcellenceDriCoverage['missing'] !== []) {
        echo '<p class="hint">DRI 深度缺失：' . CuiHtml::e(implode('、', $rndExcellenceDriCoverage['missing'])) . '（需在产品卓越工作台评估维护中补充唯一 DRI）。</p>';
    } else {
        echo '<p class="hint">DRI 深度：阶段门/检查项/任务/风险/决策 5 项均已有唯一 DRI。</p>';
    }
    if ($rndExcellenceBlockers !== []) {
        foreach (array_slice($rndExcellenceBlockers, 0, 5) as $rndExcellenceBlockerIndex => $rndExcellenceBlocker) {
            echo '<div class="bom-line"><span class="no">!' . ($rndExcellenceBlockerIndex + 1) . '</span><div class="grow"><b>' . CuiHtml::e((string) $rndExcellenceBlocker) . '</b><small>产品卓越阻断 · 需闭环后方可批准阶段门</small></div>' . CuiBadge::render('阻断', 'fail') . '</div>';
        }
    } else {
        echo '<p class="hint">产品卓越门禁无阻断项。</p>';
    }
    if ($rndExcellenceWarnings !== []) {
        echo '<p class="hint">警告：' . CuiHtml::e(implode('；', array_map(static fn ($item): string => (string) $item, array_slice($rndExcellenceWarnings, 0, 5)))) . '</p>';
    }
    echo '<p class="hint">本面板只读；评分、Vision/DRI/Craft/Demo/Claim 维护请在 <a href="' . Cui::url('/rnd/excellence') . '">产品卓越工作台</a> 进行。</p>';
}
}
echo '</section>';

// ---- 16×9 职能矩阵 ----
$rndMatrixHeaders = ['职能'];
foreach (RndIndustryTemplates::PHASES as $rndMatrixPhase) {
    $rndMatrixHeaders[] = RndIndustryTemplates::phaseLabel($rndMatrixPhase, $rndIndustry);
}
$rndMatrixRows = [];
foreach (RndIndustryTemplates::DISCIPLINES as $rndDiscipline) {
    $rndCells = [CuiHtml::e(RndIndustryTemplates::disciplineLabel($rndDiscipline))];
    foreach (RndIndustryTemplates::PHASES as $rndMatrixPhase) {
        $rndStatus = (string) ($rndMatrix[$rndDiscipline][$rndMatrixPhase] ?? 'na');
        $rndCells[] = $rndMatrixCell($rndStatus);
    }
    $rndMatrixRows[] = $rndCells;
}
echo '<section class="service-panel"><div class="section-head"><h3>16×9 研发职能矩阵</h3><span>16 职能 × 9 阶段 · 状态：通过 / 评审 / 进行 / 未开始 / —（不适用）</span></div>';
echo CuiTable::render($rndMatrixHeaders, $rndMatrixRows, ['empty' => '暂无职能矩阵数据。', 'class' => 'static-table rnd-matrix', 'wrap_class' => 'rnd-matrix-wrap']) . '</section>';

// ---- 职能状态更新（当前阶段参与职能）----
$rndPhaseDisciplines = RndIndustryTemplates::disciplinesFor($rndCurrentPhase);
if ($rndPhaseDisciplines !== []) {
    echo '<section class="service-panel"><div class="section-head"><h3>职能状态更新</h3><span>' . CuiHtml::e($rndCurrentPhaseLabel) . ' · 参与职能 ' . count($rndPhaseDisciplines) . ' 个</span></div>';
if ($rndCanManage) {
    echo '<form method="post" action="' . Cui::url('/rnd/programs/discipline') . '" class="cat-filter">' . Cui::csrfField();
    echo '<input type="hidden" name="program_id" value="' . CuiHtml::e($rndProgramId) . '">';
    echo '<input type="hidden" name="phase" value="' . CuiHtml::e($rndCurrentPhase) . '">';
    echo '<div class="filter-group"><span>职能</span><select class="input" name="discipline" required aria-label="职能">';
    foreach ($rndPhaseDisciplines as $rndPhaseDiscipline) {
        echo '<option value="' . CuiHtml::e($rndPhaseDiscipline) . '">' . CuiHtml::e(RndIndustryTemplates::disciplineLabel($rndPhaseDiscipline)) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-group"><span>状态</span><select class="input" name="status" aria-label="状态">';
    foreach ($rndDisciplineStatusLabels as $rndDisciplineStatus => $rndDisciplineStatusLabel) {
        echo '<option value="' . CuiHtml::e($rndDisciplineStatus) . '">' . CuiHtml::e($rndDisciplineStatusLabel) . '</option>';
    }
    echo '</select></div>';
    echo '<label class="filter-group"><span>负责人</span><input class="input" name="owner" maxlength="80" placeholder="负责人姓名"></label>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '更新职能状态', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>'; } echo '</section>';
}

// ---- 当前阶段交付物 ----
$rndDeliverableRows = [];
foreach ($rndCurrentDeliverables as $rndDeliverable) {
    $rndDeliverableStatus = (string) ($rndDeliverable['status'] ?? 'draft');
    $rndDeliverableRows[] = [
        CuiHtml::e((string) ($rndDeliverable['name'] ?? '')),
        CuiHtml::e(RndIndustryTemplates::disciplineLabel((string) ($rndDeliverable['discipline'] ?? ''))),
        CuiHtml::e($rndTypeLabels[(string) ($rndDeliverable['doc_type'] ?? '')] ?? (string) ($rndDeliverable['doc_type'] ?? '')),
        (int) ($rndDeliverable['is_required'] ?? 0) === 1 ? CuiBadge::render('必需', 'warn') : '—',
        CuiBadge::render($rndDeliverableStatusLabels[$rndDeliverableStatus] ?? $rndDeliverableStatus, $rndDeliverableStatusKinds[$rndDeliverableStatus] ?? ''),
        CuiHtml::e((string) ($rndDeliverable['owner'] ?? '—')),
        CuiHtml::e((string) (($rndDeliverable['due_date'] ?? '') !== '' ? $rndDeliverable['due_date'] : '—')),
        CuiHtml::e((string) (($rndDeliverable['version'] ?? '') !== '' ? $rndDeliverable['version'] : '—')),
    ];
}
echo '<section class="service-panel"><div class="section-head"><h3>当前阶段交付物</h3><span>' . CuiHtml::e($rndCurrentPhaseLabel) . ' · ' . count($rndCurrentDeliverables) . ' 项（必需 ' . $rndRequiredCount . ' 项）</span></div>';
echo CuiTable::render(['交付物', '职能', '类型', '必需', '状态', '负责人', '截止', '版本'], $rndDeliverableRows, ['empty' => '当前阶段暂无交付物模板。']);
if ($rndCanManage) {
echo '<form method="post" action="' . Cui::url('/rnd/programs/deliverable') . '" class="cat-filter">' . Cui::csrfField();
echo '<input type="hidden" name="program_id" value="' . CuiHtml::e($rndProgramId) . '">';
echo '<div class="filter-group"><span>交付物</span><select class="input" name="deliverable_id" required aria-label="交付物">';
foreach ($rndCurrentDeliverables as $rndDeliverable) {
    echo '<option value="' . CuiHtml::e((string) ($rndDeliverable['id'] ?? '')) . '">' . CuiHtml::e((string) ($rndDeliverable['name'] ?? '')) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>状态</span><select class="input" name="status" aria-label="状态">';
foreach ($rndDeliverableStatusLabels as $rndStatusValue => $rndStatusLabel) {
    echo '<option value="' . CuiHtml::e($rndStatusValue) . '">' . CuiHtml::e($rndStatusLabel) . '</option>';
}
echo '</select></div>';
echo '<label class="filter-group"><span>负责人</span><input class="input" name="owner" maxlength="80" placeholder="可选，更新负责人"></label>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '更新交付物', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>'; } echo '</section>';

// ---- v2.1 ODM Final Design Item（DVT/PVT/MP 分组表 + 状态/证据更新） ----
$rndFinalStageTitles = [
    'dvt' => 'DVT 设计冻结清单',
    'pvt' => 'PVT 量产前收口清单',
    'mp' => 'MP 量产放行清单',
];
echo '<section class="service-panel"><div class="section-head"><h3>ODM Final Design Item</h3><span>'
    . (int) ($rndFinalItemSummary['total'] ?? count($rndFinalItems)) . ' 条 · 已认证 ' . (int) ($rndFinalItemSummary['verified'] ?? 0)
    . ' · 完成率 ' . (int) ($rndFinalItemSummary['completion'] ?? 0) . '% · 未闭环 ' . (int) ($rndFinalItemSummary['open'] ?? 0) . ' 项'
    . '</span></div>';
if ($rndFinalItems === []) {
    echo '<p class="hint">本行业模板暂无 Final Design Item（DVT/PVT/MP）清单。</p>';
} else {
    foreach (RndIndustryTemplates::FINAL_ITEM_STAGES as $rndFinalStage) {
        $rndStageItems = $rndFinalItemsByStage[$rndFinalStage] ?? [];
        if ($rndStageItems === []) {
            continue;
        }
        $rndStageVerified = 0;
        $rndStageOpen = 0;
        foreach ($rndStageItems as $rndStageItem) {
            $rndStageStatus = (string) ($rndStageItem['status'] ?? 'not_started');
            if ($rndStageStatus === 'verified') {
                $rndStageVerified++;
            } elseif ($rndStageStatus !== 'waived') {
                $rndStageOpen++;
            }
        }
        echo '<div class="section-head"><h3>' . CuiHtml::e($rndFinalStageTitles[$rndFinalStage] ?? strtoupper($rndFinalStage)) . '</h3><span>'
            . count($rndStageItems) . ' 条 · 已认证 ' . $rndStageVerified . ' · 未闭环 ' . $rndStageOpen . '</span></div>';
        $rndFinalTableRows = [];
        foreach ($rndStageItems as $rndFinalItemRow) {
            $rndFinalStatus = (string) ($rndFinalItemRow['status'] ?? 'not_started');
            $rndFinalDiscipline = (string) ($rndFinalItemRow['discipline'] ?? $rndFinalItemRow['owner_discipline'] ?? '');
            $rndFinalTableRows[] = [
                (int) ($rndFinalItemRow['item_no'] ?? 0),
                CuiHtml::e((string) ($rndFinalItemRow['name'] ?? '')),
                CuiHtml::e(RndIndustryTemplates::finalItemTypeLabel((string) ($rndFinalItemRow['item_type'] ?? ''))),
                CuiHtml::e(RndIndustryTemplates::disciplineLabel($rndFinalDiscipline)),
                CuiHtml::e((string) (($rndFinalItemRow['artifact'] ?? '') !== '' ? $rndFinalItemRow['artifact'] : '—')),
                CuiHtml::e((string) (($rndFinalItemRow['goal'] ?? '') !== '' ? $rndFinalItemRow['goal'] : '—')),
                CuiBadge::render($rndFinalItemStatusLabels[$rndFinalStatus] ?? $rndFinalStatus, $rndFinalItemStatusKinds[$rndFinalStatus] ?? ''),
                CuiHtml::e((string) (($rndFinalItemRow['owner'] ?? '') !== '' ? $rndFinalItemRow['owner'] : '—')),
                CuiHtml::e((string) (($rndFinalItemRow['evidence_ref'] ?? '') !== '' ? $rndFinalItemRow['evidence_ref'] : '—')),
            ];
        }
        echo CuiTable::render(['NO.', '条目', '类型', '归口职能', 'artifacts（图档/文件/BOM）', '验收目标', '状态', '负责人', '证据'], $rndFinalTableRows, ['empty' => '当前阶段暂无 Final Design Item。']);
    }
}
if ($rndCanManage) {
// 状态/证据更新表单：POST /rnd/programs/final-item（program_id/item_id/status/owner/evidence/note）。
echo '<form method="post" action="' . Cui::url('/rnd/programs/final-item') . '" class="cat-filter">' . Cui::csrfField();
echo '<input type="hidden" name="program_id" value="' . CuiHtml::e($rndProgramId) . '">';
echo '<div class="filter-group"><span>Final Item</span><select class="input" name="item_id" required aria-label="Final Item">';
foreach (RndIndustryTemplates::FINAL_ITEM_STAGES as $rndFinalStage) {
    $rndStageItems = $rndFinalItemsByStage[$rndFinalStage] ?? [];
    if ($rndStageItems === []) {
        continue;
    }
    echo '<optgroup label="' . CuiHtml::e(strtoupper($rndFinalStage) . ' · ' . RndIndustryTemplates::phaseLabel($rndFinalStage, $rndIndustry)) . '">';
    foreach ($rndStageItems as $rndFinalItemRow) {
        $rndFinalStatus = (string) ($rndFinalItemRow['status'] ?? 'not_started');
        $rndOptionLabel = 'NO.' . (int) ($rndFinalItemRow['item_no'] ?? 0) . ' ' . (string) ($rndFinalItemRow['name'] ?? '') . '（' . ($rndFinalItemStatusLabels[$rndFinalStatus] ?? $rndFinalStatus) . '）';
        echo '<option value="' . CuiHtml::e((string) ($rndFinalItemRow['id'] ?? '')) . '">' . CuiHtml::e($rndOptionLabel) . '</option>';
    }
    echo '</optgroup>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>状态</span><select class="input" name="status" aria-label="状态">';
foreach ($rndFinalItemStatusLabels as $rndFinalStatusValue => $rndFinalStatusLabel) {
    echo '<option value="' . CuiHtml::e($rndFinalStatusValue) . '">' . CuiHtml::e($rndFinalStatusLabel) . '</option>';
}
echo '</select></div>';
echo '<label class="filter-group"><span>负责人</span><input class="input" name="owner" maxlength="80" placeholder="可选，更新负责人"></label>';
echo '<label class="filter-group"><span>证据（文件/版本/BOM/报告）</span><input class="input" name="evidence" maxlength="300" placeholder="如 BOM-v2.0 / BIOS-v1.3 / CERT-3C-2026"></label>';
echo '<label class="filter-group"><span>备注/豁免说明</span><input class="input" name="note" maxlength="500" placeholder="waived 时必填"></label>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '更新 Final Item', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>';
}
echo '<p class="hint">状态机：未开始 → 进行中 → 就绪 → 已认证；任意未终态可豁免。verified 必须填写证据，waived 必须填写备注（后端校验）。</p>';
echo '</section>';

// ---- 系统融合面板 ----
$rndIntegrationProject = $rndLinkedProjectId > 0 ? RndProgramPageData::integrationForProject($rndLinkedProjectId) : [];
if ($rndLinkedProjectId > 0) {
    $rndProjectCardHref = '/projects/' . $rndLinkedProjectId;
    $rndProjectCardExtra = '当前程序关联 #' . $rndLinkedProjectId;
    $rndProjectCardCount = 1;
} else {
    $rndProjectCardHref = '/projects';
    $rndProjectCardExtra = '系统项目总数';
    $rndProjectCardCount = (int) ($rndIntegration['projects'] ?? 0);
}
$rndBomCount = (int) ($rndIntegrationProject['bom_count'] ?? $rndIntegration['boms'] ?? 0);
$rndDemandCount = (int) ($rndIntegrationProject['demand_count'] ?? $rndIntegration['demands'] ?? 0);
$rndContractCount = (int) ($rndIntegrationProject['contract_count'] ?? $rndIntegration['contracts'] ?? 0);
$rndTaskTotal = (int) ($rndIntegrationProject['task_total'] ?? $rndIntegration['tasks'] ?? 0);
$rndTaskOpen = (int) ($rndIntegrationProject['task_open'] ?? $rndIntegration['tasks_open'] ?? 0);
$rndIssueTotal = (int) ($rndIntegrationProject['issue_total'] ?? $rndIntegration['issues'] ?? 0);
$rndIssueOpen = (int) ($rndIntegrationProject['issue_open'] ?? $rndIntegration['issues_open'] ?? 0);
echo '<section class="service-panel"><div class="section-head"><h3>系统融合</h3><span>与物料 / 供应链 / 任务 / 问题系统只读联动 · 关联项目 ' . ($rndLinkedProjectId > 0 ? '#' . $rndLinkedProjectId : '未关联') . '</span></div>';
if ($rndLinkedProjectId > 0) {
    echo '<p class="hint"><a href="' . Cui::url('/tasks?project_id=' . $rndLinkedProjectId) . '">Project tasks</a></p>';
}
echo '<div class="account-grid">';
$rndIntegrationCards = [
    ['label' => '物料主数据', 'href' => '/materials', 'icon' => 'chip', 'count' => (int) ($rndIntegration['materials'] ?? 0), 'unit' => '条'],
    ['label' => 'BOM 结构', 'href' => '/bom', 'icon' => 'list', 'count' => $rndBomCount, 'unit' => '份'],
    ['label' => '物料需求', 'href' => '/demands', 'icon' => 'truck', 'count' => $rndDemandCount, 'unit' => '条'],
    ['label' => '合同', 'href' => '/buyer/contracts', 'icon' => 'file', 'count' => $rndContractCount, 'unit' => '份'],
    ['label' => '关联项目', 'href' => $rndProjectCardHref, 'icon' => 'box', 'count' => $rndProjectCardCount, 'unit' => '个', 'extra' => $rndProjectCardExtra],
    ['label' => '任务', 'href' => '/tasks', 'icon' => 'check', 'count' => $rndTaskTotal, 'unit' => '条', 'extra' => '未完成 ' . $rndTaskOpen],
    ['label' => '问题单', 'href' => '/issues', 'icon' => 'alert', 'count' => $rndIssueTotal, 'unit' => '条', 'extra' => '未关闭 ' . $rndIssueOpen],
];
foreach ($rndIntegrationCards as $rndCard) {
    echo '<a class="account-card" href="' . Cui::url($rndCard['href']) . '"><span>' . Cui::icon($rndCard['icon']) . '</span><b>' . CuiHtml::e($rndCard['label']) . '</b>'
        . '<small>' . (int) $rndCard['count'] . ' ' . CuiHtml::e($rndCard['unit']) . (isset($rndCard['extra']) ? ' · ' . CuiHtml::e((string) $rndCard['extra']) : '') . '</small><i>→</i></a>';
}
echo '</div></section>';

// ---- 时间线 ----
$rndEvents = array_slice($rndTimeline, 0, 20);
echo '<section class="service-panel"><div class="section-head"><h3>程序时间线</h3><span>最近 ' . count($rndEvents) . ' 条留痕 · 倒序</span></div>';
if ($rndEvents === []) {
    echo '<p class="hint">暂无事件；提交阶段门、更新交付物或决策后自动留痕。</p>';
} else {
    foreach ($rndEvents as $rndEvent) {
        $rndEntity = (string) ($rndEvent['entity_type'] ?? '');
        $rndAction = (string) ($rndEvent['action'] ?? '');
        $rndActionLabel = $rndActionLabels[$rndAction] ?? $rndAction;
        $rndActionKind = in_array($rndAction, ['approved', 'closed'], true) ? 'ok' : ($rndAction === 'rejected' ? 'fail' : 'blue');
        echo '<div class="bom-line"><span class="no">' . CuiHtml::e($rndTimeLabel((string) ($rndEvent['created_at'] ?? ''))) . '</span>'
            . '<div class="grow"><b>' . CuiHtml::e((string) ($rndEvent['message'] ?? '')) . '</b>'
            . '<small>' . CuiHtml::e(($rndEntityLabels[$rndEntity] ?? $rndEntity) . ' · ' . (string) ($rndEvent['actor'] ?? '系统')) . '</small></div>'
            . CuiBadge::render($rndActionLabel, $rndActionKind) . '</div>';
    }
}
echo '</section>';

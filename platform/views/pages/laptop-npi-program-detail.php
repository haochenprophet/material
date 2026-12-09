<?php
declare(strict_types=1);
/**
 * 全球笔记本电脑 NPI 项目工作台（GET /laptop-npi/programs/{id}）。
 *
 * 展示：生命周期 stepper / 当前门禁（按工作流分组检查项 + 状态/证据更新表单）/
 * 七工作流就绪 / 任务板 / 风险与决策 / 时间线 / 既有系统融合 / 指导面板；
 * 门禁提交与决策表单 POST /laptop-npi/stage/submit、/laptop-npi/stage/decide。
 * 全部动态输出经 CuiHtml::e() 转义；未知项目渲染 CuiEmpty 并返回列表。
 */

$npiLoaded = LaptopNpiPageData::engine();
$npiEngine = $npiLoaded['engine'];
$loaded = $npiLoaded;

// 路由参数：保留原始值精确匹配，同时按页面约定 (int) 强转。
$npiRawId = (string) ($id ?? '');
$id = (int) ($id ?? 0);
$npiProgram = null;
try {
    if ($npiRawId !== '') {
        $npiProgram = $npiEngine->program($npiRawId);
    }
} catch (InvalidArgumentException) {
    $npiProgram = null;
}
if ($npiProgram === null && $id > 0) {
    try {
        $npiProgram = $npiEngine->program((string) $id);
    } catch (InvalidArgumentException) {
        $npiProgram = null;
    }
}
if ($npiProgram === null) {
    foreach ($npiEngine->programs() as $npiCandidate) {
        $npiCandidateId = (string) ($npiCandidate['id'] ?? '');
        if ($npiCandidateId !== '' && ($npiCandidateId === $npiRawId || ($id > 0 && $npiCandidateId === (string) $id))) {
            $npiProgram = $npiCandidate;
            break;
        }
        if ($id > 0 && preg_match('/(\d+)$/', $npiCandidateId, $npiDigits) === 1 && (int) $npiDigits[1] === $id) {
            $npiProgram = $npiCandidate;
            break;
        }
    }
    if ($npiProgram !== null) {
        try {
            $npiProgram = $npiEngine->program((string) ($npiProgram['id'] ?? ''));
        } catch (InvalidArgumentException) {
            // 保留列表项，字段按模板兜底
        }
    }
}

$npiNotice = Cui::flash('npi_notice');
$npiError = Cui::flash('npi_error');
$npiWarning = Cui::flash('npi_warning');
$npiOldInput = Cui::flash('npi_old_input');
$npiOldInput = is_string($npiOldInput) ? json_decode($npiOldInput, true) : null;
if (!is_array($npiOldInput)) {
    $npiOldInput = [];
}

if (!is_array($npiProgram) || $npiProgram === []) {
    http_response_code(404);
    echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => 'NPI 平台', 'href' => '/laptop-npi'], ['label' => 'NPI 项目', 'href' => '/laptop-npi/programs'], ['label' => '项目不存在']]);
    require PLATFORM_PATH . '/views/components/laptop-npi-tabs.php';
    if ($npiNotice !== null) {
        echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($npiNotice) . '</div>';
    }
    if ($npiError !== null) {
        echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($npiError) . '</div>';
    }
    require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';
    echo '<h1>NPI 项目不存在</h1>';
    echo CuiEmpty::render(
        'NPI 项目不存在',
        '请从 NPI 项目列表进入，或确认项目编号是否正确。',
        CuiButton::render(['label' => '返回 NPI 项目', 'icon' => 'back', 'href' => '/laptop-npi/programs'])
    );
    return;
}

$npiCall = static function (callable $callback, mixed $fallback = []) {
    try {
        return $callback();
    } catch (Throwable) {
        return $fallback;
    }
};

$npiProgramId = (string) ($npiProgram['id'] ?? '');
$npiCanManage = Auth::can('npi.manage');
$npiProgramNo = (string) ($npiProgram['program_no'] ?? $npiProgramId);
$npiProgramName = (string) ($npiProgram['name'] ?? 'NPI 项目');
$npiProfileCode = (string) ($npiProgram['base_profile'] ?? 'generic-global');
$npiLifecycleCode = (string) ($npiProgram['lifecycle_model'] ?? 'global_npi');
$npiCurrentStage = (string) ($npiProgram['current_stage'] ?? 'strategy');
$npiProgramStatus = (string) ($npiProgram['status'] ?? 'active');
$npiPmOwner = (string) ($npiProgram['pm_owner'] ?? '');
$npiStartDate = (string) ($npiProgram['start_date'] ?? '');
$npiTargetLaunch = (string) ($npiProgram['target_launch'] ?? '');
$npiOverdueLaunchDays = 0;
if ((string) ($npiProgram['status'] ?? 'active') === 'active' && $npiTargetLaunch !== ''
    && strtotime($npiTargetLaunch) !== false && strtotime($npiTargetLaunch) < strtotime(date('Y-m-d'))) {
    $npiOverdueLaunchDays = (int) floor((strtotime(date('Y-m-d')) - strtotime($npiTargetLaunch)) / 86400);
}
$npiBudget = (int) ($npiProgram['budget_cents'] ?? 0);
$npiCurrency = (string) ($npiProgram['currency'] ?? 'CNY');
$npiDemandQty = (int) ($npiProgram['demand_qty'] ?? 0);
$npiProjectId = (int) ($npiProgram['project_id'] ?? 0);
$npiCustomer = (string) ($npiProgram['customer'] ?? '');
$npiProductLine = (string) ($npiProgram['product_line'] ?? '');
$npiProductType = (string) ($npiProgram['product_type'] ?? '');
$npiMarkets = [];
$npiMarketsRaw = $npiProgram['markets'] ?? [];
if (is_array($npiMarketsRaw)) {
    $npiMarkets = $npiMarketsRaw;
} elseif (is_string($npiMarketsRaw) && $npiMarketsRaw !== '') {
    $npiDecoded = json_decode($npiMarketsRaw, true);
    $npiMarkets = is_array($npiDecoded) ? $npiDecoded : array_filter(array_map('trim', explode(',', $npiMarketsRaw)));
}

$npiProfileLabel = (string) (LaptopNpiTemplates::PROFILES[$npiProfileCode]['label'] ?? $npiProfileCode);
$npiLifecycleLabel = (string) (LaptopNpiTemplates::LIFECYCLE_MODELS[$npiLifecycleCode]['label'] ?? $npiLifecycleCode);
$npiStageLabel = static fn (string $code): string => LaptopNpiTemplates::stageLabel($code);
$npiDecisionLabels = ['go' => 'GO', 'hold' => 'HOLD', 'kill' => 'KILL', 'recycle' => 'RECYCLE', 'approved' => 'GO', 'rejected' => '驳回'];
$npiStatusLabels = ['active' => '进行中', 'paused' => '已暂停', 'closed' => '已关闭', 'cancelled' => '已取消'];
$npiStatusKinds = ['active' => 'ok', 'paused' => 'warn', 'closed' => 'blue'];
$npiStageStatusLabels = ['not_started' => '未开始', 'in_progress' => '进行中', 'gate_review' => '门禁评审', 'approved' => '已通过', 'rejected' => '已驳回'];
$npiStageStatusKinds = ['not_started' => '', 'in_progress' => 'warn', 'gate_review' => 'blue', 'approved' => 'ok', 'rejected' => 'fail'];
$npiCheckStatusLabels = ['not_started' => '未开始', 'in_progress' => '进行中', 'ready' => '就绪', 'verified' => '已验证', 'waived' => '已豁免', 'failed' => '未通过'];
$npiCheckStatusKinds = ['not_started' => '', 'in_progress' => 'warn', 'ready' => 'blue', 'verified' => 'ok', 'waived' => 'warn', 'failed' => 'fail'];
$npiTaskStatusLabels = ['todo' => '待处理', 'doing' => '进行中', 'blocked' => '阻塞', 'done' => '已完成', 'cancelled' => '已取消'];
$npiTaskStatusKinds = ['todo' => '', 'doing' => 'blue', 'blocked' => 'fail', 'done' => 'ok', 'cancelled' => ''];
$npiRiskSeverityLabels = ['critical' => '严重', 'high' => '高', 'medium' => '中', 'low' => '低'];
$npiRiskSeverityKinds = ['critical' => 'fail', 'high' => 'fail', 'medium' => 'warn', 'low' => 'blue'];
$npiRiskStatusLabels = ['open' => '未关闭', 'mitigating' => '缓解中', 'closed' => '已关闭', 'accepted' => '已接受'];
$npiRiskKindLabels = ['risk' => '风险', 'issue' => '问题', 'change' => '变更'];
$npiWsLabel = static fn (string $code): string => LaptopNpiTemplates::workstreamLabel($code);
$npiRoleLabel = static fn (string $code): string => LaptopNpiTemplates::roleLabel($code);
$npiMoney = static function (int $cents, string $currency = 'CNY'): string {
    $symbol = ['CNY' => '¥', 'USD' => '$', 'EUR' => '€'][strtoupper($currency)] ?? ($currency . ' ');
    return $symbol . number_format($cents / 100, 0);
};
$npiTimeLabel = static function (string $at): string {
    $at = trim($at);
    return $at === '' ? '—' : (strlen($at) >= 16 ? substr($at, 5, 11) : $at);
};

// ---- 读取：阶段 / 门禁 / 检查 / 任务 / 风险 / 决策 / 时间线 / 工作流 / 指导 ----
$npiStages = (array) $npiCall(static fn (): array => $npiEngine->stages($npiProgramId), []);
if ($npiStages === []) {
    // 兜底：按生命周期模板补出阶段（引擎不可用时也能渲染结构）。
    $npiSeq = 0;
    try {
        $npiLifecycleStages = (array) (LaptopNpiTemplates::lifecycle($npiLifecycleCode)['stages'] ?? []);
    } catch (Throwable) {
        $npiLifecycleStages = (array) (LaptopNpiTemplates::lifecycle('global_npi')['stages'] ?? []);
    }
    foreach ($npiLifecycleStages as $npiStageCode) {
        $npiSeq++;
        $npiStages[] = [
            'id' => $npiSeq,
            'program_id' => $npiProgramId,
            'stage_code' => (string) $npiStageCode,
            'seq' => $npiSeq,
            'name' => LaptopNpiTemplates::stageLabel((string) $npiStageCode),
            'status' => (string) $npiStageCode === $npiCurrentStage ? 'in_progress' : 'not_started',
            'planned_start' => $npiStartDate,
            'planned_end' => $npiTargetLaunch,
            'actual_start' => null,
            'actual_end' => null,
            'gate_decision' => null,
        ];
    }
}
usort($npiStages, static fn (array $a, array $b): int => (int) ($a['seq'] ?? 0) <=> (int) ($b['seq'] ?? 0));
$npiApprovedCount = 0;
foreach ($npiStages as $npiStageRow) {
    if ((string) ($npiStageRow['status'] ?? '') === 'approved') {
        $npiApprovedCount++;
    }
}
$npiStageTotal = max(1, count($npiStages));
$npiProgressPercent = (int) round($npiApprovedCount / $npiStageTotal * 100);

$npiGate = (array) $npiCall(static fn (): array => $npiEngine->gateReadiness($npiProgramId, $npiCurrentStage), []);
$npiGateReady = !empty($npiGate['ready']);
$npiGateScore = (int) ($npiGate['score'] ?? 0);
$npiGateBlockers = is_array($npiGate['blockers'] ?? null) ? $npiGate['blockers'] : [];
$npiGateWarnings = is_array($npiGate['warnings'] ?? null) ? $npiGate['warnings'] : [];
$npiGateHint = (string) ($npiGate['decision_hint'] ?? '');

$npiCurrentChecks = (array) $npiCall(static fn (): array => $npiEngine->checks($npiProgramId, $npiCurrentStage), []);
$npiChecksByWorkstream = [];
foreach ($npiCurrentChecks as $npiCheckRow) {
    $npiChecksByWorkstream[(string) ($npiCheckRow['workstream'] ?? 'product_design')][] = $npiCheckRow;
}
$npiAllChecks = (array) $npiCall(static fn (): array => $npiEngine->checks($npiProgramId), []);
$npiVerifiedChecks = 0;
$npiRequiredChecks = 0;
foreach ($npiAllChecks as $npiCheckRow) {
    if (in_array((string) ($npiCheckRow['status'] ?? ''), ['verified', 'waived'], true)) {
        $npiVerifiedChecks++;
    }
    if ((int) ($npiCheckRow['is_required'] ?? 0) === 1 || !empty($npiCheckRow['is_required'])) {
        $npiRequiredChecks++;
    }
}
$npiTasks = (array) $npiCall(static fn (): array => $npiEngine->tasks($npiProgramId), []);
$npiRisks = (array) $npiCall(static fn (): array => $npiEngine->risks($npiProgramId), []);
$npiDecisions = (array) $npiCall(static fn (): array => $npiEngine->decisions($npiProgramId), []);
$npiTimeline = (array) $npiCall(static fn (): array => $npiEngine->timeline($npiProgramId), []);
$npiWsReadinessRaw = (array) $npiCall(static fn (): array => $npiEngine->workstreamReadiness($npiProgramId), []);
$npiGuidance = (array) $npiCall(static fn (): array => $npiEngine->guidance($npiProgramId), []);
$npiToday = date('Y-m-d');
$npiOverdueTasks = 0;
$npiOpenTasks = 0;
foreach ($npiTasks as $npiTaskRow) {
    $npiTaskStatus = (string) ($npiTaskRow['status'] ?? 'todo');
    if (in_array($npiTaskStatus, ['done', 'cancelled'], true)) {
        continue;
    }
    $npiOpenTasks++;
    $npiTaskDue = (string) ($npiTaskRow['due_date'] ?? '');
    if ($npiTaskDue !== '' && $npiTaskDue < $npiToday) {
        $npiOverdueTasks++;
    }
}
$npiOpenRisks = 0;
$npiCriticalRisks = 0;
foreach ($npiRisks as $npiRiskRow) {
    if (in_array((string) ($npiRiskRow['status'] ?? 'open'), ['open', 'mitigating'], true)) {
        $npiOpenRisks++;
        if ((string) ($npiRiskRow['severity'] ?? '') === 'critical') {
            $npiCriticalRisks++;
        }
    }
}
// 工作流就绪归一化：兼容引擎 {workstream,...} / list<row> / {code:row} 形状。
$npiWsReadiness = [];
foreach (array_keys(LaptopNpiTemplates::WORKSTREAMS) as $npiWsCode) {
    $npiWsReadiness[$npiWsCode] = ['workstream' => $npiWsCode, 'score' => 0, 'checks_total' => 0, 'verified' => 0, 'open' => 0, 'tasks_open' => 0, 'risks_open' => 0];
}
foreach ($npiWsReadinessRaw as $npiWsKey => $npiWsRow) {
    if (!is_array($npiWsRow)) {
        continue;
    }
    $npiWsCode = (string) ($npiWsRow['workstream'] ?? $npiWsRow['code'] ?? (is_string($npiWsKey) ? $npiWsKey : ''));
    if (!isset($npiWsReadiness[$npiWsCode])) {
        continue;
    }
    $npiWsChecks = is_array($npiWsRow['checks'] ?? null) ? $npiWsRow['checks'] : [];
    $npiWsTasks = is_array($npiWsRow['tasks'] ?? null) ? $npiWsRow['tasks'] : [];
    $npiWsRisks = is_array($npiWsRow['risks'] ?? null) ? $npiWsRow['risks'] : [];
    $npiWsReadiness[$npiWsCode] = array_merge($npiWsReadiness[$npiWsCode], [
        'score' => (int) ($npiWsRow['score'] ?? 0),
        'checks_total' => (int) ($npiWsChecks['total'] ?? (is_int($npiWsRow['checks'] ?? null) ? $npiWsRow['checks'] : 0)),
        'verified' => (int) ($npiWsChecks['verified'] ?? 0),
        'open' => (int) ($npiWsChecks['open'] ?? 0),
        'tasks_open' => (int) ($npiWsTasks['open'] ?? 0),
        'risks_open' => (int) ($npiWsRisks['open'] ?? 0),
    ]);
}

// 状态选项：优先使用引擎常量，缺失用页面默认（后端仍会校验）。
$npiCheckStatusOptions = ['not_started' => '未开始', 'in_progress' => '进行中', 'verified' => '已验证', 'waived' => '已豁免'];
if (defined('LaptopNpiEngine::CHECK_STATUSES')) {
    $npiConstantStatuses = constant('LaptopNpiEngine::CHECK_STATUSES');
    if (is_array($npiConstantStatuses) && $npiConstantStatuses !== []) {
        $npiCheckStatusOptions = [];
        foreach ($npiConstantStatuses as $npiStatusCode) {
            $npiCheckStatusOptions[(string) $npiStatusCode] = $npiCheckStatusLabels[(string) $npiStatusCode] ?? (string) $npiStatusCode;
        }
    }
}
$npiTaskStatusOptions = ['todo' => '待处理', 'doing' => '进行中', 'blocked' => '阻塞', 'done' => '已完成', 'cancelled' => '已取消'];
if (defined('LaptopNpiEngine::TASK_STATUSES')) {
    $npiConstantTasks = constant('LaptopNpiEngine::TASK_STATUSES');
    if (is_array($npiConstantTasks) && $npiConstantTasks !== []) {
        $npiTaskStatusOptions = [];
        foreach ($npiConstantTasks as $npiTaskCode) {
            $npiTaskStatusOptions[(string) $npiTaskCode] = $npiTaskStatusLabels[(string) $npiTaskCode] ?? (string) $npiTaskCode;
        }
    }
}

// 与既有系统融合（只读计数；无库时用演示值）。
$npiIntegration = ['materials' => 1280, 'boms' => 42, 'demands' => 26, 'contracts' => 14, 'projects' => 9, 'tasks' => 57, 'tasks_open' => 21, 'issues' => 12, 'issues_open' => 5];
if (Database::configured()) {
    try {
        $npiOverview = (new RndIntegrationService(Database::pdo()))->overview();
        $npiIntegration = array_merge($npiIntegration, array_map(static fn ($value): int => (int) $value, $npiOverview));
    } catch (Throwable $e) {
        AppLog::warning(__FILE__, $e);
    }
}

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => 'NPI 平台', 'href' => '/laptop-npi'], ['label' => 'NPI 项目', 'href' => '/laptop-npi/programs'], ['label' => $npiProgramName]]);
require PLATFORM_PATH . '/views/components/laptop-npi-tabs.php';
echo CuiPageHeader::render([
    'title' => $npiProgramName,
    'subtitle' => $npiProgramNo . ' · ' . $npiProfileLabel . ' · ' . $npiLifecycleLabel . ' · PM ' . ($npiPmOwner !== '' ? $npiPmOwner : '待指派'),
    'meta' => CuiBadge::render($npiStageLabel($npiCurrentStage), 'blue') . ' ' . CuiBadge::render($npiStatusLabels[$npiProgramStatus] ?? $npiProgramStatus, $npiStatusKinds[$npiProgramStatus] ?? ''),
    'actions' => [
        CuiButton::render(['label' => '返回项目列表', 'icon' => 'back', 'href' => '/laptop-npi/programs']),
        CuiButton::render(['label' => 'NPI 驾驶舱', 'icon' => 'home', 'href' => '/laptop-npi']),
    ],
]);
if ($npiNotice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($npiNotice) . '</div>';
}
if ($npiError !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($npiError) . '</div>';
}
if ($npiWarning !== null) {
    echo '<div class="alert alert-warn" role="status">' . CuiHtml::e($npiWarning) . '</div>';
}
if ($npiOverdueLaunchDays > 0) {
    echo '<div class="alert alert-warn" role="status">Target launch overdue by ' . $npiOverdueLaunchDays . ' days.</div>';
}
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';

// ---- 项目 KPI ----
echo '<div class="kpis">';
echo CuiKpi::render((string) $npiProgressPercent . '%', '生命周期进度', $npiApprovedCount . ' / ' . $npiStageTotal . ' 阶段已通过');
echo CuiKpi::render((string) $npiGateScore, '当前门禁评分', $npiGateReady ? '就绪' : '阻断');
echo CuiKpi::render((string) $npiVerifiedChecks, '已闭环检查项', '必需 ' . $npiRequiredChecks . ' 项');
echo CuiKpi::render((string) $npiOverdueTasks, '逾期任务', '开任务 ' . $npiOpenTasks);
echo CuiKpi::render((string) $npiOpenRisks, '未关闭风险', '严重 ' . $npiCriticalRisks . ' 项');
echo '</div>';

// ---- 项目概览 ----
echo '<section class="service-panel"><div class="section-head"><h3>项目概览</h3><span>' . CuiHtml::e($npiProfileLabel . ' · ' . $npiLifecycleLabel) . '</span></div>';
echo '<div class="kv">';
$npiOverview = [
    ['项目编号', $npiProgramNo],
    ['公司画像', $npiProfileLabel],
    ['生命周期', $npiLifecycleLabel],
    ['产品线 / 类型', $npiProductLine . ' / ' . $npiProductType],
    ['客户', $npiCustomer !== '' ? $npiCustomer : '—'],
    ['目标市场', $npiMarkets !== [] ? implode(' / ', array_map('strval', $npiMarkets)) : '—'],
    ['项目经理', $npiPmOwner !== '' ? $npiPmOwner : '待指派'],
    ['起止日期', ($npiStartDate !== '' ? $npiStartDate : '—') . ' ~ ' . ($npiTargetLaunch !== '' ? $npiTargetLaunch : '—')],
    ['预算 / 需求量', $npiMoney($npiBudget, $npiCurrency) . ' · ' . number_format($npiDemandQty) . ' 台'],
];
foreach ($npiOverview as $npiOverviewItem) {
    echo '<b>' . CuiHtml::e((string) $npiOverviewItem[0]) . '</b><span>' . CuiHtml::e((string) $npiOverviewItem[1]) . '</span>';
}
echo '<b>关联项目</b><span>' . ($npiProjectId > 0 ? '<a href="' . Cui::url('/projects/' . $npiProjectId) . '">#' . $npiProjectId . '</a>' : '未关联') . '</span>';
echo '</div></section>';

// ---- 生命周期 stepper ----
echo '<section class="service-panel"><div class="section-head"><h3>生命周期门禁</h3><span>' . $npiApprovedCount . ' / ' . $npiStageTotal . ' 阶段已通过 · 当前 ' . CuiHtml::e($npiStageLabel($npiCurrentStage)) . '</span></div>';
echo '<div class="service-steps">';
foreach ($npiStages as $npiStageRow) {
    $npiStageCode = (string) ($npiStageRow['stage_code'] ?? '');
    $npiStageStatus = (string) ($npiStageRow['status'] ?? 'not_started');
    $npiIsCurrent = $npiStageCode === $npiCurrentStage;
    echo '<div class="service-step' . ($npiIsCurrent ? ' sc-current' : '') . '"><span>' . (int) ($npiStageRow['seq'] ?? 0) . '</span>'
        . '<b>' . CuiHtml::e($npiStageLabel($npiStageCode)) . '</b>'
        . '<small>' . CuiBadge::render($npiStageStatusLabels[$npiStageStatus] ?? $npiStageStatus, $npiStageStatusKinds[$npiStageStatus] ?? '') . '</small></div>';
}
echo '</div>';
echo '<p class="hint">生命周期进度 ' . $npiProgressPercent . '%<span class="issue-mini-bar" role="img" aria-label="生命周期进度 ' . $npiProgressPercent . '%"><i style="width:' . max(0, min(100, $npiProgressPercent)) . '%"></i></span></p>';
echo '</section>';

// ---- 当前门禁 ----
echo '<section class="service-panel"><div class="section-head"><h3>当前阶段门禁</h3><span>' . CuiHtml::e($npiStageLabel($npiCurrentStage)) . ' · 评分 ' . $npiGateScore . ' / 100 · ' . ($npiGateReady ? '就绪' : '存在阻断项') . '</span></div>';
echo '<p>' . CuiBadge::render($npiGateReady ? '门禁就绪' : '门禁阻断', $npiGateReady ? 'ok' : 'fail')
    . ' ' . CuiBadge::render('必需 ' . (int) ($npiGate['required'] ?? $npiRequiredChecks), 'blue')
    . ' ' . CuiBadge::render('已验证 ' . (int) ($npiGate['verified'] ?? $npiVerifiedChecks), 'ok')
    . ' ' . CuiBadge::render('已豁免 ' . (int) ($npiGate['waived'] ?? 0), 'warn')
    . ($npiGateHint !== '' ? ' ' . CuiBadge::render('建议 ' . ($npiDecisionLabels[$npiGateHint] ?? $npiGateHint), 'warn') : '')
    . '</p>';
if ($npiGateBlockers !== []) {
    foreach ($npiGateBlockers as $npiBlockerIndex => $npiBlocker) {
        echo '<div class="bom-line"><span class="no">' . ($npiBlockerIndex + 1) . '</span><div class="grow"><b>' . CuiHtml::e((string) $npiBlocker) . '</b><small>阻断项 · 需闭环后才能通过门禁</small></div>' . CuiBadge::render('阻断', 'fail') . '</div>';
    }
} else {
    echo '<p class="hint">当前门禁无阻断项，可提交评审并按 GO/HOLD/KILL/RECYCLE 决策。</p>';
}
if ($npiGateWarnings !== []) {
    echo '<p class="hint">警告：' . CuiHtml::e(implode('；', array_map(static fn ($item): string => (string) $item, $npiGateWarnings))) . '</p>';
}

// 检查项（按工作流分组）
echo '<div class="section-head"><h3>门禁检查项（按工作流）</h3><span>' . count($npiCurrentChecks) . ' 项</span></div>';
if ($npiCurrentChecks === []) {
    echo '<p class="hint">当前阶段暂无检查项模板。</p>';
} else {
    foreach (LaptopNpiTemplates::WORKSTREAMS as $npiWsCode => $npiWs) {
        $npiGroupChecks = $npiChecksByWorkstream[$npiWsCode] ?? [];
        if ($npiGroupChecks === []) {
            continue;
        }
        $npiCheckRows = [];
        foreach ($npiGroupChecks as $npiCheckRow) {
            $npiCheckStatus = (string) ($npiCheckRow['status'] ?? 'not_started');
            $npiCheckRows[] = [
                '<b>' . CuiHtml::e((string) ($npiCheckRow['name'] ?? '')) . '</b><br><span class="tiny">' . CuiHtml::e((string) ($npiCheckRow['description'] ?? '')) . '</span>',
                CuiHtml::e((string) ($npiCheckRow['check_code'] ?? '')),
                (int) ($npiCheckRow['is_required'] ?? 0) === 1 || !empty($npiCheckRow['is_required']) ? CuiBadge::render('必需', 'warn') : '—',
                CuiBadge::render($npiCheckStatusLabels[$npiCheckStatus] ?? $npiCheckStatus, $npiCheckStatusKinds[$npiCheckStatus] ?? ''),
                CuiHtml::e((string) (($npiCheckRow['owner'] ?? '') !== '' ? $npiCheckRow['owner'] : ($npiCheckRow['owner_role'] ?? '—'))),
                CuiHtml::e((string) (($npiCheckRow['evidence'] ?? '') !== '' ? $npiCheckRow['evidence'] : '—')),
                CuiHtml::e((string) (($npiCheckRow['due_date'] ?? '') !== '' ? $npiCheckRow['due_date'] : '—')),
            ];
        }
        echo '<div class="section-head"><h3>' . CuiHtml::e((string) ($npiWs['label'] ?? $npiWsCode)) . '</h3><span>负责人 ' . CuiHtml::e($npiRoleLabel((string) ($npiWs['owner_role'] ?? ''))) . '</span></div>';
        echo CuiTable::render(['检查项', '代码', '必需', '状态', '负责人', '证据', '截止'], $npiCheckRows, ['empty' => '该工作流暂无检查项。']);
    }
}

if ($npiCanManage) {
// 检查项状态/证据更新表单（POST /laptop-npi/check）
echo '<form method="post" action="' . Cui::url('/laptop-npi/check') . '" class="cat-filter">' . Cui::csrfField();
echo '<input type="hidden" name="program_id" value="' . CuiHtml::e($npiProgramId) . '">';
echo '<input type="hidden" name="return" value="' . CuiHtml::e('/laptop-npi/programs/' . $npiProgramId) . '">';
echo '<div class="filter-group"><span>检查项</span><select class="input" name="check_id" required aria-label="检查项">';
foreach (LaptopNpiTemplates::WORKSTREAMS as $npiWsCode => $npiWs) {
    $npiGroupChecks = $npiChecksByWorkstream[$npiWsCode] ?? [];
    if ($npiGroupChecks === []) {
        continue;
    }
    echo '<optgroup label="' . CuiHtml::e((string) ($npiWs['label'] ?? $npiWsCode)) . '">';
    foreach ($npiGroupChecks as $npiCheckRow) {
        $npiCheckStatus = (string) ($npiCheckRow['status'] ?? 'not_started');
        $npiOptionLabel = (string) ($npiCheckRow['check_code'] ?? '') . ' ' . (string) ($npiCheckRow['name'] ?? '') . '（' . ($npiCheckStatusLabels[$npiCheckStatus] ?? $npiCheckStatus) . '）';
        echo '<option value="' . CuiHtml::e((string) ($npiCheckRow['id'] ?? '')) . '">' . CuiHtml::e($npiOptionLabel) . '</option>';
    }
    echo '</optgroup>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>状态</span><select class="input" name="status" aria-label="状态">';
foreach ($npiCheckStatusOptions as $npiStatusCode => $npiStatusText) {
    echo '<option value="' . CuiHtml::e($npiStatusCode) . '">' . CuiHtml::e($npiStatusText) . '</option>';
}
echo '</select></div>';
echo '<label class="filter-group"><span>负责人</span><input class="input" name="owner" maxlength="80" placeholder="可选"></label>';
echo '<label class="filter-group"><span>证据</span><input class="input" name="evidence" maxlength="300" aria-label="NPI evidence" placeholder="文件/版本/证书/测试报告"></label>';
echo '<label class="filter-group"><span>备注</span><input class="input" name="note" maxlength="500" aria-label="NPI decision note" placeholder="waived 时必填"></label>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '更新检查项', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>';
}
echo '<p class="hint">verified 必须填写证据；waived 必须填写备注（后端校验）。</p>';

// 门禁提交与决策表单（POST /laptop-npi/stage/submit、/laptop-npi/stage/decide）
if ($npiCanManage) {
echo '<form method="post" action="' . Cui::url('/laptop-npi/stage/submit') . '" class="cat-filter">' . Cui::csrfField();
echo '<input type="hidden" name="program_id" value="' . CuiHtml::e($npiProgramId) . '">';
echo '<input type="hidden" name="stage" value="' . CuiHtml::e($npiCurrentStage) . '">';
echo '<input type="hidden" name="return" value="' . CuiHtml::e('/laptop-npi/programs/' . $npiProgramId) . '">';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '提交门禁评审', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>';
echo '<form method="post" action="' . Cui::url('/laptop-npi/stage/decide') . '" class="cat-filter" data-confirm="Confirm NPI gate decision?">' . Cui::csrfField();
echo '<input type="hidden" name="program_id" value="' . CuiHtml::e($npiProgramId) . '">';
echo '<input type="hidden" name="stage" value="' . CuiHtml::e($npiCurrentStage) . '">';
echo '<input type="hidden" name="return" value="' . CuiHtml::e('/laptop-npi/programs/' . $npiProgramId) . '">';
echo '<div class="filter-group"><span>决策</span><select class="input" name="decision" required aria-label="NPI decision">';
foreach (['' => 'Select decision', 'go' => 'GO（通过）', 'hold' => 'HOLD（挂起）', 'kill' => 'KILL（终止）', 'recycle' => 'RECYCLE（返工重提）'] as $npiDecisionCode => $npiDecisionLabel) {
    echo '<option value="' . CuiHtml::e($npiDecisionCode) . '"' . (($npiOldInput['decision'] ?? '') === $npiDecisionCode ? ' selected' : '') . '>' . CuiHtml::e($npiDecisionLabel) . '</option>';
}
echo '</select></div>';
echo '<label class="filter-group"><span>评审人</span><input class="input" name="reviewer" maxlength="80" required aria-label="NPI reviewer" value="' . CuiHtml::e('NPI 门禁评审会') . '"></label>';
echo '<label class="filter-group"><span>决策说明</span><input class="input" name="note" maxlength="500" aria-label="NPI decision note" placeholder="决策依据/条件" value="' . CuiHtml::e((string) ($npiOldInput['note'] ?? '')) . '"></label>';
echo '<label class="filter-group"><span>证据</span><input class="input" name="evidence" maxlength="300" aria-label="NPI evidence" placeholder="评审记录/证据引用" value="' . CuiHtml::e((string) ($npiOldInput['evidence'] ?? '')) . '"></label>';
if (($npiOldInput['decision'] ?? '') !== '') {
    echo '<p class="hint">Previous NPI decision was not applied: ' . CuiHtml::e((string) $npiOldInput['decision']) . ' (inputs kept).</p>';
}
echo '<div class="filter-actions">' . CuiButton::render(['label' => '记录门禁决策', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>';
echo '<p class="hint">GO requires gate readiness; HOLD pauses the program; KILL cancels it; RECYCLE keeps it active for rework. Decisions are append-only.</p>';
} else {
    echo '<p class="hint">Read-only role: gate submit/decision forms are hidden.</p>';
}
echo '</section>';

// ---- 七工作流就绪 ----
echo '<section class="service-panel"><div class="section-head"><h3>七工作流就绪</h3><span>当前阶段 ' . CuiHtml::e($npiStageLabel($npiCurrentStage)) . '</span></div>';
$npiWsRows = [];
foreach (LaptopNpiTemplates::WORKSTREAMS as $npiWsCode => $npiWs) {
    $npiWsRow = $npiWsReadiness[$npiWsCode] ?? [];
    $npiWsScore = (int) ($npiWsRow['score'] ?? 0);
    $npiWsRows[] = [
        '<b>' . CuiHtml::e((string) ($npiWs['label'] ?? $npiWsCode)) . '</b>',
        CuiHtml::e($npiRoleLabel((string) ($npiWs['owner_role'] ?? ''))),
        CuiBadge::render($npiWsScore >= 85 ? '就绪' : ($npiWsScore >= 70 ? '关注' : '阻断'), $npiWsScore >= 85 ? 'ok' : ($npiWsScore >= 70 ? 'warn' : 'fail')) . ' ' . CuiHtml::e((string) $npiWsScore . ' 分'),
        CuiHtml::e((string) (int) ($npiWsRow['checks_total'] ?? 0) . ' 检查 / ' . (int) ($npiWsRow['open'] ?? 0) . ' 未闭环（已验证 ' . (int) ($npiWsRow['verified'] ?? 0) . '）'),
        CuiHtml::e((string) (int) ($npiWsRow['tasks_open'] ?? 0) . ' 未完成任务 / ' . (int) ($npiWsRow['risks_open'] ?? 0) . ' 未关闭风险'),
        CuiHtml::e((string) ($npiWs['kpi'] ?? '')),
    ];
}
echo CuiTable::render(['工作流', '负责人角色', '就绪度', '检查项', '任务/风险', '关键指标'], $npiWsRows, ['empty' => '暂无工作流就绪数据。']) . '</section>';

// ---- 任务板 ----
echo '<section class="service-panel"><div class="section-head"><h3>任务板</h3><span>' . count($npiTasks) . ' 项 · 开任务 ' . $npiOpenTasks . ' · 逾期 ' . $npiOverdueTasks . '</span></div>';
$npiTaskRows = [];
foreach ($npiTasks as $npiTaskRow) {
    $npiTaskStatus = (string) ($npiTaskRow['status'] ?? 'todo');
    $npiIsOverdue = !in_array($npiTaskStatus, ['done', 'cancelled'], true) && (string) ($npiTaskRow['due_date'] ?? '') !== '' && (string) $npiTaskRow['due_date'] < $npiToday;
    $npiTaskRows[] = [
        '<b>' . CuiHtml::e((string) ($npiTaskRow['title'] ?? '')) . '</b>',
        CuiHtml::e($npiStageLabel((string) ($npiTaskRow['stage_code'] ?? ''))),
        CuiHtml::e($npiWsLabel((string) ($npiTaskRow['workstream'] ?? ''))),
        CuiHtml::e((string) (($npiTaskRow['owner'] ?? '') !== '' ? $npiTaskRow['owner'] : ($npiTaskRow['owner_role'] ?? '—'))),
        CuiHtml::e((string) ($npiTaskRow['priority'] ?? '')),
        CuiBadge::render($npiTaskStatusLabels[$npiTaskStatus] ?? $npiTaskStatus, $npiTaskStatusKinds[$npiTaskStatus] ?? ''),
        CuiHtml::e((string) (($npiTaskRow['due_date'] ?? '') !== '' ? $npiTaskRow['due_date'] : '—')) . ($npiIsOverdue ? ' ' . CuiBadge::render('逾期', 'fail') : ''),
    ];
}
echo CuiTable::render(['任务', '阶段', '工作流', '负责人', '优先级', '状态', '截止'], $npiTaskRows, ['empty' => '暂无任务。']) . '</section>';
if ($npiCanManage) {
echo '<form method="post" action="' . Cui::url('/laptop-npi/task') . '" class="cat-filter">' . Cui::csrfField();
echo '<input type="hidden" name="action" value="update">';
echo '<input type="hidden" name="program_id" value="' . CuiHtml::e($npiProgramId) . '">';
echo '<input type="hidden" name="return" value="' . CuiHtml::e('/laptop-npi/programs/' . $npiProgramId) . '">';
echo '<div class="filter-group"><span>任务</span><select class="input" name="task_id" required aria-label="任务">';
foreach ($npiTasks as $npiTaskRow) {
    echo '<option value="' . CuiHtml::e((string) ($npiTaskRow['id'] ?? '')) . '">' . CuiHtml::e((string) ($npiTaskRow['title'] ?? '')) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>状态</span><select class="input" name="status" aria-label="状态">';
foreach ($npiTaskStatusOptions as $npiTaskCode => $npiTaskText) {
    echo '<option value="' . CuiHtml::e($npiTaskCode) . '">' . CuiHtml::e($npiTaskText) . '</option>';
}
echo '</select></div>';
echo '<label class="filter-group"><span>负责人</span><input class="input" name="owner" maxlength="80" placeholder="可选"></label>';
echo '<label class="filter-group"><span>备注</span><input class="input" name="note" maxlength="500" aria-label="NPI decision note" placeholder="完成说明/阻塞原因"></label>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '更新任务', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>'; } echo '</section>';

// ---- 风险与决策 ----
echo '<section class="service-panel"><div class="section-head"><h3>风险 / 问题 / 变更</h3><span>' . count($npiRisks) . ' 条 · 未关闭 ' . $npiOpenRisks . '</span></div>';
$npiRiskRows = [];
foreach ($npiRisks as $npiRiskRow) {
    $npiRiskSeverity = (string) ($npiRiskRow['severity'] ?? 'medium');
    $npiRiskRows[] = [
        '<b>' . CuiHtml::e((string) ($npiRiskRow['title'] ?? '')) . '</b>',
        CuiHtml::e($npiStageLabel((string) ($npiRiskRow['stage_code'] ?? ''))),
        CuiHtml::e($npiWsLabel((string) ($npiRiskRow['workstream'] ?? ''))),
        CuiHtml::e($npiRiskKindLabels[(string) ($npiRiskRow['kind'] ?? 'risk')] ?? (string) ($npiRiskRow['kind'] ?? '')),
        CuiBadge::render($npiRiskSeverityLabels[$npiRiskSeverity] ?? $npiRiskSeverity, $npiRiskSeverityKinds[$npiRiskSeverity] ?? 'warn'),
        CuiBadge::render($npiRiskStatusLabels[(string) ($npiRiskRow['status'] ?? 'open')] ?? (string) ($npiRiskRow['status'] ?? ''), (string) ($npiRiskRow['status'] ?? '') === 'open' ? 'fail' : 'ok'),
        CuiHtml::e((string) ($npiRiskRow['owner'] ?? '—')),
        CuiHtml::e((string) (($npiRiskRow['mitigation'] ?? '') !== '' ? $npiRiskRow['mitigation'] : '—')),
    ];
}
echo CuiTable::render(['标题', '阶段', '工作流', '类型', '严重级', '状态', '负责人', '缓解措施'], $npiRiskRows, ['empty' => '暂无风险登记。']) . '</section>';
if ($npiRisks !== []) {
if ($npiCanManage) {
    echo '<form method="post" action="' . Cui::url('/laptop-npi/risk') . '" class="cat-filter">' . Cui::csrfField();
    echo '<input type="hidden" name="action" value="update">';
    echo '<input type="hidden" name="program_id" value="' . CuiHtml::e($npiProgramId) . '">';
    echo '<input type="hidden" name="return" value="' . CuiHtml::e('/laptop-npi/programs/' . $npiProgramId) . '">';
    echo '<div class="filter-group"><span>风险</span><select class="input" name="risk_id" required aria-label="风险">';
    foreach ($npiRisks as $npiRiskRow) {
        echo '<option value="' . CuiHtml::e((string) ($npiRiskRow['id'] ?? '')) . '">' . CuiHtml::e((string) ($npiRiskRow['title'] ?? '')) . '</option>';
    }
    echo '</select></div>';
    echo '<label class="filter-group"><span>状态</span><select class="input" name="status"><option value="open">未关闭</option><option value="mitigating">缓解中</option><option value="closed">已关闭</option></select></label>';
    echo '<label class="filter-group"><span>缓解措施</span><input class="input" name="mitigation" maxlength="300" placeholder="缓解计划/结论"></label>';
    echo '<label class="filter-group"><span>负责人</span><input class="input" name="owner" maxlength="80" placeholder="可选"></label>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '更新风险', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
    echo '</form>';
}
}

echo '<section class="service-panel"><div class="section-head"><h3>决策日志</h3><span>' . count($npiDecisions) . ' 条 · 不可删除，可追加</span></div>';
$npiDecisionRows = [];
foreach ($npiDecisions as $npiDecisionRow) {
    $npiDecisionValue = (string) ($npiDecisionRow['decision'] ?? '');
    $npiDecisionRows[] = [
        CuiHtml::e($npiStageLabel((string) ($npiDecisionRow['stage_code'] ?? ''))),
        CuiBadge::render($npiDecisionLabels[$npiDecisionValue] ?? $npiDecisionValue, in_array($npiDecisionValue, ['go', 'approved'], true) ? 'ok' : 'warn'),
        CuiHtml::e((string) ($npiDecisionRow['rationale'] ?? '')),
        CuiHtml::e((string) ($npiDecisionRow['reviewer'] ?? '—')),
        CuiHtml::e((string) (($npiDecisionRow['evidence'] ?? '') !== '' ? $npiDecisionRow['evidence'] : '—')),
        CuiHtml::e((string) (($npiDecisionRow['decided_at'] ?? '') !== '' ? $npiDecisionRow['decided_at'] : '—')),
    ];
}
echo CuiTable::render(['阶段', '决策', '依据', '评审人', '证据', '决策时间'], $npiDecisionRows, ['empty' => '暂无门禁决策记录。']) . '</section>';

// ---- 指导面板 ----
echo '<section class="service-panel"><div class="section-head"><h3>指导面板</h3><span>下一步动作 / 阻断项 / 风险 / 推荐决策</span></div>';
$npiGuidanceRows = [];
$npiGuidanceBlocks = (array) ($npiGuidance['blockers'] ?? []);
$npiGuidanceActions = (array) ($npiGuidance['next_actions'] ?? []);
$npiGuidanceRisks = (array) ($npiGuidance['risks'] ?? []);
$npiGuidanceOverdueList = (array) ($npiGuidance['overdue_tasks'] ?? []);
$npiGuidanceGapList = (array) ($npiGuidance['compliance_gaps'] ?? []);
foreach (array_slice($npiGuidanceBlocks, 0, 6) as $npiGuidanceBlock) {
    $npiGuidanceRows[] = [CuiBadge::render('阻断', 'fail'), CuiHtml::e((string) $npiGuidanceBlock)];
}
foreach (array_slice($npiGuidanceActions, 0, 6) as $npiGuidanceAction) {
    if (is_array($npiGuidanceAction)) {
        $npiGuidanceAction = (string) ($npiGuidanceAction['action'] ?? $npiGuidanceAction['title'] ?? json_encode($npiGuidanceAction, JSON_UNESCAPED_UNICODE));
    }
    $npiGuidanceRows[] = [CuiBadge::render('下一步', 'blue'), CuiHtml::e((string) $npiGuidanceAction)];
}
foreach (array_slice($npiGuidanceRisks, 0, 5) as $npiGuidanceRisk) {
    if (is_array($npiGuidanceRisk)) {
        $npiGuidanceRisk = (string) ($npiGuidanceRisk['title'] ?? $npiGuidanceRisk['name'] ?? json_encode($npiGuidanceRisk, JSON_UNESCAPED_UNICODE));
    }
    $npiGuidanceRows[] = [CuiBadge::render('风险', 'warn'), CuiHtml::e((string) $npiGuidanceRisk)];
}
foreach (array_slice($npiGuidanceOverdueList, 0, 5) as $npiGuidanceOverdue) {
    if (is_array($npiGuidanceOverdue)) {
        $npiGuidanceOverdue = (string) ($npiGuidanceOverdue['title'] ?? $npiGuidanceOverdue['task_code'] ?? json_encode($npiGuidanceOverdue, JSON_UNESCAPED_UNICODE));
    }
    $npiGuidanceRows[] = [CuiBadge::render('逾期', 'fail'), CuiHtml::e((string) $npiGuidanceOverdue)];
}
foreach (array_slice($npiGuidanceGapList, 0, 5) as $npiGuidanceGap) {
    if (is_array($npiGuidanceGap)) {
        $npiGuidanceGap = trim((string) ($npiGuidanceGap['market'] ?? '') . ' · ' . (string) ($npiGuidanceGap['code'] ?? '') . ' ' . (string) ($npiGuidanceGap['name'] ?? ''));
    }
    $npiGuidanceRows[] = [CuiBadge::render('合规', 'warn'), CuiHtml::e((string) $npiGuidanceGap)];
}
if (count($npiGuidanceGapList) > 5) {
    $npiGuidanceRows[] = [CuiBadge::render('合规', 'warn'), CuiHtml::e('其余 ' . (count($npiGuidanceGapList) - 5) . ' 项合规缺口见就绪总览/模板中心')];
}
$npiRecommendedDecision = (string) ($npiGuidance['recommended_decision'] ?? '');
if ($npiRecommendedDecision !== '') {
    $npiGuidanceRows[] = [CuiBadge::render('推荐决策', 'ok'), CuiHtml::e($npiDecisionLabels[$npiRecommendedDecision] ?? $npiRecommendedDecision)];
}
$npiOwnerFocus = $npiGuidance['owner_focus'] ?? [];
if (is_array($npiOwnerFocus) && $npiOwnerFocus !== []) {
    $npiFocusParts = [];
    foreach ($npiOwnerFocus as $npiFocusKey => $npiFocusValue) {
        if (is_array($npiFocusValue)) {
            $npiFocusLabel = (string) ($npiFocusValue['label'] ?? $npiFocusValue['workstream'] ?? $npiFocusKey);
            $npiFocusScore = (int) ($npiFocusValue['score'] ?? 0);
            $npiFocusThreshold = (int) ($npiFocusValue['threshold'] ?? 0);
            $npiFocusParts[] = $npiFocusLabel . ' ' . $npiFocusScore . ' 分' . ($npiFocusThreshold > 0 ? '（阈值 ' . $npiFocusThreshold . '）' : '');
        } else {
            $npiFocusParts[] = is_string($npiFocusKey) ? $npiFocusKey . '：' . (string) $npiFocusValue : (string) $npiFocusValue;
        }
    }
    $npiGuidanceRows[] = [CuiBadge::render('负责人关注', 'blue'), CuiHtml::e(implode('；', $npiFocusParts))];
}
if ($npiGuidanceRows === []) {
    echo '<p class="hint">暂无指导建议。</p>';
} else {
    foreach ($npiGuidanceRows as $npiGuidanceRow) {
        echo '<div class="bom-line"><span class="no">•</span><div class="grow"><b>' . $npiGuidanceRow[1] . '</b></div>' . $npiGuidanceRow[0] . '</div>';
    }
}
echo '</section>';

// ---- 系统融合（只读）----
echo '<section class="service-panel"><div class="section-head"><h3>与既有系统融合</h3><span>只读计数与深链 · 不写入既有业务表</span></div>';
if ($npiProjectId > 0) {
    echo '<p class="hint"><a href="' . Cui::url('/tasks?project_id=' . $npiProjectId) . '">Project tasks</a></p>';
}
echo '<div class="account-grid">';
$npiIntegrationCards = [
    ['label' => '物料主数据', 'href' => '/materials', 'icon' => 'chip', 'count' => (int) ($npiIntegration['materials'] ?? 0), 'unit' => '条'],
    ['label' => 'BOM 结构', 'href' => '/bom', 'icon' => 'list', 'count' => (int) ($npiIntegration['boms'] ?? 0), 'unit' => '份'],
    ['label' => '物料需求', 'href' => '/demands', 'icon' => 'truck', 'count' => (int) ($npiIntegration['demands'] ?? 0), 'unit' => '条'],
    ['label' => '合同', 'href' => '/buyer/contracts', 'icon' => 'file', 'count' => (int) ($npiIntegration['contracts'] ?? 0), 'unit' => '份'],
    ['label' => '关联项目', 'href' => $npiProjectId > 0 ? '/projects/' . $npiProjectId : '/projects', 'icon' => 'box', 'count' => $npiProjectId > 0 ? 1 : (int) ($npiIntegration['projects'] ?? 0), 'unit' => '个'],
    ['label' => '任务', 'href' => '/tasks', 'icon' => 'check', 'count' => (int) ($npiIntegration['tasks'] ?? 0), 'unit' => '条', 'extra' => '未完成 ' . (int) ($npiIntegration['tasks_open'] ?? 0)],
    ['label' => '问题单', 'href' => '/issues', 'icon' => 'alert', 'count' => (int) ($npiIntegration['issues'] ?? 0), 'unit' => '条', 'extra' => '未关闭 ' . (int) ($npiIntegration['issues_open'] ?? 0)],
];
foreach ($npiIntegrationCards as $npiCard) {
    echo '<a class="account-card" href="' . Cui::url((string) $npiCard['href']) . '"><span>' . Cui::icon((string) $npiCard['icon']) . '</span><b>' . CuiHtml::e((string) $npiCard['label']) . '</b>'
        . '<small>' . (int) $npiCard['count'] . ' ' . CuiHtml::e((string) $npiCard['unit']) . (isset($npiCard['extra']) ? ' · ' . CuiHtml::e((string) $npiCard['extra']) : '') . '</small><i>→</i></a>';
}
echo '</div></section>';

// ---- 时间线 ----
$npiEvents = array_slice($npiTimeline, 0, 20);
echo '<section class="service-panel"><div class="section-head"><h3>项目时间线</h3><span>最近 ' . count($npiEvents) . ' 条留痕 · 倒序</span></div>';
if ($npiEvents === []) {
    echo '<p class="hint">暂无事件；提交门禁、更新检查项/任务/风险后自动留痕。</p>';
} else {
    $npiEntityLabels = ['program' => '项目', 'stage' => '阶段', 'check' => '检查项', 'task' => '任务', 'risk' => '风险', 'decision' => '决策'];
    foreach ($npiEvents as $npiEvent) {
        $npiEntity = (string) ($npiEvent['entity_type'] ?? '');
        $npiAction = (string) ($npiEvent['action'] ?? '');
        $npiActionLabels = ['created' => '创建', 'submitted' => '提交', 'approved' => '通过', 'rejected' => '驳回', 'updated' => '更新', 'decided' => '决策', 'closed' => '关闭'];
        $npiActionKind = in_array($npiAction, ['approved', 'closed'], true) ? 'ok' : ($npiAction === 'rejected' ? 'fail' : 'blue');
        echo '<div class="bom-line"><span class="no">' . CuiHtml::e($npiTimeLabel((string) ($npiEvent['created_at'] ?? ''))) . '</span>'
            . '<div class="grow"><b>' . CuiHtml::e((string) ($npiEvent['message'] ?? '')) . '</b>'
            . '<small>' . CuiHtml::e(($npiEntityLabels[$npiEntity] ?? $npiEntity) . ' · ' . (string) ($npiEvent['actor'] ?? '系统')) . '</small></div>'
            . CuiBadge::render($npiActionLabels[$npiAction] ?? $npiAction, $npiActionKind) . '</div>';
    }
}
echo '</section>';
require PLATFORM_PATH . '/views/components/npi-rnd-gate-preview.php';
require PLATFORM_PATH . '/views/components/npi-stage-evidence-focus.php';

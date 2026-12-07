<?php
declare(strict_types=1);
/**
 * 全球笔记本电脑 NPI 组合驾驶舱（GET /laptop-npi）。
 *
 * 取数：LaptopNpiPageData::engine()（DB 优先，无库/缺表降级演示）。
 * 展示：8 KPI / 画像筛选 / 门禁队列 / 阶段分布 / 七工作流就绪 / 风险清单 / 指导面板 / 演示横幅。
 * 全部动态输出经 CuiHtml::e() 转义；无内联脚本。
 */

$npiLoaded = LaptopNpiPageData::engine();
$npiEngine = $npiLoaded['engine'];
$npiProfiles = (array) ($npiLoaded['profiles'] ?? []);
$npiSummary = (array) ($npiLoaded['summary'] ?? []);
$npiPrograms = $npiEngine->programs();
$npiWorkstreams = LaptopNpiTemplates::WORKSTREAMS;
$npiNotice = Cui::flash('npi_notice');
$npiError = Cui::flash('npi_error');
$loaded = $npiLoaded;

/** 引擎调用兜底：页面不因单次判定异常整体 500。 */
$npiCall = static function (callable $callback, mixed $fallback = []) {
    try {
        return $callback();
    } catch (Throwable) {
        return $fallback;
    }
};
/** 画像筛选（GET profile，白名单校验）。 */
$npiProfileFilter = trim((string) ($_GET['profile'] ?? ''));
if ($npiProfileFilter !== '' && !isset(LaptopNpiTemplates::PROFILES[$npiProfileFilter])) {
    $npiProfileFilter = '';
}
if ($npiProfileFilter !== '') {
    $npiPrograms = array_values(array_filter($npiPrograms, static fn (array $program): bool => (string) ($program['base_profile'] ?? '') === $npiProfileFilter));
}
$npiProfileLabel = static fn (string $code): string => (string) (LaptopNpiTemplates::PROFILES[$code]['label'] ?? $code);
$npiStageLabel = static fn (string $code): string => LaptopNpiTemplates::stageLabel($code);
$npiWsLabel = static fn (string $code): string => LaptopNpiTemplates::workstreamLabel($code);
$npiRoleLabel = static fn (string $code): string => LaptopNpiTemplates::roleLabel($code);
$npiMoney = static function (int $cents, string $currency = 'CNY'): string {
    $symbol = ['CNY' => '¥', 'USD' => '$', 'EUR' => '€'][strtoupper($currency)] ?? ($currency . ' ');
    return $symbol . number_format($cents / 100, 0);
};
$npiSeverityLabels = ['critical' => '严重', 'high' => '高', 'medium' => '中', 'low' => '低'];
$npiSeverityKinds = ['critical' => 'fail', 'high' => 'fail', 'medium' => 'warn', 'low' => 'blue'];
$npiRiskStatusLabels = ['open' => '未关闭', 'mitigating' => '缓解中', 'closed' => '已关闭'];
$npiKindLabels = ['risk' => '风险', 'issue' => '问题', 'change' => '变更'];
$npiDecisionLabels = ['go' => 'GO', 'hold' => 'HOLD', 'kill' => 'KILL', 'recycle' => 'RECYCLE', 'approved' => 'GO', 'rejected' => '驳回'];
$npiToday = date('Y-m-d');

// ---- 汇总指标（优先引擎 kpis(profile)，缺失时页面兜底） ----
$npiKpis = $npiCall(static fn (): array => (array) $npiEngine->kpis($npiProfileFilter !== '' ? $npiProfileFilter : null), []);
if ($npiKpis === []) {
    $npiKpis = $npiSummary;
}
$npiChecksTotal = (int) ($npiKpis['checks_total'] ?? 0);
$npiVerified = (int) ($npiKpis['verified'] ?? 0);
$npiCompletion = $npiChecksTotal > 0 ? (int) round($npiVerified / $npiChecksTotal * 100) : 0;
$npiTasksOpen = (int) ($npiKpis['tasks_open'] ?? 0);
$npiOverdue = (int) ($npiKpis['overdue'] ?? 0);
$npiComplianceGaps = (int) ($npiKpis['compliance_gaps'] ?? 0);

$npiGateQueue = [];
$npiHighRisks = [];
$npiReadyScoreSum = 0;
$npiReadyCount = 0;
$npiCriticalRiskCount = 0;
foreach ($npiPrograms as $npiProgramRow) {
    $npiProgramId = (string) ($npiProgramRow['id'] ?? '');
    $npiCurrentStage = (string) ($npiProgramRow['current_stage'] ?? '');
    $npiGate = (array) $npiCall(static fn (): array => $npiEngine->gateReadiness($npiProgramId, $npiCurrentStage), []);
    $npiRiskRows = (array) $npiCall(static fn (): array => $npiEngine->risks($npiProgramId), []);
    foreach ($npiRiskRows as $npiRiskRow) {
        $npiRiskStatus = (string) ($npiRiskRow['status'] ?? 'open');
        $npiRiskSeverity = (string) ($npiRiskRow['severity'] ?? 'medium');
        if ($npiRiskStatus !== 'open' && $npiRiskStatus !== 'mitigating') {
            continue;
        }
        if ($npiRiskSeverity === 'critical') {
            $npiCriticalRiskCount++;
        }
        if ($npiRiskSeverity === 'critical' || $npiRiskSeverity === 'high') {
            $npiHighRisks[] = $npiRiskRow + [
                'program_no' => (string) ($npiProgramRow['program_no'] ?? ''),
                'program_name' => (string) ($npiProgramRow['name'] ?? ''),
                'program_id' => $npiProgramId,
                'stage_code' => (string) ($npiRiskRow['stage_code'] ?? $npiCurrentStage),
            ];
        }
    }
    $npiReadyScoreSum += (int) ($npiGate['score'] ?? 0);
    $npiReadyCount++;
    $npiGateQueue[] = [
        'program_id' => $npiProgramId,
        'program_no' => (string) ($npiProgramRow['program_no'] ?? ''),
        'program_name' => (string) ($npiProgramRow['name'] ?? ''),
        'profile' => (string) ($npiProgramRow['base_profile'] ?? ''),
        'stage' => $npiCurrentStage,
        'ready' => !empty($npiGate['ready']),
        'score' => (int) ($npiGate['score'] ?? 0),
        'blockers' => count((array) ($npiGate['blockers'] ?? [])),
        'hint' => (string) ($npiGate['decision_hint'] ?? ''),
        'pm' => (string) ($npiProgramRow['pm_owner'] ?? ''),
    ];
}
usort($npiGateQueue, static function (array $a, array $b): int {
    if ($a['ready'] !== $b['ready']) {
        return $a['ready'] ? 1 : -1;
    }
    return $b['blockers'] <=> $a['blockers'];
});
$npiAvgReady = $npiReadyCount > 0 ? (int) round($npiReadyScoreSum / $npiReadyCount) : 0;
$npiGateReady = (int) ($npiKpis['gates_ready'] ?? count(array_filter($npiGateQueue, static fn (array $row): bool => $row['ready'])));
$npiGateBlocked = (int) ($npiKpis['gates_blocked'] ?? (count($npiGateQueue) - $npiGateReady));
$npiHighRiskCount = count($npiHighRisks);

// 阶段分布：优先 kpis by_stage，缺失时按当前阶段计数。
$npiByStage = is_array($npiKpis['by_stage'] ?? null) ? $npiKpis['by_stage'] : [];
if ($npiByStage === []) {
    foreach ($npiPrograms as $npiProgramRow) {
        $npiStageCode = (string) ($npiProgramRow['current_stage'] ?? '');
        $npiByStage[$npiStageCode] = ($npiByStage[$npiStageCode] ?? 0) + 1;
    }
}
$npiByStageMax = max(1, ...array_values(array_map('intval', $npiByStage)));

// 七工作流就绪：优先使用引擎 kpis by_workstream（含已验证/未闭环），缺失时按项目聚合兜底。
$npiWsAgg = [];
foreach (array_keys($npiWorkstreams) as $npiWsCode) {
    $npiWsAgg[$npiWsCode] = ['score' => 0, 'count' => 0, 'open' => 0, 'verified' => 0, 'checks' => 0];
}
$npiWsSource = is_array($npiKpis['by_workstream'] ?? null) ? $npiKpis['by_workstream'] : [];
foreach ($npiWsSource as $npiWsCode => $npiWsRow) {
    if (!isset($npiWsAgg[$npiWsCode]) || !is_array($npiWsRow)) {
        continue;
    }
    $npiWsChecks = (int) ($npiWsRow['total'] ?? $npiWsRow['checks'] ?? 0);
    $npiWsVerified = (int) ($npiWsRow['verified'] ?? 0);
    $npiWsAgg[$npiWsCode]['checks'] = $npiWsChecks;
    $npiWsAgg[$npiWsCode]['verified'] = $npiWsVerified;
    $npiWsAgg[$npiWsCode]['open'] = (int) ($npiWsRow['open'] ?? max(0, $npiWsChecks - $npiWsVerified));
    $npiWsAgg[$npiWsCode]['score'] = $npiWsChecks > 0 ? (int) round($npiWsVerified / $npiWsChecks * 100) : 0;
    $npiWsAgg[$npiWsCode]['count'] = count($npiPrograms);
}
if ($npiWsSource === []) {
    // 兜底：逐项目 workstreamReadiness 聚合（兼容 {workstream:row} 与 list 两种形状）。
    $npiScoreSum = array_fill_keys(array_keys($npiWorkstreams), 0);
    $npiScoreCount = array_fill_keys(array_keys($npiWorkstreams), 0);
    foreach ($npiPrograms as $npiProgramRow) {
        $npiProgramId = (string) ($npiProgramRow['id'] ?? '');
        foreach ((array) $npiCall(static fn (): array => $npiEngine->workstreamReadiness($npiProgramId), []) as $npiWsKey => $npiWsRow) {
            if (!is_array($npiWsRow)) {
                continue;
            }
            $npiWsCode = (string) ($npiWsRow['workstream'] ?? $npiWsRow['code'] ?? (is_string($npiWsKey) ? $npiWsKey : ''));
            if (!isset($npiWsAgg[$npiWsCode])) {
                continue;
            }
            $npiScoreSum[$npiWsCode] += (int) ($npiWsRow['score'] ?? 0);
            $npiScoreCount[$npiWsCode]++;
            $npiWsAgg[$npiWsCode]['count']++;
            $npiWsAgg[$npiWsCode]['open'] += (int) ($npiWsRow['open'] ?? ($npiWsRow['checks']['open'] ?? 0));
            $npiWsAgg[$npiWsCode]['verified'] += (int) ($npiWsRow['verified'] ?? ($npiWsRow['checks']['verified'] ?? 0));
            $npiWsAgg[$npiWsCode]['checks'] += (int) ($npiWsRow['checks']['total'] ?? $npiWsRow['checks'] ?? 0);
        }
    }
    foreach (array_keys($npiWorkstreams) as $npiWsCode) {
        $npiWsAgg[$npiWsCode]['score'] = $npiScoreCount[$npiWsCode] > 0 ? (int) round($npiScoreSum[$npiWsCode] / $npiScoreCount[$npiWsCode]) : 0;
    }
}

// 组合指导：聚合各项目 guidance 的下一步动作 / 阻断项。
$npiGuidanceItems = [];
foreach ($npiPrograms as $npiProgramRow) {
    $npiProgramId = (string) ($npiProgramRow['id'] ?? '');
    $npiGuidance = (array) $npiCall(static fn (): array => $npiEngine->guidance($npiProgramId), []);
    if ($npiGuidance === []) {
        continue;
    }
    $npiProgramTag = (string) ($npiProgramRow['program_no'] ?? '') . ' · ' . (string) ($npiProgramRow['name'] ?? '');
    foreach ((array) ($npiGuidance['blockers'] ?? []) as $npiBlocker) {
        $npiGuidanceItems[] = ['kind' => 'blocker', 'program' => $npiProgramTag, 'text' => (string) $npiBlocker];
    }
    foreach ((array) ($npiGuidance['next_actions'] ?? []) as $npiAction) {
        if (is_array($npiAction)) {
            $npiAction = (string) ($npiAction['action'] ?? $npiAction['title'] ?? json_encode($npiAction, JSON_UNESCAPED_UNICODE));
        }
        $npiGuidanceItems[] = ['kind' => 'action', 'program' => $npiProgramTag, 'text' => (string) $npiAction];
    }
    $npiRecommended = (string) ($npiGuidance['recommended_decision'] ?? '');
    if ($npiRecommended !== '') {
        $npiGuidanceItems[] = ['kind' => 'decision', 'program' => $npiProgramTag, 'text' => '建议决策：' . ($npiDecisionLabels[$npiRecommended] ?? $npiRecommended)];
    }
}
$npiGuidanceItems = array_slice($npiGuidanceItems, 0, 8);

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => 'NPI 平台'], ['label' => '组合驾驶舱']]);
require PLATFORM_PATH . '/views/components/laptop-npi-tabs.php';
echo CuiPageHeader::render([
    'title' => 'NPI 组合驾驶舱',
    'subtitle' => '全球笔记本 NPI 全生命周期：项目组合、门禁队列、七工作流就绪、风险与决策指导。',
    'actions' => [
        CuiButton::render(['label' => 'NPI 项目', 'icon' => 'list', 'href' => '/laptop-npi/programs']),
        CuiButton::render(['label' => '就绪总览', 'icon' => 'scan', 'href' => '/laptop-npi/readiness']),
        CuiButton::render(['label' => '模板中心', 'icon' => 'file', 'href' => '/laptop-npi/templates']),
    ],
]);
if ($npiNotice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($npiNotice) . '</div>';
}
if ($npiError !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($npiError) . '</div>';
}
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';

// ---- 8 KPI ----
echo '<div class="kpis">';
echo CuiKpi::render((string) count($npiPrograms), 'NPI 项目', $npiProfileFilter !== '' ? $npiProfileLabel($npiProfileFilter) : '全部画像');
echo CuiKpi::render((string) $npiGateReady, '门禁就绪', '可放行');
echo CuiKpi::render((string) $npiGateBlocked, '门禁阻断', '待闭环');
echo CuiKpi::render((string) $npiCompletion . '%', '检查完成率', $npiVerified . ' / ' . $npiChecksTotal . ' 项');
echo CuiKpi::render((string) $npiOverdue, '任务逾期', '开任务 ' . $npiTasksOpen);
echo CuiKpi::render((string) $npiHighRiskCount, '高风险', '严重 ' . $npiCriticalRiskCount . ' 项');
echo CuiKpi::render((string) $npiComplianceGaps, '合规缺口', '缺证/待认证');
echo CuiKpi::render((string) $npiAvgReady, '平均就绪', '当前门禁评分');
echo '</div>';

// ---- 画像筛选 ----
echo '<section class="service-panel"><div class="section-head"><h3>画像筛选</h3><span>' . count($npiProfiles) . ' 个公司画像 · 当前 ' . count($npiPrograms) . ' 个项目</span></div>';
echo '<form method="get" action="' . Cui::url('/laptop-npi') . '" class="cat-filter">';
echo '<div class="filter-group"><span>公司画像</span><select class="input" name="profile"><option value="">全部画像</option>';
foreach ($npiProfiles as $npiProfileRow) {
    $npiProfileCode = (string) ($npiProfileRow['code'] ?? '');
    echo '<option value="' . CuiHtml::e($npiProfileCode) . '"' . ($npiProfileFilter === $npiProfileCode ? ' selected' : '') . '>' . CuiHtml::e((string) ($npiProfileRow['label'] ?? $npiProfileCode)) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '筛选', 'variant' => 'primary', 'type' => 'submit']) . '<a class="btn" href="' . Cui::url('/laptop-npi') . '">重置</a></div>';
echo '</form></section>';

// ---- 门禁队列 ----
echo '<section class="service-panel"><div class="section-head"><h3>门禁队列</h3><span>' . $npiGateBlocked . ' 个阻断 / ' . $npiGateReady . ' 个就绪 · 按阻断项优先</span></div>';
$npiGateRows = [];
foreach ($npiGateQueue as $npiQueueRow) {
    $npiGateRows[] = [
        '<a href="' . Cui::url('/laptop-npi/programs/' . rawurlencode((string) $npiQueueRow['program_id'])) . '"><b>' . CuiHtml::e($npiQueueRow['program_no']) . '</b></a>',
        CuiHtml::e($npiQueueRow['program_name']),
        CuiHtml::e($npiProfileLabel($npiQueueRow['profile'])),
        CuiHtml::e($npiStageLabel($npiQueueRow['stage'])),
        CuiBadge::render($npiQueueRow['ready'] ? '就绪' : '阻断', $npiQueueRow['ready'] ? 'ok' : 'fail'),
        CuiHtml::e((string) $npiQueueRow['score'] . ' 分'),
        CuiHtml::e((string) $npiQueueRow['blockers']),
        CuiHtml::e($npiQueueRow['hint'] !== '' ? ($npiDecisionLabels[$npiQueueRow['hint']] ?? $npiQueueRow['hint']) : '—'),
        CuiHtml::e($npiQueueRow['pm'] !== '' ? $npiQueueRow['pm'] : '—'),
    ];
}
echo CuiTable::render(['项目', '名称', '画像', '当前阶段', '门禁', '评分', '阻断项', '决策建议', 'PM'], $npiGateRows, ['empty' => '当前筛选没有 NPI 项目。']) . '</section>';

// ---- 阶段分布 ----
echo '<section class="service-panel"><div class="section-head"><h3>阶段分布</h3><span>当前阶段项目数</span></div>';
$npiStageRows = [];
foreach ($npiByStage as $npiStageCode => $npiStageCount) {
    $npiStageCount = (int) $npiStageCount;
    if ($npiStageCount <= 0) {
        continue;
    }
    $npiWidth = (int) round($npiStageCount / $npiByStageMax * 100);
    $npiStageRows[] = [
        CuiHtml::e($npiStageLabel((string) $npiStageCode)),
        CuiHtml::e((string) $npiStageCount),
        '<span class="issue-mini-bar" role="img" aria-label="' . CuiHtml::e($npiStageLabel((string) $npiStageCode) . ' ' . $npiStageCount . ' 个项目') . '"><i style="width:' . max(0, min(100, $npiWidth)) . '%"></i></span>',
    ];
}
echo CuiTable::render(['阶段', '项目数', '占比'], $npiStageRows, ['empty' => '暂无阶段分布数据。']) . '</section>';

// ---- 七工作流就绪 ----
echo '<section class="service-panel"><div class="section-head"><h3>七工作流就绪</h3><span>按工作流汇总已完成检查项 / 全部检查项</span></div>';
$npiWsRows = [];
foreach ($npiWorkstreams as $npiWsCode => $npiWs) {
    $npiAgg = $npiWsAgg[$npiWsCode];
    $npiScore = (int) ($npiAgg['score'] ?? 0);
    $npiWsRows[] = [
        '<b>' . CuiHtml::e((string) ($npiWs['label'] ?? $npiWsCode)) . '</b>',
        CuiHtml::e($npiRoleLabel((string) ($npiWs['owner_role'] ?? ''))),
        CuiBadge::render($npiScore >= 85 ? '就绪' : ($npiScore >= 70 ? '关注' : '阻断'), $npiScore >= 85 ? 'ok' : ($npiScore >= 70 ? 'warn' : 'fail')) . ' ' . CuiHtml::e((string) $npiScore . ' 分'),
        CuiHtml::e((string) $npiAgg['open'] . ' 未闭环 / ' . $npiAgg['verified'] . ' 已验证 / ' . $npiAgg['checks'] . ' 项'),
        CuiHtml::e((string) $npiAgg['count'] . ' 个项目'),
    ];
}
echo CuiTable::render(['工作流', '负责人角色', '完成率', '检查项', '覆盖项目'], $npiWsRows, ['empty' => '暂无工作流就绪数据。']) . '</section>';

// ---- 风险清单 ----
usort($npiHighRisks, static function (array $a, array $b): int {
    $order = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];
    return ($order[(string) ($a['severity'] ?? 'medium')] ?? 9) <=> ($order[(string) ($b['severity'] ?? 'medium')] ?? 9);
});
echo '<section class="service-panel"><div class="section-head"><h3>风险清单</h3><span>' . count($npiHighRisks) . ' 项高风险/严重风险（未关闭）</span></div>';
$npiRiskTable = [];
foreach (array_slice($npiHighRisks, 0, 12) as $npiRiskRow) {
    $npiRiskSeverity = (string) ($npiRiskRow['severity'] ?? 'medium');
    $npiRiskTable[] = [
        '<a href="' . Cui::url('/laptop-npi/programs/' . rawurlencode((string) ($npiRiskRow['program_id'] ?? ''))) . '"><b>' . CuiHtml::e((string) ($npiRiskRow['program_no'] ?? '')) . '</b></a>',
        CuiHtml::e($npiStageLabel((string) ($npiRiskRow['stage_code'] ?? ''))),
        CuiHtml::e($npiKindLabels[(string) ($npiRiskRow['kind'] ?? 'risk')] ?? (string) ($npiRiskRow['kind'] ?? '')),
        CuiHtml::e((string) ($npiRiskRow['title'] ?? '')),
        CuiBadge::render($npiSeverityLabels[$npiRiskSeverity] ?? $npiRiskSeverity, $npiSeverityKinds[$npiRiskSeverity] ?? 'warn'),
        CuiHtml::e($npiRiskStatusLabels[(string) ($npiRiskRow['status'] ?? 'open')] ?? (string) ($npiRiskRow['status'] ?? '')),
        CuiHtml::e((string) ($npiRiskRow['owner'] ?? '—')),
        CuiHtml::e((string) ($npiRiskRow['mitigation'] ?? '—')),
    ];
}
echo CuiTable::render(['项目', '阶段', '类型', '风险', '严重级', '状态', '负责人', '缓解措施'], $npiRiskTable, ['empty' => '当前没有未关闭的高风险。']) . '</section>';

// ---- 指导面板 ----
echo '<section class="service-panel"><div class="section-head"><h3>指导面板</h3><span>阻断项 / 下一步动作 / 推荐决策</span></div>';
if ($npiGuidanceItems === []) {
    echo '<p class="hint">暂无指导建议；可在项目工作台查看门禁检查与任务。</p>';
} else {
    foreach ($npiGuidanceItems as $npiGuidanceIndex => $npiGuidanceItem) {
        $npiIsBlocker = $npiGuidanceItem['kind'] === 'blocker';
        echo '<div class="bom-line"><span class="no">' . ($npiGuidanceIndex + 1) . '</span><div class="grow"><b>' . CuiHtml::e($npiGuidanceItem['text']) . '</b><small>' . CuiHtml::e($npiGuidanceItem['program']) . '</small></div>'
            . CuiBadge::render($npiIsBlocker ? '阻断' : ($npiGuidanceItem['kind'] === 'decision' ? '决策' : '下一步'), $npiIsBlocker ? 'fail' : 'blue') . '</div>';
    }
}
echo '</section>';

<?php
declare(strict_types=1);
/**
 * 研发驾驶舱（GET /rnd）· v2 升级版。
 *
 * 取数：
 * - v1 交付域：RndPageData::engine()（项目/需求/缺陷/迭代/发布/度量）；
 * - v2 程序域：RndProgramPageData::engine()（程序/阶段/职能/交付物/门禁/行业/事件 + 系统集成计数）。
 * 页面保留 v1 KPI 与阶段门矩阵，并新增行业组合、9 阶段漏斗、门禁队列、职能负载 TOP、
 * 风险清单与最近事件。全部动态输出经 CuiHtml::e()；只读页，无写操作/CSRF。
 */

// ---- v1 交付域（保留原有 KPI 口径） ----
$rndLoaded = RndPageData::engine();
$rndEngine = $rndLoaded['engine'];
$rndDashboard = $rndEngine->dashboard();
$rndMetrics = (array) ($rndDashboard['metrics'] ?? $rndEngine->metrics());
$rndProjects = $rndEngine->projects();
$rndTimeline = $rndEngine->timeline();
$rndRisks = is_array($rndDashboard['risks'] ?? null) ? $rndDashboard['risks'] : [];

// ---- v2 程序域 ----
$progLoaded = RndProgramPageData::engine();
$progEngine = $progLoaded['engine'];

/** 程序引擎调用兜底：单项数据异常时降级为空，保证驾驶舱整页可渲染。 */
$progCall = static function (callable $callback, mixed $fallback = []): mixed {
    try {
        return $callback();
    } catch (Throwable) {
        return $fallback;
    }
};
$progDashboard = (array) $progCall(static fn (): array => $progEngine->dashboard(), []);
$progMetrics = is_array($progDashboard['metrics'] ?? null)
    ? (array) $progDashboard['metrics']
    : (array) $progCall(static fn (): array => $progEngine->metrics(), []);
$progPrograms = (array) $progCall(static fn (): array => $progEngine->programs(), []);
$progTimeline = (array) $progCall(static fn (): array => $progEngine->timeline(), []);

// ---- 展示口径 ----
$rndStageLabels = RndDeliveryEngine::STAGE_LABELS;
$rndLevelLabels = ['healthy' => '健康', 'watch' => '关注', 'risk' => '风险'];
$rndLevelKinds = ['healthy' => 'ok', 'watch' => 'warn', 'risk' => 'fail'];
$rndGateStatusLabels = ['approved' => '已通过', 'rejected' => '已驳回', 'pending' => '待评审', 'missing' => '未评审'];
$rndGateStatusKinds = ['approved' => 'ok', 'rejected' => 'fail', 'pending' => 'warn', 'missing' => ''];
$rndEntityLabels = ['project' => '项目', 'requirement' => '需求', 'defect' => '缺陷', 'iteration' => '迭代', 'release' => '发布', 'gate' => '阶段门'];
$rndRiskTypeLabels = [
    'overdue_requirement' => '需求超期',
    'blocker_defect' => '阻断缺陷',
    'gate_missing' => '阶段门缺失',
    'release_blocked' => '发布阻断',
    'defect' => '缺陷',
    'release' => '发布',
    'requirement' => '需求',
    'gate' => '阶段门',
    'schedule' => '进度',
    'health' => '健康度',
    'budget' => '预算',
];
$progRiskTypeLabels = [
    'gate_blocked' => '阶段门阻断',
    'gate_review' => '门禁待评审',
    'gate_pending' => '门禁待评审',
    'deliverable_overdue' => '交付物逾期',
    'phase_delayed' => '阶段延期',
    'delayed' => '阶段延期',
    'delay' => '阶段延期',
    'open_blocker' => '未关闭阻断问题',
    'no_pm' => 'PM 负责人缺失',
    'health_risk' => '健康度风险',
    'health' => '健康度',
    'cert_pending' => '认证待办',
    'eol' => 'EOL 风险',
    'discipline' => '职能风险',
    'issue' => '问题',
    'phase' => '阶段',
    'final_item' => 'ODM 清单',
    'final_item_blocked' => 'Final Item 阻断',
    'final_item_overdue' => 'Final Item 逾期',
    'final_items' => 'ODM 清单',
];
$riskLevelLabels = ['blocker' => '阻断', 'critical' => '高', 'high' => '高', 'medium' => '中', 'low' => '低', 'risk' => '高'];
$riskLevelKinds = ['blocker' => 'fail', 'critical' => 'fail', 'high' => 'fail', 'medium' => 'warn', 'low' => 'blue', 'risk' => 'fail'];
$rndActionLabels = ['created' => '创建', 'started' => '启动', 'updated' => '更新', 'approved' => '通过', 'rejected' => '驳回', 'closed' => '关闭', 'verified' => '验证通过', 'verifying' => '验证中', 'fixing' => '修复中', 'triage' => '分诊中', 'released' => '已发布'];
$progActionLabels = [
    'created' => '创建', 'submitted' => '提交', 'approved' => '通过', 'rejected' => '驳回',
    'updated' => '更新', 'closed' => '关闭', 'status_changed' => '状态变更', 'deliverable' => '交付物',
    'discipline' => '职能', 'phase' => '阶段', 'submitted_gate' => '提交门禁', 'final_item' => '设计清单',
    'verified' => '已验证', 'waived' => '已豁免',
];
$progEntityLabels = ['program' => '程序', 'phase' => '阶段', 'deliverable' => '交付物', 'discipline' => '职能', 'review' => '评审', 'final_item' => 'Final Item'];

/** 时间显示：取「月-日 时:分」，非法格式原样展示。 */
$timeLabel = static function (string $at): string {
    $at = trim($at);
    if ($at === '') {
        return '—';
    }
    return strlen($at) >= 16 ? substr($at, 5, 11) : $at;
};
/** 程序健康摘要（program() 一般已附带 health，异常时回退 programHealth()）。 */
$progHealthOf = static function (array $program) use ($progEngine, $progCall): array {
    $health = is_array($program['health'] ?? null) ? $program['health'] : [];
    if ($health === []) {
        $health = (array) $progCall(static fn (): array => $progEngine->programHealth((string) ($program['id'] ?? '')), []);
    }
    return [
        'score' => (int) ($health['score'] ?? 0),
        'level' => (string) ($health['level'] ?? ''),
    ];
};

// 程序规范化索引：行业组合/门禁队列/风险/事件共用。
$progRows = [];
$progNames = [];
foreach ($progPrograms as $progProgram) {
    $progId = (string) ($progProgram['id'] ?? '');
    if ($progId === '') {
        continue;
    }
    $progIndustry = (string) ($progProgram['industry'] ?? '');
    $progPhase = (string) ($progProgram['current_phase'] ?? '');
    $progHealth = $progHealthOf($progProgram);
    $progRows[$progId] = [
        'id' => $progId,
        'program_no' => (string) ($progProgram['program_no'] ?? $progId),
        'name' => (string) ($progProgram['name'] ?? $progId),
        'industry' => $progIndustry,
        'industry_label' => RndIndustryTemplates::industryLabel($progIndustry),
        'current_phase' => $progPhase,
        'current_phase_label' => (string) ($progProgram['current_phase_label'] ?? RndIndustryTemplates::phaseLabel($progPhase, $progIndustry)),
        'pm_owner' => (string) ($progProgram['pm_owner'] ?? '—'),
        'status' => (string) ($progProgram['status'] ?? 'active'),
        'project_id' => (int) ($progProgram['project_id'] ?? 0),
        'health_score' => $progHealth['score'],
        'health_level' => $progHealth['level'],
    ];
    $progNames[$progId] = $progRows[$progId]['name'];
}

// ---- v2.1 ODM Final Design Item：4 卡一组 KPI 与当前阶段清单风险（旧引擎安全降级） ----
$finalItemSupported = is_object($progEngine) && method_exists($progEngine, 'finalItems');
$finalMetricsProvided = array_key_exists('final_items_total', $progMetrics);
$finalKpi = [
    'total' => (int) ($progMetrics['final_items_total'] ?? 0),
    'verified' => (int) ($progMetrics['final_items_verified'] ?? 0),
    'open' => (int) ($progMetrics['final_items_open'] ?? 0),
    'overdue' => (int) ($progMetrics['final_items_overdue'] ?? 0),
    'blocking' => (int) ($progMetrics['final_items_blocking_current'] ?? $progMetrics['final_items_blocking'] ?? 0),
    'blocking_all' => (int) ($progMetrics['final_items_blocking'] ?? 0),
];
$finalRiskRows = [];
$finalScannedPrograms = 0;
if ($finalItemSupported) {
    $finalToday = date('Y-m-d');
    foreach ($progRows as $progRow) {
        $finalStage = $progRow['current_phase'];
        if (!in_array($finalStage, RndIndustryTemplates::FINAL_ITEM_STAGES, true)) {
            continue;
        }
        if ($finalScannedPrograms >= 30) {
            // 大程序量下驾驶舱只扫描前 30 个处于 DVT/PVT/MP 的程序，避免渲染过慢。
            break;
        }
        $finalScannedPrograms++;
        $finalItems = (array) $progCall(static fn (): array => $progEngine->finalItems($progRow['id'], $finalStage), []);
        $finalTotal = count($finalItems);
        $finalVerified = 0;
        $finalOpen = 0;
        $finalBlocking = 0;
        $finalOverdue = 0;
        $finalOpenNames = [];
        foreach ($finalItems as $finalItem) {
            $finalStatus = (string) ($finalItem['status'] ?? '');
            if ($finalStatus === 'verified') {
                $finalVerified++;
                continue;
            }
            if ($finalStatus === 'waived') {
                continue;
            }
            $finalOpen++;
            if (!empty($finalItem['is_block_gate'])) {
                $finalBlocking++;
                if (count($finalOpenNames) < 3) {
                    $finalOpenNames[] = (string) ($finalItem['name'] ?? '');
                }
            }
            $finalDue = trim((string) ($finalItem['due_date'] ?? ''));
            if ($finalDue !== '' && $finalDue < $finalToday) {
                $finalOverdue++;
            }
        }
        // 引擎 metrics 尚未提供 final item 统计时，按逐程序清单兜底聚合全局 KPI。
        if (!$finalMetricsProvided) {
            $finalKpi['total'] += $finalTotal;
            $finalKpi['verified'] += $finalVerified;
            $finalKpi['open'] += $finalOpen;
            $finalKpi['blocking'] += $finalBlocking;
            $finalKpi['overdue'] += $finalOverdue;
        }
        if ($finalOpen === 0 && $finalOverdue === 0) {
            continue;
        }
        $finalPercent = $finalTotal > 0 ? (int) round($finalVerified / $finalTotal * 100) : 0;
        $finalOpenText = implode('、', $finalOpenNames) . ($finalOpen > count($finalOpenNames) && $finalOpenNames !== [] ? ' 等' : '');
        $finalRiskRows[] = [
            '<a href="' . Cui::url('/rnd/programs/' . rawurlencode($progRow['id'])) . '"><b>' . CuiHtml::e($progRow['program_no']) . '</b></a>',
            CuiHtml::e($progRow['industry_label']),
            CuiHtml::e($progRow['current_phase_label']),
            ['html' => '<span class="issue-mini-bar" role="img" aria-label="Final Item 完成 ' . $finalPercent . '%"><i style="width:' . $finalPercent . '%"></i></span> '
                . $finalPercent . '%<br><span class="hint">' . $finalVerified . '/' . $finalTotal . ' verified</span>'],
            ['html' => $finalBlocking > 0 ? CuiBadge::render($finalBlocking . ' 项', 'fail') : '<span class="hint">无</span>'],
            ['html' => $finalOverdue > 0 ? CuiBadge::render($finalOverdue . ' 项', 'warn') : '<span class="hint">无</span>'],
            CuiHtml::e($finalOpenText !== '' ? $finalOpenText : '—'),
            ['html' => '<div class="filter-actions">'
                . CuiButton::render(['label' => '设计清单', 'size' => 'sm', 'href' => '/rnd/final-items?program=' . rawurlencode($progRow['id'])])
                . CuiButton::render(['label' => '程序详情', 'size' => 'sm', 'href' => '/rnd/programs/' . rawurlencode($progRow['id'])])
                . '</div>'],
        ];
    }
}
$finalCompletion = $finalKpi['total'] > 0 ? (int) round($finalKpi['verified'] / $finalKpi['total'] * 100) : 0;

// ---- 行业组合：4 行业程序数 + 当前阶段分布 + 平均健康 ----
$industryGroups = [];
foreach (RndIndustryTemplates::INDUSTRIES as $industryCode => $industryLabel) {
    $industryGroups[$industryCode] = ['label' => $industryLabel, 'rows' => []];
}
foreach ($progRows as $progRow) {
    if (isset($industryGroups[$progRow['industry']])) {
        $industryGroups[$progRow['industry']]['rows'][] = $progRow;
    }
}
$industryRows = [];
foreach ($industryGroups as $industryCode => $industryGroup) {
    $count = count($industryGroup['rows']);
    $phaseCounts = array_fill_keys(RndIndustryTemplates::PHASES, 0);
    $healthSum = 0;
    $healthCount = 0;
    foreach ($industryGroup['rows'] as $progRow) {
        if (isset($phaseCounts[$progRow['current_phase']])) {
            $phaseCounts[$progRow['current_phase']]++;
        }
        $healthSum += $progRow['health_score'];
        $healthCount++;
    }
    $distribution = [];
    foreach (RndIndustryTemplates::PHASES as $phaseCode) {
        if ($phaseCounts[$phaseCode] > 0) {
            $distribution[] = (RndIndustryTemplates::PHASE_LABELS[$phaseCode] ?? $phaseCode) . ' ×' . $phaseCounts[$phaseCode];
        }
    }
    $industryRows[] = [
        '<a href="' . Cui::url('/rnd/programs?industry=' . rawurlencode($industryCode)) . '"><b>' . CuiHtml::e($industryGroup['label']) . '</b></a>',
        CuiHtml::e((string) $count),
        CuiHtml::e($distribution === [] ? '暂无程序' : implode('、', $distribution)),
        CuiHtml::e($healthCount > 0 ? (string) (int) round($healthSum / $healthCount) : '—'),
        ['html' => CuiButton::render(['label' => '查看程序', 'size' => 'sm', 'href' => '/rnd/programs?industry=' . rawurlencode($industryCode)])],
    ];
}

// ---- 9 阶段漏斗：优先 dashboard.phase_funnel（已到达/已通过/当前停留），缺失时按当前阶段汇总 ----
$phaseFunnel = is_array($progDashboard['phase_funnel'] ?? null) ? $progDashboard['phase_funnel'] : [];
$phaseRows = [];
$phaseTotal = count($progRows);
if ($phaseFunnel !== []) {
    $phaseReachBase = (int) ($phaseFunnel[0]['reached'] ?? 0);
    foreach ($phaseFunnel as $funnelRow) {
        $phaseCode = (string) ($funnelRow['phase'] ?? '');
        $reached = (int) ($funnelRow['reached'] ?? 0);
        $approved = (int) ($funnelRow['approved'] ?? 0);
        $current = (int) ($funnelRow['current'] ?? 0);
        $reachedPercent = $phaseReachBase > 0 ? (int) round($reached / $phaseReachBase * 100) : 0;
        $phaseRows[] = [
            CuiHtml::e((string) ($funnelRow['label'] ?? (RndIndustryTemplates::PHASE_LABELS[$phaseCode] ?? $phaseCode))),
            CuiHtml::e((string) $reached),
            CuiHtml::e((string) $approved),
            CuiHtml::e((string) $current),
            ['html' => '<span class="issue-mini-bar" role="img" aria-label="到达占比 ' . $reachedPercent . '%"><i style="width:' . $reachedPercent . '%"></i></span> ' . $reachedPercent . '%'],
        ];
    }
} else {
    // 兜底：按程序当前阶段汇总。
    $phaseCounts = array_fill_keys(RndIndustryTemplates::PHASES, 0);
    foreach ($progRows as $progRow) {
        if (isset($phaseCounts[$progRow['current_phase']])) {
            $phaseCounts[$progRow['current_phase']]++;
        }
    }
    foreach (RndIndustryTemplates::PHASES as $phaseCode) {
        $phaseCount = (int) ($phaseCounts[$phaseCode] ?? 0);
        $phasePercent = $phaseTotal > 0 ? (int) round($phaseCount / $phaseTotal * 100) : 0;
        $phaseRows[] = [
            CuiHtml::e(RndIndustryTemplates::PHASE_LABELS[$phaseCode] ?? $phaseCode),
            CuiHtml::e((string) $phaseCount),
            '—',
            '—',
            ['html' => '<span class="issue-mini-bar" role="img" aria-label="程序占比 ' . $phasePercent . '%"><i style="width:' . $phasePercent . '%"></i></span> ' . $phasePercent . '%'],
        ];
    }
}

// ---- 门禁队列：dashboard.gate_queue（当前阶段待评审/阻断，最多 12 行） ----
$gateQueueRows = [];
$gatePendingTotal = 0;
$gateBlockedTotal = 0;
$gateQueue = is_array($progDashboard['gate_queue'] ?? null) ? $progDashboard['gate_queue'] : [];
foreach ($gateQueue as $queueRow) {
    $queueReady = !empty($queueRow['ready']);
    $queueSubmitted = !empty($queueRow['submitted']);
    if ($queueReady && !$queueSubmitted) {
        continue;
    }
    if ($queueSubmitted) {
        $gatePendingTotal++;
    }
    if (!$queueReady) {
        $gateBlockedTotal++;
    }
    $queueProgramId = (string) ($queueRow['program_id'] ?? '');
    $queuePhase = (string) ($queueRow['phase'] ?? '');
    $readiness = (array) $progCall(static fn (): array => $progEngine->gateReadiness($queueProgramId, $queuePhase), []);
    $gateBlockers = is_array($readiness['blockers'] ?? null) ? $readiness['blockers'] : [];
    $blockerText = implode('；', array_map(static fn ($blocker): string => (string) $blocker, array_slice($gateBlockers, 0, 2)));
    $stateLabel = $queueSubmitted ? ($queueReady ? '待评审' : '待评审 · 阻断') : '阻断';
    $stateKind = $queueReady ? 'warn' : 'fail';
    $gateQueueRows[] = [
        '<a href="' . Cui::url('/rnd/programs/' . rawurlencode($queueProgramId)) . '"><b>' . CuiHtml::e((string) ($queueRow['program_no'] ?? $queueProgramId)) . '</b></a>',
        CuiHtml::e((string) ($queueRow['industry_label'] ?? '')),
        CuiHtml::e((string) ($queueRow['label'] ?? (RndIndustryTemplates::PHASE_LABELS[$queuePhase] ?? $queuePhase))),
        ['html' => CuiBadge::render($stateLabel, $stateKind)],
        CuiHtml::e((string) (int) ($queueRow['score'] ?? 0)),
        CuiHtml::e((string) (int) ($queueRow['blockers'] ?? 0)),
        CuiHtml::e($blockerText !== '' ? $blockerText : '—'),
        ['html' => CuiButton::render(['label' => '查看', 'size' => 'sm', 'href' => '/rnd/programs/' . rawurlencode($queueProgramId)])],
    ];
    if (count($gateQueueRows) >= 12) {
        break;
    }
}

// ---- 职能负载 TOP：优先 metrics.discipline_load，缺失时按 disciplineSummary 汇总 ----
$disciplineLoad = [];
$rawDisciplineLoad = $progMetrics['discipline_load'] ?? [];
if (is_array($rawDisciplineLoad)) {
    foreach ($rawDisciplineLoad as $loadKey => $loadValue) {
        if (is_int($loadKey)) {
            if (is_array($loadValue)) {
                $disciplineCode = (string) ($loadValue['discipline'] ?? ($loadValue['code'] ?? ''));
                $load = (int) ($loadValue['load'] ?? ($loadValue['pending'] ?? ($loadValue['count'] ?? 0)));
            } else {
                continue;
            }
        } else {
            $disciplineCode = (string) $loadKey;
            $load = is_array($loadValue)
                ? (int) ($loadValue['load'] ?? ($loadValue['pending'] ?? ($loadValue['count'] ?? 0)))
                : (int) $loadValue;
        }
        if (RndIndustryTemplates::hasDiscipline($disciplineCode)) {
            $disciplineLoad[$disciplineCode] = ($disciplineLoad[$disciplineCode] ?? 0) + $load;
        }
    }
}
if ($disciplineLoad === []) {
    $computedLoad = [];
    $scanned = 0;
    foreach ($progRows as $progRow) {
        if ($scanned >= 30) {
            break;
        }
        $scanned++;
        foreach (RndIndustryTemplates::DISCIPLINES as $disciplineCode) {
            $summary = (array) $progCall(static fn (): array => $progEngine->disciplineSummary($progRow['id'], $disciplineCode), []);
            $load = (int) ($summary['pending'] ?? 0) + (int) ($summary['active'] ?? 0);
            if ($load > 0) {
                $computedLoad[$disciplineCode] = ($computedLoad[$disciplineCode] ?? 0) + $load;
            }
        }
    }
    $disciplineLoad = $computedLoad;
}
arsort($disciplineLoad);
$topDisciplineLoads = array_slice($disciplineLoad, 0, 8, true);
$maxDisciplineLoad = $topDisciplineLoads === [] ? 0 : max($topDisciplineLoads);
$disciplineLoadRows = [];
foreach ($topDisciplineLoads as $disciplineCode => $load) {
    $loadPercent = $maxDisciplineLoad > 0 ? (int) round($load / $maxDisciplineLoad * 100) : 0;
    $disciplineLoadRows[] = [
        '<a href="' . Cui::url('/rnd/disciplines?discipline=' . rawurlencode((string) $disciplineCode)) . '"><b>' . CuiHtml::e(RndIndustryTemplates::disciplineLabel((string) $disciplineCode)) . '</b></a>',
        CuiHtml::e((string) $load),
        ['html' => '<span class="issue-mini-bar" role="img" aria-label="负载占比 ' . $loadPercent . '%"><i style="width:' . $loadPercent . '%"></i></span> ' . $loadPercent . '%'],
        ['html' => CuiButton::render(['label' => '查看交付物', 'size' => 'sm', 'href' => '/rnd/disciplines?discipline=' . rawurlencode((string) $disciplineCode)])],
    ];
}

// ---- 风险清单：v2 程序风险 + v1 交付风险合并 ----
$riskRows = [];
$progRisks = is_array($progDashboard['risks'] ?? null) ? $progDashboard['risks'] : [];
foreach ($progRisks as $progRisk) {
    $level = (string) ($progRisk['level'] ?? '');
    $type = (string) ($progRisk['type'] ?? '');
    $programId = (string) ($progRisk['program_id'] ?? ($progRisk['id'] ?? ''));
    $object = $progNames[$programId] ?? $progNames[(string) ($progRisk['program_id'] ?? '')] ?? ($programId !== '' ? '程序 #' . $programId : '—');
    $riskRows[] = [
        CuiBadge::render($riskLevelLabels[$level] ?? ($level !== '' ? $level : '提示'), $riskLevelKinds[$level] ?? 'warn'),
        CuiBadge::render('程序', 'blue'),
        CuiHtml::e($progRiskTypeLabels[$type] ?? ($type !== '' ? $type : '风险')),
        CuiHtml::e($object),
        CuiHtml::e((string) ($progRisk['message'] ?? '')),
    ];
}
$rndProjectNames = [];
foreach ($rndProjects as $rndProjectRow) {
    $rndProjectNames[(string) ($rndProjectRow['id'] ?? '')] = (string) ($rndProjectRow['name'] ?? '');
}
foreach ($rndRisks as $rndRisk) {
    $level = (string) ($rndRisk['level'] ?? '');
    $type = (string) ($rndRisk['type'] ?? '');
    $projectId = (string) ($rndRisk['project_id'] ?? '');
    $riskRows[] = [
        CuiBadge::render($riskLevelLabels[$level] ?? ($level !== '' ? $level : '提示'), $riskLevelKinds[$level] ?? 'warn'),
        CuiBadge::render('交付', ''),
        CuiHtml::e($rndRiskTypeLabels[$type] ?? ($type !== '' ? $type : '风险')),
        CuiHtml::e($rndProjectNames[$projectId] ?? ($projectId !== '' ? '项目 #' . $projectId : '—')),
        CuiHtml::e((string) ($rndRisk['message'] ?? '')),
    ];
}

// ---- 最近事件：v1 交付事件 + v2 程序事件按时间倒序合并 ----
$eventRows = [];
foreach ($rndTimeline as $rndEvent) {
    $eventRows[] = [
        'time' => (string) ($rndEvent['created_at'] ?? ''),
        'id' => (string) ($rndEvent['id'] ?? ''),
        'source' => 'delivery',
        'message' => (string) ($rndEvent['message'] ?? ''),
        'meta' => ($rndEntityLabels[(string) ($rndEvent['entity_type'] ?? '')] ?? (string) ($rndEvent['entity_type'] ?? ''))
            . ' · ' . (string) ($rndEvent['actor'] ?? '系统'),
        'action' => $rndActionLabels[(string) ($rndEvent['action'] ?? '')] ?? (string) ($rndEvent['action'] ?? ''),
    ];
}
foreach ($progTimeline as $progEvent) {
    $eventRows[] = [
        'time' => (string) ($progEvent['created_at'] ?? ''),
        'id' => (string) ($progEvent['id'] ?? ''),
        'source' => 'program',
        'message' => (string) ($progEvent['message'] ?? ''),
        'meta' => ($progEntityLabels[(string) ($progEvent['entity_type'] ?? '')] ?? (string) ($progEvent['entity_type'] ?? ''))
            . ' · ' . (string) ($progEvent['actor'] ?? '系统'),
        'action' => $progActionLabels[(string) ($progEvent['action'] ?? '')] ?? (string) ($progEvent['action'] ?? ''),
    ];
}
usort($eventRows, static function (array $a, array $b): int {
    $cmp = strcmp($b['time'], $a['time']);
    return $cmp !== 0 ? $cmp : strcmp($b['id'], $a['id']);
});
$eventRows = array_slice($eventRows, 0, 10);

$rndNotice = Cui::flash('rnd_notice');
$rndError = Cui::flash('rnd_error');

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '研发管理'], ['label' => '研发驾驶舱']]);
require PLATFORM_PATH . '/views/components/rnd-tabs.php';
require PLATFORM_PATH . '/views/components/rnd-program-tabs.php';
echo CuiPageHeader::render([
    'title' => '研发驾驶舱',
    'subtitle' => '交付域（项目/需求/缺陷/迭代/发布）与程序域（4 行业 × 9 阶段 × 16 职能）的统一驾驶舱；ODM Final Design Item 与阶段门禁、跨系统融合一屏总览。',
    'actions' => [
        CuiButton::render(['label' => '研发程序', 'icon' => 'list', 'href' => '/rnd/programs']),
        CuiButton::render(['label' => 'Final Items', 'icon' => 'check', 'href' => '/rnd/final-items']),
        CuiButton::render(['label' => '职能矩阵', 'icon' => 'scan', 'href' => '/rnd/disciplines']),
        CuiButton::render(['label' => '系统集成', 'icon' => 'box', 'href' => '/rnd/integration']),
        CuiButton::render(['label' => '研发度量', 'icon' => 'scan', 'href' => '/rnd/metrics']),
    ],
]);
if ($rndNotice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($rndNotice) . '</div>';
}
if ($rndError !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($rndError) . '</div>';
}
$loaded = $rndLoaded;
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';
if (!empty($progLoaded['demo']) && empty($rndLoaded['demo'])) {
    echo '<div class="alert alert-info" role="status">演示数据 · 研发程序域暂无数据库数据</div>';
}

// ---- v1 交付 KPI（保留原有区块） ----
$rndVictory = number_format((float) ($rndMetrics['velocity'] ?? 0), 1);
echo '<div class="kpis">';
echo CuiKpi::render((string) (int) ($rndMetrics['projects'] ?? 0), '研发项目数', '全部项目');
echo CuiKpi::render((string) (int) ($rndMetrics['active_projects'] ?? 0), '活跃项目', '进行中');
echo CuiKpi::render((string) (int) ($rndMetrics['requirements'] ?? 0), '需求数', '需求池');
echo CuiKpi::render((string) (int) ($rndMetrics['released_requirements'] ?? 0), '已发布需求', '已验证 / 已发布');
echo CuiKpi::render((string) (int) ($rndMetrics['open_defects'] ?? 0), '未关闭缺陷', '未关闭');
echo CuiKpi::render((string) (int) ($rndMetrics['blocker_defects'] ?? 0), '阻断缺陷', 'blocker 级');
echo CuiKpi::render($rndVictory, 'Velocity', '平均完成点数');
echo CuiKpi::render((int) ($rndMetrics['release_ready'] ?? 0) . '/' . (int) ($rndMetrics['release_total'] ?? 0), '发布就绪', '就绪 / 全部发布');
echo '</div>';

// ---- v2 程序组合 KPI ----
$progAvgHealth = (int) round((float) ($progMetrics['avg_health'] ?? 0));
echo '<div class="section-head"><h2>研发程序概览（v2）</h2><span>4 行业模板 · 9 阶段门禁 · 16 职能协同</span></div>';
echo '<div class="kpis">';
echo CuiKpi::render((string) (int) ($progMetrics['programs'] ?? count($progRows)), '研发程序数', '全部行业');
echo CuiKpi::render((string) (int) ($progMetrics['active'] ?? 0), '活跃程序', 'active');
echo CuiKpi::render((string) $progAvgHealth, '平均健康分', '0-100');
echo CuiKpi::render((string) (int) ($progMetrics['gate_ready'] ?? 0), '门禁就绪', '可批准');
echo CuiKpi::render((string) (int) ($progMetrics['gate_blocked'] ?? 0), '门禁阻断', '待闭环');
echo CuiKpi::render((string) (int) ($progMetrics['delayed'] ?? 0), '延期阶段', '计划已过');
echo CuiKpi::render((string) (int) ($progMetrics['cert_pending'] ?? 0), '认证待办', 'CA 证书');
echo CuiKpi::render((string) (int) ($progMetrics['eol'] ?? 0), 'EOL 程序', '生命周期终止');
echo '</div>';

// ---- v2.1 ODM Final Design Item KPI（4 卡一组，保留现有 KPI 布局） ----
echo '<div class="section-head"><h2>ODM Final Design Item</h2><span>DVT / PVT / MP 阶段退出清单 · 4 卡一组 · verified 需证据、waived 需豁免说明</span></div>';
echo '<div class="kpis">';
echo CuiKpi::render((string) (int) $finalKpi['total'], 'Final Item 总数', 'DVT / PVT / MP');
echo CuiKpi::render((string) (int) $finalKpi['verified'], '已 verified', '证据齐套');
echo CuiKpi::render((string) (int) $finalKpi['blocking'], '当前阶段阻断', '全阶段未闭环 ' . (int) $finalKpi['blocking_all']);
echo CuiKpi::render($finalCompletion . '%', '完成率', (int) $finalKpi['open'] . ' 项未闭环');
echo '</div>';
if (!$finalItemSupported) {
    echo '<div class="alert alert-info" role="status">ODM Final Item 清单数据源待升级：当前程序引擎尚未提供 finalItems 接口，完成率与阻断 KPI 暂为 0。</div>';
}

// ---- 行业组合（4 行业程序数 / 阶段分布） ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>行业组合</h2><span>4 大行业 · 程序数与当前阶段分布 · 平均健康</span></div>';
echo CuiTable::render(['行业', '程序数', '当前阶段分布', '平均健康分', '操作'], $industryRows, ['empty' => '暂无行业程序数据。']);
echo '</section>';

// ---- 9 阶段漏斗 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>9 阶段漏斗</h2><span>RFI → RFQ → KO → EVT → DVT → PVT → MVT → MP → EOL · 共 ' . $phaseTotal . ' 个程序</span></div>';
echo CuiTable::render(['研发阶段', '已到达', '已通过', '当前停留', '到达占比'], $phaseRows, ['empty' => '暂无阶段分布数据。']);
echo '<p class="hint">漏斗反映程序当前所处阶段；阶段门禁逐级放行，上一阶段未通过时后续阶段保持锁定。</p>';
echo '</section>';

// ---- 门禁队列 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>门禁队列</h2><span>待评审 ' . $gatePendingTotal . ' 个 · 阻断 ' . $gateBlockedTotal . ' 个 · 展示前 ' . count($gateQueueRows) . ' 条</span></div>';
if ($gateQueueRows === []) {
    echo '<p class="hint">当前没有待评审或阻断中的阶段门，所有程序门禁均处于就绪或未到评审状态。</p>';
} else {
    echo CuiTable::render(
        ['程序', '行业', '当前阶段', '门禁状态', '就绪分', '阻断项', '主要阻断', '操作'],
        $gateQueueRows,
        ['empty' => '当前没有待评审或阻断中的阶段门。']
    );
}
echo '</section>';

// ---- ODM 清单风险（v2.1 Final Design Item） ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>ODM 清单风险</h2><span>Final Item 阻断 ' . (int) $finalKpi['blocking'] . ' 项 · 逾期 ' . (int) $finalKpi['overdue'] . ' 项 · 统计 DVT/PVT/MP 当前阶段（前 ' . $finalScannedPrograms . ' 个程序）</span></div>';
if (!$finalItemSupported) {
    echo '<p class="hint">当前程序引擎尚未提供 ODM Final Item 清单；升级后可在此查看各程序当前阶段未闭环条目与门禁阻断。</p>';
} elseif ($finalRiskRows === []) {
    echo '<p class="hint">当前没有处于 DVT/PVT/MP 阶段且存在未闭环 Final Item 的程序：阶段退出清单已全部 verified 或 waived。</p>';
} else {
    echo CuiTable::render(
        ['程序', '行业', '当前阶段', '清单完成', '阻断', '逾期', '未闭环条目', '操作'],
        $finalRiskRows,
        ['empty' => '当前没有 ODM Final Item 阻断项。']
    );
    echo '<div class="filter-actions"><a class="btn" href="' . Cui::url('/rnd/final-items') . '">查看全部设计清单</a></div>';
}
echo '</section>';

// ---- 职能负载 TOP ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>职能负载 TOP</h2><span>按待办/进行中负载排序 · 点击进入职能交付物明细</span></div>';
echo CuiTable::render(['研发职能', '负载', '相对占比', '操作'], $disciplineLoadRows, ['empty' => '暂无职能负载数据。']);
echo '</section>';

// ---- v1 阶段门矩阵（保留原交付域视图） ----
$rndGateHeaders = ['项目'];
foreach (array_keys($rndStageLabels) as $rndStageKey) {
    $rndGateHeaders[] = (string) $rndStageLabels[$rndStageKey];
}
$rndGateRows = [];
foreach ($rndProjects as $rndProjectRow) {
    $rndProjectId = (string) ($rndProjectRow['id'] ?? '');
    $rndGateCells = ['<a href="' . Cui::url('/rnd/projects/' . rawurlencode($rndProjectId)) . '"><b>' . CuiHtml::e((string) ($rndProjectRow['name'] ?? $rndProjectId)) . '</b></a>'];
    foreach (array_keys($rndStageLabels) as $rndStage) {
        try {
            $rndGate = $rndEngine->gateReadiness($rndProjectId, (string) $rndStage);
        } catch (Throwable) {
            $rndGate = [];
        }
        $rndGateStatus = (string) ($rndGate['status'] ?? 'missing');
        $rndGateBlockers = is_array($rndGate['blockers'] ?? null) ? $rndGate['blockers'] : [];
        $rndGateTip = implode('；', array_map(static fn ($blocker): string => (string) $blocker, $rndGateBlockers));
        $rndGateCells[] = CuiBadge::render($rndGateStatusLabels[$rndGateStatus] ?? $rndGateStatus, $rndGateStatusKinds[$rndGateStatus] ?? '')
            . '<br><span class="tiny"' . ($rndGateTip !== '' ? ' title="' . CuiHtml::e($rndGateTip) . '"' : '') . '>' . CuiHtml::e(!empty($rndGate['ready']) ? '已就绪' : '未就绪') . '</span>';
    }
    $rndGateRows[] = $rndGateCells;
}
echo '<section class="service-panel"><div class="section-head"><h2>阶段门矩阵</h2><span>' . CuiHtml::e(implode(' / ', array_values($rndStageLabels))) . ' · 状态与放行就绪度</span></div>';
echo CuiTable::render($rndGateHeaders, $rndGateRows, ['empty' => '暂无阶段门数据。']) . '</section>';

// ---- 风险清单（程序风险 + 交付风险） ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>风险清单</h2><span>' . count($riskRows) . ' 项 · 来自程序门禁、缺陷、发布就绪度与阶段门检查</span></div>';
echo CuiTable::render(['级别', '来源', '类型', '对象', '说明'], $riskRows, ['empty' => '当前没有阻断级风险。']);
echo '</section>';

// ---- 最近事件（v1 + v2 合并） ----
$eventDisplayRows = [];
foreach ($eventRows as $eventRow) {
    $eventDisplayRows[] = [
        CuiHtml::e($timeLabel($eventRow['time'])),
        ['html' => CuiBadge::render($eventRow['source'] === 'program' ? '程序' : '交付', $eventRow['source'] === 'program' ? 'blue' : '')],
        CuiHtml::e($eventRow['message']),
        CuiHtml::e($eventRow['meta']),
        CuiHtml::e($eventRow['action']),
    ];
}
echo '<section class="service-panel"><div class="section-head"><h2>最近事件 · 最新研发留痕</h2><span>最近 ' . count($eventDisplayRows) . ' 条研发留痕（交付域 + 程序域）</span></div>';
if ($eventDisplayRows === []) {
    echo '<p class="hint">暂无事件；新建需求、缺陷、迭代、发布或程序门禁评审后自动留痕。</p>';
} else {
    echo CuiTable::render(['时间', '来源', '事件', '对象 / 操作人', '动作'], $eventDisplayRows, ['empty' => '暂无事件。']);
}
echo '</section>';

// ---- 研发快捷入口 ----
echo '<div class="account-grid">';
echo '<a class="account-card" href="' . Cui::url('/rnd/programs') . '"><span>' . Cui::icon('file') . '</span><b>研发程序</b><small>' . (int) ($progMetrics['programs'] ?? count($progRows)) . ' 个程序 · 4 行业 · 9 阶段</small><i>→</i></a>';
echo '<a class="account-card" href="' . Cui::url('/rnd/disciplines') . '"><span>' . Cui::icon('scan') . '</span><b>职能矩阵</b><small>16 研发职能 · 交付物与覆盖率</small><i>→</i></a>';
echo '<a class="account-card" href="' . Cui::url('/rnd/integration') . '"><span>' . Cui::icon('box') . '</span><b>系统集成</b><small>物料 / BOM / 需求 / 任务 / 问题融合</small><i>→</i></a>';
echo '<a class="account-card" href="' . Cui::url('/rnd/requirements') . '"><span>' . Cui::icon('list') . '</span><b>需求池（v1）</b><small>' . (int) ($rndMetrics['requirements'] ?? 0) . ' 条需求 · 缺陷 ' . (int) ($rndMetrics['open_defects'] ?? 0) . ' 条未关闭</small><i>→</i></a>';
echo '</div>';
require PLATFORM_PATH . '/views/components/rnd-portfolio-pulse.php';

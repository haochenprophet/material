<?php
declare(strict_types=1);
/**
 * 全球笔记本 NPI 平台 · 就绪总览（GET /laptop-npi/readiness）。
 *
 * 七条工作流横向总览：按项目 / 公司画像筛选，展示每条工作流的检查完成率、未闭环检查、
 * 逾期任务、高风险与就绪分；并给出供应链 / 制造 / 商务 / 服务的重点指标卡。
 * 取数走 LaptopNpiPageData::engine()（A 组契约：engine/demo/source/profiles/summary）；
 * 引擎能力缺失时安全降级，保证无库环境页面可渲染。
 */

require_once PLATFORM_PATH . '/app/Data/LaptopNpiTemplates.php';

// 页面数据：A 组并行交付；未落盘/异常时降级为空数据而不是 500。
$loaded = ['engine' => null, 'demo' => true, 'source' => 'demo_not_configured', 'profiles' => [], 'summary' => []];
$pageDataError = null;
if (class_exists('LaptopNpiPageData')) {
    try {
        $loaded = LaptopNpiPageData::engine();
    } catch (Throwable $e) {
        $pageDataError = $e;
        $loaded = ['engine' => null, 'demo' => true, 'source' => 'demo_error', 'profiles' => [], 'summary' => []];
    }
}
$engine = isset($loaded['engine']) && is_object($loaded['engine']) ? $loaded['engine'] : null;
$isDemo = (bool) ($loaded['demo'] ?? ($engine === null));
$source = (string) ($loaded['source'] ?? '');
if (!in_array($source, ['database', 'demo_not_configured', 'demo_empty', 'demo_error'], true)) {
    $source = $isDemo ? 'demo_not_configured' : 'database';
}
$loaded['source'] = $source;
$notice = Cui::flash('npi_notice');
$error = Cui::flash('npi_error');

/** 引擎调用兜底：单项异常降级为空数组。 */
$npiCall = static function (callable $callback, mixed $fallback = []): mixed {
    try {
        return $callback();
    } catch (Throwable) {
        return $fallback;
    }
};
/** 从候选键中读取数值（兼容引擎字段命名差异）。 */
$num = static function (array $row, array $keys): int {
    foreach ($keys as $key) {
        if (isset($row[$key]) && is_numeric($row[$key])) {
            return (int) $row[$key];
        }
    }
    return 0;
};
/**
 * 从扁平或嵌套路径读取数值。
 * 引擎 workstreamReadiness 使用 checks{total,verified,open,required} / tasks{...} / risks{...} 嵌套结构，
 * 同时兼容旧版/桩数据的扁平字段名。
 *
 * @param list<list<string>|string> $paths
 */
$pickNum = static function (array $row, array $paths): int {
    foreach ($paths as $path) {
        $value = $row;
        foreach ((array) $path as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                $value = null;
                break;
            }
            $value = $value[$key];
        }
        if ($value !== null && is_numeric($value)) {
            return (int) $value;
        }
    }
    return 0;
};

$workstreams = LaptopNpiTemplates::WORKSTREAMS;
$profileOptions = LaptopNpiTemplates::profileOptions();

// ---- 项目列表与筛选 ----
$rawPrograms = $engine !== null ? (array) $npiCall(static fn (): array => $engine->programs(), []) : [];
$programs = [];
foreach ($rawPrograms as $rawProgram) {
    if (!is_array($rawProgram)) {
        continue;
    }
    $programId = (string) ($rawProgram['id'] ?? '');
    if ($programId === '') {
        continue;
    }
    $programs[$programId] = [
        'id' => $programId,
        'program_no' => (string) ($rawProgram['program_no'] ?? $programId),
        'name' => (string) ($rawProgram['name'] ?? $programId),
        'base_profile' => (string) ($rawProgram['base_profile'] ?? ($rawProgram['profile'] ?? '')),
        'current_stage' => (string) ($rawProgram['current_stage'] ?? ''),
        'lifecycle_model' => (string) ($rawProgram['lifecycle_model'] ?? ''),
        'status' => (string) ($rawProgram['status'] ?? 'active'),
    ];
}

$programFilter = trim((string) ($_GET['program'] ?? ''));
if ($programFilter !== '' && !isset($programs[$programFilter])) {
    $programFilter = '';
}
$profileFilter = trim((string) ($_GET['profile'] ?? ''));
if ($profileFilter !== '' && !isset($profileOptions[$profileFilter])) {
    $profileFilter = '';
}
$selectedPrograms = [];
foreach ($programs as $programId => $program) {
    if ($profileFilter !== '' && $program['base_profile'] !== $profileFilter) {
        continue;
    }
    if ($programFilter !== '' && (string) $programId !== $programFilter) {
        continue;
    }
    $selectedPrograms[$programId] = $program;
}

// ---- 七工作流聚合 ----
$workstreamAgg = [];
foreach (array_keys($workstreams) as $workstreamCode) {
    $workstreamAgg[$workstreamCode] = [
        'checks_total' => 0,
        'checks_verified' => 0,
        'checks_open' => 0,
        'checks_required' => 0,
        'tasks_total' => 0,
        'tasks_open' => 0,
        'tasks_overdue' => 0,
        'risks_total' => 0,
        'high_risks' => 0,
        'score_sum' => 0,
        'score_count' => 0,
    ];
}
$workstreamReadinessAvailable = $engine !== null && method_exists($engine, 'workstreamReadiness');
foreach ($selectedPrograms as $program) {
    $programId = $program['id'];
    $entries = [];
    if ($workstreamReadinessAvailable) {
        // 就绪总览聚合全部阶段（与组合 KPI 的 checks_total / overdue 口径保持一致）。
        $readiness = (array) $npiCall(static fn (): array => $engine->workstreamReadiness($programId), []);
        if (array_is_list($readiness)) {
            foreach ($readiness as $entry) {
                if (is_array($entry)) {
                    $entries[] = $entry;
                }
            }
        } else {
            foreach ($readiness as $entryKey => $entry) {
                if (is_array($entry)) {
                    $entry['workstream'] = $entry['workstream'] ?? (string) $entryKey;
                    $entries[] = $entry;
                }
            }
        }
    }
    // 引擎未提供 workstreamReadiness 时，从 checks/tasks/risks 原始列表兜底聚合。
    if ($entries === []) {
        $checks = (array) $npiCall(static fn (): array => $engine->checks($programId), []);
        $tasks = (array) $npiCall(static fn (): array => $engine->tasks($programId), []);
        $risks = (array) $npiCall(static fn (): array => $engine->risks($programId), []);
        $bucket = [];
        foreach ($checks as $check) {
            $ws = (string) ($check['workstream'] ?? '');
            if (!isset($bucket[$ws])) {
                $bucket[$ws] = ['checks' => [], 'tasks' => [], 'risks' => []];
            }
            $bucket[$ws]['checks'][] = $check;
        }
        foreach ($tasks as $task) {
            $ws = (string) ($task['workstream'] ?? '');
            if (isset($bucket[$ws])) {
                $bucket[$ws]['tasks'][] = $task;
            }
        }
        foreach ($risks as $risk) {
            $ws = (string) ($risk['workstream'] ?? '');
            if (isset($bucket[$ws])) {
                $bucket[$ws]['risks'][] = $risk;
            }
        }
        foreach ($bucket as $ws => $bucketData) {
            if (!isset($workstreams[$ws])) {
                continue;
            }
            $verified = 0;
            foreach ($bucketData['checks'] as $check) {
                if (in_array((string) ($check['status'] ?? ''), ['verified', 'waived'], true)) {
                    $verified++;
                }
            }
            $tasksOpen = 0;
            $tasksOverdue = 0;
            $today = date('Y-m-d');
            foreach ($bucketData['tasks'] as $task) {
                $taskStatus = (string) ($task['status'] ?? '');
                if (!in_array($taskStatus, ['done', 'cancelled'], true)) {
                    $tasksOpen++;
                    $due = trim((string) ($task['due_date'] ?? ''));
                    if ($due !== '' && $due < $today) {
                        $tasksOverdue++;
                    }
                }
            }
            $highRisks = 0;
            foreach ($bucketData['risks'] as $risk) {
                if (in_array((string) ($risk['severity'] ?? ''), ['high', 'critical'], true)
                    && !in_array((string) ($risk['status'] ?? ''), ['closed', 'resolved'], true)) {
                    $highRisks++;
                }
            }
            $score = count($bucketData['checks']) > 0 ? (int) round($verified / count($bucketData['checks']) * 100) : 0;
            $entries[] = [
                'workstream' => $ws,
                'checks_total' => count($bucketData['checks']),
                'checks_verified' => $verified,
                'checks_open' => count($bucketData['checks']) - $verified,
                'tasks_total' => count($bucketData['tasks']),
                'tasks_open' => $tasksOpen,
                'tasks_overdue' => $tasksOverdue,
                'risks_total' => count($bucketData['risks']),
                'high_risks' => $highRisks,
                'score' => $score,
            ];
        }
    }
    foreach ($entries as $entry) {
        $workstreamCode = (string) ($entry['workstream'] ?? ($entry['code'] ?? ''));
        if (!isset($workstreamAgg[$workstreamCode])) {
            continue;
        }
        $agg = &$workstreamAgg[$workstreamCode];
        $agg['checks_total'] += $pickNum($entry, [['checks_total'], ['checks', 'total'], ['checks_count'], ['total_checks']]);
        $agg['checks_verified'] += $pickNum($entry, [['checks_verified'], ['verified'], ['verified_checks'], ['checks', 'verified']]);
        $agg['checks_open'] += $pickNum($entry, [['checks_open'], ['open'], ['open_checks'], ['checks', 'open']]);
        $agg['checks_required'] += $pickNum($entry, [['checks_required'], ['required'], ['required_checks'], ['checks', 'required']]);
        $agg['tasks_total'] += $pickNum($entry, [['tasks_total'], ['tasks'], ['tasks_count'], ['tasks', 'total']]);
        $agg['tasks_open'] += $pickNum($entry, [['tasks_open'], ['open_tasks'], ['tasks', 'open']]);
        $agg['tasks_overdue'] += $pickNum($entry, [['tasks_overdue'], ['overdue_tasks'], ['overdue'], ['tasks', 'overdue']]);
        $agg['risks_total'] += $pickNum($entry, [['risks_total'], ['risks'], ['risks_count'], ['risks', 'total']]);
        $agg['high_risks'] += $pickNum($entry, [['high_risks'], ['critical_risks'], ['risk_high'], ['risks', 'critical']]);
        $score = $pickNum($entry, [['score'], ['readiness_score'], ['percent']]);
        if ($score > 0) {
            $agg['score_sum'] += $score;
            $agg['score_count']++;
        }
        unset($agg);
    }
}
// 未闭环兜底：总数 - 已验证。
$overall = [
    'checks_total' => 0,
    'checks_verified' => 0,
    'checks_open' => 0,
    'tasks_open' => 0,
    'tasks_overdue' => 0,
    'risks_total' => 0,
    'high_risks' => 0,
];
foreach ($workstreamAgg as $workstreamCode => $agg) {
    if ($agg['checks_open'] === 0 && $agg['checks_total'] > 0) {
        $workstreamAgg[$workstreamCode]['checks_open'] = max(0, $agg['checks_total'] - $agg['checks_verified']);
    }
    $overall['checks_total'] += $workstreamAgg[$workstreamCode]['checks_total'];
    $overall['checks_verified'] += $workstreamAgg[$workstreamCode]['checks_verified'];
    $overall['checks_open'] += $workstreamAgg[$workstreamCode]['checks_open'];
    $overall['tasks_open'] += $workstreamAgg[$workstreamCode]['tasks_open'];
    $overall['tasks_overdue'] += $workstreamAgg[$workstreamCode]['tasks_overdue'];
    $overall['risks_total'] += $workstreamAgg[$workstreamCode]['risks_total'];
    $overall['high_risks'] += $workstreamAgg[$workstreamCode]['high_risks'];
}
$overall['completion'] = $overall['checks_total'] > 0
    ? (int) round($overall['checks_verified'] / $overall['checks_total'] * 100)
    : 0;

// ---- 组合 KPI：优先 engine->kpis()，缺失时由聚合兜底 ----
$kpis = [];
if ($engine !== null && method_exists($engine, 'kpis')) {
    $kpis = (array) $npiCall(static fn (): array => $engine->kpis($profileFilter !== '' ? $profileFilter : null), []);
}
$programCount = $programFilter !== ''
    ? count($selectedPrograms)
    : (int) ($kpis['programs'] ?? count($selectedPrograms));
$gatesReady = (int) ($kpis['gates_ready'] ?? 0);
$gatesBlocked = (int) ($kpis['gates_blocked'] ?? 0);
$complianceGaps = (int) ($kpis['compliance_gaps'] ?? 0);
if ($programFilter !== '') {
    // 单项目筛选：KPI 必须按所选项目口径，不能用全局 kpis() 覆盖。
    $gatesReady = 0;
    $gatesBlocked = 0;
}
if ($engine !== null && method_exists($engine, 'gateReadiness') && ($gatesReady + $gatesBlocked) === 0) {
    foreach ($selectedPrograms as $program) {
        if ($program['current_stage'] === '') {
            continue;
        }
        $gate = (array) $npiCall(static fn (): array => $engine->gateReadiness($program['id'], $program['current_stage']), []);
        if (!empty($gate['ready'])) {
            $gatesReady++;
        } else {
            $gatesBlocked++;
        }
    }
}
if ($complianceGaps === 0 && isset($workstreamAgg['compliance'])) {
    $complianceGaps = (int) $workstreamAgg['compliance']['checks_open'];
}

$scopeLabel = '全部项目';
if ($programFilter !== '' && isset($programs[$programFilter])) {
    $scopeLabel = $programs[$programFilter]['program_no'] . ' · ' . $programs[$programFilter]['name'];
} elseif ($profileFilter !== '') {
    $scopeLabel = '画像：' . (string) ($profileOptions[$profileFilter] ?? $profileFilter);
}

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => 'NPI 平台', 'href' => '/laptop-npi'],
    ['label' => '就绪总览'],
]);
require PLATFORM_PATH . '/views/components/laptop-npi-tabs.php';
echo CuiPageHeader::render([
    'title' => '就绪总览',
    'subtitle' => '七条工作流横向就绪：按项目或公司画像查看检查完成率、未闭环项、逾期任务、高风险与就绪分，聚焦供应链/制造/商务/服务重点。',
    'actions' => [
        CuiButton::render(['label' => 'NPI 驾驶舱', 'icon' => 'home', 'href' => '/laptop-npi']),
        CuiButton::render(['label' => '项目列表', 'icon' => 'list', 'href' => '/laptop-npi/programs']),
        CuiButton::render(['label' => '模板中心', 'icon' => 'file', 'href' => '/laptop-npi/templates']),
    ],
]);
if ($notice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($error !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>';
}
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';
if ($pageDataError !== null) {
    echo '<div class="alert alert-error" role="alert">NPI 页面数据读取异常，已降级展示：' . CuiHtml::e($pageDataError->getMessage()) . '</div>';
}
if ($engine === null) {
    echo '<div class="alert alert-error" role="alert">NPI 引擎暂不可用（等待页面数据层交付）；当前展示空就绪视图，接入后自动恢复。</div>';
}

// ---- 组合 KPI ----
echo '<div class="kpis">';
echo CuiKpi::render((string) $programCount, 'NPI 项目', $profileFilter !== '' ? '画像筛选' : '全部画像');
echo CuiKpi::render((string) $gatesReady, '门禁就绪', '可批准');
echo CuiKpi::render((string) $gatesBlocked, '门禁阻断', '待闭环');
echo CuiKpi::render($overall['completion'] . '%', '检查完成率', $overall['checks_verified'] . ' / ' . $overall['checks_total']);
echo CuiKpi::render((string) $overall['checks_open'], '未闭环检查', '需负责人推进');
echo CuiKpi::render((string) $overall['tasks_overdue'], '逾期任务', '跨工作流');
echo CuiKpi::render((string) $overall['high_risks'], '高风险', '未关闭');
echo CuiKpi::render((string) $complianceGaps, '合规缺口', '阻断上市门');
echo '</div>';

// ---- 筛选：项目 / 画像 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>筛选范围</h2><span>当前：' . CuiHtml::e($scopeLabel) . ' · ' . count($selectedPrograms) . ' 个项目</span></div>';
echo '<form method="get" action="' . Cui::url('/laptop-npi/readiness') . '" class="cat-filter">';
echo '<label class="filter-group"><span>项目</span><select class="input" name="program"><option value="">全部项目</option>';
foreach ($programs as $program) {
    echo '<option value="' . CuiHtml::e($program['id']) . '"' . ($programFilter === $program['id'] ? ' selected' : '') . '>'
        . CuiHtml::e($program['program_no'] . ' · ' . $program['name']) . '</option>';
}
echo '</select></label>';
echo '<label class="filter-group"><span>公司画像</span><select class="input" name="profile"><option value="">全部画像</option>';
foreach ($profileOptions as $profileCode => $profileLabel) {
    echo '<option value="' . CuiHtml::e($profileCode) . '"' . ($profileFilter === $profileCode ? ' selected' : '') . '>'
        . CuiHtml::e($profileLabel) . '</option>';
}
echo '</select></label>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '筛选', 'variant' => 'primary', 'type' => 'submit'])
    . '<a class="btn" href="' . Cui::url('/laptop-npi/readiness') . '">重置</a></div>';
echo '</form>';
echo '</section>';

// ---- 七工作流横向总览 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>七工作流横向就绪</h2><span>覆盖所选项目全部阶段 · 检查完成率 / 未闭环 / 逾期任务 / 高风险 / 就绪分 · 合计检查 ' . $overall['checks_total'] . ' 项</span></div>';
$workstreamRows = [];
foreach ($workstreams as $workstreamCode => $workstream) {
    $agg = $workstreamAgg[$workstreamCode] ?? [];
    $checksTotal = (int) ($agg['checks_total'] ?? 0);
    $verified = (int) ($agg['checks_verified'] ?? 0);
    $open = (int) ($agg['checks_open'] ?? 0);
    $overdue = (int) ($agg['tasks_overdue'] ?? 0);
    $highRisks = (int) ($agg['high_risks'] ?? 0);
    $completion = $checksTotal > 0 ? (int) round($verified / $checksTotal * 100) : 0;
    $score = (int) ($agg['score_count'] ?? 0) > 0
        ? (int) round((int) $agg['score_sum'] / (int) $agg['score_count'])
        : $completion;
    $barHtml = '<span class="issue-mini-bar" role="img" aria-label="完成率 ' . $completion . '%"><i style="width:' . $completion . '%"></i></span> ' . $completion . '%';
    $workstreamRows[] = [
        ['html' => '<b>' . CuiHtml::e((string) $workstream['label']) . '</b><br><span class="hint">' . CuiHtml::e($workstreamCode) . '</span>'],
        CuiHtml::e(LaptopNpiTemplates::roleLabel((string) $workstream['owner_role'])),
        CuiHtml::e((string) $checksTotal),
        ['html' => $barHtml],
        CuiHtml::e((string) $open),
        CuiHtml::e((string) $overdue),
        CuiHtml::e((string) $highRisks),
        CuiHtml::e((string) $score),
        CuiHtml::e((string) $workstream['kpi']),
    ];
}
echo CuiTable::render(
    ['工作流', 'Owner', '检查项', '完成率', '未闭环', '逾期任务', '高风险', '就绪分', '关键指标'],
    $workstreamRows,
    ['empty' => '暂无可统计的检查项 / 任务 / 风险数据。']
);
echo '</section>';

// ---- 供应链 / 制造 / 商务 / 服务重点指标卡 ----
$focusWorkstreams = ['supply_chain', 'manufacturing', 'commercial', 'service'];
echo '<div class="section-head"><h2>重点指标</h2><span>供应链 / 制造 / 商务 / 服务四条横向视图</span></div>';
echo '<div class="kpis">';
foreach ($focusWorkstreams as $focusCode) {
    $workstream = $workstreams[$focusCode] ?? null;
    if ($workstream === null) {
        continue;
    }
    $agg = $workstreamAgg[$focusCode] ?? [];
    $checksTotal = (int) ($agg['checks_total'] ?? 0);
    $verified = (int) ($agg['checks_verified'] ?? 0);
    $completion = $checksTotal > 0 ? (int) round($verified / $checksTotal * 100) : 0;
    $score = (int) ($agg['score_count'] ?? 0) > 0
        ? (int) round((int) $agg['score_sum'] / (int) $agg['score_count'])
        : $completion;
    echo CuiKpi::render(
        $score . ' 分',
        (string) $workstream['label'] . '就绪',
        '未闭环 ' . (int) ($agg['checks_open'] ?? 0) . ' · 逾期 ' . (int) ($agg['tasks_overdue'] ?? 0) . ' · 高风险 ' . (int) ($agg['high_risks'] ?? 0)
    );
}
echo '</div>';
echo '<section class="service-panel"><div class="section-head"><h3>重点指标口径</h3><span>来自模板单源 WORKSTREAMS[*].kpi</span></div><ul class="timeline">';
foreach ($focusWorkstreams as $focusCode) {
    $workstream = $workstreams[$focusCode] ?? null;
    if ($workstream === null) {
        continue;
    }
    echo '<li class="done"><b>' . CuiHtml::e((string) $workstream['label']) . '</b><span>' . CuiHtml::e((string) $workstream['kpi']) . '</span></li>';
}
echo '</ul></section>';

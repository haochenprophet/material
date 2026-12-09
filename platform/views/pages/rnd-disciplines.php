<?php
declare(strict_types=1);
/**
 * 研发职能矩阵（GET /rnd/disciplines）。
 *
 * 16 个研发职能看板：职责、当前阶段参与程序数、待办交付物、覆盖率与交付物明细。
 * 数据入口统一走 A 组交付的 RndProgramPageData::engine()（engine/demo/source/integration）；
 * 行业/阶段/职能标签与职责统一取 RndIndustryTemplates，页面不复制第二份模板。
 * 只读页，无写操作/CSRF；全部动态输出经 CuiHtml::e() 转义。
 */

$loaded = RndProgramPageData::engine();
$programEngine = $loaded['engine'];
$notice = Cui::flash('rnd_notice');
$error = Cui::flash('rnd_error');

/** 引擎调用兜底：单个程序/职能数据异常时降级，不影响整页渲染。 */
$progCall = static function (callable $callback, mixed $fallback = []): mixed {
    try {
        return $callback();
    } catch (Throwable) {
        return $fallback;
    }
};

$programs = (array) $progCall(static fn (): array => $programEngine->programs(), []);
$programMetrics = (array) $progCall(static fn (): array => $programEngine->metrics(), []);

// GET discipline 过滤：非法职能归零，避免回显脏数据。
$disciplineFilter = trim((string) ($_GET['discipline'] ?? ''));
if ($disciplineFilter !== '' && !RndIndustryTemplates::hasDiscipline($disciplineFilter)) {
    $disciplineFilter = '';
}

// 职能卡片图标（全部为 CuiIcon 既有图标，不新增图标库）。
$disciplineIcons = [
    'id' => 'display', 'me' => 'mechanical', 'power' => 'power', 'ee' => 'chip',
    'layout' => 'programmable', 'ec' => 'cpu', 'bios' => 'memory', 'driver' => 'cable',
    'sa' => 'list', 'os' => 'settings', 'ft' => 'scan', 'pm' => 'card',
    'qa' => 'check', 'dqa' => 'filter', 'ca' => 'file', 'srd' => 'truck',
];
$deliverableStatusLabels = [
    'draft' => '草稿', 'review' => '评审中', 'approved' => '已批准', 'released' => '已发布', 'waived' => '豁免',
];
$deliverableStatusKinds = [
    'draft' => 'blue', 'review' => 'warn', 'approved' => 'ok', 'released' => 'ok', 'waived' => '',
];

// 职能聚合：当前阶段参与程序数 + 全部程序的待办交付物/覆盖率（disciplineSummary 口径）。
$disciplineCards = [];
foreach (RndIndustryTemplates::DISCIPLINES as $discipline) {
    $participating = 0;
    $pendingDeliverables = 0;
    $deliverableCount = 0;
    $coverageSum = 0;
    $coverageCount = 0;
    foreach ($programs as $program) {
        $programId = (string) ($program['id'] ?? '');
        if ($programId === '') {
            continue;
        }
        $currentPhase = (string) ($program['current_phase'] ?? '');
        if (in_array($discipline, RndIndustryTemplates::disciplinesFor($currentPhase), true)) {
            $participating++;
        }
        $summary = (array) $progCall(static fn (): array => $programEngine->disciplineSummary($programId, $discipline), []);
        $pendingDeliverables += (int) ($summary['pending'] ?? 0);
        $deliverableCount += (int) ($summary['deliverables'] ?? 0);
        $coverage = (int) ($summary['coverage'] ?? 0);
        if ($coverage > 0) {
            $coverageSum += $coverage;
            $coverageCount++;
        }
    }
    $disciplineCards[$discipline] = [
        'code' => $discipline,
        'label' => RndIndustryTemplates::disciplineLabel($discipline),
        'role' => RndIndustryTemplates::disciplineRole($discipline),
        'icon' => $disciplineIcons[$discipline] ?? 'box',
        'participating' => $participating,
        'pending' => $pendingDeliverables,
        'deliverables' => $deliverableCount,
        'coverage' => $coverageCount > 0 ? (int) round($coverageSum / $coverageCount) : 0,
    ];
}

// 交付物明细：仅在 GET discipline 过滤时展开该职能在所有程序中的交付物。
$deliverableRows = [];
$disciplinePrograms = 0;
if ($disciplineFilter !== '') {
    foreach ($programs as $program) {
        $programId = (string) ($program['id'] ?? '');
        if ($programId === '') {
            continue;
        }
        $programName = (string) ($program['name'] ?? $programId);
        $industry = (string) ($program['industry'] ?? '');
        $rows = (array) $progCall(static fn (): array => $programEngine->deliverables($programId, null, $disciplineFilter), []);
        if ($rows !== []) {
            $disciplinePrograms++;
        }
        foreach ($rows as $deliverable) {
            $phase = (string) ($deliverable['phase'] ?? '');
            $type = (string) ($deliverable['doc_type'] ?? ($deliverable['type'] ?? ''));
            $status = (string) ($deliverable['status'] ?? '');
            $required = !empty($deliverable['is_required']) || !empty($deliverable['required']);
            $deliverableRows[] = [
                '<a href="' . Cui::url('/rnd/programs/' . rawurlencode($programId)) . '"><b>' . CuiHtml::e($programName) . '</b></a>',
                CuiHtml::e(RndIndustryTemplates::industryLabel($industry)),
                CuiHtml::e(RndIndustryTemplates::phaseLabel($phase, $industry)),
                CuiHtml::e((string) ($deliverable['name'] ?? '')),
                CuiHtml::e(RndIndustryTemplates::DELIVERABLE_TYPES[$type] ?? ($type !== '' ? $type : '—')),
                CuiBadge::render($required ? '必交' : '选交', $required ? 'warn' : 'blue'),
                CuiBadge::render($deliverableStatusLabels[$status] ?? $status, $deliverableStatusKinds[$status] ?? ''),
                CuiHtml::e((string) ($deliverable['owner'] ?? '—')),
                CuiHtml::e((string) (($deliverable['due_date'] ?? '') !== '' ? $deliverable['due_date'] : '—')),
            ];
        }
    }
}

$avgHealth = (int) round((float) ($programMetrics['avg_health'] ?? 0));
$programTotal = (int) ($programMetrics['programs'] ?? count($programs));

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '研发管理', 'href' => '/rnd'],
    ['label' => '职能矩阵'],
]);
require PLATFORM_PATH . '/views/components/rnd-program-tabs.php';
echo CuiPageHeader::render([
    'title' => '职能矩阵',
    'subtitle' => '16 个研发职能在 4 大行业、9 阶段程序中的参与度、待办交付物与覆盖率；职能是跨阶段门禁的签核与交付主体。',
    'actions' => [
        CuiButton::render(['label' => '研发驾驶舱', 'icon' => 'home', 'href' => '/rnd']),
        CuiButton::render(['label' => '研发程序', 'icon' => 'list', 'href' => '/rnd/programs']),
        CuiButton::render(['label' => '系统集成', 'icon' => 'box', 'href' => '/rnd/integration']),
    ],
]);
if ($notice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($error !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>';
}
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';

// ---- 程序与职能总览 KPI ----
echo '<div class="kpis">';
echo CuiKpi::render((string) $programTotal, '研发程序数', '全部行业');
echo CuiKpi::render((string) (int) ($programMetrics['active'] ?? 0), '活跃程序', 'active');
echo CuiKpi::render((string) $avgHealth, '平均健康分', '0-100');
echo CuiKpi::render((string) (int) ($programMetrics['gate_ready'] ?? 0), '门禁就绪', '可批准');
echo CuiKpi::render((string) (int) ($programMetrics['gate_blocked'] ?? 0), '门禁阻断', '待闭环');
echo CuiKpi::render((string) (int) ($programMetrics['cert_pending'] ?? 0), '认证待办', 'CA 证书');
echo CuiKpi::render((string) (int) ($programMetrics['delayed'] ?? 0), '延期阶段', '计划已过');
echo CuiKpi::render((string) (int) ($programMetrics['eol'] ?? 0), 'EOL 程序', '生命周期终止');
echo '</div>';

// ---- 16 职能卡片（点击卡片按 GET discipline 过滤交付物明细） ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>16 研发职能</h2><span>' . count($programs) . ' 个程序中 · 点击卡片查看该职能的交付物明细</span></div>';
echo '<form method="get" action="' . Cui::url('/rnd/disciplines') . '" class="cat-filter">';
echo '<div class="filter-group"><span>职能</span><select class="input" name="discipline"><option value="">全部职能</option>';
foreach ($disciplineCards as $disciplineCode => $disciplineCard) {
    echo '<option value="' . CuiHtml::e($disciplineCode) . '"' . ($disciplineFilter === $disciplineCode ? ' selected' : '') . '>'
        . CuiHtml::e($disciplineCard['label']) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '查看交付物', 'variant' => 'primary', 'type' => 'submit'])
    . '<a class="btn" href="' . Cui::url('/rnd/disciplines') . '">重置</a></div>';
echo '</form>';

echo '<div class="account-grid">';
foreach ($disciplineCards as $disciplineCode => $disciplineCard) {
    $isActive = $disciplineFilter === $disciplineCode;
    echo '<a class="account-card" href="' . Cui::url('/rnd/disciplines?discipline=' . rawurlencode($disciplineCode)) . '"'
        . ($isActive ? ' aria-current="true"' : '') . '>'
        . '<span>' . Cui::icon($disciplineCard['icon']) . '</span>'
        . '<b>' . CuiHtml::e($disciplineCard['label']) . '</b>'
        . '<small>' . CuiHtml::e($disciplineCard['role']) . '</small>'
        . '<small>参与程序 ' . (int) $disciplineCard['participating'] . ' · 待办交付物 ' . (int) $disciplineCard['pending']
        . ' · 覆盖率 ' . (int) $disciplineCard['coverage'] . '%</small>'
        . '<i>' . ($isActive ? '已筛选下方明细' : '查看交付物 →') . '</i>'
        . '</a>';
}
echo '</div>';
echo '</section>';

// ---- 职能交付物明细（GET discipline） ----
echo '<section class="service-panel">';
if ($disciplineFilter === '') {
    echo '<div class="section-head"><h2>职能交付物明细</h2><span>选择上方任一职能卡片或下拉筛选</span></div>';
    echo '<p class="hint">未选择职能：16 个职能分别负责外观、结构、电源、电子、PCB、固件、BIOS、驱动、系统、镜像、产测、项目、品质、设计品质、认证与服务。选择后按程序展开交付物清单。</p>';
} else {
    $filterLabel = RndIndustryTemplates::disciplineLabel($disciplineFilter);
    echo '<div class="section-head"><h2>' . CuiHtml::e($filterLabel) . ' · 交付物明细</h2>'
        . '<span>覆盖 ' . $disciplinePrograms . ' 个程序 · ' . count($deliverableRows) . ' 项交付物</span></div>';
    echo '<p class="hint">' . CuiHtml::e(RndIndustryTemplates::disciplineRole($disciplineFilter)) . '</p>';
    echo CuiTable::render(
        ['程序', '行业', '阶段', '交付物', '类型', '必交', '状态', '负责人', '截止日期'],
        $deliverableRows,
        ['empty' => '该职能在现有程序中暂无交付物记录。']
    );
    echo '<div class="filter-actions"><a class="btn" href="' . Cui::url('/rnd/disciplines') . '">清除职能筛选</a></div>';
}
echo '</section>';
require PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php';

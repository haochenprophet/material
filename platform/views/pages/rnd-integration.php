<?php
declare(strict_types=1);
/**
 * 研发系统集成（GET /rnd/integration）。
 *
 * 展示研发程序域与现有物料/供应链/项目/任务/问题体系的融合总览：
 * 计数来自 `RndProgramPageData::engine()` 附带的 `RndIntegrationService::overview()` 结果
 * （数据库可用时只读聚合既有 sc_* 表；无库时使用演示快照计数）。
 * 只读页，无写操作/CSRF；全部动态输出经 CuiHtml::e() 转义。
 */

$loaded = RndProgramPageData::engine();
$programEngine = $loaded['engine'];
$integration = is_array($loaded['integration'] ?? null) ? $loaded['integration'] : [];
$notice = Cui::flash('rnd_notice');
$error = Cui::flash('rnd_error');

/** 集成计数读取（缺失键按 0 处理，避免演示/真实数据形状差异导致告警）。 */
$intCount = static function (string $key) use ($integration): int {
    return (int) ($integration[$key] ?? 0);
};
/** 引擎调用兜底：程序列表异常时降级为空，不影响集成总览。 */
$progCall = static function (callable $callback, mixed $fallback = []): mixed {
    try {
        return $callback();
    } catch (Throwable) {
        return $fallback;
    }
};
$programs = (array) $progCall(static fn (): array => $programEngine->programs(), []);

// 深链映射：与既有模块的路由保持一致；合同无独立路由，仅在计数中体现。
$integrationLinks = [
    [
        'module' => '物料主数据',
        'object' => '物料 / 替代料',
        'count' => $intCount('materials'),
        'desc' => '程序 BOM 与关键器件、替代料的主数据来源，研发选型结果回写物料体系。',
        'href' => '/materials',
        'icon' => 'resistor',
    ],
    [
        'module' => 'BOM 配单',
        'object' => 'BOM 版本 / 用量',
        'count' => $intCount('boms'),
        'desc' => '程序报价包与量产 BOM 的结构、用量与版本基线。',
        'href' => '/bom',
        'icon' => 'box',
    ],
    [
        'module' => '需求中心',
        'object' => '物料需求 / RFQ',
        'count' => $intCount('demands'),
        'desc' => '试产与量产阶段的物料需求、询价比价与交付节奏输入。',
        'href' => '/demands',
        'icon' => 'list',
    ],
    [
        'module' => '合同管理',
        'object' => '采购 / 供货合同',
        'count' => $intCount('contracts'),
        'desc' => '程序关联项目下的采购与供货合同，需在项目/合同模块查看明细。',
        'href' => '',
        'icon' => 'file',
    ],
    [
        'module' => '项目中心',
        'object' => '业务项目',
        'count' => $intCount('projects'),
        'desc' => '研发程序通过 program.project_id 关联供应链项目，共享预算与交付目标。',
        'href' => '/projects',
        'icon' => 'list',
    ],
    [
        'module' => '任务计划',
        'object' => '任务 / 关键路径',
        'count' => $intCount('tasks'),
        'desc' => '研发、试产与量产任务计划；未完成任务 ' . $intCount('tasks_open') . ' 个。',
        'href' => '/tasks',
        'icon' => 'card',
    ],
    [
        'module' => '问题中心',
        'object' => '问题单 / 闭环',
        'count' => $intCount('issues'),
        'desc' => '试产/量产问题与质量追溯；未关闭问题 ' . $intCount('issues_open') . ' 个。',
        'href' => '/issues',
        'icon' => 'alert',
    ],
];

$linkedPrograms = 0;
foreach ($programs as $program) {
    if ((int) ($program['project_id'] ?? 0) > 0) {
        $linkedPrograms++;
    }
}

$programStatusLabels = ['active' => '进行中', 'paused' => '已暂停', 'closed' => '已关闭'];
$programStatusKinds = ['active' => 'ok', 'paused' => 'warn', 'closed' => 'blue'];

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '研发管理', 'href' => '/rnd'],
    ['label' => '系统集成'],
]);
require PLATFORM_PATH . '/views/components/rnd-program-tabs.php';
echo CuiPageHeader::render([
    'title' => '系统集成',
    'subtitle' => '研发程序域与现有物料、BOM、需求、合同、项目、任务、问题体系只读融合；含 ODM Final Design Item ↔ BOM/FT/CA/文件/问题映射。',
    'actions' => [
        CuiButton::render(['label' => '研发驾驶舱', 'icon' => 'home', 'href' => '/rnd']),
        CuiButton::render(['label' => '研发程序', 'icon' => 'list', 'href' => '/rnd/programs']),
        CuiButton::render(['label' => 'Final Items', 'icon' => 'check', 'href' => '/rnd/final-items']),
        CuiButton::render(['label' => '职能矩阵', 'icon' => 'scan', 'href' => '/rnd/disciplines']),
    ],
]);
if ($notice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($error !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>';
}
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';

// ---- 融合计数 KPI ----
echo '<div class="kpis">';
echo CuiKpi::render((string) $intCount('materials'), '物料主数据', '程序 BOM 来源');
echo CuiKpi::render((string) $intCount('boms'), 'BOM 版本', '结构 / 用量');
echo CuiKpi::render((string) $intCount('demands'), '物料需求', 'RFQ / 比价');
echo CuiKpi::render((string) $intCount('contracts'), '合同', '采购 / 供货');
echo CuiKpi::render((string) $intCount('projects'), '业务项目', 'program.project_id 关联');
echo CuiKpi::render(
    (string) $intCount('tasks'),
    '任务',
    '未完成 ' . $intCount('tasks_open')
);
echo CuiKpi::render(
    (string) $intCount('issues'),
    '问题单',
    '未关闭 ' . $intCount('issues_open')
);
echo CuiKpi::render((string) count($programs), '研发程序', '已关联项目 ' . $linkedPrograms);
echo '</div>';

// ---- 融合总览表（模块 × 对象 × 数量 × 说明 × 深链） ----
$integrationRows = [];
foreach ($integrationLinks as $link) {
    $linkHtml = $link['href'] !== ''
        ? CuiButton::render(['label' => '打开模块', 'size' => 'sm', 'href' => $link['href']])
        : '<span class="hint">项目内查看</span>';
    $integrationRows[] = [
        ['html' => '<b>' . CuiHtml::e($link['module']) . '</b>'],
        CuiHtml::e($link['object']),
        CuiHtml::e((string) (int) $link['count']),
        CuiHtml::e($link['desc']),
        ['html' => $linkHtml],
    ];
}
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>与现有系统的融合面</h2><span>只读聚合 · 表名固定白名单 · 全预处理查询</span></div>';
echo CuiTable::render(['系统模块', '关联对象', '数量', '关联说明', '深链'], $integrationRows, ['empty' => '暂无可展示的融合数据。']);
echo '</section>';

// ---- ODM Final Design Item ↔ 平台系统映射（v2.1） ----
// 说明：BOM → sc_bom；Factory Test → 厂测工具；Certification → CA 认证；
// Firmware/Driver/OS/APP → sc_file 文件版本；问题闭环 issue → 门禁 signals。
$odmMappingRows = [
    [
        'type' => 'BOM（ME / Hardware / Software / Package）',
        'platform' => 'sc_bom / sc_bom_line（经 program.project_id 关联 sc_project）',
        'evidence' => 'evidence_ref 记录 BOM 版本号（evidence_type=bom）',
        'fusion' => '程序详情展示 BOM 份数/行数；四类 BOM final 才允许对应 Final Item verified。',
        'href' => '/bom',
        'label' => 'BOM 配单',
    ],
    [
        'type' => 'Factory Test',
        'platform' => 'FT 产线测试工具 / FT 职能交付物',
        'evidence' => 'evidence_ref 记录厂测测项与测试流程版本',
        'fusion' => '关联 FT 交付物与试产问题单；厂测 final 是 MP 阶段放行条件。',
        'href' => '/rnd/final-items?discipline=ft',
        'label' => 'FT 清单',
    ],
    [
        'type' => 'Certification',
        'platform' => 'CA 认证交付物 / 认证证书',
        'evidence' => 'evidence_ref 记录证书/报告编号（evidence_type=cert）',
        'fusion' => '认证 PASS 才允许 verified；证书与报告归档到文件与发布域。',
        'href' => '/rnd/final-items?discipline=ca',
        'label' => 'CA 清单',
    ],
    [
        'type' => 'Firmware / Driver / OS / APP',
        'platform' => 'sc_file 文件与版本、发布域',
        'evidence' => 'evidence_ref 记录版本号/文件 key（firmware / driver / os / app）',
        'fusion' => '固件、驱动、OS 镜像与 APP 版本按文件版本证据管理，防止 MP 回退。',
        'href' => '/files',
        'label' => '文件版本',
    ],
    [
        'type' => '问题闭环 issue',
        'platform' => 'sc_issue（程序关联项目来源）+ 门禁 signals',
        'evidence' => '未关闭 blocker issue 通过 signals 阻断门禁',
        'fusion' => '门禁就绪度展示外部阻断；问题闭环后 signals 解除，阶段门才可推进。',
        'href' => '/issues',
        'label' => '问题中心',
    ],
];
$odmMappingDisplayRows = [];
foreach ($odmMappingRows as $mapping) {
    $odmMappingDisplayRows[] = [
        ['html' => '<b>' . CuiHtml::e($mapping['type']) . '</b>'],
        CuiHtml::e($mapping['platform']),
        CuiHtml::e($mapping['evidence']),
        CuiHtml::e($mapping['fusion']),
        ['html' => CuiButton::render(['label' => $mapping['label'], 'size' => 'sm', 'href' => $mapping['href']])],
    ];
}
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>ODM Final Design Item ↔ 平台系统</h2><span>BOM → sc_bom · Factory Test → 厂测工具 · Certification → CA · Firmware/Driver/OS/APP → sc_file 文件版本 · issue → signals</span></div>';
echo '<p class="hint">DVT/PVT/MP 阶段的 Final Design Item 以证据（图档/文件/版本/BOM/证书）为退出条件；平台侧通过 BOM、厂测工具、认证交付物、文件版本与问题 signals 承载证据并驱动阶段门。</p>';
echo CuiTable::render(['Final Item 类型', '平台对应', '证据与版本', '融合方式', '深链'], $odmMappingDisplayRows, ['empty' => '暂无 ODM 映射说明。']);
echo '</section>';

// ---- 程序清单深链：程序详情 + 该程序 ODM Final Item 清单 ----
$finalItemSupported = is_object($programEngine) && method_exists($programEngine, 'finalItems');
$odmProgramRows = [];
foreach ($programs as $program) {
    $programId = (string) ($program['id'] ?? '');
    $industry = (string) ($program['industry'] ?? '');
    $currentPhase = (string) ($program['current_phase'] ?? '');
    $finalItemSupportedThis = $finalItemSupported
        && in_array($currentPhase, RndIndustryTemplates::FINAL_ITEM_STAGES, true);
    $stageItems = $finalItemSupportedThis
        ? (array) $progCall(static fn (): array => $programEngine->finalItems($programId, $currentPhase), [])
        : [];
    $itemTotal = count($stageItems);
    $itemVerified = 0;
    $itemOpen = 0;
    $itemBlocking = 0;
    foreach ($stageItems as $stageItem) {
        $stageStatus = (string) ($stageItem['status'] ?? '');
        if ($stageStatus === 'verified') {
            $itemVerified++;
            continue;
        }
        if ($stageStatus === 'waived') {
            continue;
        }
        $itemOpen++;
        if (!empty($stageItem['is_block_gate'])) {
            $itemBlocking++;
        }
    }
    if (!$finalItemSupported) {
        $odmProgress = '待接入';
        $odmProgressHtml = '<span class="hint">' . CuiHtml::e($odmProgress) . '</span>';
    } elseif (!in_array($currentPhase, RndIndustryTemplates::FINAL_ITEM_STAGES, true)) {
        $odmProgressHtml = '<span class="hint">非 DVT/PVT/MP 阶段</span>';
    } else {
        $odmProgress = $itemTotal > 0
            ? ($itemVerified . '/' . $itemTotal . ' verified · 阻断 ' . $itemBlocking . ($itemOpen > 0 ? ' · 未闭环 ' . $itemOpen : ''))
            : '暂无清单';
        $odmProgressHtml = $itemTotal > 0 ? CuiHtml::e($odmProgress) : '<span class="hint">' . CuiHtml::e($odmProgress) . '</span>';
    }
    $odmProgramRows[] = [
        '<a href="' . Cui::url('/rnd/programs/' . rawurlencode($programId)) . '"><b>' . CuiHtml::e((string) ($program['program_no'] ?? $programId)) . '</b></a>',
        CuiHtml::e((string) ($program['name'] ?? '')),
        CuiHtml::e(RndIndustryTemplates::industryLabel($industry)),
        CuiHtml::e(RndIndustryTemplates::phaseLabel($currentPhase, $industry)),
        ['html' => $odmProgressHtml],
        ['html' => '<div class="filter-actions">'
            . CuiButton::render(['label' => '设计清单', 'size' => 'sm', 'href' => '/rnd/final-items?program=' . rawurlencode($programId)])
            . CuiButton::render(['label' => '程序详情', 'size' => 'sm', 'href' => '/rnd/programs/' . rawurlencode($programId)])
            . '</div>'],
    ];
}
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>程序清单深链</h2><span>' . count($programs) . ' 个程序 · 直达程序驾驶舱或该程序的 ODM Final Item 清单</span></div>';
echo CuiTable::render(
    ['程序编号', '程序名称', '行业', '当前阶段', '当前阶段 Final Item', '深链'],
    $odmProgramRows,
    ['empty' => '暂无研发程序；创建程序后会在此提供 Final Item 清单深链。']
);
echo '</section>';

// ---- 研发程序 ↔ 业务项目关联 ----
$programRows = [];
foreach ($programs as $program) {
    $programId = (string) ($program['id'] ?? '');
    $projectId = (int) ($program['project_id'] ?? 0);
    $industry = (string) ($program['industry'] ?? '');
    $currentPhase = (string) ($program['current_phase'] ?? '');
    $status = (string) ($program['status'] ?? 'active');
    $programRows[] = [
        '<a href="' . Cui::url('/rnd/programs/' . rawurlencode($programId)) . '"><b>' . CuiHtml::e((string) ($program['program_no'] ?? $programId)) . '</b></a>',
        CuiHtml::e((string) ($program['name'] ?? '')),
        CuiHtml::e(RndIndustryTemplates::industryLabel($industry)),
        CuiHtml::e(RndIndustryTemplates::phaseLabel($currentPhase, $industry)),
        $projectId > 0
            ? '<a href="' . Cui::url('/projects/' . $projectId) . '">项目 #' . $projectId . '</a>'
            : '<span class="hint">未关联</span>',
        CuiHtml::e((string) ($program['pm_owner'] ?? '—')),
        ['html' => CuiBadge::render($programStatusLabels[$status] ?? $status, $programStatusKinds[$status] ?? '')],
    ];
}
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>研发程序 ↔ 业务项目</h2><span>' . count($programs) . ' 个程序 · 已关联项目 ' . $linkedPrograms . ' 个</span></div>';
echo CuiTable::render(
    ['程序编号', '程序名称', '行业', '当前阶段', '关联业务项目', 'PM', '状态'],
    $programRows,
    ['empty' => '暂无研发程序；创建程序并填写关联项目 ID 后会出现在这里。']
);
echo '</section>';

// ---- 集成原则与使用说明 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>集成原则</h2><span>只做加法，不修改既有业务数据</span></div>';
echo '<ul class="timeline">';
echo '<li class="done"><b>RndIntegrationService 只读聚合</b><span>读取 sc_material / sc_bom / sc_bom_line / sc_demand / sc_contract / sc_project / sc_task / sc_issue，查询异常返回 0 并记录 AppLog warning，不向既有表写入。</span></li>';
echo '<li class="done"><b>表名固定白名单 + 全预处理</b><span>不拼接外部输入表名，不使用动态 SQL；既有商业模型/物料系统继续独立演进。</span></li>';
echo '<li class="done"><b>程序详情提供单程序深链</b><span>程序驾驶舱按 program.project_id 展示 BOM、物料需求、合同、任务与问题计数，并可跳转对应模块。</span></li>';
echo '<li class="current"><b>演示模式口径</b><span>未配置数据库时计数来自演示快照，用于验证页面结构与导航；接入数据库后自动切换为真实聚合计数。</span></li>';
echo '</ul>';
echo '</section>';

<?php
declare(strict_types=1);
/**
 * ODM Final Design Item 全局看板（GET /rnd/final-items）。
 *
 * 数据入口 RndProgramPageData::engine()：附带跨程序 final_items 扁平清单与 final_item_summary。
 * 展示 KPI（完成率 / 已认证 / 阻断 / 逾期）、按程序/阶段/状态/职能筛选、全程序清单表与
 * 当前阶段门禁风险；写操作在程序详情页（POST /rnd/programs/final-item）。
 * 全部动态输出经 CuiHtml::e() 转义；无数据库时回退演示数据并显示横幅。
 */

$rndLoaded = RndProgramPageData::engine();
$rndProgramEngine = $rndLoaded['engine'];
$rndFinalItems = (array) ($rndLoaded['final_items'] ?? []);
$rndFinalSummary = (array) ($rndLoaded['final_item_summary'] ?? []);
$rndPrograms = $rndProgramEngine->programs();
$rndProgramOptions = [];
foreach ($rndPrograms as $rndProgramRow) {
    $rndProgramOptions[(string) ($rndProgramRow['id'] ?? '')] = $rndProgramRow;
}
$rndFinalStatusOptions = ['not_started' => '未开始', 'in_progress' => '进行中', 'ready' => '就绪', 'verified' => '已认证', 'waived' => '已豁免'];
$rndDisciplineOptions = RndIndustryTemplates::DISCIPLINE_LABELS;
$rndIndustryLabels = RndIndustryTemplates::INDUSTRIES;
$rndNotice = Cui::flash('rnd_notice');
$rndError = Cui::flash('rnd_error');

// ---- GET 筛选参数（白名单校验）----
$rndFilterProgram = trim((string) ($_GET['program_id'] ?? $_GET['program'] ?? ''));
if ($rndFilterProgram !== '' && !isset($rndProgramOptions[$rndFilterProgram])) {
    $rndFilterProgram = '';
}
$rndFilterStage = trim((string) ($_GET['stage'] ?? ''));
if ($rndFilterStage !== '' && !in_array($rndFilterStage, RndIndustryTemplates::FINAL_ITEM_STAGES, true)) {
    $rndFilterStage = '';
}
$rndFilterStatus = trim((string) ($_GET['status'] ?? ''));
if ($rndFilterStatus !== '' && !isset($rndFinalStatusOptions[$rndFilterStatus])) {
    $rndFilterStatus = '';
}
$rndFilterDiscipline = trim((string) ($_GET['discipline'] ?? ''));
if ($rndFilterDiscipline !== '' && !isset($rndDisciplineOptions[$rndFilterDiscipline])) {
    $rndFilterDiscipline = '';
}

/** 程序名称标签：程序编号 · 名称。 */
$rndProgramLabelOf = static function (array $program) use ($rndProgramOptions): string {
    $programId = (string) ($program['program_id'] ?? '');
    $programRow = $rndProgramOptions[$programId] ?? [];
    $programNo = (string) ($programRow['program_no'] ?? $programId);
    $programName = (string) ($programRow['name'] ?? ($program['program_name'] ?? ''));
    return $programName !== '' ? $programNo . ' · ' . $programName : $programNo;
};
/** 当前阶段门禁阻断数量（只统计程序当前所在 DVT/PVT/MP 阶段）。 */
$rndGateBlockingCount = 0;
foreach ($rndFinalItems as $rndItem) {
    $rndItemStage = (string) ($rndItem['stage'] ?? '');
    if ($rndItemStage === '' || $rndItemStage !== (string) ($rndItem['current_phase'] ?? '')) {
        continue;
    }
    if ((int) ($rndItem['is_block_gate'] ?? 0) === 1 && !in_array((string) ($rndItem['status'] ?? ''), ['verified', 'waived'], true)) {
        $rndGateBlockingCount++;
    }
}

// ---- 筛选后的清单 ----
$rndFilteredItems = [];
foreach ($rndFinalItems as $rndItem) {
    if ($rndFilterProgram !== '' && (string) ($rndItem['program_id'] ?? '') !== $rndFilterProgram) {
        continue;
    }
    if ($rndFilterStage !== '' && (string) ($rndItem['stage'] ?? '') !== $rndFilterStage) {
        continue;
    }
    if ($rndFilterStatus !== '' && (string) ($rndItem['status'] ?? '') !== $rndFilterStatus) {
        continue;
    }
    if ($rndFilterDiscipline !== '' && (string) ($rndItem['owner_discipline'] ?? '') !== $rndFilterDiscipline) {
        continue;
    }
    $rndFilteredItems[] = $rndItem;
}

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '研发管理'], ['label' => 'ODM Final Items']]);
require PLATFORM_PATH . '/views/components/rnd-program-tabs.php';
echo CuiPageHeader::render([
    'title' => 'ODM Final Design Item',
    'subtitle' => 'DVT / PVT / MP 阶段退出证据清单：清单即门禁，全部 verified（或豁免）后阶段门方可放行。',
    'actions' => [
        CuiButton::render(['label' => '研发程序', 'icon' => 'list', 'href' => '/rnd/programs']),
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

// ---- KPI ----
echo '<div class="kpis">';
echo CuiKpi::render((string) (int) ($rndFinalSummary['total'] ?? count($rndFinalItems)), '清单总数', '跨 4 行业程序');
echo CuiKpi::render((string) (int) ($rndFinalSummary['verified'] ?? 0), '已认证', 'verified');
echo CuiKpi::render((string) (int) ($rndFinalSummary['completion'] ?? 0) . '%', '完成率', '已认证 / 总数');
echo CuiKpi::render((string) $rndGateBlockingCount, '当前阶段阻断', 'DVT/PVT/MP 门禁');
echo CuiKpi::render((string) (int) ($rndFinalSummary['open'] ?? 0), '未闭环', '全部阶段');
echo CuiKpi::render((string) (int) ($rndFinalSummary['overdue'] ?? 0), '逾期', '到期未认证');
echo '</div>';

// ---- 筛选 ----
echo '<section class="service-panel"><div class="section-head"><h3>清单筛选</h3><span>' . count($rndFilteredItems) . ' / ' . count($rndFinalItems) . ' 条</span></div>';
echo '<form method="get" action="' . Cui::url('/rnd/final-items') . '" class="cat-filter">';
echo '<div class="filter-group"><span>程序</span><select class="input" name="program_id"><option value="">全部程序</option>';
foreach ($rndProgramOptions as $rndProgramId => $rndProgramRow) {
    $rndProgramLabel = (string) ($rndProgramRow['program_no'] ?? $rndProgramId) . ' · ' . (string) ($rndProgramRow['name'] ?? '');
    echo '<option value="' . CuiHtml::e((string) $rndProgramId) . '"' . ($rndFilterProgram === (string) $rndProgramId ? ' selected' : '') . '>' . CuiHtml::e($rndProgramLabel) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>阶段</span><select class="input" name="stage"><option value="">全部阶段</option>';
foreach (RndIndustryTemplates::FINAL_ITEM_STAGES as $rndStageCode) {
    echo '<option value="' . CuiHtml::e($rndStageCode) . '"' . ($rndFilterStage === $rndStageCode ? ' selected' : '') . '>' . CuiHtml::e(RndIndustryTemplates::phaseLabel($rndStageCode)) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>状态</span><select class="input" name="status"><option value="">全部状态</option>';
foreach ($rndFinalStatusOptions as $rndStatusCode => $rndStatusLabel) {
    echo '<option value="' . CuiHtml::e($rndStatusCode) . '"' . ($rndFilterStatus === $rndStatusCode ? ' selected' : '') . '>' . CuiHtml::e($rndStatusLabel) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>归口职能</span><select class="input" name="discipline"><option value="">全部职能</option>';
foreach ($rndDisciplineOptions as $rndDisciplineCode => $rndDisciplineLabel) {
    echo '<option value="' . CuiHtml::e($rndDisciplineCode) . '"' . ($rndFilterDiscipline === $rndDisciplineCode ? ' selected' : '') . '>' . CuiHtml::e($rndDisciplineLabel) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '筛选', 'variant' => 'primary', 'type' => 'submit']) . '<a class="btn" href="' . Cui::url('/rnd/final-items') . '">重置</a></div>';
echo '</form></section>';

// ---- 当前阶段门禁风险 ----
$rndRiskRows = [];
foreach ($rndProgramOptions as $rndProgramId => $rndProgramRow) {
    $rndCurrentPhase = (string) ($rndProgramRow['current_phase'] ?? '');
    if (!in_array($rndCurrentPhase, RndIndustryTemplates::FINAL_ITEM_STAGES, true)) {
        continue;
    }
    $rndStageItems = [];
    foreach ($rndFinalItems as $rndItem) {
        if ((string) ($rndItem['program_id'] ?? '') === (string) $rndProgramId && (string) ($rndItem['stage'] ?? '') === $rndCurrentPhase) {
            $rndStageItems[] = $rndItem;
        }
    }
    $rndRequired = 0;
    $rndVerified = 0;
    $rndWaived = 0;
    $rndOpenBlocking = 0;
    foreach ($rndStageItems as $rndItem) {
        if ((int) ($rndItem['is_block_gate'] ?? 0) !== 1) {
            continue;
        }
        $rndRequired++;
        $rndItemStatus = (string) ($rndItem['status'] ?? 'not_started');
        if ($rndItemStatus === 'verified') {
            $rndVerified++;
        } elseif ($rndItemStatus === 'waived') {
            $rndWaived++;
        } else {
            $rndOpenBlocking++;
        }
    }
    if ($rndRequired === 0 || $rndOpenBlocking === 0) {
        continue;
    }
    $rndRiskScore = max(0, 100 - $rndOpenBlocking * 10 - $rndWaived * 5);
    $rndRiskRows[] = [
        '<a href="' . Cui::url('/rnd/programs/' . rawurlencode((string) $rndProgramId)) . '"><b>' . CuiHtml::e($rndProgramLabelOf(['program_id' => (string) $rndProgramId])) . '</b></a>',
        CuiHtml::e(RndIndustryTemplates::phaseLabel($rndCurrentPhase, (string) ($rndProgramRow['industry'] ?? ''))),
        CuiHtml::e($rndVerified . ' / ' . $rndRequired),
        CuiBadge::render('阻断 ' . $rndOpenBlocking, 'fail') . ($rndWaived > 0 ? ' ' . CuiBadge::render('豁免 ' . $rndWaived, 'warn') : ''),
        CuiHtml::e((string) $rndRiskScore . ' 分'),
        CuiButton::render(['label' => '处理清单', 'href' => '/rnd/programs/' . (string) $rndProgramId, 'size' => 'sm']),
    ];
}
echo '<section class="service-panel"><div class="section-head"><h3>当前阶段门禁风险</h3><span>' . count($rndRiskRows) . ' 个程序存在 Final Item 阻断</span></div>';
if ($rndRiskRows === []) {
    echo '<p class="hint">当前没有 Final Item 门禁阻断（DVT/PVT/MP 当前阶段清单均已认证或豁免）。</p>';
} else {
    echo CuiTable::render(['程序', '当前阶段', '已认证 / 必需', '门禁阻断', '清单评分', '操作'], $rndRiskRows, ['empty' => '当前没有 Final Item 门禁阻断。']);
}
echo '</section>';

// ---- 全程序清单 ----
$rndListRows = [];
foreach ($rndFilteredItems as $rndItem) {
    $rndItemStatus = (string) ($rndItem['status'] ?? 'not_started');
    $rndItemStage = (string) ($rndItem['stage'] ?? '');
    $rndListRows[] = [
        '<a href="' . Cui::url('/rnd/programs/' . rawurlencode((string) ($rndItem['program_id'] ?? ''))) . '"><b>' . CuiHtml::e($rndProgramLabelOf($rndItem)) . '</b></a>',
        CuiHtml::e(RndIndustryTemplates::phaseLabel($rndItemStage, (string) ($rndItem['industry'] ?? ''))),
        (int) ($rndItem['item_no'] ?? 0),
        CuiHtml::e((string) ($rndItem['name'] ?? '')),
        CuiHtml::e(RndIndustryTemplates::finalItemTypeLabel((string) ($rndItem['item_type'] ?? ''))),
        CuiHtml::e(RndIndustryTemplates::disciplineLabel((string) ($rndItem['owner_discipline'] ?? ''))),
        CuiBadge::render($rndFinalStatusOptions[$rndItemStatus] ?? $rndItemStatus, RndProgramPageData::finalItemStatusKind($rndItemStatus)),
        CuiHtml::e((string) (($rndItem['owner'] ?? '') !== '' ? $rndItem['owner'] : '—')),
        CuiHtml::e((string) (($rndItem['evidence_ref'] ?? '') !== '' ? $rndItem['evidence_ref'] : '—')),
        CuiHtml::e((string) (($rndItem['due_date'] ?? '') !== '' ? $rndItem['due_date'] : '—')),
    ];
}
echo '<section class="service-panel"><div class="section-head"><h3>全程序 Final Item 清单</h3><span>' . count($rndFilteredItems) . ' 条 · 按程序 / 阶段 / NO. 排序</span></div>';
echo CuiTable::render(
    ['程序', '阶段', 'NO.', '条目', '类型', '归口职能', '状态', '负责人', '证据', '截止'],
    $rndListRows,
    ['empty' => '当前筛选条件下没有 Final Item；可切换程序/阶段/状态或重置筛选。']
);
echo '</section>';

// ---- 行业分布提示 ----
echo '<div class="account-tip">' . Cui::icon('alert') . ' 覆盖行业：';
foreach ($rndIndustryLabels as $rndIndustryCode => $rndIndustryLabel) {
    $rndIndustryCount = 0;
    foreach ($rndFinalItems as $rndItem) {
        if ((string) ($rndItem['industry'] ?? '') === $rndIndustryCode) {
            $rndIndustryCount++;
        }
    }
    echo CuiHtml::e($rndIndustryLabel . ' ' . $rndIndustryCount . ' 条 · ');
}
echo '清单即门禁：DVT/PVT/MP 阶段门在 Final Item 全部 verified（或豁免）前不会就绪。</div>';

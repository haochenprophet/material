<?php
declare(strict_types=1);
/**
 * 研发程序列表（GET /rnd/programs）。
 *
 * 数据入口 RndProgramPageData::engine()：有库读仓储，无库回退 4 行业演示程序。
 * 行业筛选走 GET industry；新建程序 POST /rnd/programs（登录 + CSRF + rnd.manage 由路由层校验）。
 */

$rndLoaded = RndProgramPageData::engine();
$rndProgramEngine = $rndLoaded['engine'];
$rndIntegration = (array) ($rndLoaded['integration'] ?? []);
$rndIndustryFilter = trim((string) ($_GET['industry'] ?? ''));
if ($rndIndustryFilter !== '' && !RndIndustryTemplates::hasIndustry($rndIndustryFilter)) {
    $rndIndustryFilter = '';
}
$rndIndustryArg = $rndIndustryFilter === '' ? null : $rndIndustryFilter;
$rndPrograms = $rndProgramEngine->programs($rndIndustryArg);
$rndMetrics = $rndProgramEngine->metrics($rndIndustryArg);
$rndIndustryOptions = RndIndustryTemplates::industryOptions();
$rndPhaseLabels = RndIndustryTemplates::PHASE_LABELS;
$rndHealthLabels = ['healthy' => '健康', 'watch' => '关注', 'risk' => '风险'];
$rndHealthKinds = ['healthy' => 'ok', 'watch' => 'warn', 'risk' => 'fail'];
$rndStatusLabels = ['active' => '进行中', 'paused' => '已暂停', 'closed' => '已关闭'];
$rndStatusKinds = ['active' => 'ok', 'paused' => 'warn', 'closed' => 'blue'];
$rndNotice = Cui::flash('rnd_notice');
$rndError = Cui::flash('rnd_error');

/** 程序完整视图（program() 附带行业/阶段标签与健康度；缺失时回退列表行）。 */
$rndProgramView = static function (array $program) use ($rndProgramEngine): array {
    try {
        return $rndProgramEngine->program((string) ($program['id'] ?? ''));
    } catch (Throwable) {
        return $program;
    }
};
/** 程序健康摘要。 */
$rndHealthOf = static function (array $program) use ($rndProgramEngine): array {
    $health = is_array($program['health'] ?? null) ? $program['health'] : [];
    if ($health === []) {
        try {
            $health = $rndProgramEngine->programHealth((string) ($program['id'] ?? ''));
        } catch (Throwable) {
            $health = [];
        }
    }
    return ['score' => (int) ($health['score'] ?? 0), 'level' => (string) ($health['level'] ?? '')];
};
/** 金额（分 → 元）。 */
$rndMoney = static function (int $cents): string {
    return '¥' . number_format($cents / 100, 2);
};

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '研发管理'], ['label' => '研发程序']]);
require PLATFORM_PATH . '/views/components/rnd-program-tabs.php';
echo CuiPageHeader::render([
    'title' => '研发程序',
    'subtitle' => '按行业模板驱动的企业级研发程序组合：九阶段门禁、16 职能矩阵与跨系统融合一屏总览。',
    'actions' => [
        CuiButton::render(['label' => '研发驾驶舱', 'icon' => 'home', 'href' => '/rnd']),
        CuiButton::render(['label' => '系统集成', 'icon' => 'box', 'href' => '/rnd/integration']),
    ],
]);
if ($rndNotice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($rndNotice) . '</div>';
}
if ($rndError !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($rndError) . '</div>';
}
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';

// ---- 程序组合 KPI ----
$rndAvgHealth = (int) round((float) ($rndMetrics['avg_health'] ?? 0));
echo '<div class="kpis">';
echo CuiKpi::render((string) (int) ($rndMetrics['programs'] ?? count($rndPrograms)), '程序总数', $rndIndustryFilter === '' ? '全部行业' : RndIndustryTemplates::industryLabel($rndIndustryFilter));
echo CuiKpi::render((string) (int) ($rndMetrics['active'] ?? 0), '活跃程序', 'active');
echo CuiKpi::render((string) (int) ($rndMetrics['gate_ready'] ?? 0), '门禁就绪', '可批准');
echo CuiKpi::render((string) $rndAvgHealth, '平均健康分', '0-100');
echo '</div>';

// ---- 行业筛选 ----
echo '<section class="service-panel"><div class="section-head"><h3>行业筛选</h3><span>' . count($rndPrograms) . ' 个程序 · 行业模板：笔记本 / 手机 / 汽车电子 / 家电</span></div>';
echo '<form method="get" action="' . Cui::url('/rnd/programs') . '" class="cat-filter">';
echo '<div class="filter-group"><span>行业</span><select class="input" name="industry"><option value="">全部行业</option>';
foreach ($rndIndustryOptions as $rndIndustryCode => $rndIndustryLabel) {
    echo '<option value="' . CuiHtml::e($rndIndustryCode) . '"' . ($rndIndustryFilter === $rndIndustryCode ? ' selected' : '') . '>' . CuiHtml::e($rndIndustryLabel) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '筛选', 'variant' => 'primary', 'type' => 'submit']) . '<a class="btn" href="' . Cui::url('/rnd/programs') . '">重置</a></div>';
echo '</form></section>';

// ---- 程序列表 ----
$rndRows = [];
foreach ($rndPrograms as $rndProgramRow) {
    $rndProgram = $rndProgramView($rndProgramRow);
    $rndProgramId = (string) ($rndProgram['id'] ?? '');
    $rndHealth = $rndHealthOf($rndProgram);
    $rndLevel = $rndHealth['level'];
    $rndCurrentPhase = (string) ($rndProgram['current_phase'] ?? '');
    try {
        $rndGate = $rndProgramEngine->gateReadiness($rndProgramId, $rndCurrentPhase);
    } catch (Throwable) {
        $rndGate = [];
    }
    $rndGateReady = !empty($rndGate['ready']);
    $rndGateScore = (int) ($rndGate['score'] ?? 0);
    $rndProgramStatus = (string) ($rndProgram['status'] ?? 'active');
    $rndBudget = (int) ($rndProgram['budget_cents'] ?? 0);
    $rndSpent = (int) ($rndProgram['spent_cents'] ?? 0);
    $rndBudgetPct = $rndBudget > 0 ? (int) round($rndSpent / $rndBudget * 100) : 0;
    $rndRows[] = [
        '<a href="' . Cui::url('/rnd/programs/' . rawurlencode($rndProgramId)) . '"><b>' . CuiHtml::e((string) ($rndProgram['program_no'] ?? $rndProgramId)) . '</b></a>',
        CuiHtml::e((string) ($rndProgram['name'] ?? '')),
        CuiHtml::e(RndIndustryTemplates::industryLabel((string) ($rndProgram['industry'] ?? ''))),
        CuiHtml::e(RndProgramPageData::productTypeLabel((string) ($rndProgram['product_type'] ?? ''))),
        CuiHtml::e((string) ($rndProgram['current_phase_label'] ?? ($rndPhaseLabels[$rndCurrentPhase] ?? $rndCurrentPhase))),
        CuiBadge::render(($rndHealthLabels[$rndLevel] ?? ($rndLevel !== '' ? $rndLevel : '未知')) . ' ' . $rndHealth['score'] . ' 分', $rndHealthKinds[$rndLevel] ?? 'warn'),
        CuiHtml::e((string) ($rndProgram['pm_owner'] ?? '—')),
        CuiHtml::e((string) (($rndProgram['target_date'] ?? '') !== '' ? $rndProgram['target_date'] : '—')),
        CuiBadge::render($rndGateReady ? '就绪' : '阻断', $rndGateReady ? 'ok' : 'warn') . ' <span class="tiny">' . CuiHtml::e((string) $rndGateScore . ' 分') . '</span>',
        CuiBadge::render($rndStatusLabels[$rndProgramStatus] ?? $rndProgramStatus, $rndStatusKinds[$rndProgramStatus] ?? ''),
        CuiHtml::e($rndMoney($rndSpent) . ' / ' . $rndMoney($rndBudget) . ' · ' . $rndBudgetPct . '%'),
    ];
}
echo '<section class="service-panel"><div class="section-head"><h3>程序列表</h3><span>' . count($rndPrograms) . ' 个程序 · 当前阶段门禁就绪度实时计算</span></div>';
echo CuiTable::render(
    ['程序编号', '名称', '行业', '产品形态', '当前阶段', '健康', 'PM', '目标日期', '门禁就绪', '状态', '预算使用'],
    $rndRows,
    ['empty' => '当前筛选条件下暂无程序；可在下方新建程序或切换行业。']
) . '</section>';

// ---- 新建程序 ----
echo '<section class="service-panel"><div class="section-head"><h3>新建研发程序</h3><span>POST /rnd/programs · 按行业模板自动种入九阶段 / 职能 / 交付物</span></div>';
if (!Auth::check()) {
    echo '<p class="hint">提交程序需要登录：<a href="' . Cui::url('/login?next=' . rawurlencode('/rnd/programs')) . '">去登录 →</a></p>';
}
echo '<form method="post" action="' . Cui::url('/rnd/programs') . '" class="cat-filter">' . Cui::csrfField();
echo '<input type="hidden" name="return" value="' . CuiHtml::e('/rnd/programs') . '">';
echo '<div class="filter-group"><span>行业</span><select class="input" name="industry" required>';
foreach ($rndIndustryOptions as $rndIndustryCode => $rndIndustryLabel) {
    echo '<option value="' . CuiHtml::e($rndIndustryCode) . '">' . CuiHtml::e($rndIndustryLabel) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>产品形态</span><select class="input" name="product_type" required>';
foreach (RndIndustryTemplates::PRODUCT_TYPES as $rndTypeIndustry => $rndProductTypes) {
    echo '<optgroup label="' . CuiHtml::e(RndIndustryTemplates::industryLabel($rndTypeIndustry)) . '">';
    foreach ($rndProductTypes as $rndProductType) {
        echo '<option value="' . CuiHtml::e($rndProductType) . '">' . CuiHtml::e(RndProgramPageData::productTypeLabel($rndProductType)) . '</option>';
    }
    echo '</optgroup>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>程序名称</span><input class="input" name="name" maxlength="160" required placeholder="如：擎云 X2 旗舰超极本"></div>';
echo '<div class="filter-group"><span>客户</span><input class="input" name="customer" maxlength="120" placeholder="如：云端办公集团"></div>';
echo '<div class="filter-group"><span>项目经理（PM）</span><input class="input" name="pm_owner" maxlength="80" required placeholder="如：陈工"></div>';
echo '<div class="filter-group"><span>开始日期</span><input class="input" name="start_date" type="date"></div>';
echo '<div class="filter-group"><span>目标日期</span><input class="input" name="target_date" type="date"></div>';
echo '<div class="filter-group"><span>预算（元）</span><input class="input" name="budget_cents" type="number" min="0" step="0.01" value="0"></div>';
echo '<div class="filter-group"><span>关联项目 ID</span><input class="input" name="project_id" type="number" min="0" step="1" placeholder="可选，关联 sc_project"></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '创建程序', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>';
echo '<p class="hint">预算按「元」填写，入库时换算为分；创建后自动种入 9 阶段、阶段参与职能与全部交付物（含 required 标记），当前阶段从 RFI 开始。</p>';
echo '</section>';

// 融合计数（演示/真实）作为页脚提示，详情页提供完整深链面板。
echo '<div class="account-tip">' . Cui::icon('alert') . ' 系统融合：物料 ' . (int) ($rndIntegration['materials'] ?? 0) . ' · BOM ' . (int) ($rndIntegration['boms'] ?? 0) . ' · 物料需求 ' . (int) ($rndIntegration['demands'] ?? 0) . ' · 合同 ' . (int) ($rndIntegration['contracts'] ?? 0) . ' · 项目 ' . (int) ($rndIntegration['projects'] ?? 0) . ' · 任务 ' . (int) ($rndIntegration['tasks'] ?? 0) . ' · 问题 ' . (int) ($rndIntegration['issues'] ?? 0) . '</div>';

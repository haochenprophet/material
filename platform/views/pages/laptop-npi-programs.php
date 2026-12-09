<?php
declare(strict_types=1);
/**
 * 全球笔记本电脑 NPI 项目列表与新建（GET /laptop-npi/programs）。
 *
 * 筛选：GET profile / status / q；新建表单 POST /laptop-npi/programs
 * （字段与 Router 契约对齐：name / base_profile / product_line / product_type / customer /
 *  markets[] / pm_owner / start_date / target_launch / budget（元）/ currency / demand_qty / project_id）。
 */

$npiLoaded = LaptopNpiPageData::engine();
$npiEngine = $npiLoaded['engine'];
$npiProfileRows = (array) ($npiLoaded['profiles'] ?? []);
$npiPrograms = $npiEngine->programs();
$npiNotice = Cui::flash('npi_notice');
$npiError = Cui::flash('npi_error');
$loaded = $npiLoaded;

$npiCall = static function (callable $callback, mixed $fallback = []) {
    try {
        return $callback();
    } catch (Throwable) {
        return $fallback;
    }
};
/** GET 筛选白名单校验。 */
$npiProfileFilter = trim((string) ($_GET['profile'] ?? ''));
if ($npiProfileFilter !== '' && !isset(LaptopNpiTemplates::PROFILES[$npiProfileFilter])) {
    $npiProfileFilter = '';
}
$npiStatusFilter = trim((string) ($_GET['status'] ?? ''));
if (!in_array($npiStatusFilter, ['', 'active', 'paused', 'closed'], true)) {
    $npiStatusFilter = '';
}
$npiSearch = trim((string) ($_GET['q'] ?? ''));
$npiStageFilter = trim((string) ($_GET['stage'] ?? ''));
if ($npiStageFilter !== '' && !isset(LaptopNpiTemplates::STAGES[$npiStageFilter])) {
    $npiStageFilter = '';
}
$npiOverdueFilter = (string) ($_GET['overdue'] ?? '') === '1';
$npiOverdueToday = date('Y-m-d');
$npiFiltered = [];
foreach ($npiPrograms as $npiProgramRow) {
    if ($npiProfileFilter !== '' && (string) ($npiProgramRow['base_profile'] ?? '') !== $npiProfileFilter) {
        continue;
    }
    if ($npiStatusFilter !== '' && (string) ($npiProgramRow['status'] ?? '') !== $npiStatusFilter) {
        continue;
    }
    if ($npiStageFilter !== '' && (string) ($npiProgramRow['current_stage'] ?? '') !== $npiStageFilter) {
        continue;
    }
    if ($npiOverdueFilter) {
        $npiLaunch = (string) ($npiProgramRow['target_launch'] ?? '');
        if ((string) ($npiProgramRow['status'] ?? '') !== 'active' || $npiLaunch === '' || $npiLaunch >= $npiOverdueToday) {
            continue;
        }
    }
    if ($npiSearch !== '') {
        $npiHaystack = (string) ($npiProgramRow['program_no'] ?? '') . ' ' . (string) ($npiProgramRow['name'] ?? '') . ' ' . (string) ($npiProgramRow['customer'] ?? '');
        if (mb_stripos($npiHaystack, $npiSearch) === false) {
            continue;
        }
    }
    $npiFiltered[] = $npiProgramRow;
}

$npiFilterActive = $npiProfileFilter !== '' || $npiStatusFilter !== '' || $npiStageFilter !== '' || $npiSearch !== '';
if ($npiFilterActive) {
    echo '<p class="hint">Showing ' . count($npiFiltered) . ' of ' . count($npiPrograms) . ' programs.</p>';
}
$npiProfileLabel = static fn (string $code): string => (string) (LaptopNpiTemplates::PROFILES[$code]['label'] ?? $code);$npiStageLabel = static fn (string $code): string => LaptopNpiTemplates::stageLabel($code);
$npiLifecycleLabel = static fn (string $code): string => (string) (LaptopNpiTemplates::LIFECYCLE_MODELS[$code]['label'] ?? $code);
$npiMoney = static function (int $cents, string $currency = 'CNY'): string {
    $symbol = ['CNY' => '¥', 'USD' => '$', 'EUR' => '€'][strtoupper($currency)] ?? ($currency . ' ');
    return $symbol . number_format($cents / 100, 0);
};
$npiStatusLabels = ['active' => '进行中', 'paused' => '已暂停', 'closed' => '已关闭'];
$npiStatusKinds = ['active' => 'ok', 'paused' => 'warn', 'closed' => 'blue'];
$npiToday = date('Y-m-d');

// 列表行预计算：门禁就绪、逾期任务、未关闭高风险。
$npiRows = [];
$npiGateReadyCount = 0;
$npiOverdueTotal = 0;
$npiHighRiskTotal = 0;
$npiOverdueLaunchCount = 0;
foreach ($npiFiltered as $npiProgramRow) {
    $npiProgramId = (string) ($npiProgramRow['id'] ?? '');
    $npiCurrentStage = (string) ($npiProgramRow['current_stage'] ?? '');
    $npiGate = (array) $npiCall(static fn (): array => $npiEngine->gateReadiness($npiProgramId, $npiCurrentStage), []);
    if (!empty($npiGate['ready'])) {
        $npiGateReadyCount++;
    }
    $npiOverdue = 0;
    foreach ((array) $npiCall(static fn (): array => $npiEngine->tasks($npiProgramId), []) as $npiTaskRow) {
        $npiTaskStatus = (string) ($npiTaskRow['status'] ?? 'todo');
        $npiTaskDue = (string) ($npiTaskRow['due_date'] ?? '');
        if (in_array($npiTaskStatus, ['done', 'cancelled'], true) || $npiTaskDue === '') {
            continue;
        }
        if ($npiTaskDue < $npiToday) {
            $npiOverdue++;
        }
    }
    $npiOverdueTotal += $npiOverdue;
    $npiHighRisk = 0;
    foreach ((array) $npiCall(static fn (): array => $npiEngine->risks($npiProgramId), []) as $npiRiskRow) {
        if (in_array((string) ($npiRiskRow['severity'] ?? ''), ['critical', 'high'], true)
            && in_array((string) ($npiRiskRow['status'] ?? 'open'), ['open', 'mitigating'], true)) {
            $npiHighRisk++;
        }
    }
    $npiHighRiskTotal += $npiHighRisk;
    $npiProfileCode = (string) ($npiProgramRow['base_profile'] ?? '');
    $npiProgramStatus = (string) ($npiProgramRow['status'] ?? 'active');
    $npiLaunchForKpi = (string) ($npiProgramRow['target_launch'] ?? '');
    if ($npiProgramStatus === 'active' && $npiLaunchForKpi !== '' && $npiLaunchForKpi < $npiToday) {
        $npiOverdueLaunchCount++;
    }
    $npiRows[] = [
        '<a href="' . Cui::url('/laptop-npi/programs/' . rawurlencode($npiProgramId)) . '"><b>' . CuiHtml::e((string) ($npiProgramRow['program_no'] ?? $npiProgramId)) . '</b></a>',
        CuiHtml::e((string) ($npiProgramRow['name'] ?? '')),
        CuiHtml::e($npiProfileLabel($npiProfileCode)),
        CuiHtml::e((string) ($npiProgramRow['product_line'] ?? '—') . ' / ' . (string) ($npiProgramRow['product_type'] ?? '—')),
        CuiHtml::e($npiLifecycleLabel((string) ($npiProgramRow['lifecycle_model'] ?? ''))),
        CuiHtml::e($npiStageLabel($npiCurrentStage)),
        CuiBadge::render(!empty($npiGate['ready']) ? '就绪' : '阻断', !empty($npiGate['ready']) ? 'ok' : 'fail') . ' ' . CuiHtml::e((string) (int) ($npiGate['score'] ?? 0) . ' 分'),
        CuiHtml::e((string) ($npiProgramRow['pm_owner'] ?? '—')),
        CuiHtml::e((string) (($npiProgramRow['target_launch'] ?? '') !== '' ? $npiProgramRow['target_launch'] : '—')),
        CuiHtml::e($npiMoney((int) ($npiProgramRow['budget_cents'] ?? 0), (string) ($npiProgramRow['currency'] ?? 'CNY'))),
        $npiOverdue > 0 ? CuiBadge::render('逾期 ' . $npiOverdue, 'fail') : '—',
        CuiBadge::render($npiStatusLabels[$npiProgramStatus] ?? $npiProgramStatus, $npiStatusKinds[$npiProgramStatus] ?? ''),
    ];
}

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => 'NPI 平台', 'href' => '/laptop-npi'], ['label' => 'NPI 项目']]);
require PLATFORM_PATH . '/views/components/laptop-npi-tabs.php';
echo CuiPageHeader::render([
    'title' => 'NPI 项目',
    'subtitle' => '按公司画像与生命周期创建全球笔记本 NPI 项目；门禁检查项、任务与合规随模板自动生成。',
    'actions' => [
        CuiButton::render(['label' => 'NPI 驾驶舱', 'icon' => 'home', 'href' => '/laptop-npi']),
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

// ---- 组合 KPI ----
echo '<div class="kpis">';
echo CuiKpi::render((string) count($npiFiltered), 'NPI 项目', $npiProfileFilter !== '' ? $npiProfileLabel($npiProfileFilter) : '全部画像');
echo CuiKpi::render((string) $npiGateReadyCount, '门禁就绪', '当前阶段可放行');
echo CuiKpi::render((string) $npiOverdueTotal, '逾期任务', '跨项目汇总');
echo CuiKpi::render((string) $npiHighRiskTotal, '高风险', '严重/高 未关闭');
echo CuiKpi::render((string) $npiOverdueLaunchCount, 'Overdue launches', 'target_launch past');
echo '</div>';

// ---- 筛选/搜索 ----
echo '<section class="service-panel"><div class="section-head"><h2>筛选与搜索</h2><span>' . count($npiFiltered) . ' / ' . count($npiPrograms) . ' 个项目</span></div>';
echo '<form method="get" action="' . Cui::url('/laptop-npi/programs') . '" class="cat-filter">';
echo '<div class="filter-group"><label for="npi-profile-filter">公司画像</label><select class="input" name="profile" id="npi-profile-filter"><option value="">全部画像</option>';
foreach ($npiProfileRows as $npiProfileRow) {
    $npiProfileCode = (string) ($npiProfileRow['code'] ?? '');
    echo '<option value="' . CuiHtml::e($npiProfileCode) . '"' . ($npiProfileFilter === $npiProfileCode ? ' selected' : '') . '>' . CuiHtml::e((string) ($npiProfileRow['label'] ?? $npiProfileCode)) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><label for="npi-status-filter">状态</label><select class="input" name="status" id="npi-status-filter"><option value="">全部状态</option>';
foreach ($npiStatusLabels as $npiStatusValue => $npiStatusText) {
    echo '<option value="' . CuiHtml::e($npiStatusValue) . '"' . ($npiStatusFilter === $npiStatusValue ? ' selected' : '') . '>' . CuiHtml::e($npiStatusText) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><label for="npi-search-filter">搜索</label><input class="input" id="npi-search-filter" name="q" value="' . CuiHtml::e($npiSearch) . '" placeholder="项目编号 / 名称 / 客户"></div>';
echo '<div class="filter-group"><label for="npi-stage-filter">Stage</label><select class="input" name="stage" id="npi-stage-filter" aria-label="NPI stage filter"><option value="">All stages</option>';
foreach (LaptopNpiTemplates::STAGES as $npiStageCode => $npiStageMeta) {
    echo '<option value="' . CuiHtml::e($npiStageCode) . '"' . ($npiStageFilter === $npiStageCode ? ' selected' : '') . '>' . CuiHtml::e((string) ($npiStageMeta['en'] ?? $npiStageCode)) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '筛选', 'variant' => 'primary', 'type' => 'submit']) . '<a class="btn" href="' . Cui::url('/laptop-npi/programs') . '">重置</a>';
$npiOverdueQuery = http_build_query(array_filter(['profile' => $npiProfileFilter, 'status' => $npiStatusFilter, 'stage' => $npiStageFilter, 'q' => $npiSearch, 'overdue' => '1'], static fn (string $value): bool => $value !== ''));
echo '<a class="btn' . ($npiOverdueFilter ? ' btn-primary' : '') . '" href="' . Cui::url('/laptop-npi/programs?' . $npiOverdueQuery) . '">Overdue launches</a></div>';
echo '</form></section>';

// ---- 项目列表 ----
echo '<section class="service-panel"><div class="section-head"><h2>NPI 项目列表</h2><span>当前阶段门禁与逾期任务实时汇总</span></div>';
echo CuiTable::render(
    ['项目编号', '名称', '画像', '产品线 / 类型', '生命周期', '当前阶段', '门禁就绪', 'PM', '目标上市', '预算', '逾期任务', '状态'],
    $npiRows,
    ['empty' => '当前筛选条件下没有 NPI 项目；可在下方表单创建。']
) . '</section>';

// ---- 新建项目 ----
$npiMarkets = ['CN' => '中国', 'US' => '美国', 'EU' => '欧盟', 'JP' => '日本', 'KR' => '韩国', 'IN' => '印度', 'BR' => '巴西', 'AU' => '澳大利亚'];
$npiDefaultMarkets = ['CN', 'US', 'EU'];
$npiProductLines = ['轻薄本', '商用本', '游戏本', '教育本', '工作站', '二合一', '平台参考', '企业本', '客户定制'];
$npiProductTypes = ['notebook' => '传统笔记本', 'ultrabook' => '超极本', 'gaming_notebook' => '游戏本', 'chromebook' => 'Chromebook', '2in1' => '二合一', 'workstation' => '工作站'];
echo '<section class="service-panel"><div class="section-head"><h3>新建 NPI 项目</h3><span>POST /laptop-npi/programs · 按画像模板自动生成阶段/检查项/任务</span></div>';
if (!Auth::check()) {
    echo '<p class="hint">创建项目需要登录：<a href="' . Cui::url('/login?next=' . rawurlencode('/laptop-npi/programs')) . '">去登录 →</a></p>';
}
echo '<form method="post" action="' . Cui::url('/laptop-npi/programs') . '" class="cat-filter">' . Cui::csrfField();
echo '<input type="hidden" name="return" value="' . CuiHtml::e('/laptop-npi/programs') . '">';
echo '<label class="filter-group"><span>项目名称</span><input class="input" name="name" maxlength="160" required placeholder="如：ThinkBook X1 全球 NPI"></label>';
echo '<div class="filter-group"><span>公司画像</span><select class="input" name="base_profile" required aria-label="公司画像">';
foreach ($npiProfileRows as $npiProfileRow) {
    $npiProfileCode = (string) ($npiProfileRow['code'] ?? '');
    echo '<option value="' . CuiHtml::e($npiProfileCode) . '">' . CuiHtml::e((string) ($npiProfileRow['label'] ?? $npiProfileCode)) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>产品线</span><select class="input" name="product_line" aria-label="产品线">';
foreach ($npiProductLines as $npiProductLine) {
    echo '<option value="' . CuiHtml::e($npiProductLine) . '">' . CuiHtml::e($npiProductLine) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>产品类型</span><select class="input" name="product_type" aria-label="产品类型">';
foreach ($npiProductTypes as $npiProductTypeValue => $npiProductTypeLabel) {
    echo '<option value="' . CuiHtml::e($npiProductTypeValue) . '">' . CuiHtml::e($npiProductTypeLabel) . '</option>';
}
echo '</select></div>';
echo '<label class="filter-group"><span>客户</span><input class="input" name="customer" maxlength="160" placeholder="客户/渠道名称"></label>';
echo '<div class="filter-group"><span>生命周期模型</span><select class="input" name="lifecycle_model" aria-label="生命周期模型">';
foreach (LaptopNpiTemplates::lifecycleOptions() as $npiLifecycleCode => $npiLifecycleName) {
    echo '<option value="' . CuiHtml::e($npiLifecycleCode) . '">' . CuiHtml::e($npiLifecycleName) . '</option>';
}
echo '</select></div>';
echo '<label class="filter-group"><span>项目经理（PM）</span><input class="input" name="pm_owner" maxlength="80" required placeholder="如：陈工"></label>';
echo '<label class="filter-group"><span>开始日期</span><input class="input" name="start_date" type="date"></label>';
echo '<label class="filter-group"><span>目标上市日期</span><input class="input" name="target_launch" type="date"></label>';
echo '<label class="filter-group"><span>预算（元）</span><input class="input" name="budget" type="number" min="0" step="0.01" value="0"></label>';
echo '<label class="filter-group"><span>币种</span><select class="input" name="currency"><option value="CNY">CNY</option><option value="USD">USD</option><option value="EUR">EUR</option></select></label>';
echo '<label class="filter-group"><span>需求量（台）</span><input class="input" name="demand_qty" type="number" min="0" step="1" value="0"></label>';
echo '<label class="filter-group"><span>关联项目 ID（sc_project）</span><input class="input" name="project_id" type="number" min="0" step="1" placeholder="可选"></label>';
echo '<div class="filter-group"><span>目标市场（多选）</span>';
foreach ($npiMarkets as $npiMarketCode => $npiMarketLabel) {
    echo '<label class="check-line"><input type="checkbox" name="markets[]" value="' . CuiHtml::e($npiMarketCode) . '"' . (in_array($npiMarketCode, $npiDefaultMarkets, true) ? ' checked' : '') . '> ' . CuiHtml::e($npiMarketLabel) . '</label>';
}
echo '</div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '创建 NPI 项目', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>';
echo '<p class="hint">创建时以「公司画像」对应的生命周期模板为准（上方生命周期下拉仅用于预览/参考）；预算按元填写，入库时换算为分；目标市场将生成合规认证清单。</p>';
echo '</section>';

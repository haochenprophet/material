<?php
declare(strict_types=1);
/**
 * 研发职能矩阵 × 财务 × 产品概念面板（只读；异常降级，不 500）。
 * 被 /rnd/disciplines 复用；全部动态输出经 CuiHtml::e() 转义。
 */
$fmFilterProgramId = (int) ($_GET['program_id'] ?? 0);
$fmVisibleProgramIds = null;
if (Auth::check() && Auth::role() === 'rd' && Database::configured()) {
    try {
        $fmVisibleProgramIds = (new PdoRndProgramRepository(Database::pdo()))->memberProgramIdsForUser((int) (Auth::id() ?? 0));
    } catch (Throwable) {
        $fmVisibleProgramIds = [];
    }
}
$fmCanViewFinance = RndVisibilityPolicy::canViewFinance(Auth::role(), is_array($fmVisibleProgramIds) && $fmVisibleProgramIds !== []);
$fmVisibility = [
    'finance' => $fmCanViewFinance,
    'enforce_secrecy' => Auth::check(),
    'audit' => RndVisibilityPolicy::canViewAllFinance(Auth::role()),
    'program_ids' => $fmVisibleProgramIds,
];
$fmLoaded = RndFunctionMatrixPageData::data($fmFilterProgramId > 0 ? $fmFilterProgramId : null, $fmVisibility);
$fmFinanceRestricted = (bool) ($fmLoaded['finance_restricted'] ?? false);
$fmDashboard = (array) ($fmLoaded['dashboard'] ?? []);
$fmMatrix = (array) ($fmDashboard['matrix'] ?? []);
$fmRows = (array) ($fmMatrix['rows'] ?? []);
$fmSummary = (array) ($fmMatrix['summary'] ?? []);
$fmFinance = (array) ($fmDashboard['finance'] ?? []);
$fmConcept = (array) ($fmDashboard['concept'] ?? []);
$fmFinanceRows = (array) ($fmLoaded['finance_rows'] ?? []);
$fmHardwareRows = (array) ($fmLoaded['hardware_rows'] ?? []);
$fmHardwareAuditRows = (array) ($fmLoaded['hardware_audit_rows'] ?? []);
$fmDuplicateItems = (array) ($fmLoaded['duplicate_items'] ?? []);
$fmDuplicateFeatures = (array) ($fmLoaded['duplicate_features'] ?? []);
$fmItems = (array) ($fmLoaded['items'] ?? []);
$fmItemAuditRows = (array) ($fmLoaded['item_audit_rows'] ?? []);
$fmFeatures = (array) ($fmLoaded['features'] ?? []);
$fmFeatureAuditRows = (array) ($fmLoaded['feature_audit_rows'] ?? []);
$fmFinanceTrends = (array) ($fmLoaded['finance_trends'] ?? []);
$fmFinanceGaps = (array) ($fmLoaded['finance_gaps'] ?? []);$fmSource = (string) ($fmLoaded['source'] ?? '');
$fmSourceLabels = [
    'database' => '数据库（134 职能矩阵/财务/概念）',
    'demo_empty' => '演示（已连接数据库，暂无职能数据）',
    'demo_not_configured' => '演示（数据库未配置）',
    'demo_error' => '演示（查询异常降级）',
];
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>职能工作事项 · 研发财务 · 产品概念聚合</h2>'
    . '<span>数据源：' . CuiHtml::e($fmSourceLabels[$fmSource] ?? $fmSource)
    . ' · <a href="' . Cui::url('/rnd/disciplines/report') . '">Weekly report (MD)</a>'
    . ' · <a href="' . Cui::url('/rnd/disciplines/report.json') . '">JSON</a></span></div>';
echo '<form method="get" action="' . Cui::url('/rnd/disciplines') . '" class="cat-filter">'
    . '<label class="filter-group"><span>Program filter</span><input class="input" type="number" min="0" name="program_id" value="' . CuiHtml::e((string) (int) ($fmFilterProgramId)) . '"></label>'
    . '<div class="filter-actions">' . CuiButton::render(['label' => 'Apply filter', 'type' => 'submit']) . '</div></form>';
if ($fmFilterProgramId > 0) {
    echo '<p class="hint">Filtered to program ' . CuiHtml::e((string) $fmFilterProgramId) . '; weekly export remains portfolio-wide.</p>';
}
$fmImpactKind = (string) ($_GET['impact_kind'] ?? '');
$fmImpactId = (int) ($_GET['impact_id'] ?? 0);
$fmImpactStatus = (string) ($_GET['impact_status'] ?? '');
echo '<details class="account-tip"><summary>Impact preview (read-only)</summary>'
    . '<form method="get" action="' . Cui::url('/rnd/disciplines') . '" class="cat-filter">'
    . '<label class="filter-group"><span>Program filter</span><input type="hidden" name="program_id" value="' . CuiHtml::e((string) (int) $fmFilterProgramId) . '"></label>'
    . '<label class="filter-group"><span>Kind</span><select class="input" name="impact_kind"><option value="item">item</option><option value="feature">feature</option></select></label>'
    . '<label class="filter-group"><span>ID</span><input class="input" type="number" min="0" name="impact_id" value="' . CuiHtml::e((string) $fmImpactId) . '"></label>'
    . '<div class="filter-group"><span>Target status</span><select class="input" name="impact_status" aria-label="Target status">';
foreach (array_merge(RndFunctionMatrixEngine::ITEM_STATUSES, RndFunctionMatrixEngine::FEATURE_STATUSES) as $fmImpactOption) {
    echo '<option value="' . CuiHtml::e($fmImpactOption) . '"' . ($fmImpactStatus === $fmImpactOption ? ' selected' : '') . '>' . CuiHtml::e($fmImpactOption) . '</option>';
}
echo '</select></div><div class="filter-actions">' . CuiButton::render(['label' => 'Preview impact', 'type' => 'submit']) . '</div></form>';
if ($fmImpactKind !== '' && $fmImpactId > 0 && $fmImpactStatus !== '') {
    $fmImpact = RndFunctionMatrixPageData::changeImpact($fmFilterProgramId > 0 ? $fmFilterProgramId : null, $fmImpactKind, $fmImpactId, $fmImpactStatus, $fmVisibility);
    if (isset($fmImpact['error'])) {
        echo '<div class="alert alert-error" role="alert">' . CuiHtml::e((string) $fmImpact['error']) . '</div>';
    } else {
        echo '<p class="hint">Allowed: ' . (($fmImpact['allowed'] ?? false) ? 'yes' : 'no') . ' · changed: ' . (($fmImpact['changed'] ?? false) ? 'yes' : 'no') . '</p>';
        echo CuiTable::render(['Metric', 'Before', 'After', 'Delta'], [
            ['score', (string) $fmImpact['before']['score'], (string) $fmImpact['after']['score'], (string) $fmImpact['delta']['score']],
            ['coverage', (string) $fmImpact['before']['coverage'], (string) $fmImpact['after']['coverage'], (string) $fmImpact['delta']['coverage']],
            ['blockers', (string) $fmImpact['before']['blockers'], (string) $fmImpact['after']['blockers'], (string) $fmImpact['delta']['blockers']],
            ['validated', (string) $fmImpact['before']['validated'], (string) $fmImpact['after']['validated'], (string) $fmImpact['delta']['validated']],
        ]);
    }
}
echo '<p class="hint">Impact preview is simulated only; no status is written and no data is deleted.</p></details>';
echo '<div class="kpis">';
foreach (RndFunctionMatrixPageData::kpis($fmDashboard, $fmHardwareRows) as $fmKpi) {
    echo '<div class="kpi"><div class="kpi-label">' . CuiHtml::e((string) ($fmKpi['label'] ?? '')) . '</div>'
        . '<div class="kpi-value">' . CuiHtml::e((string) ($fmKpi['value'] ?? '')) . '</div>'
        . '<div class="kpi-hint">' . CuiHtml::e((string) ($fmKpi['hint'] ?? '')) . '</div></div>';
}
echo '</div>';
echo '<h3>R&amp;D function work items (12 functions)</h3>';
if (Auth::can('rnd.manage')) {
    $fmProgramOptions = isset($programs) && is_array($programs) ? $programs : [];
    $fmProgramSelect = static function (string $name) use ($fmProgramOptions): string {
        $html = '<select class="input" name="' . CuiHtml::e($name) . '" required>';
        if ($fmProgramOptions === []) {
            $html .= '<option value="">Select program ID</option>';
        }
        foreach ($fmProgramOptions as $option) {
            $html .= '<option value="' . CuiHtml::e((string) ($option['id'] ?? '')) . '">'
                . CuiHtml::e((string) ($option['program_no'] ?? '') . ' ' . (string) ($option['name'] ?? '')) . '</option>';
        }
        return $html . '</select>';
    };
    $fmCsrf = '<input type="hidden" name="_csrf" value="' . CuiHtml::e(Cui::csrf()) . '">'
        . '<input type="hidden" name="return" value="/rnd/disciplines">';
    echo '<div class="service-panel"><div class="section-head"><h3>Add work item / concept / finance snapshot</h3>'
        . '<span>rnd.manage only · CSRF protected · no deletes</span></div>';
    echo '<form method="post" action="' . Cui::url('/rnd/disciplines/item') . '" class="cat-filter">' . $fmCsrf;
    echo '<label class="filter-group"><span>Program</span>' . $fmProgramSelect('program_id') . '</label>';
    echo '<div class="filter-group"><span>Function</span><select class="input" name="function" aria-label="Function">';
    foreach (RndFunctionMatrixEngine::FUNCTIONS as $fmFunctionKey => $fmFunctionMeta) {
        echo '<option value="' . CuiHtml::e($fmFunctionKey) . '">' . CuiHtml::e($fmFunctionMeta['label']) . '</option>';
    }
    echo '</select></div>';
    echo '<label class="filter-group"><span>Title</span><input class="input" name="title" required maxlength="200"></label>';
    echo '<div class="filter-group"><span>Status</span><select class="input" name="status" aria-label="Status">';
    foreach (RndFunctionMatrixEngine::ITEM_STATUSES as $fmStatus) {
        echo '<option value="' . CuiHtml::e($fmStatus) . '">' . CuiHtml::e($fmStatus) . '</option>';
    }
    echo '</select></div>';
    echo '<label class="filter-group"><span>Deliverable</span><input class="input" name="deliverable" maxlength="120"></label>';
    echo '<label class="filter-group"><span>Owner</span><input class="input" name="owner" maxlength="80"></label>';
    echo '<label class="filter-group"><span>Evidence</span><input class="input" name="evidence" maxlength="5000"></label>';
    echo '<label class="filter-group"><input type="checkbox" name="critical" value="1"> Critical</label>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => 'Add item', 'type' => 'submit']) . '</div></form>';
    if ($fmItems !== []) {
        echo '<form method="post" action="' . Cui::url('/rnd/disciplines/item-status') . '" class="cat-filter">' . $fmCsrf;
        echo '<div class="filter-group"><span>Item</span><select class="input" name="item_id" required aria-label="Item">';
        foreach ($fmItems as $fmItemOption) {
            echo '<option value="' . CuiHtml::e((string) (int) ($fmItemOption['id'] ?? 0)) . '">'
                . CuiHtml::e('#' . (string) (int) ($fmItemOption['id'] ?? 0) . ' ' . (string) ($fmItemOption['title'] ?? '') . ' [' . (string) ($fmItemOption['status'] ?? '') . ']')
                . '</option>';
        }
        echo '</select></div>';
        echo '<div class="filter-group"><span>Target status</span><select class="input" name="status" aria-label="Target status">';
        foreach (RndFunctionMatrixEngine::ITEM_STATUSES as $fmStatus) {
            echo '<option value="' . CuiHtml::e($fmStatus) . '">' . CuiHtml::e($fmStatus) . '</option>';
        }
        echo '</select></div>';
        echo '<div class="filter-actions">' . CuiButton::render(['label' => 'Change status', 'type' => 'submit']) . '</div></form>';
    }
    echo '<form method="post" action="' . Cui::url('/rnd/disciplines/feature') . '" class="cat-filter">' . $fmCsrf;    echo '<label class="filter-group"><span>Program</span>' . $fmProgramSelect('program_id') . '</label>';
    echo '<label class="filter-group"><span>Concept feature</span><input class="input" name="name" required maxlength="200"></label>';
    echo '<div class="filter-group"><span>Function</span><select class="input" name="function" aria-label="Function">';
    foreach (RndFunctionMatrixEngine::FUNCTIONS as $fmFunctionKey => $fmFunctionMeta) {
        echo '<option value="' . CuiHtml::e($fmFunctionKey) . '">' . CuiHtml::e($fmFunctionMeta['label']) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-group"><span>Status</span><select class="input" name="status" aria-label="Status">';
    foreach (RndFunctionMatrixEngine::FEATURE_STATUSES as $fmStatus) {
        echo '<option value="' . CuiHtml::e($fmStatus) . '">' . CuiHtml::e($fmStatus) . '</option>';
    }
    echo '</select></div>';
    echo '<label class="filter-group"><span>Evidence</span><input class="input" name="evidence" maxlength="5000"></label>';
    echo '<label class="filter-group"><input type="checkbox" name="critical" value="1"> Critical</label>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => 'Add feature', 'type' => 'submit']) . '</div></form>';
    if ($fmFeatures !== []) {
        echo '<form method="post" action="' . Cui::url('/rnd/disciplines/feature-status') . '" class="cat-filter">' . $fmCsrf;
        echo '<div class="filter-group"><span>Concept feature</span><select class="input" name="feature_id" required aria-label="Concept feature">';
        foreach ($fmFeatures as $fmFeatureOption) {
            echo '<option value="' . CuiHtml::e((string) (int) ($fmFeatureOption['id'] ?? 0)) . '">'
                . CuiHtml::e('#' . (string) (int) ($fmFeatureOption['id'] ?? 0) . ' ' . (string) ($fmFeatureOption['name'] ?? '') . ' [' . (string) ($fmFeatureOption['status'] ?? '') . ']')
                . '</option>';
        }
        echo '</select></div>';
        echo '<div class="filter-group"><span>Target status</span><select class="input" name="status" aria-label="Target status">';
        foreach (RndFunctionMatrixEngine::FEATURE_STATUSES as $fmStatus) {
            echo '<option value="' . CuiHtml::e($fmStatus) . '">' . CuiHtml::e($fmStatus) . '</option>';
        }
        echo '</select></div>';
        echo '<div class="filter-actions">' . CuiButton::render(['label' => 'Change feature status', 'type' => 'submit']) . '</div></form>';
    }
    echo '<form method="post" action="' . Cui::url('/rnd/disciplines/finance') . '" class="cat-filter">' . $fmCsrf;
    echo '<label class="filter-group"><span>Program</span>' . $fmProgramSelect('program_id') . '</label>';
    foreach (['budget' => 'Budget', 'committed' => 'Committed', 'spent' => 'Spent', 'forecast' => 'Forecast', 'unit_cost' => 'Unit cost', 'price' => 'Price', 'volume' => 'Volume'] as $fmField => $fmFieldLabel) {
        echo '<label class="filter-group"><span>' . CuiHtml::e($fmFieldLabel) . '</span><input class="input" type="number" step="0.01" min="0" name="' . CuiHtml::e($fmField) . '" value="0"></label>';
    }
    echo '<label class="filter-group"><span>Note</span><input class="input" name="note" maxlength="500"></label>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => 'Add snapshot', 'type' => 'submit']) . '</div></form>';
    echo '<form method="post" action="' . Cui::url('/rnd/disciplines/hardware') . '" class="cat-filter">' . $fmCsrf;
    echo '<label class="filter-group"><span>Program</span>' . $fmProgramSelect('program_id') . '</label>';
    echo '<label class="filter-group"><span>Prototype rounds (≥2)</span><input class="input" type="number" min="0" name="prototype_rounds" value="0"></label>';
    echo '<label class="filter-group"><input type="checkbox" name="thermal_validated" value="1"> Thermal validated</label>';
    echo '<label class="filter-group"><span>Max surface ℃ (≤45)</span><input class="input" type="number" step="0.1" min="0" name="thermal_max_surface_c" value="0"></label>';
    echo '<label class="filter-group"><input type="checkbox" name="battery_validated" value="1"> Battery validated</label>';
    echo '<label class="filter-group"><span>Battery Wh</span><input class="input" type="number" step="0.1" min="0" name="battery_wh" value="0"></label>';
    echo '<label class="filter-group"><span>Battery hours</span><input class="input" type="number" step="0.1" min="0" name="battery_hours" value="0"></label>';
    echo '<label class="filter-group"><span>Sustained load minutes (≥30)</span><input class="input" type="number" min="0" name="sustained_load_minutes" value="0"></label>';
    echo '<label class="filter-group"><span>Sustained max surface ℃ (≤45)</span><input class="input" type="number" step="0.1" min="0" name="sustained_max_surface_c" value="0"></label>';
    echo '<label class="filter-group"><span>Sustained battery hours (≥5)</span><input class="input" type="number" step="0.1" min="0" name="sustained_battery_hours" value="0"></label>';
    echo '<label class="filter-group"><input type="checkbox" name="sustained_throttled" value="1"> Throttled under sustained load</label>';
    echo '<label class="filter-group"><span>Repair disassembly steps (≥5)</span><input class="input" type="number" min="0" name="repair_disassembly_steps" value="0"></label>';
    echo '<label class="filter-group"><input type="checkbox" name="repair_key_parts_reachable" value="1"> Key parts reachable</label>';
    echo '<label class="filter-group"><span>Repair tools (comma separated)</span><input class="input" name="repair_tools" maxlength="300"></label>';
    echo '<label class="filter-group"><input type="checkbox" name="repair_fasteners_standard" value="1"> Standard fasteners</label>';
    echo '<label class="filter-group"><span>Spare parts years (≥5)</span><input class="input" type="number" min="0" name="spare_parts_years" value="0"></label>';
    echo '<label class="filter-group"><input type="checkbox" name="manual_available" value="1"> Repair manual available</label>';
    echo '<label class="filter-group"><input type="checkbox" name="key_modules_replaceable" value="1"> Key modules replaceable</label>';
    echo '<label class="filter-group"><input type="checkbox" name="service_parts" value="1"> Service parts</label>';
    echo '<label class="filter-group"><input type="checkbox" name="service_tools" value="1"> Service tools</label>';
    echo '<label class="filter-group"><input type="checkbox" name="service_manual" value="1"> Service manual</label>';
    echo '<label class="filter-group"><input type="checkbox" name="service_diagnostics" value="1"> Service diagnostics</label>';
    echo '<label class="filter-group"><span>Battery replace time (min)</span><input class="input" type="number" min="0" name="battery_replace_time_min" value="0"></label>';
    echo '<label class="filter-group"><span>Repair score (0-100)</span><input class="input" type="number" min="0" max="100" step="0.1" name="repair_score" value=""></label>';
    echo '<label class="filter-group"><span>Repair score source</span><input class="input" name="repair_score_source" maxlength="120" placeholder="e.g. iFixit 2026 / French index"></label>';
    echo '<label class="filter-group"><span>Repair score method</span><input class="input" name="repair_score_method" maxlength="120"></label>';
    echo '<label class="filter-group"><span>Guarantee years</span><input class="input" type="number" min="0" name="guarantee_years" value="0"></label>';
    echo '<label class="filter-group"><span>Spare part price index</span><input class="input" type="number" min="0" step="0.01" name="spare_part_price_index" value=""></label>';
    echo '<label class="filter-group"><span>AI assisted</span><input type="checkbox" name="ai_assisted" value="1"></label>';
    echo '<label class="filter-group"><span>AI tool</span><input class="input" name="ai_tool" maxlength="80"></label>';
    echo '<label class="filter-group"><span>AI reviewer</span><input class="input" name="ai_reviewer" maxlength="80"></label>';
    echo '<label class="filter-group"><span>AI review evidence</span><input class="input" name="ai_evidence" maxlength="160"></label>';
    echo '<label class="filter-group"><span>AI iterations</span><input class="input" type="number" min="0" name="ai_iterations" value="0"></label>';
    echo '<div class="filter-group"><span>Regulatory scope</span><select class="input" name="regulatory_scope_status" aria-label="Regulatory scope">'
        . '<option value="applies">applies</option><option value="not_applicable">not_applicable</option></select></div>';
    echo '<label class="filter-group"><span>Regulatory note</span><input class="input" name="regulatory_scope_note" maxlength="300"></label>';
    echo '<div class="filter-group"><span>Battery replaceable by user</span><select class="input" name="battery_replaceable" aria-label="Battery replaceable by user">'
        . '<option value="">unset</option><option value="yes">yes</option><option value="no">no</option></select></div>';
    echo '<label class="filter-group"><span>Battery applies date</span><input class="input" type="date" name="battery_applies_date"></label>';
    echo '<label class="filter-group"><span>Battery exception note</span><input class="input" name="battery_exception_note" maxlength="300"></label>';
    echo '<label class="filter-group"><input type="checkbox" name="new_sku" value="1"> New SKU/port</label>';
    echo '<label class="filter-group"><span>Deleted SKU/port</span><input class="input" name="sku_deletion" maxlength="200"></label>';
    echo '<div class="filter-group"><span>Serviceability</span><select class="input" name="serviceability_decision" aria-label="Serviceability">'
        . '<option value="sealed">sealed</option><option value="repairable">repairable</option><option value="modular">modular</option></select></div>';
    echo '<label class="filter-group"><span>Service reason</span><input class="input" name="serviceability_reason" maxlength="300"></label>';
    echo '<label class="filter-group"><span>Tradeoff decision</span><input class="input" name="tradeoff_decision" maxlength="200"></label>';
    echo '<label class="filter-group"><span>Option A</span><input class="input" name="tradeoff_option_a" maxlength="200"></label>';
    echo '<label class="filter-group"><span>Option B</span><input class="input" name="tradeoff_option_b" maxlength="200"></label>';
    echo '<label class="filter-group"><span>Impact</span><input class="input" name="tradeoff_impact" maxlength="300"></label>';
    echo '<label class="filter-group"><span>Dropped</span><input class="input" name="tradeoff_dropped" maxlength="200"></label>';
    echo '<label class="filter-group"><span>Cost delta</span><input class="input" type="number" step="0.01" name="tradeoff_cost_delta" value="0"></label>';
    echo '<label class="filter-group"><input type="checkbox" name="tradeoff_modular" value="1"> Modular option</label>';
    echo '<label class="filter-group"><span>Thickness delta mm</span><input class="input" type="number" step="0.01" name="tradeoff_thickness_delta_mm" value="0"></label>';
    echo '<label class="filter-group"><span>Weight delta g</span><input class="input" type="number" step="0.1" name="tradeoff_weight_delta_g" value="0"></label>';
    echo '<label class="filter-group"><span>Connector cycles (≥10000)</span><input class="input" type="number" min="0" name="tradeoff_connector_cycles" value="0"></label>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => 'Save hardware gate', 'type' => 'submit']) . '</div></form>';

    echo '</div>';
}
$fmMatrixRows = [];
foreach ($fmRows as $fmRow) {
    $fmMatrixRows[] = [
        (string) ($fmRow['label'] ?? ''),
        (string) (int) ($fmRow['total'] ?? 0),
        (string) (int) ($fmRow['done'] ?? 0),
        (string) (int) ($fmRow['blocked'] ?? 0),
        (string) (int) ($fmRow['critical_open'] ?? 0),
        (string) (int) ($fmRow['coverage'] ?? 0) . '%',
        (string) count((array) ($fmRow['missing_deliverables'] ?? [])) . ' missing',
    ];
}
echo CuiTable::render(
    ['职能', 'Items', '完成', '阻断', '关键未完成', '交付物覆盖', '交付物缺口'],
    $fmMatrixRows,
    ['empty' => '暂无职能工作事项；下一轮接入新增/编辑表单。', 'caption' => 'R&D function matrix']
);
$fmGaps = (array) ($fmMatrix['gaps'] ?? []);
if ($fmGaps !== []) {
    echo '<div class="alert alert-warn" role="status"><strong>职能缺口：</strong><ul>';
    foreach ($fmGaps as $fmGap) {
        echo '<li>' . CuiHtml::e((string) $fmGap) . '</li>';
    }
    echo '</ul></div>';
}
$fmFunctionFocus = RndFunctionMatrixPageData::functionFocus($fmFilterProgramId > 0 ? $fmFilterProgramId : null, $fmVisibility);
if ($fmFunctionFocus !== []) {
    echo '<h3>Function focus (read-only)</h3>';
    $fmFunctionFocusTable = [];
    foreach ($fmFunctionFocus as $fmFunctionFocusRow) {
        $fmFunctionFocusTable[] = [
            (string) $fmFunctionFocusRow['function'],
            (string) (int) $fmFunctionFocusRow['missing_deliverables'],
            (string) (int) $fmFunctionFocusRow['blocked_critical'],
            (int) $fmFunctionFocusRow['owner_gap'] === 1 ? 'yes' : 'no',
            (string) (int) $fmFunctionFocusRow['score'],
        ];
    }
    echo CuiTable::render(['Function', 'Missing deliverables', 'Blocked critical', 'Owner gap', 'Score'], $fmFunctionFocusTable);
    echo '<p class="hint">Top 5 focus areas by gap score; read-only suggestions.</p>';
}
$fmFeatureActions = RndFunctionMatrixPageData::featureActions($fmFilterProgramId > 0 ? $fmFilterProgramId : null, $fmVisibility);if ($fmFeatureActions !== []) {
    echo '<h3>Concept evidence actions (read-only)</h3>';
    $fmFeatureActionTable = [];
    foreach ($fmFeatureActions as $fmFeatureAction) {
        $fmFeatureActionTable[] = [
            (string) $fmFeatureAction['severity'],
            (string) $fmFeatureAction['name'],
            (string) $fmFeatureAction['function'],
            (string) $fmFeatureAction['status'],
            (($fmFeatureAction['critical'] ?? false) === true) ? 'yes' : 'no',
            (string) $fmFeatureAction['action'],
        ];
    }
    echo CuiTable::render(['Severity', 'Feature', 'Function', 'Status', 'Critical', 'Suggested action'], $fmFeatureActionTable);
    echo '<p class="hint">Suggestions only; feature status changes still use the controlled transition form.</p>';
}
$fmOwnerSuggestions = RndFunctionMatrixPageData::ownerSuggestions($fmFilterProgramId > 0 ? $fmFilterProgramId : null, $fmVisibility);if ($fmOwnerSuggestions !== []) {
    echo '<h3>Owner suggestions (read-only)</h3>';
    $fmOwnerTable = [];
    foreach ($fmOwnerSuggestions as $fmOwnerSuggestion) {
        $fmOwnerTable[] = [
            (string) $fmOwnerSuggestion['function'],
            (string) ($fmOwnerSuggestion['suggested_owner'] !== '' ? $fmOwnerSuggestion['suggested_owner'] : 'unassigned'),
            (string) (int) $fmOwnerSuggestion['missing_deliverables'],
            (string) (int) $fmOwnerSuggestion['blocked_critical'],
        ];
    }
    echo CuiTable::render(['Function', 'Suggested owner', 'Missing deliverables', 'Blocked critical'], $fmOwnerTable);
    echo '<p class="hint">Suggestion from existing owners only; no owner field is written.</p>';
}
if ($fmDuplicateItems !== [] || $fmDuplicateFeatures !== []) {    echo '<h3>Duplicate work items / features</h3>';
    $fmDuplicateTable = [];
    foreach ($fmDuplicateItems as $fmDuplicate) {
        $fmDuplicateTable[] = ['item', (string) (int) ($fmDuplicate['program_id'] ?? 0), (string) ($fmDuplicate['function'] ?? ''), (string) ($fmDuplicate['title'] ?? ''), (string) (int) ($fmDuplicate['duplicate_count'] ?? 0)];
    }
    foreach ($fmDuplicateFeatures as $fmDuplicate) {
        $fmDuplicateTable[] = ['feature', (string) (int) ($fmDuplicate['program_id'] ?? 0), (string) ($fmDuplicate['function'] ?? ''), (string) ($fmDuplicate['name'] ?? ''), (string) (int) ($fmDuplicate['duplicate_count'] ?? 0)];
    }
    echo CuiTable::render(['Kind', 'Program', 'Function', 'Title / Name', 'Count'], $fmDuplicateTable);
    echo '<p class="hint">Duplicates are advisory only; history is never deleted. Merge/close via a later status change if needed.</p>';
}
if ($fmItemAuditRows !== []) {
    echo '<h3>Recent item status changes</h3>';
    $fmItemAuditTable = [];
    foreach ($fmItemAuditRows as $fmItemAuditRow) {
        $fmItemAuditTable[] = [
            (string) (int) ($fmItemAuditRow['item_id'] ?? 0),
            (string) ($fmItemAuditRow['from'] ?? ''),
            (string) ($fmItemAuditRow['to'] ?? ''),
            (string) (int) ($fmItemAuditRow['score_delta'] ?? 0),
            (string) (int) ($fmItemAuditRow['coverage_delta'] ?? 0),
            (string) ($fmItemAuditRow['actor'] ?? ''),
            (string) ($fmItemAuditRow['created_at'] ?? ''),
        ];
    }
    echo CuiTable::render(['Item', 'From', 'To', 'Score Δ', 'Coverage Δ', 'Actor', 'When'], $fmItemAuditTable);
}
if ($fmFeatureAuditRows !== []) {
    echo '<h3>Recent feature status changes</h3>';
    $fmFeatureAuditTable = [];
    foreach ($fmFeatureAuditRows as $fmFeatureAuditRow) {
        $fmFeatureAuditTable[] = [
            (string) (int) ($fmFeatureAuditRow['feature_id'] ?? 0),
            (string) ($fmFeatureAuditRow['from'] ?? ''),
            (string) ($fmFeatureAuditRow['to'] ?? ''),
            (string) (int) ($fmFeatureAuditRow['score_delta'] ?? 0),
            (string) (int) ($fmFeatureAuditRow['coverage_delta'] ?? 0),
            (string) ($fmFeatureAuditRow['actor'] ?? ''),
            (string) ($fmFeatureAuditRow['created_at'] ?? ''),
        ];
    }
    echo CuiTable::render(['Feature', 'From', 'To', 'Score Δ', 'Coverage Δ', 'Actor', 'When'], $fmFeatureAuditTable);
}
if ($fmCanViewFinance) {
echo '<h3>研发财务（每程序最新快照）</h3>';
$fmFinanceTable = [];
foreach ($fmFinanceRows as $fmFinanceRow) {
    $fmUnitMargin = (float) ($fmFinanceRow['price'] ?? 0) - (float) ($fmFinanceRow['unit_cost'] ?? 0);
    $fmFinanceTable[] = [
        (string) (int) ($fmFinanceRow['program_id'] ?? 0),
        number_format((float) ($fmFinanceRow['budget'] ?? 0), 2),
        number_format((float) ($fmFinanceRow['spent'] ?? 0), 2),
        number_format((float) ($fmFinanceRow['forecast'] ?? 0), 2),
        ((float) ($fmFinanceRow['forecast'] ?? 0) > (float) ($fmFinanceRow['budget'] ?? 0)) ? '是' : '否',
        number_format((float) ($fmFinanceRow['unit_cost'] ?? 0), 2),
        number_format((float) ($fmFinanceRow['price'] ?? 0), 2),
        number_format($fmUnitMargin, 2),
    ];
}
echo CuiTable::render(
    ['程序', '预算', '实耗', '预测', '超预算', '单台成本', '售价', '单台毛利'],
    $fmFinanceTable,
    ['empty' => '暂无财务快照；财务 BP 保存后展示。']
);
echo '<div class="account-tip">Summary: budget ' . CuiHtml::e(number_format((float) ($fmFinance['budget'] ?? 0), 2))
    . ' · spent ' . CuiHtml::e(number_format((float) ($fmFinance['spent'] ?? 0), 2))
    . ' · forecast ' . CuiHtml::e(number_format((float) ($fmFinance['forecast'] ?? 0), 2))
    . ' · status ' . CuiHtml::e((string) ($fmFinance['status'] ?? 'healthy'))
    . ' · margin ' . CuiHtml::e(number_format((float) ($fmFinance['margin_pct'] ?? 0), 1)) . '%</div>';
$fmFinanceAlerts = (array) ($fmFinance['alerts'] ?? []);
if ($fmFinanceAlerts !== []) {
    echo '<div class="alert alert-warn" role="status"><strong>Finance alerts:</strong><ul>';
    foreach ($fmFinanceAlerts as $fmFinanceAlert) {
        $fmSeverity = (string) ($fmFinanceAlert['severity'] ?? 'warning');
        echo '<li data-severity="' . CuiHtml::e($fmSeverity) . '">'
            . CuiHtml::e((string) ($fmFinanceAlert['message'] ?? $fmFinanceAlert['code'] ?? '')) . '</li>';
    }
    echo '</ul></div>';
}
$fmFinanceActions = RndFunctionMatrixPageData::financeActionItems($fmFinanceAlerts);
if ($fmFinanceActions !== []) {
    echo '<h3>Recommended finance actions (read-only)</h3><ul>';
    foreach ($fmFinanceActions as $fmFinanceAction) {
        echo '<li><span class="badge">' . CuiHtml::e((string) $fmFinanceAction['severity']) . '</span> '
            . CuiHtml::e((string) $fmFinanceAction['action']) . ' <span class="hint">(' . CuiHtml::e((string) $fmFinanceAction['code']) . ')</span></li>';
    }
    echo '</ul><p class="hint">Suggestions only; finance BP owns approval and ERP entries.</p>';
}
if ($fmFinanceGaps !== []) {
    echo '<h3>Finance snapshot gaps (read-only)</h3>';
    $fmFinanceGapTable = [];
    foreach ($fmFinanceGaps as $fmFinanceGap) {
        $fmFinanceGapTable[] = [(string) (int) ($fmFinanceGap['program_id'] ?? 0), (string) ($fmFinanceGap['code'] ?? '')];
    }
    echo CuiTable::render(['Program', 'Diagnostic'], $fmFinanceGapTable);
    echo '<p class="hint">Missing or suspicious finance snapshots; no rows are created or modified.</p>';
}
if ($fmFinanceTrends !== []) {
    echo '<h3>Finance snapshot trend</h3>';    $fmFinanceTrendTable = [];
    foreach ($fmFinanceTrends as $fmFinanceTrend) {
        $fmFinanceTrendTable[] = [
            (string) (int) ($fmFinanceTrend['program_id'] ?? 0),
            (string) (int) ($fmFinanceTrend['points'] ?? 0),
            number_format((float) ($fmFinanceTrend['budget_delta'] ?? 0), 2),
            number_format((float) ($fmFinanceTrend['spent_delta'] ?? 0), 2),
            number_format((float) ($fmFinanceTrend['forecast_delta'] ?? 0), 2),
            (string) ($fmFinanceTrend['direction'] ?? 'stable'),
            (($fmFinanceTrend['consistency']['ok'] ?? true) === true) ? 'ok' : implode(',', (array) ($fmFinanceTrend['consistency']['warnings'] ?? [])),
        ];
    }
    echo CuiTable::render(['Program', 'Snapshots', 'Budget Δ', 'Spent Δ', 'Forecast Δ', 'Direction', 'Diagnostics'], $fmFinanceTrendTable);
    echo '<p class="hint">Delta = latest − oldest snapshot (append-only history).</p>';
}
} else {
    echo '<h3>研发财务</h3><p class="hint">Finance rows are hidden by visibility policy.</p>';
}
echo '<h3>最终产品概念就绪</h3>';
$fmFeatureSummary = (array) ($fmConcept['feature_summary'] ?? []);
echo '<div class="account-tip">Concept score ' . CuiHtml::e((string) (int) ($fmConcept['score'] ?? 0))
    . ' · label ' . CuiHtml::e((string) ($fmConcept['label'] ?? 'risk'))
    . ' · ready ' . ((($fmConcept['ready'] ?? false) === true) ? 'yes' : 'no')
    . ' · features validated ' . CuiHtml::e((string) (int) ($fmFeatureSummary['validated'] ?? 0)) . '/' . CuiHtml::e((string) (int) ($fmFeatureSummary['total'] ?? 0)) . '</div>';
$fmBlockers = (array) ($fmConcept['blockers'] ?? []);
if ($fmBlockers !== []) {
    echo '<div class="alert alert-error" role="alert"><strong>概念阻断：</strong><ul>';
    foreach ($fmBlockers as $fmBlocker) {
        echo '<li>' . CuiHtml::e((string) $fmBlocker) . '</li>';
    }
    echo '</ul></div>';
}
$fmWarnings = (array) ($fmConcept['warnings'] ?? []);
if ($fmWarnings !== []) {
    echo '<div class="alert alert-warn" role="status"><strong>提示：</strong><ul>';
    foreach ($fmWarnings as $fmWarning) {
        echo '<li>' . CuiHtml::e((string) $fmWarning) . '</li>';
    }
    echo '</ul></div>';
}
echo '<h3>Laptop hardware gates</h3>';
$fmClaimVerified = 0;
$fmClaimIncomplete = 0;
$fmClaimSelf = 0;
foreach ($fmHardwareRows as $fmClaimRow) {
    $fmClaimVerified += (int) ($fmClaimRow['claims_verified'] ?? 0);
    $fmClaimIncomplete += (int) ($fmClaimRow['claims_incomplete'] ?? 0);
    $fmClaimSelf += (int) ($fmClaimRow['claims_self_reported'] ?? 0);
}
if ($fmClaimVerified + $fmClaimIncomplete + $fmClaimSelf > 0) {
    echo '<p class="hint">Claims evidence: verified ' . $fmClaimVerified . ', incomplete ' . $fmClaimIncomplete . ', self-reported ' . $fmClaimSelf . ' (read-only; does not block hardware gates).</p>';
}
$fmServiceReadyCount = 0;
$fmRepairScoredCount = 0;
foreach ($fmHardwareRows as $fmServiceRow) {
    if (($fmServiceRow['service_ready'] ?? false) === true) {
        $fmServiceReadyCount++;
    }
    if (isset($fmServiceRow['repair_score']) && is_numeric($fmServiceRow['repair_score'])) {
        $fmRepairScoredCount++;
    }
}
if ($fmHardwareRows !== []) {
    echo '<p class="hint">Service-ready payloads: ' . $fmServiceReadyCount . '/' . count($fmHardwareRows)
        . '; repair-score evidence: ' . $fmRepairScoredCount . '/' . count($fmHardwareRows) . ' (read-only).</p>';
}
$fmHardwareTable = [];
foreach ($fmHardwareRows as $fmHardwareRow) {
    $fmHardwareTable[] = [
        (string) (int) ($fmHardwareRow['program_id'] ?? 0),
        (($fmHardwareRow['ready'] ?? false) === true) ? 'yes' : 'no',
        (string) (int) ($fmHardwareRow['complete'] ?? 0) . '/' . (string) (int) ($fmHardwareRow['total'] ?? 6),
        (string) (int) ($fmHardwareRow['blockers'] ?? 0),
        (string) (int) ($fmHardwareRow['spare_parts_years'] ?? 0),
        (($fmHardwareRow['manual_available'] ?? false) === true) ? 'yes' : 'no',
        (($fmHardwareRow['key_modules_replaceable'] ?? false) === true) ? 'yes' : 'no',
        CuiHtml::e((string) ($fmHardwareRow['regulatory_status'] ?? '')),
        ($fmHardwareRow['battery_replaceable_by_user'] ?? null) === true ? 'yes' : ((($fmHardwareRow['battery_replaceable_by_user'] ?? null) === false) ? 'no' : 'unset'),
        CuiHtml::e((string) ($fmHardwareRow['battery_applies_date'] ?? '')),
        (string) (int) ($fmHardwareRow['claims_verified'] ?? 0) . '/' . (string) (int) ($fmHardwareRow['claims_incomplete'] ?? 0) . '/' . (string) (int) ($fmHardwareRow['claims_self_reported'] ?? 0),
        (($fmHardwareRow['service_ready'] ?? false) === true) ? 'yes' : 'no',
        (string) (int) ($fmHardwareRow['service_complete'] ?? 0) . '/' . (string) (int) ($fmHardwareRow['service_total'] ?? 4),
        (string) (int) ($fmHardwareRow['battery_replace_time_min'] ?? 0),
        ($fmHardwareRow['repair_score'] ?? null) !== null ? (string) $fmHardwareRow['repair_score'] : '—',
        CuiHtml::e((string) ($fmHardwareRow['repair_score_source'] ?? '')),
        (string) (int) ($fmHardwareRow['guarantee_years'] ?? 0),
        ($fmHardwareRow['spare_part_price_index'] ?? null) !== null ? (string) $fmHardwareRow['spare_part_price_index'] : '—',
        (($fmHardwareRow['ai_assisted'] ?? false) === true) ? 'yes' : 'no',
        CuiHtml::e((string) ($fmHardwareRow['ai_tool'] ?? '')),
        CuiHtml::e((string) ($fmHardwareRow['ai_reviewer'] ?? '')),
        CuiHtml::e((string) ($fmHardwareRow['ai_evidence'] ?? '')),
        (string) (int) ($fmHardwareRow['ai_iterations'] ?? 0),
    ];
}
echo CuiTable::render(
    ['Program', 'Ready', 'Passed', 'Blockers', 'Spare yrs', 'Manual', 'Key modules', 'Reg scope', 'Battery user', 'Applies', 'Claims v/i/s', 'Service kit', 'Service', 'Battery min', 'Repair score', 'Score source', 'Guarantee yrs', 'Spare price idx', 'AI assisted', 'AI tool', 'AI reviewer', 'AI evidence', 'AI iterations'],
    $fmHardwareTable,
    ['empty' => 'No hardware payload yet; save a hardware gate in the form above.', 'caption' => 'Laptop hardware gates']
);
if ($fmHardwareAuditRows !== []) {
    echo '<h3>Recent hardware saves</h3>';    $fmHardwareAuditTable = [];
    foreach ($fmHardwareAuditRows as $fmAuditRow) {
        $fmHardwareAuditTable[] = [
            (string) (int) ($fmAuditRow['program_id'] ?? 0),
            CuiHtml::e((string) ($fmAuditRow['actor'] ?? '')),
            CuiHtml::e((string) ($fmAuditRow['created_at'] ?? '')),
            (string) (int) ($fmAuditRow['gates_passed'] ?? 0) . '/6',
            (string) (int) ($fmAuditRow['blockers'] ?? 0),
        ];
    }
    echo CuiTable::render(['Program', 'Actor', 'When', 'Passed', 'Blockers'], $fmHardwareAuditTable);
}
$fmClaimRows = [];
foreach ($fmHardwareRows as $fmClaimProgram) {
    foreach ((array) ($fmClaimProgram['claims'] ?? []) as $fmClaimItem) {
        $fmClaimRows[] = [
            (string) (int) ($fmClaimProgram['program_id'] ?? 0),
            CuiHtml::e((string) ($fmClaimItem['claim'] ?? '')),
            CuiHtml::e((string) ($fmClaimItem['verifier'] ?? '')),
            CuiBadge::render((string) ($fmClaimItem['status'] ?? 'incomplete'), ($fmClaimItem['status'] ?? '') === 'verified' ? 'ok' : 'warn'),
            CuiHtml::e(implode(',', (array) ($fmClaimItem['issues'] ?? []))),
        ];
    }
}
if ($fmClaimRows !== []) {
    echo '<h3>Claim evidence</h3>';
    echo CuiTable::render(['Program', 'Claim', 'Verifier', 'Status', 'Issues'], $fmClaimRows);
}
echo '<p class="hint">All function evidence aggregates into final product concept readiness; missing functions, unvalidated critical features, or over-budget block. Forms and NPI gate wiring land next iteration.</p>';
echo '</section>';
unset(
    $fmFilterProgramId,
    $fmImpactKind,
    $fmImpactId,
    $fmImpactStatus,
    $fmImpactOption,
    $fmImpact,
    $fmLoaded,
    $fmDashboard,
    $fmMatrix,
    $fmRows,
    $fmSummary,
    $fmFinance,
    $fmConcept,
    $fmFinanceRows,
    $fmHardwareRows,
    $fmHardwareAuditRows,
    $fmDuplicateItems,
    $fmDuplicateFeatures,
    $fmOwnerSuggestions,
    $fmOwnerTable,
    $fmOwnerSuggestion,
    $fmFunctionFocus,
    $fmFunctionFocusTable,
    $fmFunctionFocusRow,
    $fmFeatureActions,
    $fmFeatureActionTable,
    $fmFeatureAction,
    $fmItems,
    $fmItemAuditRows,
    $fmFeatures,
    $fmFeatureAuditRows,
    $fmFeatureAuditTable,
    $fmFeatureAuditRow,
    $fmFeatureOption,
    $fmItemAuditTable,
    $fmItemAuditRow,
    $fmItemOption,
    $fmSource,
    $fmSourceLabels,
    $fmKpi,
    $fmMatrixRows,
    $fmGaps,
    $fmGap,
    $fmFinanceTable,
    $fmFinanceRow,
    $fmUnitMargin,
    $fmFinanceAlerts,
    $fmFinanceActions,
    $fmFinanceAction,
    $fmFinanceAlert,
    $fmSeverity,
    $fmFinanceTrends,
    $fmFinanceTrendTable,
    $fmFinanceTrend,
    $fmFinanceGaps,
    $fmFinanceGapTable,
    $fmFinanceGap,
    $fmFeatureSummary,
    $fmBlockers,
    $fmBlocker,
    $fmWarnings,
    $fmWarning
);

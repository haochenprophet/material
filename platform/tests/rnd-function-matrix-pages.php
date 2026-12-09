<?php
declare(strict_types=1);
/**
 * 职能矩阵页面数据/组件测试（无数据库演示模式）。
 */
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function fmp_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  PASS  {$label}\n";
    } else {
        $fail++;
        echo "  FAIL  {$label}" . ($detail !== '' ? ' — ' . $detail : '') . "\n";
    }
}
$data = RndFunctionMatrixPageData::data();
fmp_check('无库 source=demo_not_configured', $data['source'] === 'demo_not_configured');
fmp_check('persisted=false', $data['persisted'] === false);
fmp_check('dashboard 三键', isset($data['dashboard']['matrix'], $data['dashboard']['finance'], $data['dashboard']['concept']));
fmp_check('finance_rows 为空数组', $data['finance_rows'] === []);
fmp_check('hardware_rows 为空数组', $data['hardware_rows'] === []);
fmp_check('hardware_audit_rows 为空数组', $data['hardware_audit_rows'] === []);
fmp_check('duplicate_items/features 为空数组', $data['duplicate_items'] === [] && $data['duplicate_features'] === []);
fmp_check('items/item_audit_rows 为空数组', $data['items'] === [] && $data['item_audit_rows'] === []);
fmp_check('features/feature_audit_rows 为空数组', $data['features'] === [] && $data['feature_audit_rows'] === []);
fmp_check('finance_trends 为空数组', $data['finance_trends'] === []);
fmp_check('PageData 读取硬件 payload', str_contains((string) file_get_contents(dirname(__DIR__) . '/app/Data/RndFunctionMatrixPageData.php'), 'hardwareReadiness') && str_contains((string) file_get_contents(dirname(__DIR__) . '/app/Data/RndFunctionMatrixPageData.php'), "'hardware_rows'"));
fmp_check('空 dashboard 概念不 ready', $data['dashboard']['concept']['ready'] === false);
$kpis = RndFunctionMatrixPageData::kpis($data['dashboard'], $data['hardware_rows']);
fmp_check('KPI 7 项', count($kpis) === 7);
fmp_check('KPI 含职能/事项/预算/概念/硬件/财务', $kpis[0]['label'] === '研发职能' && $kpis[3]['label'] === '研发预算' && $kpis[4]['label'] === '概念就绪' && $kpis[5]['label'] === '硬件门禁' && $kpis[6]['label'] === 'Finance');
fmp_check('KPI 值为字符串', is_string($kpis[0]['value']) && is_string($kpis[4]['value']));
fmp_check('硬件 KPI 0/0 空态', $kpis[5]['value'] === '0/0');
$page = (string) file_get_contents(dirname(__DIR__) . '/views/pages/rnd-disciplines.php');
$panel = (string) file_get_contents(dirname(__DIR__) . '/views/components/rnd-function-matrix-panel.php');
fmp_check('页面挂载面板', str_contains($page, 'rnd-function-matrix-panel.php'));
fmp_check('面板含 3 区块', str_contains($panel, 'R&amp;D function work items') && str_contains($panel, '研发财务') && str_contains($panel, '最终产品概念就绪'));
fmp_check('面板全部转义输出', substr_count($panel, 'CuiHtml::e(') >= 10);
fmp_check('面板异常降级文案', str_contains($panel, '查询异常降级'));
fmp_check('面板含 KPI 渲染', str_contains($panel, 'RndFunctionMatrixPageData::kpis'));
fmp_check('写入表单 3 个 action', str_contains($panel, '/rnd/disciplines/item') && str_contains($panel, '/rnd/disciplines/feature') && str_contains($panel, '/rnd/disciplines/finance'));
fmp_check('表单含 CSRF 与 rnd.manage', str_contains($panel, '_csrf') && str_contains($panel, "Auth::can('rnd.manage')"));
$router = (string) file_get_contents(dirname(__DIR__) . '/app/Router.php');
fmp_check('Router 含 3 个写入分支', str_contains($router, "case '/rnd/disciplines/item'") && str_contains($router, "case '/rnd/disciplines/feature'") && str_contains($router, "case '/rnd/disciplines/finance'"));
fmp_check('Router 写入依赖程序存在校验', substr_count($router, 'findProgram($fmProgramId)') >= 3);
fmp_check('Router 写入后追加审计事件', substr_count($router, 'appendEvent(') >= 3 && str_contains($router, "'function_item'") && str_contains($router, "'concept_feature'") && str_contains($router, "'finance_snapshot'"));
fmp_check('NPI 批准接入产品概念门禁', str_contains($router, 'conceptGateBlockers()') && str_contains($router, '产品概念门禁未通过，禁止批准'));
fmp_check('Router 含硬件门禁保存分支', str_contains($router, "case '/rnd/disciplines/hardware'") && str_contains($router, 'hardwareGateBlockers'));
fmp_check('Router NPI 硬件门禁仅在有 payload 时强制', str_contains($router, '$hardwarePayload !== []') && str_contains($router, '笔电硬件门禁未通过，禁止批准'));
fmp_check('面板含硬件门禁表单', str_contains($panel, '/rnd/disciplines/hardware') && str_contains($panel, 'Save hardware gate'));
fmp_check('硬件服务四件套列', str_contains($panel, 'Service kit') && str_contains($panel, '$fmHardwareRow[\'service_complete\']'));
fmp_check('硬件服务四件套录入', str_contains($panel, 'name="service_parts"')
    && str_contains($panel, 'name="service_diagnostics"') && str_contains($panel, 'name="battery_replace_time_min"')
    && str_contains($router, "'service_kit' =>"));
fmp_check('维修评分证据展示/录入', str_contains($panel, 'Repair score') && str_contains($panel, 'name="repair_score"')
    && str_contains($panel, 'Repair score source') && str_contains($router, "'repair_evidence_meta' =>"));
fmp_check('硬件表用户输入已转义', str_contains($panel, "CuiHtml::e((string) (\$fmHardwareRow['repair_score_source']")
    && str_contains($panel, "CuiHtml::e((string) (\$fmAuditRow['actor']")
    && str_contains($panel, "CuiHtml::e((string) (\$fmHardwareRow['regulatory_status']"));
fmp_check('硬件保存合并不清空未知字段', str_contains($router, 'array_replace($existingHardware')
    && str_contains($router, "(array) (\$existingHardware['tradeoffs'] ?? [])"));
fmp_check('服务/评分汇总提示', str_contains($panel, 'Service-ready payloads:')
    && str_contains($panel, 'repair-score evidence:'));
fmp_check('AI 设计证据展示/录入', str_contains($panel, 'AI assisted') && str_contains($panel, 'name="ai_assisted"')
    && str_contains($panel, 'AI reviewer') && str_contains($router, "'ai_design' =>"));
fmp_check('关键表格有 caption', str_contains($panel, "'caption' => 'R&D function matrix'")
    && str_contains($panel, "'caption' => 'Laptop hardware gates'"));
fmp_check('硬件表单含持续负载/可维修证据', str_contains($panel, 'sustained_load_minutes') && str_contains($panel, 'repair_disassembly_steps') && str_contains($panel, 'repair_tools'));
fmp_check('硬件表单含服务寿命/法规口径', str_contains($panel, 'spare_parts_years') && str_contains($panel, 'manual_available') && str_contains($panel, 'regulatory_scope_status') && str_contains($router, "'regulatory_scope' =>"));
fmp_check('硬件表单含电池可更换结构化字段', str_contains($panel, 'battery_replaceable') && str_contains($panel, 'battery_applies_date') && str_contains($panel, 'battery_exception_note') && str_contains($router, "'battery_applies_date'"));
fmp_check('Router 硬件 payload 含 sustained_load/repair_evidence', str_contains($router, "'sustained_load' =>") && str_contains($router, "'repair_evidence' =>"));
fmp_check('硬件表单含模块化结构账', str_contains($panel, 'tradeoff_modular') && str_contains($panel, 'tradeoff_connector_cycles') && str_contains($router, 'connector_cycles'));
fmp_check('硬件保存写 hardware_saved 审计事件', str_contains($router, "'hardware_saved'") && str_contains($router, "'gates_passed' =>") && str_contains($router, "'has_sustained_load' =>") && str_contains($router, "'has_repair_evidence' =>"));
fmp_check('面板含硬件就绪表', str_contains($panel, 'Laptop hardware gates') && str_contains($panel, "'Program', 'Ready', 'Passed', 'Blockers'"));
fmp_check('硬件表含服务寿命列', str_contains($panel, "'Spare yrs', 'Manual', 'Key modules', 'Reg scope'"));
fmp_check('硬件表含电池列', str_contains($panel, "'Battery user', 'Applies'"));
fmp_check('面板含硬件审计表', str_contains($panel, 'Recent hardware saves') && str_contains($panel, "'Program', 'Actor', 'When', 'Passed', 'Blockers'"));
fmp_check('面板展示财务告警', str_contains($panel, 'Finance alerts:') && str_contains($panel, "data-severity"));
fmp_check('面板展示财务建议', str_contains($panel, 'Recommended finance actions (read-only)') && str_contains($panel, 'finance BP owns approval'));
$financeActions = RndFunctionMatrixPageData::financeActionItems([
    ['code' => 'margin_thin', 'severity' => 'warning'],
    ['code' => 'forecast_over_budget', 'severity' => 'error'],
    ['code' => 'unknown_code', 'severity' => 'warning'],
]);
fmp_check('财务建议 error 优先', ($financeActions[0]['code'] ?? '') === 'forecast_over_budget' && ($financeActions[0]['action'] ?? '') !== '');
fmp_check('财务建议未知码回退', in_array('unknown_code', array_column($financeActions, 'code'), true) && ($financeActions[2]['action'] ?? '') === 'Review with finance BP');
fmp_check('财务建议最多 5 条', count($financeActions) <= 5);
fmp_check('面板含财务趋势表', str_contains($panel, 'Finance snapshot trend') && str_contains($panel, "'Snapshots', 'Budget Δ', 'Spent Δ', 'Forecast Δ', 'Direction'"));
fmp_check('财务趋势表含诊断列', str_contains($panel, "'Direction', 'Diagnostics'"));
$financeGaps = RndFunctionMatrixPageData::financeGapDiagnosticsFromRows([1, 2, 3], [
    ['program_id' => 1, 'budget' => 100, 'spent' => 10, 'forecast' => 50, 'unit_cost' => 10, 'price' => 100],
    ['program_id' => 2, 'budget' => 0, 'spent' => 10, 'forecast' => 0, 'unit_cost' => 0, 'price' => 0],
]);
fmp_check('财务缺口：缺失快照/零预算', in_array('missing_snapshot', array_column($financeGaps, 'code'), true) && in_array('zero_budget_with_spend', array_column($financeGaps, 'code'), true));
fmp_check('面板含财务缺口表', str_contains($panel, 'Finance snapshot gaps (read-only)') && str_contains($panel, "['Program', 'Diagnostic']"));
$trendUp = RndFunctionMatrixPageData::financeTrendFromHistory([
    ['budget' => 120, 'spent' => 70, 'forecast' => 130],
    ['budget' => 100, 'spent' => 50, 'forecast' => 100],
]);
fmp_check('趋势 up/Δ 计算', $trendUp['points'] === 2 && $trendUp['forecast_delta'] === 30.0 && $trendUp['direction'] === 'up');
fmp_check('趋势 stable', RndFunctionMatrixPageData::financeTrendFromHistory([['forecast' => 5], ['forecast' => 5]])['direction'] === 'stable');
fmp_check('趋势空历史', RndFunctionMatrixPageData::financeTrendFromHistory([])['points'] === 0);
fmp_check('一致性：预算突变 WARN', RndFunctionMatrixPageData::financeConsistency([
    ['budget' => 200, 'spent' => 50, 'forecast' => 100],
    ['budget' => 100, 'spent' => 40, 'forecast' => 100],
])['warnings'] === ['budget_jump']);
fmp_check('一致性：预测骤降 WARN', in_array('forecast_drop', RndFunctionMatrixPageData::financeConsistency([
    ['budget' => 100, 'spent' => 50, 'forecast' => 50],
    ['budget' => 100, 'spent' => 40, 'forecast' => 100],
])['warnings'], true));
fmp_check('一致性：实耗回退 WARN', in_array('spent_regression', RndFunctionMatrixPageData::financeConsistency([
    ['budget' => 100, 'spent' => 30, 'forecast' => 80],
    ['budget' => 100, 'spent' => 40, 'forecast' => 80],
])['warnings'], true));
fmp_check('一致性：正常快照 ok', RndFunctionMatrixPageData::financeConsistency([
    ['budget' => 1200, 'spent' => 600, 'forecast' => 1100],
    ['budget' => 1000, 'spent' => 500, 'forecast' => 900],
])['ok'] === true);
$mixedEvents = [];
for ($i = 0; $i < 12; $i++) {
    $mixedEvents[] = ['action' => 'hardware_saved', 'payload' => ['gates_passed' => 5], 'created_at' => '2026-12-08'];
}
$mixedEvents[] = ['action' => 'item_status_changed', 'payload' => ['item_id' => 1, 'from' => 'planned', 'to' => 'done', 'impact_allowed' => true, 'impact_delta' => ['score' => 5, 'coverage' => 10]]];
$mixedEvents[] = ['action' => 'feature_status_changed', 'payload' => ['feature_id' => 2, 'from' => 'defined', 'to' => 'validated', 'impact_allowed' => true, 'impact_delta' => ['score' => 3, 'coverage' => 4]]];
$mixedAudit = RndFunctionMatrixPageData::auditRowsFromEvents($mixedEvents);
fmp_check('审计提取按类型各自限 10', count($mixedAudit['hardware']) === 10 && count($mixedAudit['items']) === 1 && count($mixedAudit['features']) === 1);
fmp_check('审计提取互不截断', $mixedAudit['items'][0]['to'] === 'done' && $mixedAudit['features'][0]['to'] === 'validated');
fmp_check('审计提取 impact 差值', $mixedAudit['items'][0]['score_delta'] === 5 && $mixedAudit['items'][0]['coverage_delta'] === 10 && $mixedAudit['features'][0]['score_delta'] === 3 && $mixedAudit['features'][0]['impact_allowed'] === true);
$pulse = (string) file_get_contents(dirname(__DIR__) . '/views/components/rnd-portfolio-pulse.php');
$rndPage = (string) file_get_contents(dirname(__DIR__) . '/views/pages/rnd.php');
fmp_check('驾驶舱四联卡标签', str_contains($pulse, 'Function coverage') && str_contains($pulse, 'Hardware gates') && str_contains($pulse, 'Concept ready') && str_contains($pulse, 'Finance'));
fmp_check('驾驶舱链接矩阵/周报', str_contains($pulse, "'/rnd/disciplines'") && str_contains($pulse, "'/rnd/disciplines/report'") && str_contains($pulse, "/rnd/disciplines/report.json"));
fmp_check('研发首页挂载四联卡', str_contains($rndPage, 'rnd-portfolio-pulse.php'));
$excellencePage = (string) file_get_contents(dirname(__DIR__) . '/views/pages/rnd-excellence.php');
fmp_check('卓越页直达矩阵/周报', str_contains($excellencePage, "'/rnd/disciplines'") && str_contains($excellencePage, "'/rnd/disciplines/report'"));
$entryAudit = is_file(dirname(__DIR__) . '/docs/RND-ENTRYPOINT-AUDIT-70.md') ? (string) file_get_contents(dirname(__DIR__) . '/docs/RND-ENTRYPOINT-AUDIT-70.md') : '';
fmp_check('入口审计存在且含修复/待办', $entryAudit !== '' && str_contains($entryAudit, '本轮修复') && str_contains($entryAudit, '待办'));
$review70 = is_file(dirname(__DIR__) . '/docs/RND-RELEASE-READINESS-REVIEW-70.md') ? (string) file_get_contents(dirname(__DIR__) . '/docs/RND-RELEASE-READINESS-REVIEW-70.md') : '';
fmp_check('70 轮发布复核含证据/缺口/结论', $review70 !== '' && str_contains($review70, '证据快照') && str_contains($review70, '可发布性检查 v2') && str_contains($review70, '暂不 bump') && str_contains($review70, 'GO-WITH-KNOWN-GAPS'));
$agentAudit = is_file(dirname(__DIR__) . '/docs/RND-AGENT-AUDIT-81.md') ? (string) file_get_contents(dirname(__DIR__) . '/docs/RND-AGENT-AUDIT-81.md') : '';
fmp_check('多智能体审计记录含 P0/修复/待办', $agentAudit !== '' && str_contains($agentAudit, 'team-db-auditor') && str_contains($agentAudit, 'P0') && str_contains($agentAudit, '本轮已修复') && str_contains($agentAudit, '待办'));
$uiProcess = is_file(dirname(__DIR__) . '/docs/RND-UI-PROCESS-OPTIMIZATION-82.md') ? (string) file_get_contents(dirname(__DIR__) . '/docs/RND-UI-PROCESS-OPTIMIZATION-82.md') : '';
fmp_check('UI/流程优化方案含审计/路线/验收', $uiProcess !== '' && str_contains($uiProcess, 'UI 审计摘要') && str_contains($uiProcess, '流程审计摘要') && str_contains($uiProcess, '连续优化路线') && str_contains($uiProcess, '验收'));
fmp_check('下一步行动无库为空', RndFunctionMatrixPageData::nextActions() === []);
$actionData = [
    'source' => 'database',
    'dashboard' => [
        'matrix' => ['summary' => ['coverage' => 40], 'gaps' => ['gap-a', 'gap-b']],
        'concept' => ['blockers' => ['b1']],
        'finance' => ['alerts' => [['code' => 'x', 'severity' => 'error']]],
    ],
    'hardware_rows' => [['ready' => false]],
    'duplicate_items' => [['x' => 1]],
    'duplicate_features' => [],
];
$actions = RndFunctionMatrixPageData::nextActionsFromData($actionData);
fmp_check('行动清单 P1 优先且≤5', count($actions) <= 5 && $actions[0]['priority'] === 'P1' && $actions[0]['code'] === 'function_gaps');
fmp_check('行动清单含硬件/财务/重复', in_array('hardware_gates', array_column($actions, 'code'), true) && in_array('finance_alerts', array_column($actions, 'code'), true) && in_array('duplicates', array_column($actions, 'code'), true));
fmp_check('下一步行动组件只读提示', str_contains($pulse, 'Next actions (read-only)') && str_contains($pulse, 'no automatic changes or deletions'));
fmp_check('面板含状态流转表单/审计', str_contains($panel, '/rnd/disciplines/item-status') && str_contains($panel, 'Recent item status changes'));
fmp_check('审计表含 impact 差值列', str_contains($panel, "'Score Δ', 'Coverage Δ'") && substr_count($panel, "'Score Δ', 'Coverage Δ'") >= 2);
fmp_check('Router 状态流转写 item_status_changed', str_contains($router, "case '/rnd/disciplines/item-status'") && str_contains($router, "'item_status_changed'"));
fmp_check('面板含特性状态流转/审计', str_contains($panel, '/rnd/disciplines/feature-status') && str_contains($panel, 'Recent feature status changes'));
fmp_check('Router 特性流转写 feature_status_changed', str_contains($router, "case '/rnd/disciplines/feature-status'") && str_contains($router, "'feature_status_changed'"));
fmp_check('状态审计含 impact_delta', substr_count($router, "'impact_delta' =>") >= 2 && substr_count($router, "'impact_allowed' =>") >= 2);
fmp_check('面板含重复提示表', str_contains($panel, 'Duplicate work items / features') && str_contains($panel, "'Kind', 'Program', 'Function', 'Title / Name', 'Count'"));
$ownerSuggestions = RndFunctionMatrixPageData::ownerSuggestionsFromItems([
    ['function' => 'thermal', 'title' => 't1', 'status' => 'done', 'deliverable' => RndFunctionMatrixEngine::FUNCTIONS['thermal']['deliverables'][0], 'owner' => '张工'],
    ['function' => 'thermal', 'title' => 't2', 'status' => 'blocked', 'critical' => true, 'deliverable' => '', 'owner' => '张工'],
]);
$thermalSuggestion = null;
foreach ($ownerSuggestions as $ownerSuggestion) {
    if (($ownerSuggestion['function'] ?? '') === 'thermal') {
        $thermalSuggestion = $ownerSuggestion;
        break;
    }
}
fmp_check('owner 建议基于现有 owner', $thermalSuggestion !== null && ($thermalSuggestion['suggested_owner'] ?? '') === '张工');
fmp_check('owner 建议含缺口/阻断计数', $thermalSuggestion !== null && ($thermalSuggestion['missing_deliverables'] ?? 0) === 2 && ($thermalSuggestion['blocked_critical'] ?? 0) === 1);
fmp_check('owner 建议空数据为全职能缺口', count(RndFunctionMatrixPageData::ownerSuggestionsFromItems([])) === 12);
fmp_check('面板含 owner 建议表', str_contains($panel, 'Owner suggestions (read-only)') && str_contains($panel, "'Function', 'Suggested owner', 'Missing deliverables', 'Blocked critical'"));
$functionFocus = RndFunctionMatrixPageData::functionFocusFromItems([
    ['function' => 'thermal', 'status' => 'done', 'deliverable' => RndFunctionMatrixEngine::FUNCTIONS['thermal']['deliverables'][0], 'owner' => '张工'],
    ['function' => 'thermal', 'status' => 'blocked', 'critical' => true, 'deliverable' => '', 'owner' => '张工'],
]);
$thermalFocus = null;
foreach ($functionFocus as $focusRow) {
    if (($focusRow['function'] ?? '') === 'thermal') {
        $thermalFocus = $focusRow;
        break;
    }
}
fmp_check('职能关注 Top5 含 thermal', $thermalFocus !== null && ($thermalFocus['blocked_critical'] ?? 0) === 1);
fmp_check('职能关注 owner gap 计分', $thermalFocus !== null && (int) ($thermalFocus['owner_gap'] ?? 1) === 0);
fmp_check('面板含职能关注表', str_contains($panel, 'Function focus (read-only)') && str_contains($panel, "'Function', 'Missing deliverables', 'Blocked critical', 'Owner gap', 'Score'"));
$featureActions = RndFunctionMatrixPageData::featureActionsFromFeatures([
    ['name' => '关键续航', 'function' => 'battery', 'status' => 'defined', 'critical' => true, 'evidence' => ''],
    ['name' => '静音', 'function' => 'thermal', 'status' => 'validated', 'critical' => false, 'evidence' => ''],
    ['name' => '重量', 'function' => 'mechanical', 'status' => 'validated', 'critical' => true, 'evidence' => 'scale'],
]);
fmp_check('概念证据动作：关键缺证据 error', ($featureActions[0]['severity'] ?? '') === 'error' && ($featureActions[0]['action'] ?? '') === 'provide_evidence_or_drop');
fmp_check('概念证据动作：validated 缺证据提示补证', in_array('add_evidence_to_validate', array_column($featureActions, 'action'), true));
fmp_check('概念证据动作：完整 validated 不入列', !in_array('重量', array_column($featureActions, 'name'), true));
fmp_check('面板含概念证据动作表', str_contains($panel, 'Concept evidence actions (read-only)') && str_contains($panel, "'Severity', 'Feature', 'Function', 'Status', 'Critical', 'Suggested action'"));
fmp_check('面板含程序过滤表单', str_contains($panel, 'Program filter') && str_contains($panel, "name=\"program_id\"") && str_contains($panel, 'Apply filter'));
fmp_check('面板含变更影响预览', str_contains($panel, 'Impact preview (read-only)') && str_contains($panel, 'Preview impact') && str_contains($panel, 'no status is written'));
fmp_check('无库影响预览返回错误', isset(RndFunctionMatrixPageData::changeImpact(null, 'item', 1, 'done')['error']));
fmp_check('PageData 读取 hardware_saved 事件', str_contains((string) file_get_contents(dirname(__DIR__) . '/app/Data/RndFunctionMatrixPageData.php'), "'hardware_saved'"));
$weekly = RndFunctionMatrixPageData::weeklyReport();
fmp_check('周报含矩阵/概念/财务/硬件指标', isset($weekly['functions'], $weekly['concept_score'], $weekly['finance_status'], $weekly['hardware_ready']));
fmp_check('周报无库演示 source', $weekly['source'] === 'demo_not_configured');
$weeklyMd = RndFunctionMatrixPageData::weeklyMarkdown();
fmp_check('周报 Markdown 结构', str_starts_with($weeklyMd, '# R&D Weekly Report') && str_contains($weeklyMd, '## Function matrix') && str_contains($weeklyMd, '## Laptop hardware gates'));
fmp_check('Router 含周报导出路由', str_contains($router, "if (\$path === '/rnd/disciplines/report'")
    && str_contains($router, "weeklyMarkdown(['finance'") && str_contains($router, "Auth::role() !== 'admin'"));
fmp_check('Router 含周报 JSON 路由', str_contains($router, "if (\$path === '/rnd/disciplines/report.json'")
    && str_contains($router, "'data' => RndFunctionMatrixPageData::weeklyReport(['finance'"));
fmp_check('面板含周报下载链接', str_contains($panel, '/rnd/disciplines/report') && str_contains($panel, '/rnd/disciplines/report.json'));
$rndDetailSrc = (string) file_get_contents(dirname(__DIR__) . '/views/pages/rnd-program-detail.php');
fmp_check('只读角色隐藏 R&D 决策表单', str_contains($rndDetailSrc, "\$rndCanManage = Auth::can('rnd.manage')")
    && str_contains($rndDetailSrc, 'if ($rndCanManage) {')
    && str_contains($rndDetailSrc, 'Read-only role: decision form is hidden.'));

echo PHP_EOL . 'rnd-function-matrix-pages 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

<?php
declare(strict_types=1);
/**
 * RndFunctionMatrixPageData 纯函数独立单测（不连库）。
 */
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function pdu_check(string $label, bool $ok, string $detail = ''): void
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
$items = [
    ['function' => 'thermal', 'status' => 'done', 'deliverable' => RndFunctionMatrixEngine::FUNCTIONS['thermal']['deliverables'][0], 'owner' => '张工', 'critical' => false],
    ['function' => 'thermal', 'status' => 'blocked', 'deliverable' => '', 'owner' => '张工', 'critical' => true],
];
$owners = RndFunctionMatrixPageData::ownerSuggestionsFromItems($items);
$thermalOwner = null;
foreach ($owners as $row) {
    if ($row['function'] === 'thermal') {
        $thermalOwner = $row;
    }
}
pdu_check('owner 建议复用现有 owner', $thermalOwner !== null && $thermalOwner['suggested_owner'] === '张工' && $thermalOwner['blocked_critical'] === 1);

$features = [
    ['name' => '关键续航', 'function' => 'battery', 'status' => 'defined', 'critical' => true, 'evidence' => ''],
    ['name' => '静音', 'function' => 'thermal', 'status' => 'validated', 'critical' => false, 'evidence' => ''],
    ['name' => '重量', 'function' => 'mechanical', 'status' => 'validated', 'critical' => true, 'evidence' => 'scale'],
];
$featureActions = RndFunctionMatrixPageData::featureActionsFromFeatures($features);
pdu_check('特性动作：关键缺证据 error', $featureActions[0]['severity'] === 'error' && $featureActions[0]['action'] === 'provide_evidence_or_drop');
pdu_check('特性动作：validated 缺证据补证', in_array('add_evidence_to_validate', array_column($featureActions, 'action'), true));
pdu_check('特性动作：完整 validated 排除', !in_array('重量', array_column($featureActions, 'name'), true));

$gaps = RndFunctionMatrixPageData::financeGapDiagnosticsFromRows([1, 2, 3], [
    ['program_id' => 1, 'budget' => 100, 'spent' => 10, 'forecast' => 50, 'unit_cost' => 10, 'price' => 100],
    ['program_id' => 2, 'budget' => 0, 'spent' => 10, 'forecast' => 0, 'unit_cost' => 0, 'price' => 0],
]);
$gapCodes = array_column($gaps, 'code');
pdu_check('缺口：缺失快照', in_array('missing_snapshot', $gapCodes, true));
pdu_check('缺口：零预算有实耗', in_array('zero_budget_with_spend', $gapCodes, true));
pdu_check('缺口：有成本无售价', !in_array('missing_price', $gapCodes, true));
$gapPositive = RndFunctionMatrixPageData::financeGapDiagnosticsFromRows([4, 5], [
    ['program_id' => 4, 'budget' => 100, 'spent' => 10, 'forecast' => 0, 'unit_cost' => 5, 'price' => 0],
    ['program_id' => 5, 'budget' => 100, 'spent' => 10, 'forecast' => 50, 'unit_cost' => 5, 'price' => 100],
]);
$positiveCodes = array_column($gapPositive, 'code');
pdu_check('缺口：missing_price 正向', in_array('missing_price', $positiveCodes, true));
pdu_check('缺口：forecast_zero 正向', in_array('forecast_zero', $positiveCodes, true));

$focus = RndFunctionMatrixPageData::functionFocusFromItems($items);
pdu_check('职能关注：thermal 入 Top5', in_array('thermal', array_column($focus, 'function'), true));

$consistency = RndFunctionMatrixPageData::financeConsistency([
    ['budget' => 200, 'spent' => 50, 'forecast' => 100],
    ['budget' => 100, 'spent' => 40, 'forecast' => 100],
]);
pdu_check('一致性：预算突变', $consistency['warnings'] === ['budget_jump']);
$trend = RndFunctionMatrixPageData::financeTrendFromHistory([
    ['budget' => 120, 'spent' => 70, 'forecast' => 130],
    ['budget' => 100, 'spent' => 50, 'forecast' => 100],
]);
pdu_check('趋势：up/Δ', $trend['direction'] === 'up' && $trend['forecast_delta'] === 30.0);

$actions = RndFunctionMatrixPageData::financeActionItems([
    ['code' => 'margin_thin', 'severity' => 'warning'],
    ['code' => 'forecast_over_budget', 'severity' => 'error'],
]);
pdu_check('财务建议：error 优先', $actions[0]['code'] === 'forecast_over_budget');

$auditEvents = [
    ['action' => 'hardware_saved', 'payload' => ['gates_passed' => 5]],
    ['action' => 'item_status_changed', 'payload' => ['item_id' => 1, 'from' => 'planned', 'to' => 'done', 'impact_delta' => ['score' => 2, 'coverage' => 3]]],
];
$audit = RndFunctionMatrixPageData::auditRowsFromEvents($auditEvents);
pdu_check('审计提取：硬件/事项各自保留', count($audit['hardware']) === 1 && count($audit['items']) === 1 && $audit['items'][0]['score_delta'] === 2);

$next = RndFunctionMatrixPageData::nextActionsFromData([
    'source' => 'database',
    'dashboard' => [
        'matrix' => ['summary' => ['coverage' => 40], 'gaps' => ['a', 'b']],
        'concept' => ['blockers' => ['x']],
        'finance' => ['alerts' => [['code' => 'f', 'severity' => 'error']]],
    ],
    'hardware_rows' => [['ready' => false]],
    'duplicate_items' => [['x' => 1]],
    'duplicate_features' => [],
]);
pdu_check('下一步行动：P1 优先/≤5', count($next) <= 5 && $next[0]['priority'] === 'P1');

echo PHP_EOL . 'rnd-pagedata-unit 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

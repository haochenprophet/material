<?php
declare(strict_types=1);
/**
 * 研发职能矩阵 × 财务 × 产品概念聚合测试（1000 轮目标第 2 轮）。
 */
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function fm_throws(callable $fn): bool
{
    try {
        $fn();
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
}
function fm_check(string $label, bool $ok, string $detail = ''): void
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
/** 为一个职能构造 3 条完成事项，覆盖其全部交付物。 */
function fm_items_for(string $function): array
{
    $out = [];
    foreach (RndFunctionMatrixEngine::FUNCTIONS[$function]['deliverables'] as $deliverable) {
        $out[] = ['function' => $function, 'title' => $deliverable . '工作', 'status' => 'done', 'critical' => true, 'deliverable' => $deliverable, 'evidence' => 'e'];
    }
    return $out;
}
$items = [];
foreach (array_keys(RndFunctionMatrixEngine::FUNCTIONS) as $function) {
    $items = array_merge($items, fm_items_for($function));
}
$features = [
    ['name' => '18h 续航', 'function' => 'battery', 'status' => 'validated', 'critical' => true, 'evidence' => 'lab'],
    ['name' => '1.2kg 重量', 'function' => 'mechanical', 'status' => 'validated', 'critical' => true, 'evidence' => 'scale'],
    ['name' => '无风扇静音', 'function' => 'thermal', 'status' => 'validated', 'critical' => true, 'evidence' => 'test'],
];
$finance = ['budget' => 1000, 'committed' => 800, 'spent' => 500, 'forecast' => 900, 'unit_cost' => 600, 'price' => 1000, 'volume' => 1000];
$engine = new RndFunctionMatrixEngine(['items' => $items, 'features' => $features, 'finance' => $finance]);

$dash = $engine->dashboard();
fm_check('完整输入概念 ready=true', $dash['concept']['ready'] === true && $dash['concept']['blockers'] === []);
fm_check('完整输入 excellent/100', $dash['concept']['score'] === 100 && $dash['concept']['label'] === 'excellent');
fm_check('12 职能全部覆盖', count($dash['matrix']['rows']) === 12 && $dash['matrix']['summary']['items'] === 36);
fm_check('职能覆盖率 100', $dash['matrix']['summary']['coverage'] === 100);
fm_check('3 个概念特性全验证', $dash['concept']['feature_summary']['validated'] === 3 && $dash['concept']['feature_summary']['coverage'] === 100);
fm_check('全部职能聚合 true', $dash['concept']['all_functions_aggregated'] === true);
fm_check('财务 healthy/毛利率', $dash['finance']['status'] === 'healthy' && $dash['finance']['margin_pct'] === 40.0);
fm_check('财务 burn 50%', abs($dash['finance']['burn_rate'] - 0.5) < 1e-9);
fm_check('财务预测未超预算', $dash['finance']['over_budget'] === false && $dash['finance']['variance'] === 100.0);

$empty = (new RndFunctionMatrixEngine([]))->dashboard();
fm_check('空输入不 ready', $empty['concept']['ready'] === false);
fm_check('空输入缺口 9 个概念职能', count($empty['concept']['missing_concept_functions']) === 9);
fm_check('空输入矩阵 12 行且 items=0', count($empty['matrix']['rows']) === 12 && $empty['matrix']['summary']['items'] === 0);
fm_check('空输入分数 risk', $empty['concept']['label'] === 'risk' && $empty['concept']['score'] < 60);

$over = $engine->financeSummary(['budget' => 100, 'forecast' => 150, 'spent' => 30]);
fm_check('超预算 risk + blocker', $over['status'] === 'risk' && $over['over_budget'] === true && count($over['blockers']) === 1);
$watch = $engine->financeSummary(['budget' => 100, 'spent' => 85, 'forecast' => 90]);
fm_check('burn>80% watch + warning', $watch['status'] === 'watch' && count($watch['warnings']) >= 1);
$neg = $engine->financeSummary(['unit_cost' => 1200, 'price' => 1000]);
fm_check('单台毛利为负 warning', $neg['unit_margin'] === -200.0 && in_array('单台毛利为负', $neg['warnings'], true));
fm_check('健康财务 alerts 为空', $dash['finance']['alerts'] === []);
fm_check('超预算 alerts=error', in_array(['code' => 'forecast_over_budget', 'severity' => 'error'], array_map(static fn (array $a): array => ['code' => $a['code'], 'severity' => $a['severity']], $over['alerts']), true));
$spentOver = $engine->financeSummary(['budget' => 100, 'spent' => 120, 'forecast' => 120]);
fm_check('实耗超预算 risk/blocker', $spentOver['status'] === 'risk' && in_array('actual_over_budget', array_column($spentOver['alerts'], 'code'), true));
$thin = $engine->financeSummary(['price' => 1000, 'unit_cost' => 980]);
fm_check('毛利<5% warning', in_array('margin_thin', array_column($thin['alerts'], 'code'), true));
$noBudget = $engine->financeSummary(['spent' => 10]);
fm_check('缺预算有实耗 watch', $noBudget['status'] === 'watch' && in_array('missing_budget', array_column($noBudget['alerts'], 'code'), true));

$gapFeature = $features;
$gapFeature[0]['status'] = 'defined';
$gapFeature[0]['evidence'] = '';
$gap = (new RndFunctionMatrixEngine(['items' => $items, 'features' => $gapFeature, 'finance' => $finance]))->conceptReadiness($gapFeature, $items, $finance);
fm_check('关键特性未验证 blocker', $gap['ready'] === false && $gap['feature_summary']['critical_gaps'] === 1);
$blockedFeature = $features;
$blockedFeature[0]['status'] = 'blocked';
$blockedFeature[0]['evidence'] = 'x';
$b = (new RndFunctionMatrixEngine())->conceptReadiness($blockedFeature, $items, $finance);
fm_check('特性 blocked 产生 warning', $b['feature_summary']['blocked'] === 1 && count($b['warnings']) >= 1);
$missingBattery = array_values(array_filter($items, static fn (array $i): bool => $i['function'] !== 'battery'));
$m = (new RndFunctionMatrixEngine())->conceptReadiness($features, $missingBattery, $finance);
fm_check('缺电池职能 blocker', $m['ready'] === false && in_array('电池续航', $m['missing_concept_functions'], true));
$itemGap = $items;
$itemGap[] = ['function' => 'unknown', 'title' => 'x', 'status' => 'done'];
$fm = (new RndFunctionMatrixEngine())->functionMatrix($itemGap);
fm_check('未知职能被忽略', $fm['summary']['items'] === 36);
$status = (new RndFunctionMatrixEngine())->functionMatrix([['function' => 'thermal', 'title' => 'x', 'status' => 'bad']]);
fm_check('非法状态归一 planned', $status['rows'][3]['total'] === 1 && $status['rows'][3]['done'] === 0);
$crit = (new RndFunctionMatrixEngine())->functionMatrix([
    ['function' => 'thermal', 'title' => '热', 'status' => 'blocked', 'critical' => true, 'deliverable' => '热仿真'],
]);
fm_check('关键阻断计数', $crit['rows'][3]['blocked'] === 1 && $crit['rows'][3]['critical_open'] === 1 && $crit['gaps'] !== []);
$cancel = (new RndFunctionMatrixEngine())->functionMatrix([
    ['function' => 'thermal', 'title' => '热', 'status' => 'cancelled', 'critical' => true, 'deliverable' => '热仿真'],
]);
fm_check('cancelled 不计关键未完成', $cancel['rows'][3]['critical_open'] === 0);
fm_check('财务缺省不崩', (new RndFunctionMatrixEngine())->financeSummary([])['status'] === 'healthy');
fm_check('仪表盘结构完整', isset($dash['matrix'], $dash['finance'], $dash['concept']));
fm_check('结果确定', $engine->dashboard() === $engine->dashboard());
fm_check('conceptGateBlockers 与 dashboard 一致', $engine->conceptGateBlockers() === $dash['concept']['blockers']);
fm_check('空输入 conceptGateBlockers 非空', (new RndFunctionMatrixEngine([]))->conceptGateBlockers() !== []);

$deliverable = (string) RndFunctionMatrixEngine::FUNCTIONS['thermal']['deliverables'][0];
$impactEngine = new RndFunctionMatrixEngine([
    'items' => [['id' => 11, 'function' => 'thermal', 'title' => 'x', 'status' => 'planned', 'critical' => true, 'deliverable' => $deliverable, 'evidence' => '']],
    'features' => [['id' => 21, 'name' => '续航', 'function' => 'battery', 'status' => 'defined', 'critical' => true, 'evidence' => 'lab']],
    'finance' => [],
]);
$itemImpact = $impactEngine->impactOfChange('item', 11, 'done');
fm_check('影响分析：事项 planned→done 允许', $itemImpact['allowed'] === true && $itemImpact['from'] === 'planned' && $itemImpact['delta']['coverage'] > 0);
$invalidImpact = $impactEngine->impactOfChange('item', 11, 'bad');
fm_check('影响分析：非法目标状态 allowed=false', $invalidImpact['allowed'] === false);
$featureImpact = $impactEngine->impactOfChange('feature', 21, 'validated');
fm_check('影响分析：特性 validated 提升', $featureImpact['allowed'] === true && $featureImpact['delta']['validated'] === 1);
fm_check('影响分析：未知 id 抛错', fm_throws(static fn () => $impactEngine->impactOfChange('item', 999, 'done')));
fm_check('影响分析：非法 kind 抛错', fm_throws(static fn () => $impactEngine->impactOfChange('bogus', 11, 'done')));

echo PHP_EOL . 'rnd-function-matrix 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

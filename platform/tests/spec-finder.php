<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * 找料策略与模拟器测试：确认语料确定性、策略不劣于基线、导航成本可解释。
 */
$pass = 0;
$fail = 0;
function sfr_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

echo '找料策略 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$rowsA = SpecFinderSimulator::rows('resistor');
$rowsB = SpecFinderSimulator::rows('resistor');
sfr_check('合成语料确定性', $rowsA === $rowsB);
sfr_check('语料规模合理', count($rowsA) === 60, (string) count($rowsA));

$targets = SpecFinderSimulator::targets();
sfr_check('意图覆盖 24 类', count(array_unique(array_column($targets, 'cat'))) === 24);
sfr_check('意图覆盖三种角色', count(array_unique(array_column($targets, 'persona'))) === 3);

$byCat = [];
foreach ($targets as $t) { $byCat[$t['cat']][] = $t; }
$eval = [];
foreach ($byCat as $group) { $eval = array_merge($eval, array_slice($group, 0, 20)); }

$baseline = SpecFinderSimulator::baselinePolicy();
$policy = [
    'query' => MaterialFacetPolicy::queryEnabled(),
    'chips' => MaterialFacetPolicy::chips(),
    'visible' => MaterialFacetPolicy::visible(),
    'order' => 'gain',
    'rank' => MaterialFacetPolicy::rank(),
];
$base = SpecFinderSimulator::evaluate($baseline, $eval);
$best = SpecFinderSimulator::evaluate($policy, $eval);

sfr_check('策略奖励不低于基线', $best['reward'] >= $base['reward'] - 0.01, $base['reward'] . ' → ' . $best['reward']);
sfr_check('策略动作数更少', $best['steps'] <= $base['steps'], $base['steps'] . ' → ' . $best['steps']);
sfr_check('策略首屏命中更高', $best['top1'] >= $base['top1'], $base['top1'] . ' → ' . $best['top1']);
sfr_check('策略成功率不下降', $best['success'] >= $base['success'] - 0.01);

// 单条引擎：可解析的规格直达应 1 步命中
$sample = null;
foreach ($targets as $t) {
    if ($t['persona'] === 'engineer' && $t['cat'] === 'resistor') { $sample = $t; break; }
}
if ($sample !== null) {
    $hit = SpecFinderSimulator::navigate($sample, ['query' => true, 'chips' => 0, 'visible' => 6, 'order' => 'gain', 'rank' => 'persona']);
    sfr_check('规格直达 1 步命中（可解析时）', $hit['ok'] && $hit['cost'] <= 1.001, 'cost=' . $hit['cost'] . ' path=' . implode('>', $hit['path']));
} else {
    sfr_check('存在 resistor 工程师意图', false);
}

// 无 query 时工程师至少需要 1 步以上分面动作
$noQuery = SpecFinderSimulator::evaluate(['query' => false, 'chips' => 0, 'visible' => 6, 'order' => 'gain', 'rank' => 'persona'], $eval);
sfr_check('关掉规格直达成本上升', $noQuery['steps'] >= $best['steps'], $noQuery['steps'] . ' vs ' . $best['steps']);

echo PHP_EOL . '结果：' . $pass . ' 通过 / ' . $fail . ' 失败' . PHP_EOL;
exit($fail === 0 ? 0 : 1);

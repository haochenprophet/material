<?php
declare(strict_types=1);

/**
 * 找料策略搜索（模拟强化）：对 SpecFinderSimulator 跑 1000+ 轮策略评估，
 * 用随机搜索 + 坐标下降 + ε-greedy 收敛出最优 UI 策略，并写入 config/facet-policy.php。
 *
 * 用法：
 *   php platform/bin/spec-finder-train.php --rounds=1200 --seed=42
 *
 * 输出：
 *   config/facet-policy.php                运行时策略（facet 顺序 / chips / 排序）
 *   storage/reports/spec-finder-training.json   汇总指标与最佳策略
 *   storage/reports/spec-finder-training.jsonl  每轮日志（reward 曲线原始数据）
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$rounds = 1200;
$seed = 42;
$subset = 48;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--rounds=(\d+)$/', $arg, $m) === 1) { $rounds = max(10, (int) $m[1]); }
    if (preg_match('/^--seed=(\d+)$/', $arg, $m) === 1) { $seed = (int) $m[1]; }
    if (preg_match('/^--subset=(\d+)$/', $arg, $m) === 1) { $subset = max(6, (int) $m[1]); }
}
mt_srand($seed);

$targets = SpecFinderSimulator::targets();
if ($targets === []) {
    fwrite(STDERR, "没有可评估的目标（fixture 缺失）\n");
    exit(2);
}
$byCat = [];
foreach ($targets as $idx => $t) {
    $byCat[(string) $t['cat']][] = $t;
}
/* 评估集/留出集：每品类各取 20 个目标（分层抽样），避免在同一批目标上自证，也控制计算量 */
$evalSet = [];
$holdout = [];
foreach ($byCat as $catTargets) {
    $evalSet = array_merge($evalSet, array_slice($catTargets, 0, 20));
    $holdout = array_merge($holdout, array_slice($catTargets, 20, 20));
}

$space = [
    'query' => [false, true],
    'chips' => [0, 2, 3],
    'visible' => [4, 6, 8],
    'order' => ['schema', 'gain'],
    'rank' => ['price', 'lead', 'persona'],
];

$sample = static function (int $k) use ($byCat): array {
    $out = [];
    $cats = array_keys($byCat);
    while (count($out) < $k && $cats !== []) {
        $cat = $cats[mt_rand(0, count($cats) - 1)];
        $pool = $byCat[$cat];
        $out[] = $pool[mt_rand(0, count($pool) - 1)];
        if (count($out) >= $k) {
            break;
        }
    }
    return $out;
};

$randomPolicy = static function () use ($space): array {
    $p = [];
    foreach ($space as $k => $vals) {
        $p[$k] = $vals[mt_rand(0, count($vals) - 1)];
    }
    return $p;
};

$knobs = array_keys($space);
$mutate = static function (array $policy) use ($space, $knobs): array {
    $k = $knobs[mt_rand(0, count($knobs) - 1)];
    $vals = $space[$k];
    $cur = $policy[$k] ?? $vals[0];
    $idx = array_search($cur, $vals, true);
    $next = $vals[(($idx === false ? 0 : $idx) + 1) % count($vals)];
    $policy[$k] = $next;
    return $policy;
};

$reportDir = PLATFORM_PATH . '/storage/reports';
if (!is_dir($reportDir) && !mkdir($reportDir, 0777, true) && !is_dir($reportDir)) {
    fwrite(STDERR, "无法创建 storage/reports\n");
    exit(2);
}
$logPath = $reportDir . '/spec-finder-training.jsonl';
$log = fopen($logPath, 'wb');
if ($log === false) { fwrite(STDERR, "无法写日志\n"); exit(2); }

$baseline = SpecFinderSimulator::baselinePolicy();
$baselineFull = SpecFinderSimulator::evaluate($baseline, $evalSet);
$baselineHoldout = SpecFinderSimulator::evaluate($baseline, $holdout);

$best = $baseline;
$bestFull = $baselineFull;
$bestSampleReward = -INF;
$history = [];
$phaseA = (int) ($rounds * 0.45);
$phaseB = (int) ($rounds * 0.80);

$evaluateFull = static function (array $p) use ($evalSet): array {
    return SpecFinderSimulator::evaluate($p, $evalSet);
};

for ($round = 1; $round <= $rounds; $round++) {
    if ($round <= $phaseA) {
        $policy = $randomPolicy();
        $phase = 'explore';
    } elseif ($round <= $phaseB) {
        $policy = $best !== null ? $mutate($best, $knobs) : $randomPolicy();
        $phase = 'coordinate';
    } else {
        if ($best !== null && mt_rand(1, 100) <= 75) {
            $policy = $mutate($best, $knobs);
            $phase = 'exploit';
        } else {
            $policy = $randomPolicy();
            $phase = 'explore';
        }
    }
    $batch = $sample($subset);
    $res = SpecFinderSimulator::evaluate($policy, $batch);
    // 只有“样本评估明显更好”才做全量评估，控制 1000+ 轮的总耗时
    if ($best === null || $res['reward'] > $bestSampleReward + 0.004) {
        $full = $evaluateFull($policy);
        if ($bestFull === null || $full['reward'] > $bestFull['reward']) {
            $best = $policy;
            $bestFull = $full;
            $bestSampleReward = $res['reward'];
        }
    }
    $history[] = [
        'round' => $round,
        'phase' => $phase,
        'reward' => $res['reward'],
        'success' => $res['success'],
        'steps' => $res['steps'],
        'top1' => $res['top1'],
        'policy' => $policy,
    ];
    fwrite($log, json_encode($history[count($history) - 1], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    if ($round % 100 === 0) {
        echo 'round ' . $round . '/' . $rounds . '  best_full=' . ($bestFull['reward'] ?? 0) . '  phase=' . $phase . PHP_EOL;
    }
}
fclose($log);

if ($best === null || $bestFull === null) {
    fwrite(STDERR, "没有收敛结果\n");
    exit(1);
}

/* 逐品类学习 facet 顺序：按该组在语料中的取值熵（信息增益代理）从高到低 */
$specOrder = [];
foreach (array_keys(MaterialCategory::all()) as $cat) {
    $defs = MaterialFacetSchema::for((string) $cat);
    $keys = array_map(static fn (array $d): string => (string) $d['key'], $defs);
    $counts = [];
    foreach (SpecFinderSimulator::rows((string) $cat) as $simRow) {
        foreach ($defs as $d) {
            if (($d['mode'] ?? '') !== 'bucket') {
                continue;
            }
            $v = $simRow['spec'][(string) $d['metric']] ?? null;
            if (!is_numeric($v)) {
                continue;
            }
            foreach ((array) $d['buckets'] as $b) {
                $min = $b['min'] ?? null;
                $max = $b['max'] ?? null;
                if (($min === null || $v >= (float) $min) && ($max === null || $v < (float) $max)) {
                    $counts[(string) $d['key']][(string) $b['id']] = ($counts[(string) $d['key']][(string) $b['id']] ?? 0) + 1;
                    break;
                }
            }
        }
    }
    $ent = [];
    foreach ($keys as $k) {
        $c = $counts[$k] ?? [];
        $total = array_sum($c);
        $h = 0.0;
        if ($total > 0) {
            foreach ($c as $n) { $p = $n / $total; $h -= $p * log($p, 2); }
        }
        $ent[$k] = $h;
    }
    usort($keys, static fn (string $a, string $b): int => ($ent[$b] ?? 0) <=> ($ent[$a] ?? 0));
    $specOrder[(string) $cat] = $keys;
}

$policy = [
    'meta' => [
        'generated_at' => date('c'),
        'rounds' => $rounds,
        'seed' => $seed,
        'baseline' => $baselineFull,
        'best' => $bestFull,
        'improvement' => round(($bestFull['reward'] - $baselineFull['reward']) / max(1e-9, abs($baselineFull['reward'])) * 100, 1),
        'knobs' => $best,
    ],
    'query' => (bool) $best['query'],
    'chips' => (int) $best['chips'],
    'visible' => (int) $best['visible'],
    'rank' => (string) $best['rank'],
    'spec_order' => $specOrder,
];

$configPath = PLATFORM_PATH . '/config/facet-policy.php';
$php = "<?php\ndeclare(strict_types=1);\n\n"
    . "/**\n * 自动生成的找料策略（bin/spec-finder-train.php）。\n"
    . " * 只放“学出来的参数”，运行时不依赖训练脚本。\n */\n"
    . 'return ' . var_export($policy, true) . ";\n";
if (file_put_contents($configPath, $php) === false) {
    fwrite(STDERR, "无法写 config/facet-policy.php\n");
    exit(1);
}

$bestHoldout = SpecFinderSimulator::evaluate($best, $holdout);

$summary = [
    'generated_at' => $policy['meta']['generated_at'],
    'rounds' => $rounds,
    'seed' => $seed,
    'targets' => count($targets),
    'eval_set' => count($evalSet),
    'holdout' => count($holdout),
    'baseline' => $baselineFull,
    'best' => $bestFull,
    'holdout_baseline' => $baselineHoldout,
    'holdout_best' => $bestHoldout,
    'policy' => $best,
    'reward_curve' => array_map(static fn (array $h): float => (float) $h['reward'], array_slice($history, -100)),
    'phases' => [
        'explore' => $phaseA,
        'coordinate' => $phaseB - $phaseA,
        'exploit' => $rounds - $phaseB,
    ],
];
file_put_contents($reportDir . '/spec-finder-training.json', json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

echo PHP_EOL . "baseline: " . json_encode($baselineFull, JSON_UNESCAPED_UNICODE) . PHP_EOL;
echo "best:     " . json_encode($bestFull, JSON_UNESCAPED_UNICODE) . PHP_EOL;
echo "holdout:  base=" . json_encode($baselineHoldout, JSON_UNESCAPED_UNICODE) . PHP_EOL;
echo "          best=" . json_encode($bestHoldout, JSON_UNESCAPED_UNICODE) . PHP_EOL;
echo "policy:   " . json_encode($best, JSON_UNESCAPED_UNICODE) . PHP_EOL;
echo "config:   " . $configPath . PHP_EOL;
echo "log:      " . $logPath . PHP_EOL;

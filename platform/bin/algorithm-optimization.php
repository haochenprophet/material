<?php
declare(strict_types=1);

/**
 * 算法优化 2000 条：统计 / 过滤 / 评估 / 执行 / 生成报告。
 *
 * 用法：
 *   php material/platform/bin/algorithm-optimization.php --summary
 *   php material/platform/bin/algorithm-optimization.php --list --domain=store --limit=5
 *   php material/platform/bin/algorithm-optimization.php --eval='{"entity_type":"material","segment":"新买家","signals":{"类目热度":0.9},"limit":5}'
 *   php material/platform/bin/algorithm-optimization.php --execute=REC-0001
 *   php material/platform/bin/algorithm-optimization.php --markdown
 *   php material/platform/bin/algorithm-optimization.php --csv=storage/algo-2000.csv
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$opts = [];
foreach (array_slice($argv, 1) as $arg) {
    if (!str_starts_with($arg, '--')) {
        continue;
    }
    $pair = explode('=', substr($arg, 2), 2);
    $opts[$pair[0]] = $pair[1] ?? true;
}

$engine = new AlgorithmOptimization2000();
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;

$filters = [];
foreach (['domain', 'entity', 'segment', 'lever', 'priority', 'q'] as $key) {
    if (isset($opts[$key]) && is_string($opts[$key]) && $opts[$key] !== '') {
        $filters[$key] = $opts[$key];
    }
}

if (isset($opts['simulate'])) {
    $candidates = [];
    for ($i = 1; $i <= 20; $i++) {
        $v = $i / 20;
        $candidates[] = [
            'id' => 'm' . $i,
            'score' => round(0.30 + 0.50 * $v, 4),
            'signals' => [
                '类目热度' => round($v, 4),
                '价格带匹配' => round(1 - $v, 4),
                '交期匹配' => round(1 - abs(0.55 - $v), 4),
                '认证等级' => $i % 3 === 0 ? 0.95 : 0.45,
                '缺货' => $i % 7 === 0 ? 0.85 : 0.05,
                '重复曝光' => $i % 5 === 0 ? 0.75 : 0.05,
            ],
        ];
    }
    $ranked = $engine->rankCandidates($candidates, ['entity_type' => 'material', 'segment' => '新买家', 'user_id' => 'sim-1']);
    $blocked = count(array_filter($ranked, static fn(array $r): bool => $r['blocked'] === true));
    echo json_encode([
        'candidates' => count($candidates),
        'blocked' => $blocked,
        'avg_final_score' => round(array_sum(array_column($ranked, 'final_score')) / max(1, count($ranked)), 4),
        'top5' => array_slice($ranked, 0, 5),
    ], $jsonFlags) . PHP_EOL;
    exit(0);
}

if (isset($opts['markdown'])) {
    $path = is_string($opts['markdown']) && $opts['markdown'] !== '' ? $opts['markdown'] : PLATFORM_PATH . '/docs/ALGORITHM-OPTIMIZATION-2000.md';
    $markdown = $engine->renderMarkdown();
    $bytes = file_put_contents($path, $markdown);
    if ($bytes === false) {
        fwrite(STDERR, "写入失败: {$path}\n");
        exit(2);
    }
    echo "written={$path}\nbytes={$bytes}\nlines=" . substr_count($markdown, "\n") . "\n";
    exit(0);
}

if (isset($opts['summary'])) {
    echo json_encode($engine->summary(), $jsonFlags) . PHP_EOL;
    exit(0);
}

if (isset($opts['eval']) || isset($opts['eval-file'])) {
    $raw = isset($opts['eval-file'])
        ? (is_file((string) $opts['eval-file']) ? (string) file_get_contents((string) $opts['eval-file']) : '')
        : (string) $opts['eval'];
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    $context = json_decode($raw, true);
    if (!is_array($context)) {
        fwrite(STDERR, "eval 必须是 JSON 对象（Windows PowerShell 建议用 --eval-file=path）\n");
        exit(2);
    }
    echo json_encode($engine->evaluate($context), $jsonFlags) . PHP_EOL;
    exit(0);
}

if (isset($opts['execute'])) {
    $rule = $engine->find((string) $opts['execute']);
    if ($rule === null) {
        fwrite(STDERR, "未找到方案: {$opts['execute']}\n");
        exit(3);
    }
    $context = [];
    $rawContext = '';
    if (isset($opts['context-file']) && is_file((string) $opts['context-file'])) {
        $rawContext = (string) file_get_contents((string) $opts['context-file']);
    } elseif (isset($opts['context'])) {
        $rawContext = (string) $opts['context'];
    }
    $rawContext = preg_replace('/^\xEF\xBB\xBF/', '', $rawContext) ?? $rawContext;
    if ($rawContext !== '') {
        $decoded = json_decode($rawContext, true);
        if (is_array($decoded)) {
            $context = $decoded;
        }
    }
    echo json_encode($engine->execute($rule, $context), $jsonFlags) . PHP_EOL;
    exit(0);
}

if (isset($opts['csv'])) {
    $filters['limit'] = 2000;
    $rules = $engine->filter($filters);
    $path = is_string($opts['csv']) && $opts['csv'] !== '' ? $opts['csv'] : PLATFORM_PATH . '/storage/algo-2000.csv';
    $fh = fopen($path, 'wb');
    if ($fh === false) {
        fwrite(STDERR, "无法写入: {$path}\n");
        exit(2);
    }
    fputcsv($fh, ['id', 'domain', 'entity', 'segment', 'scenario', 'lever', 'action', 'formula', 'metric', 'guardrail', 'priority', 'op', 'hook'], ',', '"', '\\');
    foreach ($rules as $r) {
        fputcsv($fh, [$r['id'], $r['domain_label'], $r['entity_label'], $r['segment'], $r['scenario'], $r['lever_label'], $r['action'], $r['formula'], $r['metric'], $r['guardrail'], $r['priority'], $r['op'], $r['hook']], ',', '"', '\\');
    }
    fclose($fh);
    echo "written={$path}\nrows=" . count($rules) . "\n";
    exit(0);
}

if (isset($opts['list'])) {
    $filters['limit'] = isset($opts['limit']) ? (int) $opts['limit'] : 20;
    $rules = $engine->filter($filters);
    echo json_encode(['total' => count($rules), 'items' => $rules], $jsonFlags) . PHP_EOL;
    exit(0);
}

// 默认：摘要 + 用法
echo "算法优化 2000 条 · " . AlgorithmOptimization2000::RULE_VERSION . PHP_EOL;
echo "total=" . $engine->count() . " domains=10 scenarios=100 levers=20 domain_focus=200" . PHP_EOL;
echo "用法:" . PHP_EOL;
echo "  --summary" . PHP_EOL;
echo "  --list [--domain=store] [--entity=material] [--segment=新买家] [--lever=rank] [--priority=P0] [--q=关键词] [--limit=20]" . PHP_EOL;
echo "  --eval='{\"entity_type\":\"material\",\"segment\":\"新买家\",\"signals\":{\"类目热度\":0.9},\"limit\":5}' 或 --eval-file=context.json" . PHP_EOL;
echo "  --execute=REC-0001 [--context='{\"signals\":{\"类目热度\":0.9}}'] 或 --context-file=context.json" . PHP_EOL;
echo "  --simulate  合成 20 个候选跑排序/护栏，输出 top5 与平均分" . PHP_EOL;
echo "  --markdown[=docs/ALGORITHM-OPTIMIZATION-2000.md]" . PHP_EOL;
echo "  --csv[=storage/algo-2000.csv]" . PHP_EOL;
exit(0);

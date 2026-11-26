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

if (isset($opts['eval'])) {
    $context = json_decode((string) $opts['eval'], true);
    if (!is_array($context)) {
        fwrite(STDERR, "eval 必须是 JSON 对象\n");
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
    if (isset($opts['context'])) {
        $decoded = json_decode((string) $opts['context'], true);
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
    fputcsv($fh, ['id', 'domain', 'entity', 'segment', 'scenario', 'lever', 'action', 'formula', 'metric', 'guardrail', 'priority', 'op', 'hook']);
    foreach ($rules as $r) {
        fputcsv($fh, [$r['id'], $r['domain_label'], $r['entity_label'], $r['segment'], $r['scenario'], $r['lever_label'], $r['action'], $r['formula'], $r['metric'], $r['guardrail'], $r['priority'], $r['op'], $r['hook']]);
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
echo "total=" . $engine->count() . " domains=10 scenarios=100 levers=20" . PHP_EOL;
echo "用法:" . PHP_EOL;
echo "  --summary" . PHP_EOL;
echo "  --list [--domain=store] [--entity=material] [--segment=新买家] [--lever=rank] [--priority=P0] [--q=关键词] [--limit=20]" . PHP_EOL;
echo "  --eval='{\"entity_type\":\"material\",\"segment\":\"新买家\",\"signals\":{\"类目热度\":0.9},\"limit\":5}'" . PHP_EOL;
echo "  --execute=REC-0001 [--context='{\"signals\":{\"类目热度\":0.9}}']" . PHP_EOL;
echo "  --markdown[=docs/ALGORITHM-OPTIMIZATION-2000.md]" . PHP_EOL;
echo "  --csv[=storage/algo-2000.csv]" . PHP_EOL;
exit(0);

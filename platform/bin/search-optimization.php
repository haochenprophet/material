<?php
declare(strict_types=1);

/**
 * 搜索优化 2000 条：统计 / 过滤 / 渲染文档 / 导出 CSV。
 *
 * 用法：
 *   php material/platform/bin/search-optimization.php --summary
 *   php material/platform/bin/search-optimization.php --list --domain=ranking --surface=全站搜索 --limit=10
 *   php material/platform/bin/search-optimization.php --markdown
 *   php material/platform/bin/search-optimization.php --csv=storage/search-2000.csv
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
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;

$filters = [];
foreach (['domain', 'surface', 'lever', 'priority', 'q'] as $key) {
    if (isset($opts[$key]) && is_string($opts[$key]) && $opts[$key] !== '') {
        $filters[$key] = $opts[$key];
    }
}

if (isset($opts['summary'])) {
    echo json_encode(SearchOptimization2000::summary(), $jsonFlags) . PHP_EOL;
    exit(0);
}

if (isset($opts['markdown'])) {
    $path = is_string($opts['markdown']) && $opts['markdown'] !== ''
        ? $opts['markdown']
        : PLATFORM_PATH . '/docs/SEARCH-OPTIMIZATION-2000.md';
    $markdown = SearchOptimization2000::renderMarkdown();
    $bytes = file_put_contents($path, $markdown);
    if ($bytes === false) {
        fwrite(STDERR, "写入失败: {$path}\n");
        exit(2);
    }
    echo "written={$path}\nbytes={$bytes}\nlines=" . substr_count($markdown, "\n") . PHP_EOL;
    exit(0);
}

if (isset($opts['csv'])) {
    $filters['limit'] = 2000;
    $rules = SearchOptimization2000::filter($filters);
    $path = is_string($opts['csv']) && $opts['csv'] !== '' ? $opts['csv'] : PLATFORM_PATH . '/storage/search-2000.csv';
    $fh = fopen($path, 'wb');
    if ($fh === false) {
        fwrite(STDERR, "无法写入: {$path}\n");
        exit(2);
    }
    fputcsv($fh, ['id', 'domain', 'surface', 'entity', 'lever', 'action', 'formula', 'metric', 'guardrail', 'priority', 'op', 'hook'], ',', '"', '\\');
    foreach ($rules as $rule) {
        fputcsv($fh, [$rule['id'], $rule['domain_label'], $rule['surface'], $rule['entity_label'], $rule['lever_label'], $rule['action'], $rule['formula'], $rule['metric'], $rule['guardrail'], $rule['priority'], $rule['op'], $rule['hook']], ',', '"', '\\');
    }
    fclose($fh);
    echo "written={$path}\nrows=" . count($rules) . PHP_EOL;
    exit(0);
}

if (isset($opts['list'])) {
    $filters['limit'] = isset($opts['limit']) ? max(1, (int) $opts['limit']) : 20;
    $rules = SearchOptimization2000::filter($filters);
    echo json_encode(['total' => count($rules), 'items' => $rules], $jsonFlags) . PHP_EOL;
    exit(0);
}

echo '搜索优化 2000 条 · ' . SearchOptimization2000::RULE_VERSION . PHP_EOL;
echo 'total=' . SearchOptimization2000::count() . ' domains=10 surfaces=10 levers=20 per_domain=200' . PHP_EOL;
echo '用法:' . PHP_EOL;
echo '  --summary' . PHP_EOL;
echo '  --list [--domain=ranking] [--surface=全站搜索] [--lever=bm25] [--priority=P0] [--q=关键词] [--limit=20]' . PHP_EOL;
echo '  --markdown[=docs/SEARCH-OPTIMIZATION-2000.md]' . PHP_EOL;
echo '  --csv[=storage/search-2000.csv]' . PHP_EOL;
exit(0);

<?php
declare(strict_types=1);

/**
 * 网站全面优化 50000 条：统计 / 查询 / 评估 / 审计 / 导出。
 *
 * 用法：
 *   php material/platform/bin/website-optimization.php --summary
 *   php material/platform/bin/website-optimization.php --list --surface=home --limit=5
 *   php material/platform/bin/website-optimization.php --eval=material-detail --limit=10
 *   php material/platform/bin/website-optimization.php --find=WEB-00001
 *   php material/platform/bin/website-optimization.php --audit-file=storage/page.html --surface=home
 *   php material/platform/bin/website-optimization.php --audit-url=http://127.0.0.1:8091/ --surface=home
 *   php material/platform/bin/website-optimization.php --csv
 *   php material/platform/bin/website-optimization.php --markdown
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
foreach (['surface', 'check', 'action', 'theme', 'priority', 'owner', 'effort', 'q'] as $key) {
    if (isset($opts[$key]) && is_string($opts[$key]) && $opts[$key] !== '') {
        $filters[$key] = $opts[$key];
    }
}
if (isset($opts['limit'])) {
    $filters['limit'] = max(1, (int) $opts['limit']);
}

if (isset($opts['summary'])) {
    echo json_encode(WebsiteOptimization50000::summary(), $jsonFlags) . PHP_EOL;
    exit(0);
}

if (isset($opts['find'])) {
    $rule = WebsiteOptimization50000::find((string) $opts['find']);
    if ($rule === null) {
        fwrite(STDERR, "未找到方案: {$opts['find']}\n");
        exit(3);
    }
    echo json_encode($rule, $jsonFlags) . PHP_EOL;
    exit(0);
}

if (isset($opts['eval'])) {
    $surface = (string) $opts['eval'];
    $signals = [];
    if (isset($opts['signals-file']) && is_file((string) $opts['signals-file'])) {
        $decoded = json_decode((string) file_get_contents((string) $opts['signals-file']), true);
        if (is_array($decoded)) {
            $signals = $decoded;
        }
    } elseif (isset($opts['signals'])) {
        $decoded = json_decode((string) $opts['signals'], true);
        if (is_array($decoded)) {
            $signals = $decoded;
        }
    }
    try {
        $plans = WebsiteOptimization50000::evaluateSurface($surface, $signals, isset($opts['limit']) ? (int) $opts['limit'] : 20);
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(4);
    }
    echo json_encode(['surface' => $surface, 'total' => count($plans), 'items' => $plans], $jsonFlags) . PHP_EOL;
    exit(0);
}

if (isset($opts['audit-file']) || isset($opts['audit-url'])) {
    $surface = isset($opts['surface']) ? (string) $opts['surface'] : '';
    try {
        $audit = new WebsiteAuditEngine();
        $result = isset($opts['audit-file'])
            ? $audit->auditFile((string) $opts['audit-file'], $surface)
            : $audit->auditUrl((string) $opts['audit-url'], $surface);
        $plans = $surface !== '' ? WebsiteOptimization50000::planForAudit($surface, $result) : null;
        echo json_encode(['audit' => $result, 'plan' => $plans], $jsonFlags) . PHP_EOL;
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(5);
    }
    exit(0);
}

if (isset($opts['csv'])) {
    $path = is_string($opts['csv']) && $opts['csv'] !== '' ? $opts['csv'] : PLATFORM_PATH . '/storage/website-optimization-50000.csv';
    $fh = fopen($path, 'wb');
    if ($fh === false) {
        fwrite(STDERR, "无法写入: {$path}\n");
        exit(2);
    }
    fputcsv($fh, WebsiteOptimization50000::csvHeader(), ',', '"', '\\');
    $n = 0;
    foreach (WebsiteOptimization50000::filter($filters) as $rule) {
        fputcsv($fh, WebsiteOptimization50000::csvRow($rule), ',', '"', '\\');
        $n++;
    }
    fclose($fh);
    echo "written={$path}\nrows={$n}\nbytes=" . filesize($path) . "\n";
    exit(0);
}

if (isset($opts['markdown'])) {
    $path = is_string($opts['markdown']) && $opts['markdown'] !== '' ? $opts['markdown'] : PLATFORM_PATH . '/docs/WEBSITE-OPTIMIZATION-50000.md';
    $md = WebsiteOptimization50000::renderSummaryMarkdown();
    $bytes = file_put_contents($path, $md);
    if ($bytes === false) {
        fwrite(STDERR, "写入失败: {$path}\n");
        exit(2);
    }
    echo "written={$path}\nbytes={$bytes}\nlines=" . substr_count($md, "\n") . "\n";
    exit(0);
}

if (isset($opts['list'])) {
    $filters['limit'] = $filters['limit'] ?? 20;
    $items = [];
    foreach (WebsiteOptimization50000::filter($filters) as $rule) {
        $items[] = $rule;
    }
    echo json_encode(['total' => count($items), 'items' => $items], $jsonFlags) . PHP_EOL;
    exit(0);
}

echo "网站全面优化 50000 条 · " . WebsiteOptimization50000::RULE_VERSION . PHP_EOL;
echo "total=" . WebsiteOptimization50000::count() . " surfaces=100 checks=50 actions=10" . PHP_EOL;
echo "用法:" . PHP_EOL;
echo "  --summary" . PHP_EOL;
echo "  --list [--surface=home] [--check=S01] [--action=clarify] [--theme=seo] [--priority=P0] [--limit=20]" . PHP_EOL;
echo "  --eval=home [--signals-file=signals.json] [--limit=20]" . PHP_EOL;
echo "  --find=WEB-00001" . PHP_EOL;
echo "  --audit-file=storage/page.html --surface=home" . PHP_EOL;
echo "  --audit-url=http://127.0.0.1:8091/ --surface=home" . PHP_EOL;
echo "  --csv[=storage/website-optimization-50000.csv]" . PHP_EOL;
echo "  --markdown[=docs/WEBSITE-OPTIMIZATION-50000.md]" . PHP_EOL;
exit(0);

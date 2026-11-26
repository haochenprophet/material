<?php
declare(strict_types=1);

/**
 * 网站全面优化 50000 条测试（纯内存/只读 HTML，无数据库）。
 * 用法：php material/platform/tests/website-optimization-50000.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function wopt_check(string $name, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  PASS  {$name}" . PHP_EOL;
    } else {
        $fail++;
        echo "  FAIL  {$name}" . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL;
    }
}

$summary = WebsiteOptimization50000::summary();
wopt_check('总数 50000', (int) $summary['total'] === 50000);
wopt_check('100 个落点', (int) $summary['surfaces'] === 100);
wopt_check('50 个检查点', (int) $summary['checks'] === 50);
wopt_check('10 个动作', (int) $summary['actions'] === 10);
wopt_check('落点唯一', WebsiteOptimizationSurfaces::count() === count(WebsiteOptimizationSurfaces::byCode()));
wopt_check('检查点唯一', WebsiteOptimizationChecks::count() === count(WebsiteOptimizationChecks::byCode()));
wopt_check('动作唯一', WebsiteOptimizationActions::count() === count(WebsiteOptimizationActions::byCode()));

$ids = [];
$n = 0;
$first = null;
$last = null;
$priority = ['P0' => 0, 'P1' => 0, 'P2' => 0];
$surfaceCount = [];
$checkCount = [];
$actionCount = [];
foreach (WebsiteOptimization50000::iterate() as $rule) {
    $n++;
    if ($first === null) {
        $first = $rule['id'];
    }
    $last = $rule['id'];
    $ids[$rule['id']] = true;
    $priority[$rule['priority']]++;
    $surfaceCount[$rule['surface']] = ($surfaceCount[$rule['surface']] ?? 0) + 1;
    $checkCount[$rule['check']] = ($checkCount[$rule['check']] ?? 0) + 1;
    $actionCount[$rule['action']] = ($actionCount[$rule['action']] ?? 0) + 1;
}
wopt_check('流式迭代 50000 条', $n === 50000, (string) $n);
wopt_check('ID 唯一', count($ids) === 50000, (string) count($ids));
wopt_check('首条 WEB-00001', $first === 'WEB-00001', (string) $first);
wopt_check('末条 WEB-50000', $last === 'WEB-50000', (string) $last);
wopt_check('每落点 500 条', count($surfaceCount) === 100 && count(array_filter($surfaceCount, static fn(int $v): bool => $v === 500)) === 100);
wopt_check('每检查点 1000 条', count($checkCount) === 50 && count(array_filter($checkCount, static fn(int $v): bool => $v === 1000)) === 50);
wopt_check('每动作 5000 条', count($actionCount) === 10 && count(array_filter($actionCount, static fn(int $v): bool => $v === 5000)) === 10);
wopt_check('优先级合计 50000', array_sum($priority) === 50000);
wopt_check('P0/P1/P2 非空', $priority['P0'] > 0 && $priority['P1'] > 0 && $priority['P2'] > 0, json_encode($priority));

$one = WebsiteOptimization50000::find('WEB-00001');
wopt_check('find WEB-00001', is_array($one) && $one['surface'] === 'home' && $one['check'] === 'C01' && $one['action'] === 'diagnose');
$lastRule = WebsiteOptimization50000::find('WEB-50000');
wopt_check('find WEB-50000', is_array($lastRule) && $lastRule['surface'] === 'pwa-manifest' && $lastRule['check'] === 'G10' && $lastRule['action'] === 'guardrail');
wopt_check('find 非法 ID', WebsiteOptimization50000::find('NOPE-1') === null);
wopt_check('find 越界 ID', WebsiteOptimization50000::find('WEB-50001') === null);
wopt_check('规则字段完整', isset($one['plan'], $one['metric'], $one['guardrail'], $one['owner'], $one['hook'], $one['acceptance']) && $one['plan'] !== '');

$homeCount = 0;
foreach (WebsiteOptimization50000::filter(['surface' => 'home']) as $rule) {
    $homeCount++;
}
wopt_check('按落点过滤 500 条', $homeCount === 500, (string) $homeCount);
$seoCount = 0;
foreach (WebsiteOptimization50000::filter(['check' => 'S01']) as $rule) {
    $seoCount++;
}
wopt_check('按检查过滤 1000 条', $seoCount === 1000, (string) $seoCount);
$guardCount = 0;
foreach (WebsiteOptimization50000::filter(['action' => 'guardrail', 'limit' => 7]) as $rule) {
    $guardCount++;
}
wopt_check('过滤 limit 生效', $guardCount === 7, (string) $guardCount);

$top = WebsiteOptimization50000::evaluateSurface('home', ['S01' => 1.0, 'C02' => 0.8], 20);
wopt_check('评估返回 20 条', count($top) === 20, (string) count($top));
wopt_check('评估落点一致', count(array_filter($top, static fn(array $r): bool => $r['surface'] === 'home')) === 20);
$sorted = true;
$unique = true;
$seen = [];
foreach ($top as $i => $rule) {
    if ($i > 0 && $top[$i - 1]['score'] < $rule['score']) {
        $sorted = false;
    }
    if (isset($seen[$rule['id']])) {
        $unique = false;
    }
    $seen[$rule['id']] = true;
}
wopt_check('评估按分排序', $sorted);
wopt_check('评估 ID 唯一', $unique);
wopt_check('评估分数 0–1', count(array_filter($top, static fn(array $r): bool => $r['score'] >= 0 && $r['score'] <= 1)) === 20);
wopt_check('高信号命中 S01', in_array('S01', array_column($top, 'check'), true));

$audit = new WebsiteAuditEngine();
$bad = $audit->auditFile(PLATFORM_PATH . '/storage/website-audit-bad.html', 'home');
wopt_check('坏页审计有失败项', ($bad['score'] ?? 1) < 0.6 && count($bad['failed']) >= 10, (string) ($bad['score'] ?? 'null'));
wopt_check('坏页缺 title/meta/canonical', in_array('S01', $bad['failed'], true) && in_array('S02', $bad['failed'], true) && in_array('S03', $bad['failed'], true));
wopt_check('坏页 h1/alt/label', in_array('C01', $bad['failed'], true) && in_array('S07', $bad['failed'], true) && in_array('A04', $bad['failed'], true));
wopt_check('审计含 auto/manual', ($bad['auto_count'] ?? 0) >= 20 && ($bad['manual_count'] ?? 0) >= 10);

$headers = [
    'cache-control' => 'max-age=60',
    'content-security-policy' => "default-src 'self'",
    'x-frame-options' => 'DENY',
    'x-content-type-options' => 'nosniff',
    'referrer-policy' => 'strict-origin',
];
$good = $audit->audit((string) file_get_contents(PLATFORM_PATH . '/storage/website-audit-good.html'), $headers, 'home');
wopt_check('好页高分', ($good['score'] ?? 0) >= 0.9, (string) ($good['score'] ?? 'null'));
wopt_check('好页无失败项', $good['failed'] === [], implode(',', $good['failed']));

$plans = WebsiteOptimization50000::planForAudit('home', $bad);
wopt_check('审计映射方案', count($plans['plans']) === count($bad['failed']) && count($bad['failed']) > 0);
$firstCheck = $bad['failed'][0] ?? '';
wopt_check('失败项有 Top5 方案', isset($plans['plans'][$firstCheck]) && count($plans['plans'][$firstCheck]) === 5);

$header = WebsiteOptimization50000::csvHeader();
$row = WebsiteOptimization50000::csvRow($one);
wopt_check('CSV 表头 23 列', count($header) === 23, (string) count($header));
wopt_check('CSV 行与表头等长', count($row) === count($header));

$md = WebsiteOptimization50000::renderSummaryMarkdown();
wopt_check('Markdown 非空', strlen($md) > 100000, (string) strlen($md));
wopt_check('Markdown 含 50000', mb_stripos($md, '50000') !== false);
wopt_check('Markdown 含 100 落点', mb_stripos($md, '100 个网站落点') !== false);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

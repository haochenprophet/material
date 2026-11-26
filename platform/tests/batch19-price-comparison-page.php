<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #19 · M05 比价与选择（仓储 / 服务 / API 复核 + 页面 / 交互）
 *
 * 覆盖：比价仓储幂等/游标/非法参数复核、服务 compare/award 链路、
 *      API 契约（comparisons 列表/汇总 + RFQ comparison/award）、
 *      新页面 /buyer/comparisons 四态/语义/390px/键盘、真实 POST 重算与授标、JS/CSS、
 *      表未就绪时 GET 200 空数据（不 503）。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');
putenv('AUTH_SOURCE=demo');

$pass = 0;
$fail = 0;
function cp_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL;
    }
}
function cp_throws(callable $fn): bool
{
    try {
        $fn();
        return false;
    } catch (InvalidArgumentException) {
        return true;
    } catch (Throwable) {
        return false;
    }
}
function cp_render(string $path, array $query = [], bool $login = true): string
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_GET = $query;
    if ($login) {
        Auth::attempt('buyer@demo', 'demo123');
    }
    ob_start();
    try {
        CuiRouter::dispatch();
        return (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        return 'THROW:' . $e->getMessage();
    }
}
/** @param array<string,mixed> $post @return array{ok:bool,error?:string} */
function cp_post(string $path, array $post): array
{
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_GET = [];
    $_POST = $post;
    ob_start();
    try {
        CuiRouter::dispatch();
        ob_end_clean();
        return ['ok' => true];
    } catch (Throwable $e) {
        ob_end_clean();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}
/** @param array<string,mixed>|null $body @return array{0:int,1:string} */
function cp_api(string $method, string $path, array $query = [], ?array $body = null): array
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_GET = $query;
    http_response_code(200);
    Api::withBody($body);
    ob_start();
    Api::dispatch($method, $path);
    $raw = (string) ob_get_clean();
    $code = http_response_code();
    Api::withBody(null);
    return [(int) $code, $raw];
}

echo 'Batch19 比价与选择 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 页面（无数据库演示）
$html = cp_render('/buyer/comparisons');
cp_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
cp_check('页面单一 h1', substr_count($html, '<h1') === 1);
cp_check('页面标题', str_contains($html, '比价与选择'));
cp_check('KPI 四项', substr_count($html, 'data-kpi="') === 4);
cp_check('状态 Tab 四档 + tablist', substr_count($html, 'data-comparison-status-tab') === 4 && str_contains($html, 'role="tablist"'));
cp_check('结果区 aria-busy + 预留高度', str_contains($html, 'data-comparison-results') && str_contains($html, 'aria-busy="false"') && str_contains($html, 'min-height:520px'));
cp_check('表格语义 caption + scope', str_contains($html, '<caption class="sr-only">比价快照列表') && substr_count($html, 'scope="col"') === 10);
cp_check('空/错/加载态骨架', str_contains($html, 'data-comparison-skeleton') && str_contains($html, 'data-comparison-error') === false);
cp_check('live region', str_contains($html, 'data-comparison-live') && str_contains($html, 'aria-live="polite"'));
cp_check('演示数据源标记', str_contains($html, '<code>demo</code>'));
cp_check('列表行可聚焦', substr_count($html, 'data-comparison-row') >= 2);
$detailHtml = cp_render('/buyer/comparisons', ['rfq_no' => 'RFQ-20261126-0002']);
cp_check('详情区存在（按 rfq_no）', str_contains($detailHtml, 'data-comparison-detail') && str_contains($detailHtml, 'RFQ-20261126-0002'));
cp_check('详情重算/授标表单', str_contains($detailHtml, 'data-comparison-form="recompare"') && str_contains($detailHtml, 'data-comparison-form="award"'));
Auth::logout();
cp_check('未登录不渲染比价页', !str_contains(cp_render('/buyer/comparisons', [], false), '比价快照'));
Auth::attempt('buyer@demo', 'demo123');

// ---------------------------------------------------------------- 视图模型四态
$model = BuyerComparisonPageData::build(BuyerComparisonPageData::demoDashboard());
cp_check('ready 态 + 行数', $model['state'] === 'ready' && $model['count'] === 2);
cp_check('四态声明', BuyerComparisonPageData::states() === ['ready', 'loading', 'empty', 'error']);
cp_check('空态', BuyerComparisonPageData::build(BuyerComparisonPageData::emptyDashboard())['state'] === 'empty');
$loading = BuyerComparisonPageData::build(BuyerComparisonPageData::demoDashboard(), [], ['state' => 'loading']);
cp_check('加载态 aria-busy', $loading['loading'] === true && $loading['aria']['busy'] === 'true');
$error = BuyerComparisonPageData::build(BuyerComparisonPageData::emptyDashboard(), [], ['state' => 'error', 'error' => '比价服务不可用']);
cp_check('错误态可重试', $error['state'] === 'error' && $error['error'] === '比价服务不可用' && $error['notice_text'] !== '');
cp_check('390px 预算通过', $model['layout']['viewport_ok'] === true && $model['layout']['viewport_issues'] === []);
cp_check('移动端转卡片 + 防抖动', $model['layout']['table_to_cards'] === true && $model['layout']['layout_shift_guard'] === true && $model['layout']['css_min_height'] === '520px');
cp_check('键盘映射 7 键', count(BuyerComparisonPageData::keyboardMap()) === 7 && BuyerComparisonPageData::keyboardMap()['a'] === 'award');
cp_check('规则 6 条', count(BuyerComparisonPageData::rules()) === 6);
cp_check('授标模式中文标签', BuyerComparisonPageData::awardModeLabel('split') === '拆单授标');

// ---------------------------------------------------------------- 表未就绪：GET 200 空数据（不 503）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch19');
putenv('DB_PASS=');
Auth::attempt('buyer@demo', 'demo123');
[$code, $raw] = cp_api('GET', '/api/v1/procurement/comparisons');
$json = json_decode($raw, true);
cp_check('表未就绪 GET /comparisons 200 空数据', $code === 200 && is_array($json) && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
$degradedRows = cp_render('/buyer/comparisons/rows.json');
$rowsJson = json_decode($degradedRows, true);
cp_check('表未就绪页面 rows.json 200 空数据', is_array($rowsJson) && $rowsJson['ok'] === true && $rowsJson['data']['items'] === []);
$degradedPage = cp_render('/buyer/comparisons');
cp_check('表未就绪页面仍 200 且四态可见', str_contains($degradedPage, '<html') && str_contains($degradedPage, 'data-comparison-error'));

// ---------------------------------------------------------------- 仓储 + 服务（SQLite）
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_price_comparison (id INTEGER PRIMARY KEY AUTOINCREMENT, comparison_key TEXT NOT NULL UNIQUE, rfq_no TEXT NOT NULL, award_mode TEXT NOT NULL DEFAULT \'auto\', status TEXT NOT NULL DEFAULT \'computed\', eligible_count INTEGER NOT NULL DEFAULT 0, quote_count INTEGER NOT NULL DEFAULT 0, best_supplier_code TEXT NOT NULL DEFAULT \'\', lowest_total REAL NOT NULL DEFAULT 0, awarded_total REAL NOT NULL DEFAULT 0, savings_amount REAL NOT NULL DEFAULT 0, ranking_json TEXT NOT NULL DEFAULT \'[]\', award_json TEXT NOT NULL DEFAULT \'{}\', reasons_json TEXT NOT NULL DEFAULT \'[]\', created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
$cmpRepo = new PdoPriceComparisonRepository($pdo);

$snapshotInput = [
    'comparison_key' => 'CMP-RFQ-20261126-0002-test0001',
    'rfq_no' => 'RFQ-20261126-0002',
    'award_mode' => 'auto',
    'status' => 'awarded',
    'eligible_count' => 2,
    'quote_count' => 3,
    'best_supplier_code' => 'S1',
    'lowest_total' => 3480,
    'awarded_total' => 3360,
    'savings_amount' => 120,
    'ranking' => [
        ['rank' => 1, 'supplier_code' => 'S1', 'supplier_name' => '深圳华芯电子', 'quote_no' => 'Q-S1-0001', 'total' => 3480, 'lead_days' => 5, 'eligible' => true, 'awarded' => true],
        ['rank' => 2, 'supplier_code' => 'S2', 'supplier_name' => '东莞恒达元件', 'quote_no' => 'Q-S2-0001', 'total' => 3600, 'lead_days' => 4, 'eligible' => true, 'awarded' => false],
    ],
    'award' => [['supplier_code' => 'S1', 'amount' => 3360]],
    'reasons' => [],
];
$upsert = $cmpRepo->upsert($snapshotInput);
cp_check('仓储幂等 upsert 首次 created', $upsert['created'] === true && $upsert['comparison_key'] === 'CMP-RFQ-20261126-0002-test0001');
$upsert2 = $cmpRepo->upsert(array_merge($snapshotInput, ['savings_amount' => 130]));
cp_check('仓储幂等 upsert 覆盖同一行', $upsert2['created'] === false && $upsert2['id'] === $upsert['id'] && abs($upsert2['row']['savings_amount'] - 130) < 0.01);
$upsert3 = $cmpRepo->upsert(['comparison_key' => 'CMP-RFQ-20261125-0003-test0002', 'rfq_no' => 'RFQ-20261125-0003', 'award_mode' => 'split', 'status' => 'computed', 'eligible_count' => 1, 'quote_count' => 2, 'best_supplier_code' => 'S3', 'lowest_total' => 900, 'awarded_total' => 0, 'savings_amount' => 0]);
cp_check('第二快照写入', $upsert3['created'] === true);
cp_check('快照列表按状态过滤', count($cmpRepo->listComparisons(['status' => 'awarded'], null, 10)['items']) === 1);
$page1 = $cmpRepo->listComparisons([], null, 1);
$page2 = $cmpRepo->listComparisons([], $page1['next_cursor'], 5);
cp_check('比价游标分页不重叠', count($page1['items']) === 1 && $page1['next_cursor'] !== null && count($page2['items']) === 1 && $page2['cursor_applied'] === true);
cp_check('比价非法游标拒绝', cp_throws(static fn () => $cmpRepo->listComparisons([], 'bad', 5)));
cp_check('比价非法 RFQ 拒绝', cp_throws(static fn () => $cmpRepo->listComparisons(['rfq_no' => 'BAD'])));
cp_check('比价非法模式拒绝', cp_throws(static fn () => $cmpRepo->listComparisons(['award_mode' => 'weird'])));
cp_check('最新快照命中/未命中', $cmpRepo->latestForRfq('RFQ-20261126-0002') !== null && $cmpRepo->latestForRfq('RFQ-20991231-ZZZZ') === null);
$summary = $cmpRepo->summary();
cp_check('比价汇总', $summary['total'] === 2 && $summary['awarded'] === 1 && abs($summary['savings_total'] - 130) < 0.01);
cp_check('比价仓储健康检查', $cmpRepo->healthCheck() === true && $cmpRepo->retentionPolicy()['auto_delete'] === false);

// 无仓储演示
$demoService = new PriceComparisonService();
cp_check('无仓储演示列表', $demoService->safeList()['ok'] === true);
cp_check('无仓储最新快照 found=false', $demoService->safeLatest('RFQ-20991231-ZZZZ')['data']['found'] === false);
cp_check('比价服务错误码 4 项', count(PriceComparisonService::errorCodes()) === 4);

// ---------------------------------------------------------------- 页面走真实数据 + 真实 POST 动作
$dbHtml = cp_render('/buyer/comparisons');
cp_check('页面走真实仓储', str_contains($dbHtml, '<code>repository</code>'));
cp_check('页面展示真实快照', str_contains($dbHtml, 'RFQ-20261126-0002'));
$filtered = cp_render('/buyer/comparisons', ['status' => 'awarded']);
cp_check('状态筛选 Tab 选中态', preg_match('/data-status="awarded"[^>]*aria-selected="true"/s', $filtered) === 1);
$detailDb = cp_render('/buyer/comparisons', ['rfq_no' => 'RFQ-20261126-0002']);
cp_check('真实详情页可访问', str_contains($detailDb, 'data-comparison-detail') && str_contains($detailDb, 'data-comparison-ranking'));

$csrf = Cui::csrf();
$result = cp_post('/buyer/comparisons/recompare', ['_csrf' => $csrf, 'rfq_no' => 'RFQ-20261126-0002', 'award_mode' => 'auto']);
cp_check('POST 重算动作不抛异常', $result['ok'] === true);
cp_check('POST 重算写入错误提示（无 RFQ/报价表）', Cui::flash('comparison_error') !== null);
cp_post('/buyer/comparisons/award', ['_csrf' => 'wrong-token', 'rfq_no' => 'RFQ-20261126-0002', 'award_mode' => 'auto']);
cp_check('POST CSRF 拒绝', Cui::flash('comparison_error') !== null);

// JSON 端点（真实数据）
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/buyer/comparisons/rows.json';
$_GET = ['limit' => 1];
ob_start();
CuiRouter::dispatch();
$rowsJson = json_decode((string) ob_get_clean(), true);
cp_check('行数据 JSON 端点', is_array($rowsJson) && $rowsJson['ok'] === true && count($rowsJson['data']['items']) === 1);
$_SERVER['REQUEST_URI'] = '/buyer/comparisons/summary.json';
$_GET = [];
ob_start();
CuiRouter::dispatch();
$sumJson = json_decode((string) ob_get_clean(), true);
cp_check('汇总 JSON 端点', is_array($sumJson) && $sumJson['ok'] === true && $sumJson['data']['summary']['total'] === 2);

// ---------------------------------------------------------------- 前端接线 / 文档
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/trade.js');
$coreJs = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
cp_check('JS 比价页面实现', str_contains($js, 'data-comparisons') && str_contains($js, 'initBuyerComparisons'));
cp_check('JS 状态 Tab 键盘', str_contains($js, 'data-comparison-status-tab') && str_contains($coreJs, "e.key === 'ArrowRight'"));
cp_check('JS 异步加载更多 + 播报', str_contains($js, 'data-comparison-more') && str_contains($js, 'data-comparison-live'));
cp_check('JS r 重算 / a 授标 / Esc', str_contains($js, "e.key === 'r'") && str_contains($js, "e.key === 'a'"));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
cp_check('CSS 比价与 390px', str_contains($css, '.cmp-tabs') && str_contains($css, '.cmp-detail-grid') && str_contains($css, '@media (max-width:480px)'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/trade.js') . ' 2>&1', $tradeOut, $tradeCode);
    cp_check('app.js + trade.js 语法通过 node --check', $jsCode === 0 && $tradeCode === 0);
} else {
    cp_check('app.js + trade.js 语法检查（node 不可用跳过）', true);
}
$doc = PLATFORM_PATH . '/docs/PRICE-COMPARISON.md';
cp_check('比价文档含页面端点', is_file($doc) && str_contains((string) file_get_contents($doc), '/buyer/comparisons/rows.json'));
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
cp_check('OpenAPI 声明比价接口', is_array($openapi) && isset(
    $openapi['paths']['/api/v1/procurement/comparisons']['get'],
    $openapi['paths']['/api/v1/procurement/rfqs/{rfq_no}/award']['post']
));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

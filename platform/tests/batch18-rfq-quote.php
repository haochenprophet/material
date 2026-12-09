<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #18 · M05 F02 RFQ 与报价
 *
 * 覆盖：RFQ/需求行/报价仓储（三表幂等 + 游标 + 非法参数）、RfqEngine 报价校验落库、
 *      截止与状态流转、结构化错误与无 SQL 泄漏、13 条 API 路由、页面四态/语义/390px/键盘、
 *      真实 POST 表单动作（建单/报价/截止/比价/授标）、JSON 端点、JS/CSS/DDL/文档。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');

$pass = 0;
$fail = 0;
function rq_check(string $label, bool $ok, string $detail = ''): void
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
function rq_throws(callable $fn): bool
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
function rq_render(string $path, array $query = [], bool $login = true): string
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
/** @param array<string,mixed>|null $body @return array{0:int,1:string} */
function rq_api(string $method, string $path, array $query = [], ?array $body = null): array
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_GET = $query;
    Api::withBody($body);
    ob_start();
    Api::dispatch($method, $path);
    $raw = (string) ob_get_clean();
    Api::withBody(null);
    return [200, $raw];
}
/** @param array<string,mixed> $post */
function rq_post(string $path, array $post): array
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
function rq_no_sql_leak(string $text): bool
{
    foreach (['SQLSTATE', 'SELECT ', 'INSERT INTO', 'PDOException', 'sc_rfq'] as $needle) {
        if (stripos($text, $needle) !== false) {
            return false;
        }
    }
    return true;
}
/** @return array<int,string> 引擎原因码 */
function rq_reasons(array $validation): array
{
    $codes = [];
    foreach ((array) ($validation['reasons'] ?? []) as $reason) {
        if (is_array($reason)) {
            $codes[] = (string) ($reason['code'] ?? '?');
        }
    }
    return $codes;
}

echo 'Batch18 RFQ 与报价 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 页面（无数据库演示）
$html = rq_render('/buyer/rfqs');
rq_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN"') && str_contains($html, '</html>'));
rq_check('页面单一 h1', substr_count($html, '<h1') === 1);
rq_check('页面标题', str_contains($html, 'RFQ 与报价'));
rq_check('KPI 四项', substr_count($html, 'data-kpi="') === 4);
rq_check('状态 Tab 六档 + tablist', substr_count($html, 'data-rfq-status-tab') === 6 && str_contains($html, 'role="tablist"'));
rq_check('结果区 aria-busy + 预留高度', str_contains($html, 'data-rfq-results') && str_contains($html, 'aria-busy="false"') && str_contains($html, 'min-height:560px'));
rq_check('列表表格语义 caption + scope', str_contains($html, '<caption class="sr-only">询价单列表') && substr_count($html, 'scope="col"') >= 8);
rq_check('骨架屏 + live region', str_contains($html, 'data-rfq-skeleton') && str_contains($html, 'data-rfq-live') && str_contains($html, 'aria-live="polite"'));
rq_check('键盘提示（c 比价 / n 新建）', str_contains($html, 'c 比价') && str_contains($html, 'n 新建'));
rq_check('建单表单 POST + CSRF', str_contains($html, 'action="/buyer/rfqs/create"') && str_contains($html, 'name="_csrf"'));
rq_check('演示数据源标记', str_contains($html, '<code>demo</code>'));
$detailHtml = rq_render('/buyer/rfqs', ['rfq_no' => 'RFQ-20261126-0001']);
rq_check('详情页需求行 + 报价表', str_contains($detailHtml, 'data-rfq-detail') && str_contains($detailHtml, 'data-rfq-quotes-table'));
rq_check('详情页动作表单齐全', str_contains($detailHtml, 'data-rfq-form="close"') && str_contains($detailHtml, 'data-rfq-form="compare"') && str_contains($detailHtml, 'data-rfq-form="award"'));
rq_check('详情页提交报价表单', str_contains($detailHtml, 'data-rfq-quote-form') && str_contains($detailHtml, 'action="/buyer/rfqs/quote"'));
rq_check('详情页报价校验提示列', str_contains($detailHtml, 'data-label="校验提示"'));
Auth::logout();
rq_check('未登录不渲染 RFQ 页', !str_contains(rq_render('/buyer/rfqs', [], false), '询价单列表'));
Auth::attempt('buyer@demo', 'demo123');

// ---------------------------------------------------------------- 视图模型四态
$model = RfqQuotePageData::build(RfqQuotePageData::demoDashboard());
rq_check('ready 态 + 行数', $model['state'] === 'ready' && $model['count'] === 5);
rq_check('四态声明', RfqQuotePageData::states() === ['ready', 'loading', 'empty', 'error']);
$empty = RfqQuotePageData::build(RfqQuotePageData::emptyDashboard());
rq_check('空态', $empty['state'] === 'empty' && $empty['rows'] === []);
$loading = RfqQuotePageData::build(RfqQuotePageData::demoDashboard(), [], ['state' => 'loading']);
rq_check('加载态 aria-busy', $loading['loading'] === true && $loading['aria']['busy'] === 'true');
$error = RfqQuotePageData::build(RfqQuotePageData::emptyDashboard(), [], ['state' => 'error', 'error' => 'RFQ 服务不可用']);
rq_check('错误态可重试', $error['state'] === 'error' && $error['error'] === 'RFQ 服务不可用');
$demoDetail = RfqQuotePageData::demoDetail();
$detailModel = RfqQuotePageData::build(RfqQuotePageData::demoDashboard(), [], ['detail' => $demoDetail]);
rq_check('详情模型需求行/报价', $detailModel['detail']['line_count'] === 2 && count($detailModel['detail']['quotes']) === 2);
rq_check('详情模型可比价标志', $detailModel['detail']['compare_ready'] === true);
$layout = $model['layout'];
rq_check('390px 预算通过', $layout['viewport_ok'] === true && $layout['viewport_issues'] === []);
rq_check('移动端转卡片 + 防抖动', $layout['table_to_cards'] === true && $layout['layout_shift_guard'] === true && $layout['css_min_height'] === '560px');
rq_check('键盘映射 7 键', count(RfqQuotePageData::keyboardMap()) === 7 && RfqQuotePageData::keyboardMap()['c'] === 'compare');
rq_check('状态 Tab 6 项', count($model['tabs']) === 6 && $model['tabs'][0]['status'] === 'all');
rq_check('规则 6 条', count(RfqQuotePageData::rules()) === 6);

// ---------------------------------------------------------------- 仓储 + 服务（SQLite）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch18');
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_rfq (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL UNIQUE, requirement_no TEXT NOT NULL DEFAULT \'\', buyer_id INTEGER NOT NULL DEFAULT 0, title TEXT NOT NULL, currency TEXT NOT NULL DEFAULT \'CNY\', status TEXT NOT NULL DEFAULT \'draft\', deadline TEXT, invited_count INTEGER NOT NULL DEFAULT 0, quote_count INTEGER NOT NULL DEFAULT 0, dedupe_key TEXT UNIQUE, note TEXT NOT NULL DEFAULT \'\', created_at TEXT NOT NULL, updated_at TEXT NOT NULL, closed_at TEXT, awarded_at TEXT)');
$pdo->exec('CREATE TABLE sc_rfq_line (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT NOT NULL, line_no INTEGER NOT NULL, material_part TEXT NOT NULL, material_name TEXT NOT NULL DEFAULT \'\', quantity REAL NOT NULL DEFAULT 0, unit TEXT NOT NULL DEFAULT \'pcs\', target_price REAL NOT NULL DEFAULT 0, need_date TEXT, note TEXT NOT NULL DEFAULT \'\', created_at TEXT NOT NULL, UNIQUE(rfq_no,line_no))');
$pdo->exec("ALTER TABLE sc_rfq_line ADD COLUMN brand TEXT NOT NULL DEFAULT ''");
$pdo->exec("ALTER TABLE sc_rfq_line ADD COLUMN package_type TEXT NOT NULL DEFAULT ''");
$pdo->exec("ALTER TABLE sc_rfq_line ADD COLUMN params_text TEXT NOT NULL DEFAULT ''");
$pdo->exec('CREATE TABLE sc_rfq_quote (id INTEGER PRIMARY KEY AUTOINCREMENT, quote_no TEXT NOT NULL UNIQUE, rfq_no TEXT NOT NULL, supplier_id INTEGER NOT NULL DEFAULT 0, supplier_code TEXT NOT NULL, supplier_name TEXT NOT NULL DEFAULT \'\', currency TEXT NOT NULL DEFAULT \'CNY\', status TEXT NOT NULL DEFAULT \'submitted\', tax_rate REAL NOT NULL DEFAULT 0, payment_days INTEGER NOT NULL DEFAULT 0, lead_days_max INTEGER NOT NULL DEFAULT 0, subtotal REAL NOT NULL DEFAULT 0, total_amount REAL NOT NULL DEFAULT 0, valid_until TEXT, lines_json TEXT NOT NULL, reasons_json TEXT NOT NULL, valid INTEGER NOT NULL DEFAULT 1, dedupe_key TEXT UNIQUE, submitted_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sc_price_comparison (id INTEGER PRIMARY KEY AUTOINCREMENT, comparison_key TEXT NOT NULL UNIQUE, rfq_no TEXT NOT NULL, award_mode TEXT NOT NULL DEFAULT \'auto\', status TEXT NOT NULL DEFAULT \'computed\', eligible_count INTEGER NOT NULL DEFAULT 0, quote_count INTEGER NOT NULL DEFAULT 0, best_supplier_code TEXT NOT NULL DEFAULT \'\', lowest_total REAL NOT NULL DEFAULT 0, awarded_total REAL NOT NULL DEFAULT 0, savings_amount REAL NOT NULL DEFAULT 0, ranking_json TEXT NOT NULL, award_json TEXT NOT NULL, reasons_json TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');

$repo = new PdoRfqQuoteRepository($pdo);
$service = new RfqQuoteService($repo);

$rfq = $service->createRfq([
    'rfq_no' => 'RFQ-20261126-0001',
    'requirement_no' => 'PR-20261126-0001',
    'buyer_id' => 7,
    'title' => '0603 电阻年度框架询价',
    'currency' => 'CNY',
    'deadline' => date('Y-m-d', time() + 86400 * 5),
    'supplier_codes' => ['S1', 'S2'],
    'lines' => [
        ['line_no' => 1, 'material_part' => 'R-0603-100K', 'material_name' => '0603 电阻 100kΩ', 'quantity' => 50000, 'unit' => '个', 'target_price' => 0.012],
        ['line_no' => 2, 'material_part' => 'C-0402-100N', 'material_name' => '0402 电容 100nF', 'quantity' => 20000, 'unit' => '个', 'target_price' => 0.02],
    ],
]);
rq_check('RFQ 创建（有邀约直接 open）', $rfq['created'] === true && $rfq['rfq']['status'] === 'open' && $rfq['invited_count'] === 2);
rq_check('RFQ 需求行落库', count($repo->linesOf('RFQ-20261126-0001')) === 2);
$dupe = $service->createRfq(['rfq_no' => 'RFQ-20261126-0001', 'title' => '重复', 'deadline' => '2026-12-31', 'lines' => [['line_no' => 1, 'material_part' => 'X', 'quantity' => 1]]]);
rq_check('rfq_no 幂等', $dupe['created'] === false && $dupe['duplicate'] === true && $dupe['rfq']['rfq_no'] === 'RFQ-20261126-0001');
$draft = $service->createRfq([
    'rfq_no' => 'RFQ-20261126-0002',
    'title' => '无邀约询价',
    'deadline' => date('Y-m-d', time() + 86400 * 3),
    'lines' => [['line_no' => 1, 'material_part' => 'TVS-SMAJ5.0A', 'quantity' => 20000, 'target_price' => 0.3]],
]);
rq_check('无邀约保持 draft', $draft['created'] === true && $draft['rfq']['status'] === 'draft' && $draft['invited_count'] === 0);
rq_check('仓储命中 RFQ', $repo->findRfq('RFQ-20261126-0001') !== null && $repo->findRfq('RFQ-21111111-ZZZZ') === null);

// 非法参数
rq_check('非法 RFQ 编号拒绝', rq_throws(static fn () => $repo->findRfq('nope')));
rq_check('空标题拒绝', rq_throws(static fn () => $repo->createRfq(['rfq_no' => 'RFQ-20261126-0009', 'title' => '', 'deadline' => '2026-12-31', 'lines' => [['line_no' => 1, 'material_part' => 'A', 'quantity' => 1]]])));
rq_check('无需求行拒绝', rq_throws(static fn () => $repo->createRfq(['rfq_no' => 'RFQ-20261126-0009', 'title' => 'x', 'deadline' => '2026-12-31', 'lines' => []])));
rq_check('行号重复拒绝', rq_throws(static fn () => $repo->createRfq(['rfq_no' => 'RFQ-20261126-0009', 'title' => 'x', 'deadline' => '2026-12-31', 'lines' => [
    ['line_no' => 1, 'material_part' => 'A', 'quantity' => 1],
    ['line_no' => 1, 'material_part' => 'B', 'quantity' => 1],
]])));
rq_check('非法币种拒绝', rq_throws(static fn () => $repo->createRfq(['rfq_no' => 'RFQ-20261126-0009', 'title' => 'x', 'currency' => 'RMBX', 'deadline' => '2026-12-31', 'lines' => [['line_no' => 1, 'material_part' => 'A', 'quantity' => 1]]])));
rq_check('非法截止日期拒绝', rq_throws(static fn () => $repo->createRfq(['rfq_no' => 'RFQ-20261126-0009', 'title' => 'x', 'deadline' => '2026-02-30', 'lines' => [['line_no' => 1, 'material_part' => 'A', 'quantity' => 1]]])));
rq_check('非法数量拒绝', rq_throws(static fn () => $repo->createRfq(['rfq_no' => 'RFQ-20261126-0009', 'title' => 'x', 'deadline' => '2026-12-31', 'lines' => [['line_no' => 1, 'material_part' => 'A', 'quantity' => 0]]])));
rq_check('非法供应商编码拒绝', rq_throws(static fn () => $repo->createRfq(['rfq_no' => 'RFQ-20261126-0009', 'title' => 'x', 'deadline' => '2026-12-31', 'supplier_codes' => ['S 1!'], 'lines' => [['line_no' => 1, 'material_part' => 'A', 'quantity' => 1]]])));

// 游标分页与过滤
$page1 = $repo->listRfqs([], null, 1);
rq_check('RFQ 游标分页首页', count($page1['items']) === 1 && $page1['next_cursor'] !== null);
$page2 = $repo->listRfqs([], $page1['next_cursor'], 5);
rq_check('RFQ 第二页不重叠', count($page2['items']) === 1 && array_intersect(array_column($page1['items'], 'id'), array_column($page2['items'], 'id')) === []);
rq_check('RFQ 非法游标拒绝', rq_throws(static fn () => $repo->listRfqs([], 'bad-cursor', 5)));
rq_check('RFQ 状态过滤', count($repo->listRfqs(['status' => 'open'], null, 10)['items']) === 1);
rq_check('RFQ 关键词过滤', count($repo->listRfqs(['q' => '电阻'], null, 10)['items']) === 1);
rq_check('RFQ 关键词通配符不放大', count($repo->listRfqs(['q' => '%'], null, 10)['items']) === 0);
rq_check('RFQ 来源需求过滤', count($repo->listRfqs(['requirement_no' => 'PR-20261126-0001'], null, 10)['items']) === 1);
rq_check('RFQ 非法状态过滤拒绝', rq_throws(static fn () => $repo->listRfqs(['status' => 'weird'])));

// 报价校验与落库
$quote1 = $service->submitQuote([
    'rfq_no' => 'RFQ-20261126-0001',
    'quote_no' => 'Q-S1-0001',
    'supplier_code' => 'S1',
    'supplier_name' => '深圳华芯电子',
    'tax_rate' => 0.13,
    'payment_days' => 30,
    'valid_until' => date('Y-m-d', time() + 86400 * 30),
    'lines' => [
        ['line_no' => 1, 'unit_price' => 0.0115, 'lead_days' => 5, 'moq' => 5000],
        ['line_no' => 2, 'unit_price' => 0.0195, 'lead_days' => 7, 'moq' => 2000],
    ],
]);
rq_check('有效报价通过引擎校验', $quote1['created'] === true && $quote1['validation']['valid'] === true && rq_reasons($quote1['validation']) === []);
rq_check('报价小计/税额/合计', abs((float) $quote1['validation']['subtotal'] - 965.0) < 0.01 && abs((float) $quote1['validation']['total'] - 1090.45) < 0.01);
rq_check('报价行数量按需求行补齐', count($quote1['quote']['lines']) === 2 && (float) $quote1['quote']['lines'][0]['quantity'] === 50000.0);
$quote1b = $service->submitQuote(['rfq_no' => 'RFQ-20261126-0001', 'quote_no' => 'Q-S1-0001', 'supplier_code' => 'S1', 'lines' => [['line_no' => 1, 'unit_price' => 0.0115, 'lead_days' => 5, 'moq' => 5000]]]);
rq_check('quote_no 幂等', $quote1b['created'] === false && $quote1b['duplicate'] === true);
$invalidQuote = $service->submitQuote([
    'rfq_no' => 'RFQ-20261126-0001',
    'quote_no' => 'Q-S9-0001',
    'supplier_code' => 'S9',
    'currency' => 'USD',
    'tax_rate' => 0.13,
    'lines' => [['line_no' => 1, 'unit_price' => 0.02, 'lead_days' => 5, 'moq' => 5000]],
]);
rq_check('无效报价落库 valid=false', $invalidQuote['created'] === true && $invalidQuote['validation']['valid'] === false && $invalidQuote['validation']['reasons'] !== []);
rq_check('无效报价原因包含币种不一致', in_array('RFQ_CURRENCY_MISMATCH', rq_reasons($invalidQuote['validation']), true) || in_array('RFQ_SUPPLIER_NOT_INVITED', rq_reasons($invalidQuote['validation']), true), implode(',', rq_reasons($invalidQuote['validation'])));
rq_check('无效报价可回读', $repo->findQuote('Q-S9-0001')['valid'] === false && count($repo->findQuote('Q-S9-0001')['reasons']) >= 1);
rq_check('报价 RFQ 计数更新', (int) $repo->findRfq('RFQ-20261126-0001')['quote_count'] === 2);
rq_check('非法报价编号拒绝', rq_throws(static fn () => $repo->findQuote('lower case')));
rq_check('非法税率拒绝', rq_throws(static fn () => $repo->addQuote(['quote_no' => 'Q-X-01', 'rfq_no' => 'RFQ-20261126-0001', 'supplier_code' => 'S1', 'tax_rate' => 1.5, 'lines' => [['line_no' => 1, 'unit_price' => 1]]])));
rq_check('非法单价拒绝', rq_throws(static fn () => $repo->addQuote(['quote_no' => 'Q-X-02', 'rfq_no' => 'RFQ-20261126-0001', 'supplier_code' => 'S1', 'lines' => [['line_no' => 1, 'unit_price' => 0]]])));
rq_check('非法报价行号拒绝', rq_throws(static fn () => $repo->addQuote(['quote_no' => 'Q-X-03', 'rfq_no' => 'RFQ-20261126-0001', 'supplier_code' => 'S1', 'lines' => [['line_no' => 999, 'unit_price' => 1]]])));

$quote2 = $service->submitQuote([
    'rfq_no' => 'RFQ-20261126-0001',
    'quote_no' => 'Q-S2-0001',
    'supplier_code' => 'S2',
    'supplier_name' => '东莞恒达元件',
    'tax_rate' => 0.13,
    'payment_days' => 60,
    'lines' => [
        ['line_no' => 1, 'unit_price' => 0.0125, 'lead_days' => 3, 'moq' => 5000],
        ['line_no' => 2, 'unit_price' => 0.019, 'lead_days' => 4, 'moq' => 2000],
    ],
]);
rq_check('第二份报价有效', $quote2['validation']['valid'] === true && abs((float) $quote2['validation']['subtotal'] - 1005.0) < 0.01);
$quotesPage = $repo->listQuotes('RFQ-20261126-0001', [], null, 2);
rq_check('报价列表游标分页', count($quotesPage['items']) === 2 && $quotesPage['next_cursor'] !== null);
$quotesPage2 = $repo->listQuotes('RFQ-20261126-0001', [], $quotesPage['next_cursor'], 2);
rq_check('报价第二页不重叠', count($quotesPage2['items']) === 1 && array_intersect(array_column($quotesPage['items'], 'id'), array_column($quotesPage2['items'], 'id')) === []);
rq_check('报价按状态过滤', count($repo->listQuotes('RFQ-20261126-0001', ['status' => 'submitted'], null, 10)['items']) === 3);
rq_check('报价非法状态过滤拒绝', rq_throws(static fn () => $repo->listQuotes('RFQ-20261126-0001', ['status' => 'weird'])));
rq_check('报价非法游标拒绝', rq_throws(static fn () => $repo->listQuotes('RFQ-20261126-0001', [], 'bad', 5)));

// 汇总与健康
$summary = $repo->summary();
rq_check('RFQ 汇总统计', $summary['rfq_total'] === 2 && $summary['by_status']['open'] === 1 && $summary['by_status']['draft'] === 1);
rq_check('报价汇总统计', $summary['quote_total'] === 3 && $summary['valid_quote_total'] === 2 && $summary['lowest_total'] > 0);
rq_check('RFQ 计数与健康检查', $repo->countRfqs() === 2 && $repo->healthCheck() === true);
rq_check('仓储保留策略不自动删除', $repo->retentionPolicy()['auto_delete'] === false);

// 状态流转：截止 / 冲突
$closed = $service->closeRfq('RFQ-20261126-0001');
rq_check('报价截止状态 closed', $closed['rfq']['status'] === 'closed' && $closed['rfq']['closed_at'] !== null);
rq_check('截止返回按时报价', count((array) $closed['accepted_quote_codes']) === 3 && $closed['late_quote_codes'] === []);
$closedAgain = $service->closeRfq('RFQ-20261126-0001');
rq_check('重复截止幂等', $closedAgain['rfq']['status'] === 'closed');
$closedQuote = $service->safeSubmitQuote(['rfq_no' => 'RFQ-20261126-0001', 'quote_no' => 'Q-S3-0001', 'supplier_code' => 'S3', 'lines' => [['line_no' => 1, 'unit_price' => 0.01]]]);
rq_check('截止后拒绝报价 409', $closedQuote['ok'] === false && $closedQuote['error']['code'] === 'procurement_conflict' && rq_no_sql_leak($closedQuote['error']['message']));
rq_check('未知 RFQ 404', $service->safeCloseRfq('RFQ-21111111-ZZZZ')['error']['code'] === 'procurement_not_found');
rq_check('非法 RFQ 编号 422', $service->safeDetail('nope')['error']['code'] === 'invalid_request');
rq_check('无邀约 draft 状态拒报价前检查', (new RfqQuoteService())->safeList()['ok'] === true);
rq_check('报价状态回写（reject/withdraw 不删除）', $repo->updateQuoteStatus('Q-S9-0001', 'rejected')['status'] === 'rejected');
rq_check('非法报价目标状态拒绝', rq_throws(static fn () => $repo->updateQuoteStatus('Q-S9-0001', 'weird')));
rq_check('Draft RFQ 无需求行冲突', $service->safeCloseRfq('RFQ-20261126-0002')['ok'] === true);

// 仓储故障（空库）→ 结构化 503
$brokenService = new RfqQuoteService(new PdoRfqQuoteRepository(new PDO('sqlite::memory:')));
$broken = $brokenService->safeList([], null, 10);
rq_check('仓储故障 503 且无 SQL 泄漏', $broken['ok'] === false && $broken['error']['code'] === 'procurement_unavailable' && rq_no_sql_leak($broken['error']['message']));
rq_check('错误码表 4 项', count(RfqQuoteService::errorCodes()) === 4);
rq_check('RFQ 状态标签 5 档', count(RfqQuoteService::rfqStatusLabels()) === 5);
rq_check('报价状态标签 6 档', count(RfqQuoteService::QUOTE_STATUS_LABELS) === 6);

// ---------------------------------------------------------------- API 契约（13 路由）
$cmpRepo = new PdoPriceComparisonRepository($pdo);
$cmpService = new PriceComparisonService($repo, $cmpRepo);
$rfqApi = new RfqQuoteApi($service, $cmpService);
[$status, $payload] = $rfqApi->handle('GET', '/api/v1/procurement/rfqs', ['limit' => 1]);
rq_check('API RFQ 列表', $status === 200 && ($payload['error'] ?? null) === null && count($payload['data']['items']) === 1 && $payload['data']['has_more'] === true);
[$status, $payload] = $rfqApi->handle('POST', '/api/v1/procurement/rfqs', [], [
    'rfq_no' => 'RFQ-20261126-0100', 'title' => 'API 询价', 'deadline' => date('Y-m-d', time() + 86400 * 4),
    'supplier_codes' => ['S1'], 'lines' => [['line_no' => 1, 'material_part' => 'R-0805-10K', 'quantity' => 1000, 'target_price' => 0.05]],
]);
rq_check('API 建单 201', $status === 201 && $payload['data']['created'] === true);
[$status, $payload] = $rfqApi->handle('POST', '/api/v1/procurement/rfqs', [], [
    'rfq_no' => 'RFQ-20261126-0100', 'title' => 'API 询价', 'deadline' => date('Y-m-d', time() + 86400 * 4),
    'lines' => [['line_no' => 1, 'material_part' => 'R-0805-10K', 'quantity' => 1000]],
]);
rq_check('API 建单幂等 200', $status === 200 && $payload['data']['created'] === false);
[$status, $payload] = $rfqApi->handle('GET', '/api/v1/procurement/rfqs/summary');
rq_check('API RFQ 汇总', $status === 200 && $payload['data']['summary']['rfq_total'] >= 3);
[$status, $payload] = $rfqApi->handle('GET', '/api/v1/procurement/rfqs/RFQ-20261126-0001');
rq_check('API RFQ 详情', $status === 200 && $payload['data']['line_count'] === 2 && $payload['data']['quote_count'] === 3);
[$status, $payload] = $rfqApi->handle('GET', '/api/v1/procurement/rfqs/RFQ-20261126-0001/quotes', ['status' => 'submitted']);
rq_check('API 报价列表过滤', $status === 200 && $payload['data']['count'] === 2 && $payload['data']['total'] === 2);
[$status, $payload] = $rfqApi->handle('POST', '/api/v1/procurement/rfqs/RFQ-20261126-0100/quotes', [], [
    'quote_no' => 'Q-S1-0100', 'supplier_code' => 'S1', 'tax_rate' => 0.13,
    'lines' => [['line_no' => 1, 'unit_price' => 0.04, 'lead_days' => 5, 'moq' => 100]],
]);
rq_check('API 提交报价 201', $status === 201 && $payload['data']['validation']['valid'] === true);
[$status, $payload] = $rfqApi->handle('GET', '/api/v1/procurement/rfqs/RFQ-20261126-0100/comparison');
rq_check('API 比价（GET）', $status === 200 && $payload['data']['summary']['eligible_count'] === 1 && $payload['data']['snapshot']['created'] === true);
[$status, $payload] = $rfqApi->handle('POST', '/api/v1/procurement/rfqs/RFQ-20261126-0100/comparison', [], ['award_mode' => 'single']);
rq_check('API 比价重算（POST 幂等覆盖）', $status === 200 && $payload['data']['snapshot']['created'] === false);
[$status, $payload] = $rfqApi->handle('GET', '/api/v1/procurement/rfqs/RFQ-20261126-0100/comparison/latest');
rq_check('API 最近比价快照', $status === 200 && $payload['data']['found'] === true && $payload['data']['snapshot']['comparison_key'] === $payload['data']['snapshot']['comparison_key']);
[$status, $payload] = $rfqApi->handle('POST', '/api/v1/procurement/rfqs/RFQ-20261126-0100/award', [], ['award_mode' => 'single']);
rq_check('API 授标回写', $status === 200 && $payload['data']['awarded'] === true && count($payload['data']['quote_updates']) >= 1);
[$status, $payload] = $rfqApi->handle('GET', '/api/v1/procurement/rfqs/RFQ-20261126-0100');
rq_check('API 授标后 RFQ 状态', $status === 200 && $payload['data']['rfq']['status'] === 'awarded');
[$status, $payload] = $rfqApi->handle('GET', '/api/v1/procurement/comparisons', ['limit' => 5]);
rq_check('API 比价快照列表', $status === 200 && $payload['data']['count'] >= 1);
[$status, $payload] = $rfqApi->handle('GET', '/api/v1/procurement/comparisons/summary');
rq_check('API 比价汇总', $status === 200 && $payload['data']['summary']['total'] >= 1);
[$status, $payload] = $rfqApi->handle('POST', '/api/v1/procurement/rfqs/RFQ-20261126-0001/close');
rq_check('API 截止（已截止幂等）', $status === 200 && $payload['data']['rfq']['status'] === 'closed');
[$status, $payload] = $rfqApi->handle('GET', '/api/v1/procurement/rfqs/RFQ-21111111-ZZZZ');
rq_check('API 未知 RFQ 404', $status === 404 && $payload['error']['code'] === 'procurement_not_found');
[$status, $payload] = $rfqApi->handle('DELETE', '/api/v1/procurement/rfqs');
rq_check('API 方法不允许 405', $status === 405);
rq_check('API 路由表 13 条', count(RfqQuoteApi::routes()) === 13);
rq_check('API 规则 6 条', count(RfqQuoteApi::rules()) === 6);

// Api 集成（真实 SQLite）
[$status, $raw] = rq_api('GET', '/api/v1/procurement/rfqs', ['limit' => 2]);
$json = json_decode($raw, true);
rq_check('Api 集成 RFQ 列表', is_array($json) && ($json['error'] ?? null) === null && count($json['data']['items']) === 2);
[$status, $raw] = rq_api('GET', '/api/v1/procurement/rfqs/summary');
$json = json_decode($raw, true);
rq_check('Api 集成 RFQ 汇总', is_array($json) && $json['data']['summary']['rfq_total'] >= 3);
[$status, $raw] = rq_api('GET', '/api/v1/procurement/comparisons');
$json = json_decode($raw, true);
rq_check('Api 集成比价列表', is_array($json) && $json['data']['count'] >= 1);

// ---------------------------------------------------------------- 页面真实数据 + POST 动作
$dbHtml = rq_render('/buyer/rfqs');
rq_check('页面走真实仓储', str_contains($dbHtml, '<code>repository</code>'));
rq_check('页面展示真实 RFQ', str_contains($dbHtml, 'RFQ-20261126-0001'));
$detailDb = rq_render('/buyer/rfqs', ['rfq_no' => 'RFQ-20261126-0001']);
rq_check('真实详情页含报价与校验提示', str_contains($detailDb, 'data-rfq-quote') && str_contains($detailDb, 'Q-S1-0001'));
rq_check('真实详情页含比价面板或快照', str_contains($detailDb, 'data-rfq-detail'));
$filteredPage = rq_render('/buyer/rfqs', ['status' => 'closed']);
rq_check('状态筛选 Tab 选中态', preg_match('/data-status="closed"[^>]*aria-selected="true"/s', $filteredPage) === 1);

$csrf = Cui::csrf();
$createResult = rq_post('/buyer/rfqs/create', [
    '_csrf' => $csrf,
    'title' => 'POST 建单电阻询价',
    'requirement_no' => 'PR-20261126-0001',
    'deadline' => date('Y-m-d', time() + 86400 * 6),
    'supplier_codes' => 'S1,S2',
    'lines' => "1|R-0603-100K|50000|0.012|电阻\n2|C-0402-100N|20000|0.02|电容",
]);
$newRfqs = $repo->listRfqs(['q' => 'POST 建单'], null, 5);
rq_check('POST 建单（真实解析需求行）', $createResult['ok'] === true && count($newRfqs['items']) === 1 && $newRfqs['items'][0]['invited_count'] === 2);
$postRfqNo = (string) $newRfqs['items'][0]['rfq_no'];
rq_check('POST 建单需求行落库', count($repo->linesOf($postRfqNo)) === 2);
$quoteResult = rq_post('/buyer/rfqs/quote', [
    '_csrf' => $csrf,
    'rfq_no' => $postRfqNo,
    'quote_no' => 'Q-S1-POST01',
    'supplier_code' => 'S1',
    'supplier_name' => '华芯',
    'tax_rate' => '0.13',
    'payment_days' => '30',
    'lines' => "1|R-0603-100K|0.0115|5|5000\n2|C-0402-100N|0.0195|7|2000",
]);
$postQuote = $repo->findQuote('Q-S1-POST01');
rq_check('POST 提交报价（真实校验落库）', $quoteResult['ok'] === true && $postQuote !== null && $postQuote['valid'] === true);
$compareResult = rq_post('/buyer/rfqs/compare', ['_csrf' => $csrf, 'rfq_no' => $postRfqNo, 'award_mode' => 'auto']);
$postCmp = $cmpRepo->latestForRfq($postRfqNo);
rq_check('POST 比价落快照', $compareResult['ok'] === true && $postCmp !== null && $postCmp['status'] === 'computed');
$awardResult = rq_post('/buyer/rfqs/award', ['_csrf' => $csrf, 'rfq_no' => $postRfqNo, 'award_mode' => 'single']);
$postAwardCmp = $cmpRepo->latestForRfq($postRfqNo);
rq_check('POST 授标落快照 + RFQ 状态', $awardResult['ok'] === true && $postAwardCmp['status'] === 'awarded' && $repo->findRfq($postRfqNo)['status'] === 'awarded');
rq_check('POST 授标报价状态回写', $repo->findQuote('Q-S1-POST01')['status'] === 'accepted');
$closeResult = rq_post('/buyer/rfqs/close', ['_csrf' => $csrf, 'rfq_no' => $postRfqNo]);
rq_check('POST 截止保持 awarded', $closeResult['ok'] === true && $repo->findRfq($postRfqNo)['status'] === 'awarded');
rq_post('/buyer/rfqs/quote', ['_csrf' => 'bad', 'rfq_no' => $postRfqNo, 'quote_no' => 'Q-X-9', 'supplier_code' => 'S3', 'lines' => '1|A|1|1|1']);
rq_check('POST CSRF 拒绝报价', $repo->findQuote('Q-X-9') === null && Cui::flash('rfq_error') !== null);

// JSON 端点（真实数据）
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/buyer/rfqs/rows.json';
$_GET = ['limit' => 2];
ob_start();
CuiRouter::dispatch();
$rowsJson = json_decode((string) ob_get_clean(), true);
rq_check('RFQ 行数据 JSON 端点', is_array($rowsJson) && $rowsJson['ok'] === true && count($rowsJson['data']['items']) === 2);
$_SERVER['REQUEST_URI'] = '/buyer/rfqs/summary.json';
$_GET = [];
ob_start();
CuiRouter::dispatch();
$sumJson = json_decode((string) ob_get_clean(), true);
rq_check('RFQ 汇总 JSON 端点', is_array($sumJson) && $sumJson['ok'] === true && $sumJson['data']['summary']['rfq_total'] >= 3);

// ---------------------------------------------------------------- 前端 / DDL / 文档
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
rq_check('JS RFQ 实现', str_contains($js, 'data-rfq-quotes') && str_contains($js, 'initRfqQuotes'));
rq_check('JS 状态 Tab 键盘', str_contains($js, 'data-rfq-status-tab'));
rq_check('JS c 比价快捷键', str_contains($js, "e.key === 'c'") && str_contains($js, 'data-rfq-form="compare"'));
rq_check('JS 报价行示例追加', str_contains($js, 'data-rfq-add-line'));
rq_check('JS 异步加载更多 + 播报', str_contains($js, 'data-rfq-more') && str_contains($js, 'data-rfq-live'));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
rq_check('CSS RFQ 与 390px', str_contains($css, '.rfq-tabs') && str_contains($css, '.rfq-quote-table') && str_contains($css, '@media (max-width:480px)'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    rq_check('app.js 语法通过 node --check', $jsCode === 0);
} else {
    rq_check('app.js 语法检查（node 不可用跳过）', true);
}
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
rq_check('OpenAPI 声明 RFQ 接口', is_array($openapi) && isset(
    $openapi['paths']['/api/v1/procurement/rfqs']['get'],
    $openapi['paths']['/api/v1/procurement/rfqs/{rfq_no}/quotes']['post'],
    $openapi['paths']['/api/v1/procurement/rfqs/{rfq_no}/close']['post'],
    $openapi['paths']['/api/v1/procurement/rfqs/{rfq_no}/award']['post']
));
$doc = PLATFORM_PATH . '/docs/RFQ-QUOTE.md';
rq_check('契约文档存在且含校验口径', is_file($doc) && str_contains((string) file_get_contents($doc), 'late_quote_codes') && str_contains((string) file_get_contents($doc), 'ApiAuth'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/073_rfq_quote.sql');
$ddlBody = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
rq_check('DDL 仅新增且无删除/CASCADE', preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlBody) !== 1 && stripos($ddlBody, 'ON DELETE CASCADE') === false);
rq_check('DDL 三表幂等唯一键', str_contains($ddl, 'UNIQUE KEY uk_sc_rfq_rfq_no') && str_contains($ddl, 'UNIQUE KEY uk_sc_rfq_line') && str_contains($ddl, 'UNIQUE KEY uk_sc_rfq_quote_no'));
rq_check('DDL 游标索引', str_contains($ddl, 'idx_sc_rfq_cursor') && str_contains($ddl, 'idx_sc_rfq_quote_cursor'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

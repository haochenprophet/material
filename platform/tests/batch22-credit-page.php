<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #22 · M05 信用与账期（页面 / 交互 + API 扩展）
 *
 * 覆盖：页面四态/语义/390px/键盘/账龄分桶、财务权限、真实 POST 动作（CSRF）、
 *      页面 JSON 端点、表未就绪 GET 200 空数据（不 503）、新 API 6 路由
 *      （events/adjust-limit/freeze/unfreeze/repay/aging）、JS/CSS/文档/OpenAPI。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');
putenv('AUTH_SOURCE=demo');

$pass = 0;
$fail = 0;
function cp2_check(string $label, bool $ok, string $detail = ''): void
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
function cp2_render(string $path, array $query = [], string $account = 'finance@demo'): string
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_GET = $query;
    Auth::attempt($account, 'demo123');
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
function cp2_post(string $path, array $post, string $account = 'finance@demo'): array
{
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_GET = [];
    $_POST = $post;
    Auth::attempt($account, 'demo123');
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
function cp2_api(string $method, string $path, array $query = [], ?array $body = null): array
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

echo 'Batch22 信用与账期页面 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 页面（财务账号，无数据库演示）
$html = cp2_render('/finance/credit');
cp2_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
cp2_check('页面单一 h1', substr_count($html, '<h1') === 1);
cp2_check('页面标题', str_contains($html, '信用与账期'));
cp2_check('KPI 五项', substr_count($html, 'data-kpi="') === 5);
cp2_check('状态 Tab 五档 + tablist', substr_count($html, 'data-credit-status-tab') === 5 && str_contains($html, 'role="tablist"'));
cp2_check('结果区 aria-busy + 预留高度', str_contains($html, 'data-credit-results') && str_contains($html, 'aria-busy="false"') && str_contains($html, 'min-height:520px'));
cp2_check('表格语义 caption + scope', str_contains($html, '<caption class="sr-only">信用账户列表') && substr_count($html, 'scope="col"') === 11);
cp2_check('加载态骨架存在', str_contains($html, 'data-credit-skeleton'));
cp2_check('live region', str_contains($html, 'data-credit-live') && str_contains($html, 'aria-live="polite"'));
cp2_check('账龄分桶区块', str_contains($html, 'data-credit-aging') && str_contains($html, '31-60 天'));
cp2_check('演示数据源标记', str_contains($html, '<code>demo</code>'));
cp2_check('开户表单 POST + CSRF', str_contains($html, 'action="/finance/credit/create"') && str_contains($html, 'name="_csrf"'));
cp2_check('列表行可聚焦', substr_count($html, 'data-credit-row') >= 3);
$detailHtml = cp2_render('/finance/credit', ['account_no' => 'CR-20261126-0002']);
cp2_check('逾期详情区 + 还款表单 + 调额表单', str_contains($detailHtml, 'data-credit-detail') && str_contains($detailHtml, 'data-credit-form="repay"') && str_contains($detailHtml, 'data-credit-adjust-form'));
$buyerHtml = cp2_render('/finance/credit', [], 'buyer@demo');
cp2_check('买家无 settlement.view → 403', str_contains($buyerHtml, '没有权限') && str_contains($buyerHtml, '<html'));
$adminHtml = cp2_render('/finance/credit', [], 'admin@demo');
cp2_check('管理员可访问（* 权限）', str_contains($adminHtml, '信用与账期'));

// ---------------------------------------------------------------- 视图模型四态
$model = CreditAccountPageData::build(CreditAccountPageData::demoDashboard());
cp2_check('ready 态 + 行数', $model['state'] === 'ready' && $model['count'] === 4);
cp2_check('四态声明', CreditAccountPageData::states() === ['ready', 'loading', 'empty', 'error']);
cp2_check('空态', CreditAccountPageData::build(CreditAccountPageData::emptyDashboard())['state'] === 'empty');
$loading = CreditAccountPageData::build(CreditAccountPageData::demoDashboard(), [], ['state' => 'loading']);
cp2_check('加载态 aria-busy', $loading['loading'] === true && $loading['aria']['busy'] === 'true');
$error = CreditAccountPageData::build(CreditAccountPageData::emptyDashboard(), [], ['state' => 'error', 'error' => '信用服务不可用']);
cp2_check('错误态可重试', $error['state'] === 'error' && $error['error'] === '信用服务不可用' && $error['notice_text'] !== '');
cp2_check('390px 预算通过', $model['layout']['viewport_ok'] === true && $model['layout']['viewport_issues'] === []);
cp2_check('移动端转卡片 + 防抖动', $model['layout']['table_to_cards'] === true && $model['layout']['layout_shift_guard'] === true && $model['layout']['css_min_height'] === '520px');
cp2_check('键盘映射 10 键', count(CreditAccountPageData::keyboardMap()) === 10 && CreditAccountPageData::keyboardMap()['f'] === 'freeze' && CreditAccountPageData::keyboardMap()['r'] === 'repay');
cp2_check('规则 6 条', count(CreditAccountPageData::rules()) === 6);
cp2_check('风险标签三档', count(CreditAccountService::riskLabels()) === 3);

// ---------------------------------------------------------------- 表未就绪：GET 200 空数据（不 503）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch22');
putenv('DB_PASS=');
Auth::attempt('finance@demo', 'demo123');
[$code, $raw] = cp2_api('GET', '/api/v1/credit/accounts');
$json = json_decode($raw, true);
cp2_check('表未就绪 GET /credit/accounts 200 空数据', $code === 200 && is_array($json) && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
[$code, $raw] = cp2_api('GET', '/api/v1/credit/accounts/summary');
$json = json_decode($raw, true);
cp2_check('表未就绪 GET summary 200', $code === 200 && ($json['error'] ?? null) === null && (int) ($json['data']['summary']['total'] ?? -1) === 0);
[$code, $raw] = cp2_api('GET', '/api/v1/credit/aging');
$json = json_decode($raw, true);
cp2_check('表未就绪 GET aging 200 空账龄', $code === 200 && ($json['error'] ?? null) === null && (int) ($json['data']['total_accounts'] ?? -1) === 0);
[$code, $raw] = cp2_api('GET', '/api/v1/credit/accounts/CR-20261126-0001/events');
$json = json_decode($raw, true);
cp2_check('表未就绪 GET events 200 空事件', $code === 200 && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
$degradedRows = cp2_render('/finance/credit/rows.json');
$rowsJson = json_decode($degradedRows, true);
cp2_check('表未就绪页面 rows.json 200 空数据', is_array($rowsJson) && $rowsJson['ok'] === true && $rowsJson['data']['items'] === []);
$degradedPage = cp2_render('/finance/credit');
cp2_check('表未就绪页面仍 200 且错态可见', str_contains($degradedPage, '<html') && str_contains($degradedPage, 'data-credit-error'));

// ---------------------------------------------------------------- 仓储 + 服务（SQLite）
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_trade_credit_account (id INTEGER PRIMARY KEY AUTOINCREMENT, account_no TEXT NOT NULL UNIQUE, buyer_id INTEGER NOT NULL DEFAULT 0, buyer_name TEXT NOT NULL DEFAULT \'\', org_name TEXT NOT NULL DEFAULT \'\', credit_limit REAL NOT NULL DEFAULT 0, used_amount REAL NOT NULL DEFAULT 0, due_days INTEGER NOT NULL DEFAULT 30, status TEXT NOT NULL DEFAULT \'active\', risk_level TEXT NOT NULL DEFAULT \'low\', score INTEGER NOT NULL DEFAULT 600, currency TEXT NOT NULL DEFAULT \'CNY\', dedupe_key TEXT UNIQUE, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, opened_at TEXT, frozen_at TEXT, overdue_at TEXT, closed_at TEXT, last_repay_at TEXT)');
$pdo->exec('CREATE TABLE sc_trade_credit_event (id INTEGER PRIMARY KEY AUTOINCREMENT, account_no TEXT NOT NULL, event_type TEXT NOT NULL, amount REAL NOT NULL DEFAULT 0, from_status TEXT NOT NULL DEFAULT \'\', to_status TEXT NOT NULL DEFAULT \'\', message TEXT NOT NULL DEFAULT \'\', actor TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT NOT NULL UNIQUE, occurred_at TEXT NOT NULL)');
$repo = new PdoCreditAccountRepository($pdo);
$service = new CreditAccountService($repo);

$open = $service->open(['account_no' => 'CR-20261126-0001', 'buyer_name' => '李采购', 'org_name' => '深圳华芯电子有限公司', 'credit_limit' => 200000, 'used_amount' => 68000, 'due_days' => 45, 'risk_level' => 'low', 'score' => 782]);
cp2_check('开户成功', $open['created'] === true && $open['account']['available_amount'] === 132000.0);
$openB = $service->open(['account_no' => 'CR-20261126-0002', 'credit_limit' => 120000, 'used_amount' => 118000, 'due_days' => 60, 'risk_level' => 'high', 'score' => 512]);
$service->open(['account_no' => 'CR-20261126-0003', 'credit_limit' => 500000, 'used_amount' => 90000, 'due_days' => 90, 'risk_level' => 'medium', 'score' => 641]);

// 新增 6 API：events / adjust-limit / freeze / unfreeze / repay / aging
$api = new CreditAccountApi($service);
[$status, $payload] = $api->handle('GET', '/api/v1/credit/accounts/CR-20261126-0001/events', ['limit' => 2]);
cp2_check('API 事件时间线', $status === 200 && count($payload['data']['items']) === 1);
[$status, $payload] = $api->handle('POST', '/api/v1/credit/accounts/CR-20261126-0001/adjust-limit', [], ['credit_limit' => 250000, 'actor' => 'api']);
cp2_check('API 调整额度', $status === 200 && (float) $payload['data']['account']['credit_limit'] === 250000.0);
[$status, $payload] = $api->handle('POST', '/api/v1/credit/accounts/CR-20261126-0002/adjust-limit', [], ['credit_limit' => 100000]);
cp2_check('API 调额低于已用 422', $status === 422 && $payload['error']['code'] === 'invalid_request');
[$status, $payload] = $api->handle('POST', '/api/v1/credit/accounts/CR-20261126-0001/repay', [], ['amount' => 8000, 'actor' => 'api']);
cp2_check('API 还款', $status === 200 && abs((float) $payload['data']['account']['used_amount'] - 60000.0) < 0.01 && $payload['data']['to_status'] === 'active');
[$status, $payload] = $api->handle('POST', '/api/v1/credit/accounts/CR-20261126-0001/freeze', [], ['actor' => 'api']);
cp2_check('API 冻结', $status === 200 && $payload['data']['to_status'] === 'frozen');
[$status, $payload] = $api->handle('POST', '/api/v1/credit/accounts/CR-20261126-0001/unfreeze', [], []);
cp2_check('API 解冻', $status === 200 && $payload['data']['to_status'] === 'active');
[$status, $payload] = $api->handle('GET', '/api/v1/credit/aging');
cp2_check('API 账龄分析', $status === 200 && count($payload['data']['buckets']) === 4 && (int) $payload['data']['buckets']['31-60']['accounts'] === 2);
[$status, $payload] = $api->handle('POST', '/api/v1/credit/accounts/CR-20261126-0001/repay', [], ['amount' => 999999]);
cp2_check('API 超额还款 422', $status === 422 && $payload['error']['code'] === 'invalid_request');
[$status, $payload] = $api->handle('GET', '/api/v1/credit/accounts/CR-20991231-ZZZZ');
cp2_check('API 未知账户 404', $status === 404 && $payload['error']['code'] === 'procurement_not_found');
[$status, $payload] = $api->handle('DELETE', '/api/v1/credit/aging');
cp2_check('API 方法不允许 405', $status === 405);
cp2_check('API 路由表 10 条', count(CreditAccountApi::routes()) === 10);
cp2_check('API 规则 8 条', count(CreditAccountApi::rules()) === 8);

// Api 集成
[$code, $raw] = cp2_api('GET', '/api/v1/credit/aging');
$json = json_decode($raw, true);
cp2_check('Api 集成账龄', $code === 200 && ($json['error'] ?? null) === null && count($json['data']['buckets']) === 4);
[$code, $raw] = cp2_api('GET', '/api/v1/credit/accounts/CR-20261126-0001/events', ['limit' => 5]);
$json = json_decode($raw, true);
cp2_check('Api 集成事件', $code === 200 && ($json['error'] ?? null) === null && count($json['data']['items']) >= 2);

// ---------------------------------------------------------------- 页面真实数据 + POST
cp2_check('页面走真实仓储', str_contains(cp2_render('/finance/credit'), '<code>repository</code>'));
$csrf = Cui::csrf();
$result = cp2_post('/finance/credit/create', ['_csrf' => $csrf, 'buyer_name' => '佛山陶瓷科技', 'org_name' => '佛山陶瓷科技有限公司', 'credit_limit' => '80000', 'used_amount' => '0', 'due_days' => '30', 'risk_level' => 'low', 'score' => '705']);
$newAccounts = $repo->listAccounts(['q' => '佛山'], null, 5);
cp2_check('POST 表单开户', $result['ok'] === true && count($newAccounts['items']) === 1);
cp2_post('/finance/credit/action', ['_csrf' => 'wrong-token', 'account_no' => 'CR-20261126-0002', 'action' => 'freeze']);
cp2_check('POST CSRF 拒绝', Cui::flash('credit_error') !== null);

// Json 端点
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/finance/credit/rows.json';
$_GET = ['limit' => 2];
ob_start();
CuiRouter::dispatch();
$rowsJson = json_decode((string) ob_get_clean(), true);
cp2_check('行数据 JSON 端点', is_array($rowsJson) && $rowsJson['ok'] === true && count($rowsJson['data']['items']) === 2);
$_SERVER['REQUEST_URI'] = '/finance/credit/summary.json';
$_GET = [];
ob_start();
CuiRouter::dispatch();
$sumJson = json_decode((string) ob_get_clean(), true);
cp2_check('汇总 JSON 端点', is_array($sumJson) && $sumJson['ok'] === true && $sumJson['data']['summary']['total'] >= 4);

// ---------------------------------------------------------------- 前端 / 文档 / OpenAPI
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/trade.js');
$coreJs = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
cp2_check('JS 信用页面实现', str_contains($js, 'data-credit') && str_contains($js, 'initCredit'));
cp2_check('JS 状态 Tab 键盘', str_contains($js, 'data-credit-status-tab') && str_contains($coreJs, "e.key === 'ArrowRight'"));
cp2_check('JS 加载更多 + 播报', str_contains($js, 'data-credit-more') && str_contains($js, 'data-credit-live'));
cp2_check('JS 键盘 f/u/r 动作', str_contains($js, "f: 'freeze'") && str_contains($js, "u: 'unfreeze'") && str_contains($js, "r: 'repay'"));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
cp2_check('CSS 信用与 390px', str_contains($css, '.cr-tabs') && str_contains($css, '.cr-aging-grid') && str_contains($css, '@media (max-width:480px)'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/trade.js') . ' 2>&1', $tradeOut, $tradeCode);
    cp2_check('app.js + trade.js 语法通过 node --check', $jsCode === 0 && $tradeCode === 0);
} else {
    cp2_check('app.js + trade.js 语法检查（node 不可用跳过）', true);
}
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
cp2_check('OpenAPI 声明信用 9 路径', is_array($openapi) && count(array_filter(array_keys((array) $openapi['paths']), static fn (string $p): bool => str_starts_with($p, '/api/v1/credit/'))) === 9);
$doc = PLATFORM_PATH . '/docs/CREDIT-ACCOUNT.md';
$docText = is_file($doc) ? (string) file_get_contents($doc) : '';
cp2_check('契约文档含页面与 10 路由', str_contains($docText, '10 个路由') && str_contains($docText, '/finance/credit/rows.json'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

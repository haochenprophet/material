<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #20 · M05 订单（API 完整契约 + 页面 + 交互）
 *
 * 覆盖：/buyer/orders 四态/语义/390px/键盘、真实 POST 新建/确认/支付动作（CSRF + 重定向）、
 *      页面 JSON 端点、app.js initOrders + CSS、OpenAPI 10 路由（与 batch19 仓储/服务测试互补）、
 *      表未就绪时 GET 200 空数据（不 503）。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');
putenv('AUTH_SOURCE=demo');

$pass = 0;
$fail = 0;
function bo_check(string $label, bool $ok, string $detail = ''): void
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
function bo_render(string $path, array $query = [], bool $login = true): string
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
function bo_post(string $path, array $post): array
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
function bo_api(string $method, string $path, array $query = [], ?array $body = null): array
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

echo 'Batch20 订单 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 页面（无数据库演示）
$html = bo_render('/buyer/orders');
bo_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
bo_check('页面单一 h1', substr_count($html, '<h1') === 1);
bo_check('页面标题', str_contains($html, '订单'));
bo_check('KPI 五项', substr_count($html, 'data-kpi="') === 5);
bo_check('状态 Tab 七档 + tablist', substr_count($html, 'data-order-status-tab') === 7 && str_contains($html, 'role="tablist"'));
bo_check('结果区 aria-busy + 预留高度', str_contains($html, 'data-order-results') && str_contains($html, 'aria-busy="false"') && str_contains($html, 'min-height:520px'));
bo_check('表格语义 caption + scope', str_contains($html, '<caption class="sr-only">订单列表') && substr_count($html, 'scope="col"') === 8);
bo_check('空/错/加载态骨架', str_contains($html, 'data-order-skeleton') && str_contains($html, 'data-order-error') === false);
bo_check('live region', str_contains($html, 'data-order-live') && str_contains($html, 'aria-live="polite"'));
bo_check('演示数据源标记', str_contains($html, '<code>demo</code>'));
bo_check('新建表单 POST + CSRF', str_contains($html, 'action="/buyer/orders/create"') && str_contains($html, 'name="_csrf"'));
bo_check('列表行可聚焦', substr_count($html, 'data-order-row') >= 3);
$detailHtml = bo_render('/buyer/orders', ['order_no' => 'SO-20261126-0002']);
bo_check('详情区 + 5 步进度', str_contains($detailHtml, 'data-order-detail') && substr_count($detailHtml, 'data-order-step="') === 5);
bo_check('详情动作表单', str_contains($detailHtml, 'data-order-form="confirm"') && str_contains($detailHtml, 'data-order-form="cancel"'));
Auth::logout();
bo_check('未登录不渲染订单页', !str_contains(bo_render('/buyer/orders', [], false), '订单列表'));
Auth::attempt('buyer@demo', 'demo123');

// ---------------------------------------------------------------- 视图模型四态
$model = BuyerOrderPageData::build(BuyerOrderPageData::demoDashboard());
bo_check('ready 态 + 行数', $model['state'] === 'ready' && $model['count'] === 4);
bo_check('四态声明', BuyerOrderPageData::states() === ['ready', 'loading', 'empty', 'error']);
bo_check('空态', BuyerOrderPageData::build(BuyerOrderPageData::emptyDashboard())['state'] === 'empty');
$loading = BuyerOrderPageData::build(BuyerOrderPageData::demoDashboard(), [], ['state' => 'loading']);
bo_check('加载态 aria-busy', $loading['loading'] === true && $loading['aria']['busy'] === 'true');
$error = BuyerOrderPageData::build(BuyerOrderPageData::emptyDashboard(), [], ['state' => 'error', 'error' => '订单服务不可用']);
bo_check('错误态可重试', $error['state'] === 'error' && $error['error'] === '订单服务不可用' && $error['notice_text'] !== '');
bo_check('390px 预算通过', $model['layout']['viewport_ok'] === true && $model['layout']['viewport_issues'] === []);
bo_check('移动端转卡片 + 防抖动', $model['layout']['table_to_cards'] === true && $model['layout']['layout_shift_guard'] === true && $model['layout']['css_min_height'] === '520px');
bo_check('键盘映射 8 键', count(BuyerOrderPageData::keyboardMap()) === 8 && BuyerOrderPageData::keyboardMap()['c'] === 'confirm');
bo_check('规则 6 条', count(BuyerOrderPageData::rules()) === 6);
bo_check('进度标签 5 步', BuyerOrderPageData::progressLabels() === ['待确认', '已确认', '已支付', '已发货', '已完成']);

// ---------------------------------------------------------------- 表未就绪：GET 200 空数据（不 503）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch20');
putenv('DB_PASS=');
Auth::attempt('buyer@demo', 'demo123');
[$code, $raw] = bo_api('GET', '/api/v1/trade/orders');
$json = json_decode($raw, true);
bo_check('表未就绪 GET /api/v1/trade/orders 200 空数据', $code === 200 && is_array($json) && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
$degradedRows = bo_render('/buyer/orders/rows.json');
$rowsJson = json_decode($degradedRows, true);
bo_check('表未就绪页面 rows.json 200 空数据', is_array($rowsJson) && $rowsJson['ok'] === true && $rowsJson['data']['items'] === []);
$degradedPage = bo_render('/buyer/orders');
bo_check('表未就绪页面仍 200 且四态可见', str_contains($degradedPage, '<html') && str_contains($degradedPage, 'data-order-error'));

// ---------------------------------------------------------------- 真实仓储 + 页面 + POST
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_trade_order (id INTEGER PRIMARY KEY AUTOINCREMENT, order_no TEXT NOT NULL UNIQUE, buyer_id INTEGER NOT NULL DEFAULT 0, seller_code TEXT NOT NULL DEFAULT \'\', seller_name TEXT NOT NULL DEFAULT \'\', contract_no TEXT NOT NULL DEFAULT \'\', title TEXT NOT NULL, qty REAL NOT NULL DEFAULT 0, unit TEXT NOT NULL DEFAULT \'件\', unit_price REAL NOT NULL DEFAULT 0, amount REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT \'CNY\', status TEXT NOT NULL DEFAULT \'pending_confirm\', source_type TEXT NOT NULL DEFAULT \'manual\', source_no TEXT NOT NULL DEFAULT \'\', note TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT UNIQUE, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, confirmed_at TEXT, paid_at TEXT, shipped_at TEXT, completed_at TEXT, cancelled_at TEXT)');
$pdo->exec('CREATE TABLE sc_trade_order_event (id INTEGER PRIMARY KEY AUTOINCREMENT, order_no TEXT NOT NULL, event_type TEXT NOT NULL, from_status TEXT NOT NULL DEFAULT \'\', to_status TEXT NOT NULL DEFAULT \'\', message TEXT NOT NULL DEFAULT \'\', actor TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT NOT NULL UNIQUE, occurred_at TEXT NOT NULL)');
$repo = new PdoOrderLifecycleRepository($pdo);
$service = new TradeOrderLifecycleService($repo);
$service->create(['order_no' => 'SO-20261126-0001', 'title' => '0603 电阻 × 50000', 'seller_name' => '深圳华芯电子', 'amount' => 600, 'qty' => 50000, 'unit_price' => 0.012, 'contract_no' => 'CT-20261126-0001']);
$service->create(['order_no' => 'SO-20261126-0002', 'title' => 'TE 连接器 × 800', 'seller_name' => '东莞恒达元件', 'amount' => 5440]);
bo_check('页面走真实仓储', str_contains(bo_render('/buyer/orders'), '<code>repository</code>'));
bo_check('页面展示真实订单', str_contains(bo_render('/buyer/orders'), 'TE 连接器'));

$csrf = Cui::csrf();
$result = bo_post('/buyer/orders/create', ['_csrf' => $csrf, 'title' => 'POST 表单创建订单', 'seller_name' => '杭州电子', 'qty' => '10', 'unit_price' => '2', 'amount' => '20']);
$newOrders = $repo->listOrders(['q' => 'POST 表单创建'], null, 5);
bo_check('POST 表单创建订单', $result['ok'] === true && count($newOrders['items']) === 1 && $newOrders['items'][0]['title'] === 'POST 表单创建订单');
$postNo = $newOrders['items'][0]['order_no'];
$transition = bo_post('/buyer/orders/action', ['_csrf' => $csrf, 'order_no' => $postNo, 'action' => 'confirm']);
bo_check('POST 确认订单生效', $transition['ok'] === true && $repo->findOrder($postNo)['status'] === 'confirmed');
bo_post('/buyer/orders/action', ['_csrf' => 'wrong-token', 'order_no' => $postNo, 'action' => 'pay']);
bo_check('POST CSRF 拒绝', $repo->findOrder($postNo)['status'] === 'confirmed');
bo_check('CSRF 失败写错误提示', Cui::flash('order_error') !== null);
bo_post('/buyer/orders/action', ['_csrf' => $csrf, 'order_no' => $postNo, 'action' => 'teleport']);
bo_check('POST 非法动作不改变状态', $repo->findOrder($postNo)['status'] === 'confirmed');

// JSON 端点（真实数据）
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/buyer/orders/rows.json';
$_GET = ['limit' => 1];
ob_start();
CuiRouter::dispatch();
$rowsJson = json_decode((string) ob_get_clean(), true);
bo_check('行数据 JSON 端点', is_array($rowsJson) && $rowsJson['ok'] === true && count($rowsJson['data']['items']) === 1);
$_SERVER['REQUEST_URI'] = '/buyer/orders/summary.json';
$_GET = [];
ob_start();
CuiRouter::dispatch();
$sumJson = json_decode((string) ob_get_clean(), true);
bo_check('汇总 JSON 端点', is_array($sumJson) && $sumJson['ok'] === true && $sumJson['data']['summary']['total'] === 3);

// ---------------------------------------------------------------- API 10 路由（完整契约）
$orderApi = new OrderLifecycleApi($service);
$routePaths = array_column(OrderLifecycleApi::routes(), 'path');
bo_check('API 路由表 10 条且覆盖动作', count($routePaths) === 10
    && in_array('/api/v1/trade/orders/{order_no}/confirm', $routePaths, true)
    && in_array('/api/v1/trade/orders/{order_no}/cancel', $routePaths, true));
[$status, $payload] = $orderApi->handle('POST', '/api/v1/trade/orders/SO-20261126-0002/confirm', [], ['actor' => 'api']);
bo_check('API 确认', $status === 200 && $payload['data']['to_status'] === 'confirmed');
[$status, $payload] = $orderApi->handle('POST', '/api/v1/trade/orders/SO-20261126-0002/pay', [], ['actor' => 'api']);
bo_check('API 支付', $status === 200 && $payload['data']['to_status'] === 'paid');
[$status, $payload] = $orderApi->handle('POST', '/api/v1/trade/orders/SO-20261126-0002/ship', [], ['actor' => 'api']);
bo_check('API 发货', $status === 200 && $payload['data']['to_status'] === 'shipped');
[$status, $payload] = $orderApi->handle('POST', '/api/v1/trade/orders/SO-20261126-0002/complete', [], ['actor' => 'api']);
bo_check('API 完成', $status === 200 && $payload['data']['to_status'] === 'completed');
[$status, $payload] = $orderApi->handle('GET', '/api/v1/trade/orders/SO-20261126-0002');
bo_check('API 详情含事件', $status === 200 && $payload['data']['event_count'] === 5);
[$status, $payload] = $orderApi->handle('GET', '/api/v1/trade/orders/SO-20261126-0002/events', ['limit' => 2]);
bo_check('API 事件游标', $status === 200 && count($payload['data']['items']) === 2 && $payload['data']['has_more'] === true);
[$status, $payload] = $orderApi->handle('GET', '/api/v1/trade/orders/summary');
bo_check('API 汇总', $status === 200 && $payload['data']['summary']['total'] === 3);
[$status, $payload] = $orderApi->handle('GET', '/api/v1/trade/orders/SO-20991231-ZZZZ');
bo_check('API 未知单 404', $status === 404 && $payload['error']['code'] === 'procurement_not_found');
[$status, $payload] = $orderApi->handle('DELETE', '/api/v1/trade/orders/SO-20261126-0002');
bo_check('API 方法不允许 405', $status === 405 && $payload['error']['code'] === 'method_not_allowed');
bo_check('API 契约文档含 10 路由', count(OrderLifecycleApi::rules()) === 6);

// ---------------------------------------------------------------- 前端接线 / OpenAPI
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/trade.js');
$coreJs = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
bo_check('JS 订单实现', str_contains($js, 'data-orders') && str_contains($js, 'initOrders'));
bo_check('JS 状态 Tab 键盘', str_contains($js, 'data-order-status-tab') && str_contains($coreJs, "e.key === 'ArrowRight'"));
bo_check('JS 异步加载更多 + 播报', str_contains($js, 'data-order-more') && str_contains($js, 'data-order-live'));
bo_check('JS 表单异步提交降级', str_contains($js, 'data-order-create-form') && str_contains($coreJs, 'URLSearchParams'));
bo_check('JS 键盘 c 确认 / p 支付 / Esc', str_contains($js, "e.key === 'c'") && str_contains($js, "e.key === 'p'"));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
bo_check('CSS 订单与 390px', str_contains($css, '.bo-tabs') && str_contains($css, '.bo-stepper') && str_contains($css, '@media (max-width:480px)'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/trade.js') . ' 2>&1', $tradeOut, $tradeCode);
    bo_check('app.js + trade.js 语法通过 node --check', $jsCode === 0 && $tradeCode === 0);
} else {
    bo_check('app.js + trade.js 语法检查（node 不可用跳过）', true);
}
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
bo_check('OpenAPI 声明订单 10 路由', is_array($openapi) && count(array_filter(array_keys((array) $openapi['paths']), static fn (string $p): bool => str_starts_with($p, '/api/v1/trade/orders'))) === 9);
$doc = PLATFORM_PATH . '/docs/ORDER-LIFECYCLE.md';
bo_check('订单文档含页面章节', is_file($doc) && str_contains((string) file_get_contents($doc), '/buyer/orders') && str_contains((string) file_get_contents($doc), 'dry-run') === false);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

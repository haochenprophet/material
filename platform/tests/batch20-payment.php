<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #20 · M05 支付
 *
 * 覆盖：仓储（payment_no/idempotency_key 幂等、keyset 游标、非法参数、汇总、事件幂等）、
 *      领域服务（状态机、部分退款、dry-run 外部通知、结构化错误、无 SQL 泄漏）、
 *      API 契约（10 路由）、页面四态/语义/390px/键盘、真实 POST 动作（CSRF）、
 *      JS/CSS/DDL/文档/OpenAPI、表未就绪时 GET 200 空数据（不 503）。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');
putenv('AUTH_SOURCE=demo');

$pass = 0;
$fail = 0;
function py_check(string $label, bool $ok, string $detail = ''): void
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
function py_throws(callable $fn): bool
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
function py_render(string $path, array $query = [], bool $login = true): string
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
function py_post(string $path, array $post): array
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
function py_api(string $method, string $path, array $query = [], ?array $body = null): array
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
function py_no_sql_leak(string $text): bool
{
    foreach (['SQLSTATE', 'SELECT ', 'INSERT INTO', 'UPDATE ', 'PDOException', 'sc_trade_payment'] as $needle) {
        if (stripos($text, $needle) !== false) {
            return false;
        }
    }
    return true;
}

echo 'Batch20 支付 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 页面（无数据库演示）
$html = py_render('/buyer/payments');
py_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
py_check('页面单一 h1', substr_count($html, '<h1') === 1);
py_check('页面标题', str_contains($html, '支付'));
py_check('KPI 五项', substr_count($html, 'data-kpi="') === 5);
py_check('状态 Tab 七档 + tablist', substr_count($html, 'data-payment-status-tab') === 7 && str_contains($html, 'role="tablist"'));
py_check('结果区 aria-busy + 预留高度', str_contains($html, 'data-payment-results') && str_contains($html, 'aria-busy="false"') && str_contains($html, 'min-height:520px'));
py_check('表格语义 caption + scope', str_contains($html, '<caption class="sr-only">支付单列表') && substr_count($html, 'scope="col"') === 9);
py_check('空/错/加载态骨架', str_contains($html, 'data-payment-skeleton') && str_contains($html, 'data-payment-error') === false);
py_check('live region', str_contains($html, 'data-payment-live') && str_contains($html, 'aria-live="polite"'));
py_check('dry-run 提示', str_contains($html, 'data-payment-dry-run') && str_contains($html, 'dry-run'));
py_check('演示数据源标记', str_contains($html, '<code>demo</code>'));
py_check('新建表单 POST + CSRF', str_contains($html, 'action="/buyer/payments/create"') && str_contains($html, 'name="_csrf"'));
py_check('列表行可聚焦', substr_count($html, 'data-payment-row') >= 3);
$detailHtml = py_render('/buyer/payments', ['payment_no' => 'PAY-20261126-0002']);
py_check('详情区 + 动作表单', str_contains($detailHtml, 'data-payment-detail') && str_contains($detailHtml, 'data-payment-form="capture"'));
Auth::logout();
py_check('未登录不渲染支付页', !str_contains(py_render('/buyer/payments', [], false), '支付单列表'));
Auth::attempt('buyer@demo', 'demo123');

// ---------------------------------------------------------------- 视图模型四态
$model = PaymentPageData::build(PaymentPageData::demoDashboard());
py_check('ready 态 + 行数', $model['state'] === 'ready' && $model['count'] === 4);
py_check('四态声明', PaymentPageData::states() === ['ready', 'loading', 'empty', 'error']);
py_check('空态', PaymentPageData::build(PaymentPageData::emptyDashboard())['state'] === 'empty');
$loading = PaymentPageData::build(PaymentPageData::demoDashboard(), [], ['state' => 'loading']);
py_check('加载态 aria-busy', $loading['loading'] === true && $loading['aria']['busy'] === 'true');
$error = PaymentPageData::build(PaymentPageData::emptyDashboard(), [], ['state' => 'error', 'error' => '支付服务不可用']);
py_check('错误态可重试', $error['state'] === 'error' && $error['error'] === '支付服务不可用' && $error['notice_text'] !== '');
py_check('390px 预算通过', $model['layout']['viewport_ok'] === true && $model['layout']['viewport_issues'] === []);
py_check('移动端转卡片 + 防抖动', $model['layout']['table_to_cards'] === true && $model['layout']['layout_shift_guard'] === true && $model['layout']['css_min_height'] === '520px');
py_check('键盘映射 8 键', count(PaymentPageData::keyboardMap()) === 8 && PaymentPageData::keyboardMap()['r'] === 'refund');
py_check('规则 6 条', count(PaymentPageData::rules()) === 6);
py_check('渠道中文标签', PaymentIntentService::channelLabels()['wechat'] === '微信支付');

// ---------------------------------------------------------------- 表未就绪：GET 200 空数据（不 503）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch20');
putenv('DB_PASS=');
Auth::attempt('buyer@demo', 'demo123');
[$code, $raw] = py_api('GET', '/api/v1/payments/intents');
$json = json_decode($raw, true);
py_check('表未就绪 GET /payments/intents 200 空数据', $code === 200 && is_array($json) && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
$degradedRows = py_render('/buyer/payments/rows.json');
$rowsJson = json_decode($degradedRows, true);
py_check('表未就绪页面 rows.json 200 空数据', is_array($rowsJson) && $rowsJson['ok'] === true && $rowsJson['data']['items'] === []);
$degradedPage = py_render('/buyer/payments');
py_check('表未就绪页面仍 200 且四态可见', str_contains($degradedPage, '<html') && str_contains($degradedPage, 'data-payment-error'));

// ---------------------------------------------------------------- 仓储 + 服务（SQLite）
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_trade_payment (id INTEGER PRIMARY KEY AUTOINCREMENT, payment_no TEXT NOT NULL UNIQUE, order_no TEXT NOT NULL DEFAULT \'\', buyer_id INTEGER NOT NULL DEFAULT 0, channel TEXT NOT NULL DEFAULT \'sandbox\', amount REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT \'CNY\', status TEXT NOT NULL DEFAULT \'created\', idempotency_key TEXT UNIQUE, external_ref TEXT NOT NULL DEFAULT \'\', failure_reason TEXT NOT NULL DEFAULT \'\', refunded_amount REAL NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT \'\', version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, authorized_at TEXT, captured_at TEXT, failed_at TEXT, refunded_at TEXT, cancelled_at TEXT)');
$pdo->exec('CREATE TABLE sc_trade_payment_event (id INTEGER PRIMARY KEY AUTOINCREMENT, payment_no TEXT NOT NULL, event_type TEXT NOT NULL, from_status TEXT NOT NULL DEFAULT \'\', to_status TEXT NOT NULL DEFAULT \'\', message TEXT NOT NULL DEFAULT \'\', actor TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT NOT NULL UNIQUE, occurred_at TEXT NOT NULL)');
$repo = new PdoPaymentIntentRepository($pdo);
$service = new PaymentIntentService($repo);

$created = $service->create(['payment_no' => 'PAY-20261126-0001', 'order_no' => 'SO-20261126-0001', 'amount' => 728.85, 'channel' => 'sandbox', 'idempotency_key' => 'buyer7-pay-0001', 'buyer_id' => 7]);
py_check('创建成功 + created 态', $created['created'] === true && $created['payment']['status'] === 'created');
py_check('渠道与金额展示', $created['payment']['channel_label'] === '沙箱' && $created['payment']['amount_display'] === '¥728.85');
py_check('创建写 created 事件', $created['event']['created'] === true);
py_check('可用动作 authorize/fail/cancel', array_keys($created['available_actions']) === ['authorize', 'cancel', 'fail']);
$dup = $service->create(['payment_no' => 'PAY-20261126-0001', 'amount' => 1]);
py_check('payment_no 幂等', $dup['created'] === false && $dup['duplicate'] === true && $dup['payment']['payment_no'] === 'PAY-20261126-0001');
$dup2 = $service->create(['amount' => 2, 'idempotency_key' => 'buyer7-pay-0001']);
py_check('idempotency_key 幂等', $dup2['created'] === false && $dup2['payment']['payment_no'] === 'PAY-20261126-0001');
$payA = $service->create(['payment_no' => 'PAY-20261126-0002', 'order_no' => 'SO-20261126-0002', 'amount' => 5440, 'channel' => 'wechat']);
$payB = $service->create(['payment_no' => 'PAY-20261126-0003', 'amount' => 34200, 'channel' => 'alipay']);
py_check('第二/三单创建', $payA['created'] === true && $payB['created'] === true);

// 仓储命中 / 未命中 / 非法参数
py_check('仓储命中支付单', $repo->findPayment('PAY-20261126-0001') !== null && $repo->findPayment('PAY-20261126-0001')['idempotency_key'] === 'buyer7-pay-0001');
py_check('仓储未命中返回 null', $repo->findPayment('PAY-20991231-ZZZZ') === null);
py_check('仓储非法编号拒绝', py_throws(static fn () => $repo->findPayment('bad')));
py_check('仓储非法幂等键拒绝', py_throws(static fn () => $repo->findByIdempotencyKey('!!')));
py_check('仓储非法金额拒绝', py_throws(static fn () => $repo->createPayment(['payment_no' => 'PAY-20261126-0009', 'amount' => 0])));
py_check('仓储非法渠道拒绝', py_throws(static fn () => $repo->createPayment(['payment_no' => 'PAY-20261126-0009', 'amount' => 1, 'channel' => 'cash'])));
py_check('仓储非法订单号拒绝', py_throws(static fn () => $repo->createPayment(['payment_no' => 'PAY-20261126-0009', 'amount' => 1, 'order_no' => 'BAD'])));
py_check('仓储退款金额越过支付金额拒绝', py_throws(static fn () => $repo->createPayment(['payment_no' => 'PAY-20261126-0009', 'amount' => 10, 'refunded_amount' => 11])));
py_check('仓储非法币种拒绝', py_throws(static fn () => $repo->createPayment(['payment_no' => 'PAY-20261126-0009', 'amount' => 1, 'currency' => 'RMBX'])));

// 游标分页 / 过滤 / 汇总
$page1 = $repo->listPayments([], null, 2);
py_check('列表游标分页首页', count($page1['items']) === 2 && $page1['next_cursor'] !== null);
$page2 = $repo->listPayments([], $page1['next_cursor'], 2);
py_check('第二页不重叠', count($page2['items']) === 1 && array_intersect(array_column($page1['items'], 'id'), array_column($page2['items'], 'id')) === []);
py_check('非法游标拒绝', py_throws(static fn () => $repo->listPayments([], 'bad', 5)));
py_check('按状态过滤', count($repo->listPayments(['status' => 'created'], null, 10)['items']) === 3);
py_check('按渠道过滤', count($repo->listPayments(['channel' => 'wechat'], null, 10)['items']) === 1);
py_check('按订单过滤', count($repo->listPayments(['order_no' => 'SO-20261126-0002'], null, 10)['items']) === 1);
py_check('非法状态过滤拒绝', py_throws(static fn () => $repo->listPayments(['status' => 'weird'])));
$summary = $repo->summary();
py_check('汇总总数与渠道分布', $summary['total'] === 3 && $summary['by_channel']['wechat'] === 1);
py_check('仓储健康检查与保留策略', $repo->healthCheck() === true && $repo->retentionPolicy()['auto_delete'] === false);

// 状态机流转
$auth = $service->transition('PAY-20261126-0001', 'authorize', ['actor' => '李采购']);
py_check('预授权 + authorized_at', $auth['to_status'] === 'authorized' && $auth['payment']['authorized_at'] !== null);
py_check('预授权后可用动作 capture/fail', array_keys($auth['available_actions']) === ['capture', 'fail']);
$captured = $service->transition('PAY-20261126-0001', 'capture', ['actor' => '财务', 'external_ref' => 'SBX-0001']);
py_check('扣款 + captured_at + 渠道流水', $captured['to_status'] === 'captured' && $captured['payment']['captured_at'] !== null && $captured['payment']['external_ref'] === 'SBX-0001');
$partial = $service->transition('PAY-20261126-0001', 'refund', ['refund_amount' => 100]);
py_check('部分退款保持 captured + 累计退款', $partial['to_status'] === 'captured' && abs($partial['payment']['refunded_amount'] - 100.0) < 0.01);
$refunded = $service->transition('PAY-20261126-0001', 'refund', ['refund_amount' => 628.85]);
py_check('全额退款进入 refunded', $refunded['to_status'] === 'refunded' && $refunded['payment']['refunded_at'] !== null);
$dry = $service->notify('PAY-20261126-0001', 'refunded');
py_check('外部通知 dry-run 不发送', $dry['dry_run'] === true && $dry['sent'] === false && $dry['channel'] === 'sandbox' && str_contains($dry['notice'], 'dry-run'));

$conflict = $service->safeTransition('PAY-20261126-0001', 'capture');
py_check('退款后再扣款 409', $conflict['ok'] === false && $conflict['error']['code'] === 'procurement_conflict');
$notFound = $service->safeTransition('PAY-20991231-ZZZZ', 'authorize');
py_check('未知支付单 404', $notFound['ok'] === false && $notFound['error']['code'] === 'procurement_not_found' && py_no_sql_leak($notFound['error']['message']));
$badAction = $service->safeTransition('PAY-20261126-0002', 'teleport');
py_check('未知动作 422', $badAction['ok'] === false && $badAction['error']['code'] === 'invalid_request');
$invalidCreate = $service->safeCreate(['payment_no' => 'pay-bad', 'amount' => -1]);
py_check('非法创建 422 结构化错误', $invalidCreate['ok'] === false && $invalidCreate['error']['code'] === 'invalid_request' && py_no_sql_leak($invalidCreate['error']['message']));
$failResult = $service->transition('PAY-20261126-0002', 'fail', ['failure_reason' => '余额不足']);
py_check('标记失败 + failure_reason', $failResult['to_status'] === 'failed' && $failResult['payment']['failure_reason'] === '余额不足');
$cancelled = $service->transition('PAY-20261126-0003', 'cancel');
py_check('取消支付', $cancelled['to_status'] === 'cancelled');

// 事件
$events = $service->events('PAY-20261126-0001', null, 2);
py_check('事件分页', $events['count'] === 2 && $events['has_more'] === true);
py_check('事件数覆盖全部流转', $service->events('PAY-20261126-0001', null, 20)['count'] === 5);
py_check('事件非法游标拒绝', $service->safeEvents('PAY-20261126-0001', 'bad')['error']['code'] === 'invalid_request');
$again = $repo->appendEvent(['payment_no' => 'PAY-20261126-0001', 'event_type' => 'created', 'dedupe_key' => 'PAY-20261126-0001:dup:x']);
$again2 = $repo->appendEvent(['payment_no' => 'PAY-20261126-0001', 'event_type' => 'created', 'dedupe_key' => 'PAY-20261126-0001:dup:x']);
py_check('事件 dedupe_key 幂等', $again['created'] === true && $again2['created'] === false && $again['id'] === $again2['id']);

// 仓储故障 → 结构化 503
$brokenPdo = new PDO('sqlite::memory:');
$broken = (new PaymentIntentService(new PdoPaymentIntentRepository($brokenPdo)))->safeList([], null, 10);
py_check('仓储故障转 503 且无 SQL 泄漏', $broken['ok'] === false && $broken['error']['code'] === 'procurement_unavailable' && py_no_sql_leak($broken['error']['message']));
py_check('无仓储演示列表可用', (new PaymentIntentService())->safeList()['ok'] === true);
py_check('错误码表 4 项', count(PaymentIntentService::errorCodes()) === 4);
py_check('状态标签 6 档', count(PaymentIntentService::statusLabels()) === 6);
py_check('状态机迁移 6 条', count(PaymentIntentService::transitions()) === 6);

// ---------------------------------------------------------------- API 契约（10 路由）
$payApi = new PaymentApi($service);
[$status, $payload] = $payApi->handle('GET', '/api/v1/payments/intents', ['limit' => 2]);
py_check('API 列表', $status === 200 && count($payload['data']['items']) === 2);
[$status, $payload] = $payApi->handle('POST', '/api/v1/payments/intents', [], ['payment_no' => 'PAY-20261126-0100', 'amount' => 100, 'idempotency_key' => 'api-pay-0100']);
py_check('API 创建 201', $status === 201 && $payload['data']['created'] === true);
[$status, $payload] = $payApi->handle('POST', '/api/v1/payments/intents', [], ['payment_no' => 'PAY-20261126-0100', 'amount' => 1]);
py_check('API 幂等重复 200', $status === 200 && $payload['data']['created'] === false);
[$status, $payload] = $payApi->handle('POST', '/api/v1/payments/intents/PAY-20261126-0100/authorize', [], ['actor' => 'api']);
py_check('API 预授权', $status === 200 && $payload['data']['to_status'] === 'authorized');
[$status, $payload] = $payApi->handle('POST', '/api/v1/payments/intents/PAY-20261126-0100/capture', [], ['actor' => 'api', 'external_ref' => 'API-REF']);
py_check('API 扣款', $status === 200 && $payload['data']['to_status'] === 'captured' && $payload['data']['payment']['external_ref'] === 'API-REF');
[$status, $payload] = $payApi->handle('POST', '/api/v1/payments/intents/PAY-20261126-0100/refund', [], ['refund_amount' => 50]);
py_check('API 部分退款', $status === 200 && $payload['data']['to_status'] === 'captured' && abs($payload['data']['payment']['refunded_amount'] - 50.0) < 0.01);
[$status, $payload] = $payApi->handle('GET', '/api/v1/payments/intents/PAY-20261126-0100');
py_check('API 详情含 dry-run 预览', $status === 200 && $payload['data']['event_count'] >= 2 && ($payload['data']['notify_preview']['dry_run'] ?? false) === true);
[$status, $payload] = $payApi->handle('GET', '/api/v1/payments/intents/PAY-20261126-0100/events', ['limit' => 2]);
py_check('API 事件', $status === 200 && count($payload['data']['items']) === 2);
[$status, $payload] = $payApi->handle('GET', '/api/v1/payments/intents/summary');
py_check('API 汇总', $status === 200 && $payload['data']['summary']['total'] === 4);
[$status, $payload] = $payApi->handle('GET', '/api/v1/payments/intents/PAY-20991231-ZZZZ');
py_check('API 未知单 404', $status === 404 && $payload['error']['code'] === 'procurement_not_found');
[$status, $payload] = $payApi->handle('DELETE', '/api/v1/payments/intents');
py_check('API 方法不允许 405', $status === 405);
py_check('API 路由表 10 条', count(PaymentApi::routes()) === 10);
py_check('API 规则 6 条', count(PaymentApi::rules()) === 6);

// Api 集成
[$code, $raw] = py_api('GET', '/api/v1/payments/intents', ['limit' => 2]);
$json = json_decode($raw, true);
py_check('Api 集成列表', $code === 200 && ($json['error'] ?? null) === null && count($json['data']['items']) === 2);
[$code, $raw] = py_api('GET', '/api/v1/payments/intents/summary');
$json = json_decode($raw, true);
py_check('Api 集成汇总', $code === 200 && $json['data']['summary']['total'] === 4);

// ---------------------------------------------------------------- 页面真实数据 + POST
py_check('页面走真实仓储', str_contains(py_render('/buyer/payments'), '<code>repository</code>'));
$csrf = Cui::csrf();
$result = py_post('/buyer/payments/create', ['_csrf' => $csrf, 'order_no' => 'SO-20261126-0002', 'amount' => '120', 'channel' => 'sandbox']);
$newPayments = $repo->listPayments(['order_no' => 'SO-20261126-0002'], null, 5);
py_check('POST 表单创建支付单', $result['ok'] === true && count(array_filter($newPayments['items'], static fn (array $p): bool => abs((float) $p['amount'] - 120.0) < 0.01)) === 1);
$csrf2 = Cui::csrf();
py_post('/buyer/payments/action', ['_csrf' => 'wrong-token', 'payment_no' => 'PAY-20261126-0002', 'action' => 'authorize']);
py_check('POST CSRF 拒绝', Cui::flash('payment_error') !== null);

// Json 端点
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/buyer/payments/rows.json';
$_GET = ['limit' => 2];
ob_start();
CuiRouter::dispatch();
$rowsJson = json_decode((string) ob_get_clean(), true);
py_check('行数据 JSON 端点', is_array($rowsJson) && $rowsJson['ok'] === true && count($rowsJson['data']['items']) === 2);
$_SERVER['REQUEST_URI'] = '/buyer/payments/summary.json';
$_GET = [];
ob_start();
CuiRouter::dispatch();
$sumJson = json_decode((string) ob_get_clean(), true);
py_check('汇总 JSON 端点', is_array($sumJson) && $sumJson['ok'] === true && $sumJson['data']['summary']['total'] >= 4);

// ---------------------------------------------------------------- 前端 / DDL / 文档
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/trade.js');
$coreJs = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
py_check('JS 支付实现', str_contains($js, 'data-payments') && str_contains($js, 'initPayments'));
py_check('JS 状态 Tab 键盘', str_contains($js, 'data-payment-status-tab') && str_contains($coreJs, "e.key === 'ArrowRight'"));
py_check('JS 加载更多 + 播报', str_contains($js, 'data-payment-more') && str_contains($js, 'data-payment-live'));
py_check('JS 键盘 p 扣款 / r 退款', str_contains($js, 'data-payment-form="capture"') && str_contains($js, 'data-payment-form="refund"'));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
py_check('CSS 支付与 390px', str_contains($css, '.pay-tabs') && str_contains($css, '.pay-detail-grid') && str_contains($css, '@media (max-width:480px)'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/trade.js') . ' 2>&1', $tradeOut, $tradeCode);
    py_check('app.js + trade.js 语法通过 node --check', $jsCode === 0 && $tradeCode === 0);
} else {
    py_check('app.js + trade.js 语法检查（node 不可用跳过）', true);
}
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
py_check('OpenAPI 声明支付 10 路由', is_array($openapi) && count(array_filter(array_keys((array) $openapi['paths']), static fn (string $p): bool => str_starts_with($p, '/api/v1/payments/intents'))) === 9);
$doc = PLATFORM_PATH . '/docs/PAYMENT-INTENT.md';
py_check('契约文档含 dry-run', is_file($doc) && str_contains((string) file_get_contents($doc), 'dry-run') && str_contains((string) file_get_contents($doc), 'procurement_conflict'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/077_payment_intent.sql');
$ddlBody = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
$ddlSafe = preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlBody) !== 1 && preg_match('/ALTER\s+TABLE[^;]*DROP/i', $ddlBody) !== 1 && stripos($ddlBody, 'ON DELETE CASCADE') === false;
py_check('DDL 仅新增且无删除语句', $ddlSafe);
py_check('DDL 幂等唯一键与游标索引', str_contains($ddl, 'UNIQUE KEY uk_sc_trade_payment_no') && str_contains($ddl, 'idx_sc_trade_payment_cursor'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

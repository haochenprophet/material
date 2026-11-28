<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #21 · M05 售后（仓储 / 服务 / API / 页面 / 交互）
 *
 * 覆盖：仓储（case_no/dedupe_key 幂等、keyset 游标、非法参数、汇总、事件幂等）、
 *      领域服务（状态机、部分退款、dry-run 外部通知、结构化错误、无 SQL 泄漏）、
 *      API 契约（10 路由）、页面四态/语义/390px/键盘、真实 POST 动作（CSRF）、
 *      JS/CSS/DDL/文档/OpenAPI、表未就绪时 GET 200 空数据（不 503）、鉴权与限流生效。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');
putenv('AUTH_SOURCE=demo');

$pass = 0;
$fail = 0;
function as_check(string $label, bool $ok, string $detail = ''): void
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
function as_throws(callable $fn): bool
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
function as_render(string $path, array $query = [], bool $login = true): string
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
function as_post(string $path, array $post): array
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
function as_api(string $method, string $path, array $query = [], ?array $body = null): array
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
function as_no_sql_leak(string $text): bool
{
    foreach (['SQLSTATE', 'SELECT ', 'INSERT INTO', 'UPDATE ', 'PDOException', 'sc_after_sales_case'] as $needle) {
        if (stripos($text, $needle) !== false) {
            return false;
        }
    }
    return true;
}

echo 'Batch21 售后 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 页面（无数据库演示）
$html = as_render('/buyer/after-sales');
as_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
as_check('页面单一 h1', substr_count($html, '<h1') === 1);
as_check('页面标题', str_contains($html, '售后'));
as_check('KPI 五项', substr_count($html, 'data-kpi="') === 5);
as_check('状态 Tab 八档 + tablist', substr_count($html, 'data-after-sales-status-tab') === 8 && str_contains($html, 'role="tablist"'));
as_check('结果区 aria-busy + 预留高度', str_contains($html, 'data-after-sales-results') && str_contains($html, 'aria-busy="false"') && str_contains($html, 'min-height:520px'));
as_check('表格语义 caption + scope', str_contains($html, '<caption class="sr-only">售后工单列表') && substr_count($html, 'scope="col"') === 11);
as_check('加载态骨架存在', str_contains($html, 'data-after-sales-skeleton'));
as_check('live region', str_contains($html, 'data-after-sales-live') && str_contains($html, 'aria-live="polite"'));
as_check('dry-run 提示', str_contains($html, 'data-after-sales-dry-run') && str_contains($html, 'dry-run'));
as_check('演示数据源标记', str_contains($html, '<code>demo</code>'));
as_check('新建表单 POST + CSRF', str_contains($html, 'action="/buyer/after-sales/create"') && str_contains($html, 'name="_csrf"'));
as_check('列表行可聚焦', substr_count($html, 'data-after-sales-row') >= 3);
$detailHtml = as_render('/buyer/after-sales', ['case_no' => 'AS-20261126-0001']);
as_check('详情区 + 动作表单', str_contains($detailHtml, 'data-after-sales-detail') && str_contains($detailHtml, 'data-after-sales-form="review"'));
Auth::logout();
as_check('未登录不渲染售后页', !str_contains(as_render('/buyer/after-sales', [], false), '售后工单列表'));
Auth::attempt('buyer@demo', 'demo123');

// ---------------------------------------------------------------- 视图模型四态
$model = AfterSalesPageData::build(AfterSalesPageData::demoDashboard());
as_check('ready 态 + 行数', $model['state'] === 'ready' && $model['count'] === 4);
as_check('四态声明', AfterSalesPageData::states() === ['ready', 'loading', 'empty', 'error']);
as_check('空态', AfterSalesPageData::build(AfterSalesPageData::emptyDashboard())['state'] === 'empty');
$loading = AfterSalesPageData::build(AfterSalesPageData::demoDashboard(), [], ['state' => 'loading']);
as_check('加载态 aria-busy', $loading['loading'] === true && $loading['aria']['busy'] === 'true');
$error = AfterSalesPageData::build(AfterSalesPageData::emptyDashboard(), [], ['state' => 'error', 'error' => '售后处理服务不可用']);
as_check('错误态可重试', $error['state'] === 'error' && $error['error'] === '售后处理服务不可用' && $error['notice_text'] !== '');
as_check('390px 预算通过', $model['layout']['viewport_ok'] === true && $model['layout']['viewport_issues'] === []);
as_check('移动端转卡片 + 防抖动', $model['layout']['table_to_cards'] === true && $model['layout']['layout_shift_guard'] === true && $model['layout']['css_min_height'] === '520px');
as_check('键盘映射 9 键', count(AfterSalesPageData::keyboardMap()) === 9 && AfterSalesPageData::keyboardMap()['r'] === 'review' && AfterSalesPageData::keyboardMap()['f'] === 'refund');
as_check('规则 6 条', count(AfterSalesPageData::rules()) === 6);
as_check('类型中文标签', AfterSalesCaseService::typeLabels()['return'] === '退货退款');

// ---------------------------------------------------------------- 表未就绪：GET 200 空数据（不 503）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch21');
putenv('DB_PASS=');
Auth::attempt('buyer@demo', 'demo123');
[$code, $raw] = as_api('GET', '/api/v1/after-sales/cases');
$json = json_decode($raw, true);
as_check('表未就绪 GET /after-sales/cases 200 空数据', $code === 200 && is_array($json) && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
[$code, $raw] = as_api('GET', '/api/v1/after-sales/cases/summary');
$json = json_decode($raw, true);
as_check('表未就绪 GET summary 200', $code === 200 && ($json['error'] ?? null) === null && (int) ($json['data']['summary']['total'] ?? -1) === 0);
[$code, $raw] = as_api('GET', '/api/v1/after-sales/cases/AS-20261126-0001');
$json = json_decode($raw, true);
as_check('表未就绪 GET 详情 200 空详情', $code === 200 && ($json['error'] ?? null) === null && is_array($json['data'] ?? null) && array_key_exists('case', $json['data']) && $json['data']['case'] === null);
$degradedRows = as_render('/buyer/after-sales/rows.json');
$rowsJson = json_decode($degradedRows, true);
as_check('表未就绪页面 rows.json 200 空数据', is_array($rowsJson) && $rowsJson['ok'] === true && $rowsJson['data']['items'] === []);
$degradedPage = as_render('/buyer/after-sales');
as_check('表未就绪页面仍 200 且错态可见', str_contains($degradedPage, '<html') && str_contains($degradedPage, 'data-after-sales-error'));

// ---------------------------------------------------------------- 仓储 + 服务（SQLite）
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_after_sales_case (id INTEGER PRIMARY KEY AUTOINCREMENT, case_no TEXT NOT NULL UNIQUE, order_no TEXT NOT NULL DEFAULT \'\', buyer_id INTEGER NOT NULL DEFAULT 0, seller_code TEXT NOT NULL DEFAULT \'\', seller_name TEXT NOT NULL DEFAULT \'\', type TEXT NOT NULL DEFAULT \'refund\', reason_code TEXT NOT NULL DEFAULT \'other\', reason TEXT NOT NULL DEFAULT \'\', status TEXT NOT NULL DEFAULT \'pending\', priority TEXT NOT NULL DEFAULT \'normal\', qty REAL NOT NULL DEFAULT 1, amount REAL NOT NULL DEFAULT 0, refund_amount REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT \'CNY\', dedupe_key TEXT UNIQUE, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, reviewed_at TEXT, approved_at TEXT, rejected_at TEXT, refunded_at TEXT, closed_at TEXT, cancelled_at TEXT)');
$pdo->exec('CREATE TABLE sc_after_sales_case_event (id INTEGER PRIMARY KEY AUTOINCREMENT, case_no TEXT NOT NULL, event_type TEXT NOT NULL, from_status TEXT NOT NULL DEFAULT \'\', to_status TEXT NOT NULL DEFAULT \'\', message TEXT NOT NULL DEFAULT \'\', actor TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT NOT NULL UNIQUE, occurred_at TEXT NOT NULL)');
$repo = new PdoAfterSalesCaseRepository($pdo);
$service = new AfterSalesCaseService($repo);

$created = $service->create([
    'case_no' => 'AS-20261126-0001',
    'order_no' => 'SO-20261126-0001',
    'seller_code' => 'S1',
    'seller_name' => '深圳华芯电子',
    'type' => 'refund',
    'reason_code' => 'quality_issue',
    'reason' => '接口氧化',
    'priority' => 'high',
    'qty' => 2,
    'amount' => 298.0,
    'dedupe_key' => 'so-20261126-0001-after-sales',
    'buyer_id' => 7,
]);
as_check('创建成功 + 待受理', $created['created'] === true && $created['case']['status'] === 'pending');
as_check('金额与原因标签', $created['case']['amount_display'] === '¥298.00' && $created['case']['reason_label'] === '质量问题');
as_check('创建写 created 事件', $created['event']['created'] === true);
as_check('可用动作 review/reject/withdraw', array_keys($created['available_actions']) === ['review', 'reject', 'withdraw']);
$dup = $service->create(['case_no' => 'AS-20261126-0001', 'amount' => 1]);
as_check('case_no 幂等', $dup['created'] === false && $dup['case']['case_no'] === 'AS-20261126-0001');
$dup2 = $service->create(['amount' => 2, 'dedupe_key' => 'so-20261126-0001-after-sales']);
as_check('dedupe_key 幂等', $dup2['created'] === false && $dup2['case']['case_no'] === 'AS-20261126-0001');
$caseA = $service->create(['case_no' => 'AS-20261126-0002', 'order_no' => 'SO-20261126-0002', 'amount' => 544.0, 'type' => 'return', 'priority' => 'urgent', 'seller_name' => '东莞恒达元件']);
$caseB = $service->create(['case_no' => 'AS-20261126-0003', 'amount' => 1560.0, 'type' => 'exchange', 'seller_name' => '苏州精密制造']);
as_check('第二/三单创建', $caseA['created'] === true && $caseB['created'] === true);

// 仓储命中 / 未命中 / 非法参数
as_check('仓储命中工单', $repo->findCase('AS-20261126-0001') !== null && $repo->findCase('AS-20261126-0001')['priority'] === 'high');
as_check('仓储未命中返回 null', $repo->findCase('AS-20991231-ZZZZ') === null);
as_check('仓储非法编号拒绝', as_throws(static fn () => $repo->findCase('bad')));
as_check('仓储非法 dedupe 拒绝', as_throws(static fn () => $repo->findByDedupeKey('!!')));
as_check('仓储非法金额拒绝', as_throws(static fn () => $repo->createCase(['case_no' => 'AS-20261126-0009', 'amount' => 0])));
as_check('仓储非法类型拒绝', as_throws(static fn () => $repo->createCase(['case_no' => 'AS-20261126-0009', 'amount' => 10, 'type' => 'teleport'])));
as_check('仓储非法优先级拒绝', as_throws(static fn () => $repo->createCase(['case_no' => 'AS-20261126-0009', 'amount' => 10, 'priority' => 'high' . 'est'])));
as_check('仓储非法订单号拒绝', as_throws(static fn () => $repo->createCase(['case_no' => 'AS-20261126-0009', 'amount' => 10, 'order_no' => 'BAD'])));
as_check('仓储退款超过申请金额拒绝', as_throws(static fn () => $repo->createCase(['case_no' => 'AS-20261126-0009', 'amount' => 10, 'refund_amount' => 11])));
as_check('仓储退货类型 return 合法', as_throws(static fn () => $repo->createCase(['case_no' => 'AS-20261126-0009', 'amount' => 10, 'type' => 'return'])) === false);

// 游标分页 / 过滤 / 汇总
$page1 = $repo->listCases([], null, 2);
as_check('列表游标分页首页', count($page1['items']) === 2 && $page1['next_cursor'] !== null);
$page2 = $repo->listCases([], $page1['next_cursor'], 2);
as_check('第二页不重叠', count($page2['items']) === 2 && array_intersect(array_column($page1['items'], 'id'), array_column($page2['items'], 'id')) === []);
as_check('非法游标拒绝', as_throws(static fn () => $repo->listCases([], 'bad', 5)));
as_check('按状态过滤', count($repo->listCases(['status' => 'pending'], null, 10)['items']) === 4);
as_check('按类型过滤', count($repo->listCases(['type' => 'return'], null, 10)['items']) === 2);
as_check('按优先级过滤', count($repo->listCases(['priority' => 'urgent'], null, 10)['items']) === 1);
as_check('按订单过滤', count($repo->listCases(['order_no' => 'SO-20261126-0002'], null, 10)['items']) === 1);
as_check('关键词通配符不放大', count($repo->listCases(['q' => '%'], null, 10)['items']) === 0);
as_check('非法状态过滤拒绝', as_throws(static fn () => $repo->listCases(['status' => 'weird'])));
$summary = $repo->summary();
as_check('汇总总数与类型分布', $summary['total'] === 4 && $summary['by_type']['refund'] === 1);
as_check('仓储健康检查与保留策略', $repo->healthCheck() === true && $repo->retentionPolicy()['auto_delete'] === false);

// 状态机流转
$reviewed = $service->transition('AS-20261126-0001', 'review', '王客服');
as_check('受理审核 + reviewing_at', $reviewed['to_status'] === 'reviewing' && $reviewed['case']['reviewed_at'] !== null);
as_check('受理后可用动作 approve/reject/withdraw', array_keys($reviewed['available_actions']) === ['approve', 'reject', 'withdraw']);
$approved = $service->transition('AS-20261126-0001', 'approve', '平台运营');
as_check('审核通过', $approved['to_status'] === 'approved' && $approved['case']['approved_at'] !== null);
$partial = $service->transition('AS-20261126-0001', 'refund', '财务', ['refund_amount' => 100]);
as_check('部分退款金额入账', $partial['to_status'] === 'refunded' && abs($partial['case']['refund_amount'] - 100.0) < 0.01);
$dry = $service->notify('AS-20261126-0001', 'refunded');
as_check('外部通知 dry-run 不发送', $dry['dry_run'] === true && $dry['sent'] === false && str_contains($dry['notice'], 'dry-run'));
$closed = $service->transition('AS-20261126-0001', 'close');
as_check('关闭工单 + closed_at', $closed['to_status'] === 'closed' && $closed['case']['closed_at'] !== null);

$conflict = $service->safeTransition('AS-20261126-0001', 'approve');
as_check('关闭后再审核 409', $conflict['ok'] === false && $conflict['error']['code'] === 'procurement_conflict');
$notFound = $service->safeTransition('AS-20991231-ZZZZ', 'review');
as_check('未知工单 404', $notFound['ok'] === false && $notFound['error']['code'] === 'procurement_not_found' && as_no_sql_leak($notFound['error']['message']));
$badAction = $service->safeTransition('AS-20261126-0002', 'teleport');
as_check('未知动作 422', $badAction['ok'] === false && $badAction['error']['code'] === 'invalid_request');
$invalidCreate = $service->safeCreate(['case_no' => 'as-bad', 'amount' => -1]);
as_check('非法创建 422 结构化错误', $invalidCreate['ok'] === false && $invalidCreate['error']['code'] === 'invalid_request' && as_no_sql_leak($invalidCreate['error']['message']));
$rejectResult = $service->transition('AS-20261126-0002', 'reject', '商家', []);
as_check('拒绝售后', $rejectResult['to_status'] === 'rejected' && $rejectResult['case']['rejected_at'] !== null);
$withdraw = $service->transition('AS-20261126-0003', 'withdraw');
as_check('买家撤销', $withdraw['to_status'] === 'cancelled');
$overRefund = $service->safeTransition('AS-20261126-0002', 'refund', '财务', ['refund_amount' => 99999]);
as_check('超额退款 409/422 结构化拒绝', $overRefund['ok'] === false && in_array($overRefund['error']['code'], ['invalid_request', 'procurement_conflict'], true));

// 事件
$events = $service->events('AS-20261126-0001', null, 2);
as_check('事件分页', $events['count'] === 2 && $events['has_more'] === true);
as_check('事件数覆盖全部流转', $service->events('AS-20261126-0001', null, 20)['count'] === 5);
as_check('事件非法游标拒绝', $service->safeEvents('AS-20261126-0001', 'bad')['error']['code'] === 'invalid_request');
$again = $repo->appendEvent(['case_no' => 'AS-20261126-0001', 'event_type' => 'created', 'dedupe_key' => 'AS-20261126-0001:dup:x']);
$again2 = $repo->appendEvent(['case_no' => 'AS-20261126-0001', 'event_type' => 'created', 'dedupe_key' => 'AS-20261126-0001:dup:x']);
as_check('事件 dedupe_key 幂等', $again['created'] === true && $again2['created'] === false && $again['id'] === $again2['id']);

// 仓储故障 → 结构化 503
$brokenPdo = new PDO('sqlite::memory:');
$broken = (new AfterSalesCaseService(new PdoAfterSalesCaseRepository($brokenPdo)))->safeList([], null, 10);
as_check('仓储故障转 503 且无 SQL 泄漏', $broken['ok'] === false && $broken['error']['code'] === 'procurement_unavailable' && as_no_sql_leak($broken['error']['message']));
as_check('无仓储演示列表可用', (new AfterSalesCaseService())->safeList()['ok'] === true);
as_check('错误码表 4 项', count(AfterSalesCaseService::errorCodes()) === 4);
as_check('状态标签 7 档', count(AfterSalesCaseService::statusLabels()) === 7);
as_check('状态机迁移 7 条', count(AfterSalesCaseService::transitions()) === 7);

// ---------------------------------------------------------------- API 契约（10 路由）
$asApi = new AfterSalesCaseApi($service);
[$status, $payload] = $asApi->handle('GET', '/api/v1/after-sales/cases', ['limit' => 2]);
as_check('API 列表', $status === 200 && count($payload['data']['items']) === 2);
[$status, $payload] = $asApi->handle('POST', '/api/v1/after-sales/cases', [], ['case_no' => 'AS-20261126-0100', 'amount' => 100, 'dedupe_key' => 'api-as-0100']);
as_check('API 创建 201', $status === 201 && $payload['data']['created'] === true);
[$status, $payload] = $asApi->handle('POST', '/api/v1/after-sales/cases', [], ['case_no' => 'AS-20261126-0100', 'amount' => 1]);
as_check('API 幂等重复 200', $status === 200 && $payload['data']['created'] === false);
[$status, $payload] = $asApi->handle('POST', '/api/v1/after-sales/cases/AS-20261126-0100/review', [], ['actor' => 'api']);
as_check('API 受理审核', $status === 200 && $payload['data']['to_status'] === 'reviewing');
[$status, $payload] = $asApi->handle('POST', '/api/v1/after-sales/cases/AS-20261126-0100/approve', [], ['actor' => 'api']);
as_check('API 审核通过', $status === 200 && $payload['data']['to_status'] === 'approved');
[$status, $payload] = $asApi->handle('POST', '/api/v1/after-sales/cases/AS-20261126-0100/refund', [], ['refund_amount' => 50]);
as_check('API 部分退款 + dry-run 预览', $status === 200 && $payload['data']['to_status'] === 'refunded' && abs($payload['data']['case']['refund_amount'] - 50.0) < 0.01 && ($payload['data']['notify_preview']['dry_run'] ?? false) === true);
[$status, $payload] = $asApi->handle('GET', '/api/v1/after-sales/cases/AS-20261126-0100');
as_check('API 详情含 dry-run 预览', $status === 200 && $payload['data']['event_count'] >= 2 && ($payload['data']['notify_preview']['dry_run'] ?? false) === true);
[$status, $payload] = $asApi->handle('GET', '/api/v1/after-sales/cases/AS-20261126-0100/events', ['limit' => 2]);
as_check('API 事件', $status === 200 && count($payload['data']['items']) === 2);
[$status, $payload] = $asApi->handle('GET', '/api/v1/after-sales/cases/summary');
as_check('API 汇总', $status === 200 && $payload['data']['summary']['total'] === 5);
[$status, $payload] = $asApi->handle('POST', '/api/v1/after-sales/cases/AS-20261126-0100/close', [], []);
as_check('API 关闭工单', $status === 200 && $payload['data']['to_status'] === 'closed');
[$status, $payload] = $asApi->handle('GET', '/api/v1/after-sales/cases/AS-20991231-ZZZZ');
as_check('API 未知单 404', $status === 404 && $payload['error']['code'] === 'procurement_not_found');
[$status, $payload] = $asApi->handle('DELETE', '/api/v1/after-sales/cases');
as_check('API 方法不允许 405', $status === 405);
as_check('API 路由表 10 条', count(AfterSalesCaseApi::routes()) === 10);
as_check('API 规则 7 条', count(AfterSalesCaseApi::rules()) === 7);

// Api 集成
[$code, $raw] = as_api('GET', '/api/v1/after-sales/cases', ['limit' => 2]);
$json = json_decode($raw, true);
as_check('Api 集成列表', $code === 200 && ($json['error'] ?? null) === null && count($json['data']['items']) === 2);
[$code, $raw] = as_api('GET', '/api/v1/after-sales/cases/summary');
$json = json_decode($raw, true);
as_check('Api 集成汇总', $code === 200 && $json['data']['summary']['total'] === 5);

// 鉴权 + 限流（Api 层统一处理）
putenv('API_REQUIRE_TOKEN=1');
[$code, $raw] = as_api('GET', '/api/v1/after-sales/cases');
$json = json_decode($raw, true);
as_check('API_REQUIRE_TOKEN=1 无 token 401', $code === 401 && ($json['error']['code'] ?? '') === 'AUTH_ERROR');
putenv('API_REQUIRE_TOKEN=0');
$pdo->exec('CREATE TABLE api_rate_limit (token_id INTEGER NOT NULL, window_start INTEGER NOT NULL, count INTEGER NOT NULL, PRIMARY KEY (token_id, window_start))');
$limiter = new ApiRateLimiter($pdo);
as_check('限流窗口生效（limit=1 第二次拒绝）', $limiter->hit(7, 1) === true && $limiter->hit(7, 1) === false);

// ---------------------------------------------------------------- 页面真实数据 + POST
as_check('页面走真实仓储', str_contains(as_render('/buyer/after-sales'), '<code>repository</code>'));
$csrf = Cui::csrf();
$result = as_post('/buyer/after-sales/create', ['_csrf' => $csrf, 'order_no' => 'SO-20261126-0002', 'type' => 'refund', 'reason_code' => 'damaged', 'priority' => 'normal', 'qty' => '1', 'amount' => '120']);
$newCases = $repo->listCases(['order_no' => 'SO-20261126-0002'], null, 5);
as_check('POST 表单创建售后单', $result['ok'] === true && count(array_filter($newCases['items'], static fn (array $c): bool => abs((float) $c['amount'] - 120.0) < 0.01)) === 1);
as_post('/buyer/after-sales/action', ['_csrf' => 'wrong-token', 'case_no' => 'AS-20261126-0002', 'action' => 'review']);
as_check('POST CSRF 拒绝', Cui::flash('after_sales_error') !== null);

// Json 端点
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/buyer/after-sales/rows.json';
$_GET = ['limit' => 2];
ob_start();
CuiRouter::dispatch();
$rowsJson = json_decode((string) ob_get_clean(), true);
as_check('行数据 JSON 端点', is_array($rowsJson) && $rowsJson['ok'] === true && count($rowsJson['data']['items']) === 2);
$_SERVER['REQUEST_URI'] = '/buyer/after-sales/summary.json';
$_GET = [];
ob_start();
CuiRouter::dispatch();
$sumJson = json_decode((string) ob_get_clean(), true);
as_check('汇总 JSON 端点', is_array($sumJson) && $sumJson['ok'] === true && $sumJson['data']['summary']['total'] >= 5);

// ---------------------------------------------------------------- 前端 / DDL / 文档
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/trade.js');
$coreJs = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
as_check('JS 售后实现', str_contains($js, 'data-after-sales') && str_contains($js, 'initAfterSales'));
as_check('JS 状态 Tab 键盘', str_contains($js, 'data-after-sales-status-tab') && str_contains($coreJs, "e.key === 'ArrowRight'"));
as_check('JS 加载更多 + 播报', str_contains($js, 'data-after-sales-more') && str_contains($js, 'data-after-sales-live'));
as_check('JS 键盘 r 受理 / a 通过 / f 退款', str_contains($js, 'data-after-sales-form="review"') && str_contains($js, 'data-after-sales-form="approve"') && str_contains($js, 'data-after-sales-form="refund"'));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
as_check('CSS 售后与 390px', str_contains($css, '.as-tabs') && str_contains($css, '.as-detail-grid') && str_contains($css, '@media (max-width:480px)'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/trade.js') . ' 2>&1', $tradeOut, $tradeCode);
    as_check('app.js + trade.js 语法通过 node --check', $jsCode === 0 && $tradeCode === 0);
} else {
    as_check('app.js + trade.js 语法检查（node 不可用跳过）', true);
}
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
as_check('OpenAPI 声明售后 10 路由', is_array($openapi) && count(array_filter(array_keys((array) $openapi['paths']), static fn (string $p): bool => str_starts_with($p, '/api/v1/after-sales/cases'))) === 9);
$doc = PLATFORM_PATH . '/docs/AFTER-SALES-CASE.md';
as_check('契约文档含 dry-run 与错误码', is_file($doc) && str_contains((string) file_get_contents($doc), 'dry-run') && str_contains((string) file_get_contents($doc), 'procurement_conflict'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/079_after_sales_case.sql');
$ddlBody = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
$ddlSafe = preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlBody) !== 1 && preg_match('/ALTER\s+TABLE[^;]*DROP/i', $ddlBody) !== 1 && stripos($ddlBody, 'ON DELETE CASCADE') === false;
as_check('DDL 仅新增且无删除语句', $ddlSafe);
as_check('DDL 幂等唯一键与游标索引', str_contains($ddl, 'UNIQUE KEY uk_sc_after_sales_case_no') && str_contains($ddl, 'idx_sc_after_sales_case_cursor'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);


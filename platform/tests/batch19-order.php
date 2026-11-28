<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #19 · M05 订单（仓储 / 服务 / API 核心）
 *
 * 覆盖：仓储（order_no/dedupe_key 幂等、keyset 游标、非法参数、汇总、事件幂等）、
 *      领域服务（状态机、结构化错误、无 SQL 泄漏）、API 契约（10 路由）、Api 集成、
 *      表未就绪时 GET 200 空数据（不 503）、DDL / OpenAPI / 文档。
 * 页面与交互在 tests/batch20-order.php 覆盖（Batch #20）。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');
putenv('AUTH_SOURCE=demo');

$pass = 0;
$fail = 0;
function od_check(string $label, bool $ok, string $detail = ''): void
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
function od_throws(callable $fn): bool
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
/** @param array<string,mixed>|null $body @return array{0:int,1:string} */
function od_api(string $method, string $path, array $query = [], ?array $body = null): array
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
function od_no_sql_leak(string $text): bool
{
    foreach (['SQLSTATE', 'SELECT ', 'INSERT INTO', 'UPDATE ', 'PDOException', 'sc_trade_order'] as $needle) {
        if (stripos($text, $needle) !== false) {
            return false;
        }
    }
    return true;
}

echo 'Batch19 订单 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 表未就绪：GET 200 空数据（不 503）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch19');
putenv('DB_PASS=');
Auth::attempt('buyer@demo', 'demo123');
[$code, $raw] = od_api('GET', '/api/v1/trade/orders');
$json = json_decode($raw, true);
od_check('表未就绪 GET /api/v1/trade/orders 200 空数据', $code === 200 && is_array($json) && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
[$code, $raw] = od_api('GET', '/api/v1/trade/orders/summary');
$json = json_decode($raw, true);
od_check('表未就绪 GET summary 200', $code === 200 && ($json['error'] ?? null) === null && is_array($json['data']['summary'] ?? null));

// ---------------------------------------------------------------- 仓储 + 服务（SQLite）
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_trade_order (id INTEGER PRIMARY KEY AUTOINCREMENT, order_no TEXT NOT NULL UNIQUE, buyer_id INTEGER NOT NULL DEFAULT 0, seller_code TEXT NOT NULL DEFAULT \'\', seller_name TEXT NOT NULL DEFAULT \'\', contract_no TEXT NOT NULL DEFAULT \'\', title TEXT NOT NULL, qty REAL NOT NULL DEFAULT 0, unit TEXT NOT NULL DEFAULT \'件\', unit_price REAL NOT NULL DEFAULT 0, amount REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT \'CNY\', status TEXT NOT NULL DEFAULT \'pending_confirm\', source_type TEXT NOT NULL DEFAULT \'manual\', source_no TEXT NOT NULL DEFAULT \'\', note TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT UNIQUE, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, confirmed_at TEXT, paid_at TEXT, shipped_at TEXT, completed_at TEXT, cancelled_at TEXT)');
$pdo->exec('CREATE TABLE sc_trade_order_event (id INTEGER PRIMARY KEY AUTOINCREMENT, order_no TEXT NOT NULL, event_type TEXT NOT NULL, from_status TEXT NOT NULL DEFAULT \'\', to_status TEXT NOT NULL DEFAULT \'\', message TEXT NOT NULL DEFAULT \'\', actor TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT NOT NULL UNIQUE, occurred_at TEXT NOT NULL)');

$repo = new PdoOrderLifecycleRepository($pdo);
$service = new TradeOrderLifecycleService($repo);

$created = $service->create([
    'order_no' => 'SO-20261126-0001',
    'title' => '0603 电阻 100kΩ × 50000',
    'seller_name' => '深圳华芯电子',
    'contract_no' => 'CT-20261126-0001',
    'qty' => 50000,
    'unit_price' => 0.012,
    'amount' => 600,
    'currency' => 'CNY',
    'source_type' => 'contract',
    'source_no' => 'CT-20261126-0001',
    'buyer_id' => 7,
    'dedupe_key' => 'buyer7-so-0001',
    'actor' => '李采购',
]);
od_check('创建成功 + 待确认态', $created['created'] === true && $created['order']['status'] === 'pending_confirm');
od_check('金额与进度', abs($created['order']['amount'] - 600.0) < 0.01 && $created['order']['progress_step'] === 1 && $created['order']['progress_total'] === 5);
od_check('创建写 created 事件', $created['event']['created'] === true && $created['event']['row']['event_type'] === 'created');
od_check('可用动作 confirm/cancel', array_keys($created['available_actions']) === ['confirm', 'cancel']);

$dup = $service->create(['order_no' => 'SO-20261126-0001', 'title' => '重复', 'amount' => 1]);
od_check('order_no 幂等返回同一单', $dup['created'] === false && $dup['duplicate'] === true && $dup['order']['order_no'] === 'SO-20261126-0001');
$dup2 = $service->create(['title' => '去重键第二单', 'amount' => 5, 'dedupe_key' => 'buyer7-so-0001']);
od_check('dedupe_key 幂等', $dup2['created'] === false && $dup2['order']['order_no'] === 'SO-20261126-0001');

$soA = $service->create(['order_no' => 'SO-20261126-0002', 'title' => 'TE 连接器 × 800', 'amount' => 5440, 'seller_name' => '东莞恒达元件', 'qty' => 800, 'unit_price' => 6.8]);
$soB = $service->create(['order_no' => 'SO-20261126-0003', 'title' => '铝板 6061 × 1200', 'amount' => 34200, 'seller_name' => '苏州精密制造', 'qty' => 1200, 'unit_price' => 28.5]);
od_check('第二/三单创建', $soA['created'] === true && $soB['created'] === true);

// 仓储命中 / 未命中 / 非法参数
$found = $repo->findOrder('SO-20261126-0001');
od_check('仓储命中订单', $found !== null && $found['order_no'] === 'SO-20261126-0001' && $found['dedupe_key'] === 'buyer7-so-0001');
od_check('仓储未命中返回 null', $repo->findOrder('SO-20991231-ZZZZ') === null);
od_check('仓储非法编号拒绝', od_throws(static fn () => $repo->findOrder('bad')));
od_check('仓储非法 dedupe 拒绝', od_throws(static fn () => $repo->findByDedupeKey('!!')));
od_check('仓储非法金额拒绝', od_throws(static fn () => $repo->createOrder(['order_no' => 'SO-20261126-0009', 'title' => 'x', 'amount' => 0])));
od_check('仓储非法币种拒绝', od_throws(static fn () => $repo->createOrder(['order_no' => 'SO-20261126-0009', 'title' => 'x', 'amount' => 1, 'currency' => 'RMBX'])));
od_check('仓储非法合同号拒绝', od_throws(static fn () => $repo->createOrder(['order_no' => 'SO-20261126-0009', 'title' => 'x', 'amount' => 1, 'contract_no' => 'BAD'])));
od_check('仓储非法数量拒绝', od_throws(static fn () => $repo->createOrder(['order_no' => 'SO-20261126-0009', 'title' => 'x', 'amount' => 1, 'qty' => -1])));
od_check('仓储非法标题长度拒绝', od_throws(static fn () => $repo->createOrder(['order_no' => 'SO-20261126-0009', 'title' => str_repeat('长', 161), 'amount' => 1])));

// 游标分页
$page1 = $repo->listOrders([], null, 2);
od_check('列表游标分页首页', count($page1['items']) === 2 && $page1['next_cursor'] !== null && $page1['cursor_applied'] === false);
$page2 = $repo->listOrders([], $page1['next_cursor'], 2);
od_check('第二页不重叠', count($page2['items']) === 1 && array_intersect(array_column($page1['items'], 'id'), array_column($page2['items'], 'id')) === []);
od_check('第二页 cursor_applied', $page2['cursor_applied'] === true && $page2['next_cursor'] === null);
od_check('非法游标拒绝', od_throws(static fn () => $repo->listOrders([], 'bad-cursor', 5)));
od_check('非法 limit 截断到 1..100', $repo->listOrders([], null, 0)['limit'] === 1 && $repo->listOrders([], null, 999)['limit'] === 100);
od_check('按状态过滤', count($repo->listOrders(['status' => 'pending_confirm'], null, 10)['items']) === 3);
od_check('按合同号过滤', count($repo->listOrders(['contract_no' => 'CT-20261126-0001'], null, 10)['items']) === 1);
od_check('按买家过滤', count($repo->listOrders(['buyer_id' => 7], null, 10)['items']) === 1);
od_check('关键词过滤（编号/标题/供应商）', count($repo->listOrders(['q' => '连接器'], null, 10)['items']) === 1 && count($repo->listOrders(['q' => '苏州'], null, 10)['items']) === 1);
od_check('关键词通配符不放大', count($repo->listOrders(['q' => '%'], null, 10)['items']) === 0);
od_check('非法状态过滤拒绝', od_throws(static fn () => $repo->listOrders(['status' => 'weird'])));
od_check('超长查询词拒绝', od_throws(static fn () => $repo->listOrders(['q' => str_repeat('长', 61)])));

// 汇总
$summary = $repo->summary();
od_check('汇总总数与状态分布', $summary['total'] === 3 && $summary['by_status']['pending_confirm'] === 3);
od_check('汇总金额合计', abs($summary['amount_total'] - (600.0 + 5440.0 + 34200.0)) < 0.5);
od_check('仓储健康检查通过', $repo->healthCheck() === true);
od_check('保留策略不自动删除', $repo->retentionPolicy()['auto_delete'] === false);

// 状态机流转
$confirmed = $service->transition('SO-20261126-0001', 'confirm', '李采购');
od_check('确认流转 + confirmed_at', $confirmed['to_status'] === 'confirmed' && $confirmed['order']['confirmed_at'] !== null && $confirmed['order']['version'] === 2);
od_check('确认记录事件', $confirmed['event']['created'] === true && $confirmed['event']['row']['event_type'] === 'confirmed');
od_check('确认后可用动作 pay/cancel', array_keys($confirmed['available_actions']) === ['pay', 'cancel']);
$paid = $service->transition('SO-20261126-0001', 'pay', '财务');
od_check('支付流转 + paid_at', $paid['to_status'] === 'paid' && $paid['order']['paid_at'] !== null);
od_check('支付后只可发货', array_keys($paid['available_actions']) === ['ship']);
$shipped = $service->transition('SO-20261126-0001', 'ship');
od_check('发货流转 + shipped_at', $shipped['to_status'] === 'shipped' && $shipped['order']['shipped_at'] !== null);
$completed = $service->transition('SO-20261126-0001', 'complete');
od_check('完成终态无可用动作', $completed['to_status'] === 'completed' && $completed['order']['completed_at'] !== null && TradeOrderLifecycleService::availableActions($completed['order']) === []);
$cancelled = $service->transition('SO-20261126-0002', 'cancel');
od_check('取消流转 + cancelled_at', $cancelled['to_status'] === 'cancelled' && $cancelled['order']['cancelled_at'] !== null);

$conflict = $service->safeTransition('SO-20261126-0001', 'pay');
od_check('完成后支付 409', $conflict['ok'] === false && $conflict['error']['code'] === 'procurement_conflict' && $conflict['error']['status'] === 409);
$notFound = $service->safeTransition('SO-20991231-ZZZZ', 'confirm');
od_check('未知订单 404', $notFound['ok'] === false && $notFound['error']['code'] === 'procurement_not_found' && od_no_sql_leak($notFound['error']['message']));
$badAction = $service->safeTransition('SO-20261126-0003', 'teleport');
od_check('未知动作 422', $badAction['ok'] === false && $badAction['error']['code'] === 'invalid_request');
$invalidCreate = $service->safeCreate(['order_no' => 'so-bad', 'title' => '', 'amount' => -1]);
od_check('非法创建 422 结构化错误', $invalidCreate['ok'] === false && $invalidCreate['error']['code'] === 'invalid_request' && od_no_sql_leak($invalidCreate['error']['message']));
od_check('已支付不可取消', $service->safeTransition('SO-20261126-0001', 'cancel')['ok'] === false);

// 事件时间线
$events = $service->events('SO-20261126-0001', null, 2);
od_check('事件列表分页', $events['count'] === 2 && $events['has_more'] === true && $events['next_cursor'] !== null);
$events2 = $service->events('SO-20261126-0001', $events['next_cursor'], 10);
od_check('事件第二页不越界', $events2['count'] >= 1 && array_intersect(array_column($events['items'], 'id'), array_column($events2['items'], 'id')) === []);
od_check('事件数覆盖全部流转', $service->events('SO-20261126-0001', null, 20)['count'] === 5);
od_check('事件非法游标拒绝', $service->safeEvents('SO-20261126-0001', 'bad')['error']['code'] === 'invalid_request');
od_check('事件未知单 404', $service->safeEvents('SO-20991231-ZZZZ')['error']['code'] === 'procurement_not_found');
$again = $repo->appendEvent(['order_no' => 'SO-20261126-0001', 'event_type' => 'created', 'message' => '重复事件', 'dedupe_key' => 'SO-20261126-0001:created:dup']);
$again2 = $repo->appendEvent(['order_no' => 'SO-20261126-0001', 'event_type' => 'created', 'message' => '重复事件', 'dedupe_key' => 'SO-20261126-0001:created:dup']);
od_check('事件 dedupe_key 幂等', $again['created'] === true && $again2['created'] === false && $again['id'] === $again2['id']);
od_check('仓储非法事件类型拒绝', od_throws(static fn () => $repo->appendEvent(['order_no' => 'SO-20261126-0001', 'event_type' => 'weird'])));

// 仓储故障 → 结构化 503（不删除任何表，用空库模拟）
$brokenPdo = new PDO('sqlite::memory:');
$brokenService = new TradeOrderLifecycleService(new PdoOrderLifecycleRepository($brokenPdo));
$broken = $brokenService->safeList([], null, 10);
od_check('仓储故障转 503 且无 SQL 泄漏', $broken['ok'] === false && $broken['error']['code'] === 'procurement_unavailable' && od_no_sql_leak($broken['error']['message']));
od_check('无仓储演示列表', (new TradeOrderLifecycleService())->safeList()['ok'] === true);
od_check('错误码表 4 项', count(TradeOrderLifecycleService::errorCodes()) === 4 && TradeOrderLifecycleService::errorCodes()['procurement_not_found'] === 404);
od_check('状态机迁移 6 条', count(TradeOrderLifecycleService::transitions()) === 6);
od_check('状态标签 6 档', count(TradeOrderLifecycleService::statusLabels()) === 6);
od_check('演示数据 4 行', count(TradeOrderLifecycleService::kpis((new TradeOrderLifecycleService())->summary()['summary'])) === 5);

// ---------------------------------------------------------------- API 契约
$orderApi = new OrderLifecycleApi($service);
[$status, $payload] = $orderApi->handle('GET', '/api/v1/trade/orders', ['limit' => 2]);
od_check('API 列表游标分页', $status === 200 && ($payload['error'] ?? null) === null && count($payload['data']['items']) === 2 && $payload['data']['has_more'] === true);
[$status, $payload] = $orderApi->handle('POST', '/api/v1/trade/orders', [], ['order_no' => 'SO-20261126-0100', 'title' => 'API 创建订单', 'amount' => 100, 'dedupe_key' => 'api-so-0100']);
od_check('API 创建 201', $status === 201 && $payload['data']['created'] === true);
[$status, $payload] = $orderApi->handle('POST', '/api/v1/trade/orders', [], ['order_no' => 'SO-20261126-0100', 'title' => '重复', 'amount' => 1]);
od_check('API 重复创建 200 幂等', $status === 200 && $payload['data']['created'] === false && $payload['data']['duplicate'] === true);
[$status, $payload] = $orderApi->handle('GET', '/api/v1/trade/orders/SO-20261126-0100');
od_check('API 详情含事件', $status === 200 && $payload['data']['order']['order_no'] === 'SO-20261126-0100' && $payload['data']['event_count'] >= 1);
[$status, $payload] = $orderApi->handle('POST', '/api/v1/trade/orders/SO-20261126-0100/confirm', [], ['actor' => 'api']);
od_check('API 确认', $status === 200 && $payload['data']['to_status'] === 'confirmed');
[$status, $payload] = $orderApi->handle('POST', '/api/v1/trade/orders/SO-20261126-0100/pay', [], ['actor' => 'api']);
od_check('API 支付', $status === 200 && $payload['data']['to_status'] === 'paid');
[$status, $payload] = $orderApi->handle('POST', '/api/v1/trade/orders/SO-20261126-0100/ship', [], ['actor' => 'api']);
od_check('API 发货', $status === 200 && $payload['data']['to_status'] === 'shipped');
[$status, $payload] = $orderApi->handle('POST', '/api/v1/trade/orders/SO-20261126-0100/complete', [], ['actor' => 'api']);
od_check('API 完成', $status === 200 && $payload['data']['to_status'] === 'completed');
[$status, $payload] = $orderApi->handle('POST', '/api/v1/trade/orders/SO-20261126-0100/confirm');
od_check('API 非法流转 409', $status === 409 && $payload['error']['code'] === 'procurement_conflict');
[$status, $payload] = $orderApi->handle('GET', '/api/v1/trade/orders/summary');
od_check('API 汇总 KPI', $status === 200 && isset($payload['data']['summary']['by_status'], $payload['data']['kpis'][0]['key']));
[$status, $payload] = $orderApi->handle('GET', '/api/v1/trade/orders/SO-20261126-0001/events', ['limit' => 2]);
od_check('API 事件列表', $status === 200 && count($payload['data']['items']) === 2 && $payload['data']['has_more'] === true);
[$status, $payload] = $orderApi->handle('GET', '/api/v1/trade/orders/SO-20991231-ZZZZ');
od_check('API 未知单 404', $status === 404 && $payload['error']['code'] === 'procurement_not_found');
[$status, $payload] = $orderApi->handle('GET', '/api/v1/trade/orders/unknown/route');
od_check('API 未知路由 404', $status === 404 && $payload['error']['code'] === 'route_not_found');
[$status, $payload] = $orderApi->handle('DELETE', '/api/v1/trade/orders');
od_check('API 方法不允许 405', $status === 405 && $payload['error']['code'] === 'method_not_allowed');
od_check('API 路由表 10 条', count(OrderLifecycleApi::routes()) === 10);
od_check('API 规则 6 条', count(OrderLifecycleApi::rules()) === 6);

// Api 集成（真实 SQLite）
[$code, $raw] = od_api('GET', '/api/v1/trade/orders', ['limit' => 3]);
$json = json_decode($raw, true);
od_check('Api 集成列表', $code === 200 && is_array($json) && ($json['error'] ?? null) === null && count($json['data']['items']) === 3);
[$code, $raw] = od_api('POST', '/api/v1/trade/orders', [], ['order_no' => 'SO-20261126-0101', 'title' => '集成创建', 'amount' => 8, 'dedupe_key' => 'api-so-0101']);
$json = json_decode($raw, true);
od_check('Api 集成创建', $code === 201 && is_array($json) && $json['data']['created'] === true && isset($json['meta']['request_id']));
[$code, $raw] = od_api('GET', '/api/v1/trade/orders/summary');
$json = json_decode($raw, true);
od_check('Api 集成汇总', $code === 200 && $json['data']['summary']['total'] >= 4);

// ---------------------------------------------------------------- DDL / OpenAPI / 文档
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
od_check('OpenAPI 声明订单接口', is_array($openapi) && isset(
    $openapi['paths']['/api/v1/trade/orders']['get'],
    $openapi['paths']['/api/v1/trade/orders']['post'],
    $openapi['paths']['/api/v1/trade/orders/{order_no}']['get'],
    $openapi['paths']['/api/v1/trade/orders/{order_no}/pay']['post']
));
$doc = PLATFORM_PATH . '/docs/ORDER-LIFECYCLE.md';
od_check('契约文档存在且含状态机', is_file($doc) && str_contains((string) file_get_contents($doc), 'pending_confirm') && str_contains((string) file_get_contents($doc), 'procurement_conflict'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/076_order_lifecycle.sql');
$ddlBody = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
$ddlSafe = preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlBody) !== 1 && preg_match('/ALTER\s+TABLE[^;]*DROP/i', $ddlBody) !== 1 && stripos($ddlBody, 'ON DELETE CASCADE') === false;
od_check('DDL 仅新增且无删除语句', $ddlSafe);
od_check('DDL 幂等唯一键与游标索引', str_contains($ddl, 'UNIQUE KEY uk_sc_trade_order_no') && str_contains($ddl, 'idx_sc_trade_order_cursor'));
od_check('DDL 事件幂等键', str_contains($ddl, 'UNIQUE KEY uk_sc_trade_order_event'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

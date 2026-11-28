<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #20 · M05 结算分账（仓储 / 服务 / API）
 *
 * 覆盖：仓储（plan_no/dedupe_key 幂等、keyset 游标、金额公式、非法参数、汇总、事件幂等）、
 *      领域服务（状态机、结构化错误、无 SQL 泄漏）、API 契约（4 路由）、Api 集成、
 *      表未就绪时 GET 200 空数据（不 503）、DDL / OpenAPI / 文档。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');
putenv('AUTH_SOURCE=demo');

$pass = 0;
$fail = 0;
function st_check(string $label, bool $ok, string $detail = ''): void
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
function st_throws(callable $fn): bool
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
function st_api(string $method, string $path, array $query = [], ?array $body = null): array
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
function st_no_sql_leak(string $text): bool
{
    foreach (['SQLSTATE', 'SELECT ', 'INSERT INTO', 'UPDATE ', 'PDOException', 'sc_trade_settlement'] as $needle) {
        if (stripos($text, $needle) !== false) {
            return false;
        }
    }
    return true;
}

echo 'Batch20 结算分账 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 表未就绪：GET 200 空数据（不 503）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch20');
putenv('DB_PASS=');
Auth::attempt('buyer@demo', 'demo123');
[$code, $raw] = st_api('GET', '/api/v1/settlements/plans');
$json = json_decode($raw, true);
st_check('表未就绪 GET /settlements/plans 200 空数据', $code === 200 && is_array($json) && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
[$code, $raw] = st_api('GET', '/api/v1/settlements/plans/summary');
$json = json_decode($raw, true);
st_check('表未就绪 GET summary 200', $code === 200 && ($json['error'] ?? null) === null && is_array($json['data']['summary'] ?? null));

// ---------------------------------------------------------------- 仓储 + 服务（SQLite）
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_trade_settlement (id INTEGER PRIMARY KEY AUTOINCREMENT, plan_no TEXT NOT NULL UNIQUE, order_no TEXT NOT NULL DEFAULT \'\', seller_code TEXT NOT NULL DEFAULT \'\', seller_name TEXT NOT NULL DEFAULT \'\', gross_amount REAL NOT NULL DEFAULT 0, commission_amount REAL NOT NULL DEFAULT 0, qc_amount REAL NOT NULL DEFAULT 0, logistics_amount REAL NOT NULL DEFAULT 0, refund_amount REAL NOT NULL DEFAULT 0, seller_net REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT \'CNY\', status TEXT NOT NULL DEFAULT \'draft\', cycle TEXT NOT NULL DEFAULT \'T+1\', dedupe_key TEXT UNIQUE, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, submitted_at TEXT, approved_at TEXT, released_at TEXT, cancelled_at TEXT)');
$pdo->exec('CREATE TABLE sc_trade_settlement_event (id INTEGER PRIMARY KEY AUTOINCREMENT, plan_no TEXT NOT NULL, event_type TEXT NOT NULL, from_status TEXT NOT NULL DEFAULT \'\', to_status TEXT NOT NULL DEFAULT \'\', message TEXT NOT NULL DEFAULT \'\', actor TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT NOT NULL UNIQUE, occurred_at TEXT NOT NULL)');
$repo = new PdoSettlementPlanRepository($pdo);
$service = new SettlementPlanService($repo);

$created = $service->create([
    'plan_no' => 'STL-20261126-0001',
    'order_no' => 'SO-20261126-0001',
    'seller_code' => 'S1',
    'seller_name' => '深圳华芯电子',
    'gross_amount' => 728.85,
    'qc_amount' => 10,
    'logistics_amount' => 5,
    'cycle' => 'T+1',
    'dedupe_key' => 'so-20261126-0001-settle',
]);
st_check('创建成功 + 草稿态', $created['created'] === true && $created['plan']['status'] === 'draft');
st_check('默认佣金 5% + 净额公式', abs($created['plan']['commission_amount'] - 36.44) < 0.01 && abs($created['plan']['seller_net'] - 677.41) < 0.01);
st_check('创建写 created 事件', $created['event']['created'] === true);
st_check('可用动作 submit/cancel', array_keys($created['available_actions']) === ['submit', 'cancel']);
$dup = $service->create(['plan_no' => 'STL-20261126-0001', 'gross_amount' => 1]);
st_check('plan_no 幂等', $dup['created'] === false && $dup['plan']['plan_no'] === 'STL-20261126-0001');
$dup2 = $service->create(['gross_amount' => 2, 'dedupe_key' => 'so-20261126-0001-settle']);
st_check('dedupe_key 幂等', $dup2['created'] === false && $dup2['plan']['plan_no'] === 'STL-20261126-0001');
$stlA = $service->create(['plan_no' => 'STL-20261126-0002', 'order_no' => 'SO-20261126-0002', 'gross_amount' => 5440, 'cycle' => 'T+7', 'seller_name' => '东莞恒达元件']);
$stlB = $service->create(['plan_no' => 'STL-20261126-0003', 'gross_amount' => 34200, 'cycle' => 'T+30', 'seller_name' => '苏州精密制造']);
st_check('第二/三单创建', $stlA['created'] === true && $stlB['created'] === true);

// 命中 / 未命中 / 非法参数
st_check('仓储命中计划', $repo->findPlan('STL-20261126-0001') !== null && $repo->findPlan('STL-20261126-0001')['seller_net'] > 0);
st_check('仓储未命中返回 null', $repo->findPlan('STL-20991231-ZZZZ') === null);
st_check('仓储非法编号拒绝', st_throws(static fn () => $repo->findPlan('bad')));
st_check('仓储非法 dedupe 拒绝', st_throws(static fn () => $repo->findByDedupeKey('!!')));
st_check('仓储非法总额拒绝', st_throws(static fn () => $repo->createPlan(['plan_no' => 'STL-20261126-0009', 'gross_amount' => 0])));
st_check('仓储扣减超过总额拒绝', st_throws(static fn () => $repo->createPlan(['plan_no' => 'STL-20261126-0009', 'gross_amount' => 10, 'commission_amount' => 11])));
st_check('仓储非法周期拒绝', st_throws(static fn () => $repo->createPlan(['plan_no' => 'STL-20261126-0009', 'gross_amount' => 10, 'cycle' => 'T+99'])));
st_check('仓储非法订单号拒绝', st_throws(static fn () => $repo->createPlan(['plan_no' => 'STL-20261126-0009', 'gross_amount' => 10, 'order_no' => 'BAD'])));
st_check('仓储非法币种拒绝', st_throws(static fn () => $repo->createPlan(['plan_no' => 'STL-20261126-0009', 'gross_amount' => 10, 'currency' => 'RMBX'])));

// 游标 / 过滤 / 汇总
$page1 = $repo->listPlans([], null, 2);
st_check('列表游标分页首页', count($page1['items']) === 2 && $page1['next_cursor'] !== null);
$page2 = $repo->listPlans([], $page1['next_cursor'], 2);
st_check('第二页不重叠', count($page2['items']) === 1 && array_intersect(array_column($page1['items'], 'id'), array_column($page2['items'], 'id')) === []);
st_check('非法游标拒绝', st_throws(static fn () => $repo->listPlans([], 'bad', 5)));
st_check('按状态过滤', count($repo->listPlans(['status' => 'draft'], null, 10)['items']) === 3);
st_check('按周期过滤', count($repo->listPlans(['cycle' => 'T+7'], null, 10)['items']) === 1);
st_check('按订单过滤', count($repo->listPlans(['order_no' => 'SO-20261126-0002'], null, 10)['items']) === 1);
st_check('关键词过滤', count($repo->listPlans(['q' => '苏州'], null, 10)['items']) === 1);
st_check('关键词通配符不放大', count($repo->listPlans(['q' => '%'], null, 10)['items']) === 0);
st_check('非法状态过滤拒绝', st_throws(static fn () => $repo->listPlans(['status' => 'weird'])));
$summary = $repo->summary();
st_check('汇总总数与周期分布', $summary['total'] === 3 && $summary['by_cycle']['T+7'] === 1);
st_check('汇总总额与净额', abs($summary['gross_total'] - (728.85 + 5440.0 + 34200.0)) < 0.5 && $summary['net_total'] > 0);
st_check('仓储健康检查与保留策略', $repo->healthCheck() === true && $repo->retentionPolicy()['auto_delete'] === false);

// 状态机
$submitted = $service->transition('STL-20261126-0001', 'submit', '财务');
st_check('提交复核 + submitted_at', $submitted['to_status'] === 'pending_review' && $submitted['plan']['submitted_at'] !== null);
st_check('提交后可用动作 approve/cancel', array_keys($submitted['available_actions']) === ['approve', 'cancel']);
$approved = $service->transition('STL-20261126-0001', 'approve', '财务经理');
st_check('复核通过 + approved_at', $approved['to_status'] === 'approved' && $approved['plan']['approved_at'] !== null);
$released = $service->transition('STL-20261126-0001', 'release', '出纳');
st_check('放款 + released_at', $released['to_status'] === 'released' && $released['plan']['released_at'] !== null && SettlementPlanService::availableActions($released['plan']) === []);
$cancelled = $service->transition('STL-20261126-0002', 'cancel');
st_check('取消结算', $cancelled['to_status'] === 'cancelled');
$conflict = $service->safeTransition('STL-20261126-0001', 'submit');
st_check('已放款再提交 409', $conflict['ok'] === false && $conflict['error']['code'] === 'procurement_conflict');
$notFound = $service->safeTransition('STL-20991231-ZZZZ', 'submit');
st_check('未知计划 404', $notFound['ok'] === false && $notFound['error']['code'] === 'procurement_not_found' && st_no_sql_leak($notFound['error']['message']));
$badAction = $service->safeTransition('STL-20261126-0003', 'teleport');
st_check('未知动作 422', $badAction['ok'] === false && $badAction['error']['code'] === 'invalid_request');
$invalidCreate = $service->safeCreate(['plan_no' => 'stl-bad', 'gross_amount' => -1]);
st_check('非法创建 422', $invalidCreate['ok'] === false && $invalidCreate['error']['code'] === 'invalid_request' && st_no_sql_leak($invalidCreate['error']['message']));

// 事件
$events = $service->events('STL-20261126-0001', null, 2);
st_check('事件分页', $events['count'] === 2 && $events['has_more'] === true);
st_check('事件数覆盖全部流转', $service->events('STL-20261126-0001', null, 20)['count'] === 4);
st_check('事件非法游标拒绝', $service->safeEvents('STL-20261126-0001', 'bad')['error']['code'] === 'invalid_request');
$again = $repo->appendEvent(['plan_no' => 'STL-20261126-0001', 'event_type' => 'created', 'dedupe_key' => 'STL-20261126-0001:dup:x']);
$again2 = $repo->appendEvent(['plan_no' => 'STL-20261126-0001', 'event_type' => 'created', 'dedupe_key' => 'STL-20261126-0001:dup:x']);
st_check('事件 dedupe_key 幂等', $again['created'] === true && $again2['created'] === false && $again['id'] === $again2['id']);

// 仓储故障 → 结构化 503
$brokenPdo = new PDO('sqlite::memory:');
$broken = (new SettlementPlanService(new PdoSettlementPlanRepository($brokenPdo)))->safeList([], null, 10);
st_check('仓储故障转 503 且无 SQL 泄漏', $broken['ok'] === false && $broken['error']['code'] === 'procurement_unavailable' && st_no_sql_leak($broken['error']['message']));
st_check('无仓储演示列表可用', (new SettlementPlanService())->safeList()['ok'] === true);
st_check('错误码表 4 项', count(SettlementPlanService::errorCodes()) === 4);
st_check('状态标签 5 档', count(SettlementPlanService::statusLabels()) === 5);
st_check('状态机迁移 5 条', count(SettlementPlanService::transitions()) === 5);

// ---------------------------------------------------------------- API 契约（4 路由）
$settlementApi = new SettlementPlanApi($service);
[$status, $payload] = $settlementApi->handle('GET', '/api/v1/settlements/plans', ['limit' => 2]);
st_check('API 列表', $status === 200 && count($payload['data']['items']) === 2);
[$status, $payload] = $settlementApi->handle('POST', '/api/v1/settlements/plans', [], ['plan_no' => 'STL-20261126-0100', 'gross_amount' => 1000, 'dedupe_key' => 'api-stl-0100']);
st_check('API 创建 201', $status === 201 && $payload['data']['created'] === true);
[$status, $payload] = $settlementApi->handle('POST', '/api/v1/settlements/plans', [], ['plan_no' => 'STL-20261126-0100', 'gross_amount' => 1]);
st_check('API 幂等重复 200', $status === 200 && $payload['data']['created'] === false);
[$status, $payload] = $settlementApi->handle('GET', '/api/v1/settlements/plans/STL-20261126-0100');
st_check('API 详情', $status === 200 && $payload['data']['plan']['plan_no'] === 'STL-20261126-0100' && $payload['data']['event_count'] >= 1);
[$status, $payload] = $settlementApi->handle('GET', '/api/v1/settlements/plans/summary');
st_check('API 汇总', $status === 200 && $payload['data']['summary']['total'] === 4);
[$status, $payload] = $settlementApi->handle('GET', '/api/v1/settlements/plans/STL-20991231-ZZZZ');
st_check('API 未知计划 404', $status === 404 && $payload['error']['code'] === 'procurement_not_found');
[$status, $payload] = $settlementApi->handle('DELETE', '/api/v1/settlements/plans');
st_check('API 方法不允许 405', $status === 405);
st_check('API 路由表 10 条', count(SettlementPlanApi::routes()) === 10);
st_check('API 规则 8 条（Batch21 扩展）', count(SettlementPlanApi::rules()) === 8);

// Api 集成
[$code, $raw] = st_api('GET', '/api/v1/settlements/plans', ['limit' => 2]);
$json = json_decode($raw, true);
st_check('Api 集成列表', $code === 200 && ($json['error'] ?? null) === null && count($json['data']['items']) === 2);
[$code, $raw] = st_api('POST', '/api/v1/settlements/plans', [], ['plan_no' => 'STL-20261126-0101', 'gross_amount' => 100, 'dedupe_key' => 'api-stl-0101']);
$json = json_decode($raw, true);
st_check('Api 集成创建', $code === 201 && $json['data']['created'] === true);

// ---------------------------------------------------------------- DDL / OpenAPI / 文档
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
st_check('OpenAPI 声明结算 9 路径（Batch21 扩展）', is_array($openapi) && count(array_filter(array_keys((array) $openapi['paths']), static fn (string $p): bool => str_starts_with($p, '/api/v1/settlements/plans'))) === 9);
$doc = PLATFORM_PATH . '/docs/SETTLEMENT-PLAN.md';
st_check('契约文档含金额公式', is_file($doc) && str_contains((string) file_get_contents($doc), 'seller_net') && str_contains((string) file_get_contents($doc), 'pending_review'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/078_settlement_plan.sql');
$ddlBody = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
$ddlSafe = preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlBody) !== 1 && preg_match('/ALTER\s+TABLE[^;]*DROP/i', $ddlBody) !== 1 && stripos($ddlBody, 'ON DELETE CASCADE') === false;
st_check('DDL 仅新增且无删除语句', $ddlSafe);
st_check('DDL 幂等唯一键与游标索引', str_contains($ddl, 'UNIQUE KEY uk_sc_trade_settlement_no') && str_contains($ddl, 'idx_sc_trade_settlement_cursor'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

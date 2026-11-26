<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Wave 6：搜索页接线 / 订单分片网关 / 预占释放执行器 / CI 守卫 / 容量看板 验收。
 */
$pass = 0;
$fail = 0;
function w6s_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo 'Wave6 搜索/订单/运维 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// -------------------------------------------------- 搜索页接线
$terms = [
    ['term' => '电阻 0603', 'hits' => 100, 'type' => 'material'],
    ['term' => '电阻 0805', 'hits' => 50, 'type' => 'material'],
    ['term' => '电容 0603', 'hits' => 30, 'type' => 'material'],
];
$attrRows = [
    ['attr_code' => 'package', 'value_text' => '0603'],
    ['attr_code' => 'package', 'value_text' => '0603'],
    ['attr_code' => 'package', 'value_text' => '0805'],
];
$normal = SearchPageData::build(
    ['q' => '电阻', 'surface' => 'search', 'role' => 'public'],
    ['search_ok' => true, 'cache_ok' => true, 'db_ok' => true],
    $terms,
    $attrRows,
    [101, 102, 103]
);
w6s_check('正常模式全量', $normal['mode'] === 'normal' && $normal['ttl'] === 60 && count($normal['suggestions']) === 2 && $normal['facets']['package'][0]['count'] === 2);
w6s_check('结果截断到上限', $normal['max_results'] === 100 && $normal['result_ids'] === [101, 102, 103]);
$degraded = SearchPageData::build(
    ['q' => '电阻'],
    ['search_ok' => false, 'cache_ok' => false, 'db_ok' => true],
    $terms,
    $attrRows,
    array_fill(0, 50, 1)
);
w6s_check('DB 降级：最多 20 条、无建议', $degraded['mode'] === 'db_fallback' && $degraded['max_results'] === 20 && count($degraded['result_ids']) === 20 && $degraded['suggestions'] === []);
w6s_check('降级提示非空', $degraded['notice'] !== '');
$filtersOnly = SearchPageData::build(['q' => 'x'], ['search_ok' => false, 'cache_ok' => false, 'db_ok' => false], $terms, $attrRows, []);
w6s_check('filters_only 无关键词', $filtersOnly['allow_keyword'] === false && $filtersOnly['ttl'] === 0 && $filtersOnly['empty'] === true);
w6s_check('空结果负缓存', $filtersOnly['negative'] === false && SearchPageData::build(['q' => '无结果'], ['search_ok' => true, 'cache_ok' => true, 'db_ok' => true], [], [], [])['negative'] === true);
w6s_check('页面区块约定 5 个', count(SearchPageData::blocks()) === 5);

// -------------------------------------------------- 订单分片网关
$shards = [];
for ($i = 0; $i < 4; $i++) {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY AUTOINCREMENT, buyer_enterprise_id INTEGER, order_no TEXT, status TEXT, total REAL)');
    $shards[$i] = $pdo;
}
$gw = new OrderShardGateway(new OrderShardRouter(new ScaleShardMap(['enterprise' => 4, 'material' => 8, 'listing' => 8, 'order' => 4])), $shards);
$id1 = $gw->createOrder(5, ['order_no' => 'SO-1', 'total' => 100]);
w6s_check('订单写入正确分片', $id1 > 0 && (int) $shards[1]->query('SELECT COUNT(*) FROM sales_order')->fetchColumn() === 1);
$gw->createOrder(7, ['order_no' => 'SO-2', 'total' => 50]);
$orders = $gw->ordersOfBuyer(5);
w6s_check('按买家读本分片', count($orders) === 1 && $orders[0]['order_no'] === 'SO-1');
$batch = $gw->batchOrders([5, 7, 21]);
w6s_check('跨分片批量合并', count($batch['items']) === 2 && $batch['shards'] >= 1);
$missing = false;
try { (new OrderShardGateway(new OrderShardRouter(new ScaleShardMap()), [])); } catch (InvalidArgumentException) { $missing = true; }
w6s_check('空分片拒绝', $missing);
$seller = (new OrderShardRouter(new ScaleShardMap()))->sellerView(5);
w6s_check('卖家走读模型', $seller['allowed'] === false);
w6s_check('订单网关规则 4 条', count(OrderShardGateway::rules()) === 4);

// -------------------------------------------------- 预占释放执行器
$now = time();
$rows = [
    ['id' => 1, 'expires_at' => date('Y-m-d H:i:s', $now - 60), 'qty' => 10],
    ['id' => 2, 'expires_at' => date('Y-m-d H:i:s', $now + 600), 'qty' => 5],
    ['id' => 3, 'expires_at' => date('Y-m-d H:i:s', $now - 60), 'qty' => 3],
];
$released = [];
$runner = new ReservationReleaseRunner(static function (int $id) use (&$released): bool { $released[] = $id; return true; }, 1);
$dry = $runner->run($rows, true);
w6s_check('dry-run 不改状态', $dry['planned'] === 2 && $dry['released'] === 0 && $released === []);
$real = $runner->run($rows, false);
w6s_check('执行释放 2 条', $real['released'] === 2 && $released === [1, 3] && $real['batches'] === 2);
$failRunner = new ReservationReleaseRunner(static fn (int $id): bool => false);
w6s_check('更新失败计数', $failRunner->run($rows, false)['failed'] === 2);
w6s_check('预占释放规则 4 条', count(ReservationReleaseRunner::rules()) === 4);

// -------------------------------------------------- CI 守卫
$result = CiGuardChecklist::run(
    static fn (): array => ['ok' => true, 'detail' => 'scanned=1 violations=0'],
    static fn (): array => CiGuardChecklist::slowQuerySample(),
    static fn (): array => CiGuardChecklist::planIntegrity(STORAGE_PATH . '/scale-plan-10000.csv')
);
w6s_check('CI 三项全通过', $result['ok'] === true && count($result['checks']) === 3);
w6s_check('慢查询样例判定', CiGuardChecklist::slowQuerySample()['ok'] === true);
w6s_check('计划完整性 10,000 行', CiGuardChecklist::planIntegrity(STORAGE_PATH . '/scale-plan-10000.csv')['ok'] === true);
$broken = CiGuardChecklist::run(
    static fn (): array => ['ok' => false, 'detail' => 'boom'],
    static fn (): array => CiGuardChecklist::slowQuerySample(),
    static function (): array { throw new RuntimeException('x'); }
);
w6s_check('守卫失败传播', $broken['ok'] === false && count($broken['checks']) === 3);
w6s_check('CI 规则 4 条', count(CiGuardChecklist::rules()) === 4);

// -------------------------------------------------- 脚本入口（只读/安全）
$res = [];
$code = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/release-expired-reservations.php') . ' 2>&1', $res, $code);
w6s_check('预占任务无库安全跳过', $code === 0 && (str_contains(implode("\n", $res), 'SKIP') || str_contains(implode("\n", $res), 'DRY-RUN')));
$res2 = [];
$code2 = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/ci-guards.php') . ' --json 2>&1', $res2, $code2);
$report = json_decode(implode("\n", $res2), true);
w6s_check('CI 脚本可运行', $code2 === 0 && is_array($report) && ($report['ok'] ?? false) === true);
$execDenied = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/release-expired-reservations.php') . ' --execute 2>&1', $res3, $execDenied);
w6s_check('--execute 无授权拒绝', $execDenied === 2);

// -------------------------------------------------- 容量看板页
$_SESSION['auth_user'] = ['id' => 1, 'account' => 'admin@demo', 'name' => 'Admin', 'role' => 'admin'];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/ops/capacity';
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_GET = [];
ob_start();
try {
    CuiRouter::dispatch();
    $html = (string) ob_get_clean();
    $ok = true;
} catch (Throwable) {
    ob_end_clean();
    $html = '';
    $ok = false;
}
w6s_check('容量看板渲染', $ok && strlen($html) > 4000 && str_contains($html, '容量水位与告警') && str_contains($html, '分片水位'));
Auth::logout();
unset($_SESSION['auth_user']);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

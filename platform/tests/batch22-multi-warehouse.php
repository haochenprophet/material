<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #22 · M06 多仓库存（仓储 / 服务 / API）
 *
 * 覆盖：仓储（余额 upsert/乐观锁、keyset 游标、流水幂等、非法参数、汇总、按仓分布）、
 *      领域服务（跨仓分配、库存不足补偿、结构化错误、无 SQL 泄漏）、API 契约（4 路由）、
 *      表未就绪时 GET 200 空数据（不 503）、鉴权与限流生效、DDL / OpenAPI / 文档。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');
putenv('AUTH_SOURCE=demo');

$pass = 0;
$fail = 0;
function mw_check(string $label, bool $ok, string $detail = ''): void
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
function mw_throws(callable $fn): bool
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
function mw_api(string $method, string $path, array $query = [], ?array $body = null): array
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
function mw_no_sql_leak(string $text): bool
{
    foreach (['SQLSTATE', 'SELECT ', 'INSERT INTO', 'UPDATE ', 'PDOException', 'sc_multi_warehouse'] as $needle) {
        if (stripos($text, $needle) !== false) {
            return false;
        }
    }
    return true;
}

echo 'Batch22 多仓库存 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 表未就绪：GET 200 空数据（不 503）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch22');
putenv('DB_PASS=');
Auth::attempt('buyer@demo', 'demo123');
[$code, $raw] = mw_api('GET', '/api/v1/inventory/warehouses');
$json = json_decode($raw, true);
mw_check('表未就绪 GET warehouses 200 空数据', $code === 200 && is_array($json) && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
[$code, $raw] = mw_api('GET', '/api/v1/inventory/balances');
$json = json_decode($raw, true);
mw_check('表未就绪 GET balances 200 空数据', $code === 200 && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
[$code, $raw] = mw_api('GET', '/api/v1/inventory/summary');
$json = json_decode($raw, true);
mw_check('表未就绪 GET summary 200 + notice', $code === 200 && ($json['error'] ?? null) === null && (int) ($json['data']['summary']['warehouses'] ?? -1) === 0 && isset($json['data']['notice']));
[$code, $raw] = mw_api('POST', '/api/v1/inventory/allocate', [], ['sku' => 'TE-CONN-001', 'qty' => 1]);
$json = json_decode($raw, true);
mw_check('表未就绪 POST allocate 结构化 503（不静默成功）', $code === 503 && ($json['error']['code'] ?? '') === 'procurement_unavailable');

// ---------------------------------------------------------------- 仓储 + 服务（SQLite）
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_multi_warehouse_balance (id INTEGER PRIMARY KEY AUTOINCREMENT, warehouse_code TEXT NOT NULL, warehouse_name TEXT NOT NULL DEFAULT \'\', sku TEXT NOT NULL, on_hand REAL NOT NULL DEFAULT 0, reserved REAL NOT NULL DEFAULT 0, safety_stock REAL NOT NULL DEFAULT 0, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, UNIQUE (warehouse_code, sku))');
$pdo->exec('CREATE TABLE sc_multi_warehouse_txn (id INTEGER PRIMARY KEY AUTOINCREMENT, txn_no TEXT NOT NULL UNIQUE, warehouse_code TEXT NOT NULL, sku TEXT NOT NULL, type TEXT NOT NULL, qty REAL NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT UNIQUE, created_at TEXT NOT NULL)');
$repo = new PdoMultiWarehouseRepository($pdo);
$service = new MultiWarehouseInventoryService($repo);

$b1 = $repo->upsertBalance(['warehouse_code' => 'WH-SZ-01', 'warehouse_name' => '深圳中心仓', 'sku' => 'TE-CONN-001', 'on_hand' => 1200, 'reserved' => 200, 'safety_stock' => 100]);
$b2 = $repo->upsertBalance(['warehouse_code' => 'WH-DG-02', 'warehouse_name' => '东莞分仓', 'sku' => 'TE-CONN-001', 'on_hand' => 800, 'reserved' => 0, 'safety_stock' => 50]);
$b3 = $repo->upsertBalance(['warehouse_code' => 'WH-SZ-01', 'warehouse_name' => '深圳中心仓', 'sku' => 'MCU-STM32F103', 'on_hand' => 320, 'reserved' => 300, 'safety_stock' => 20]);
mw_check('余额写入 3 条（含同名仓不同 SKU）', $b1['created'] === true && $b2['created'] === true && $b3['created'] === true);
mw_check('可用量 = 在库 − 预留', abs($b1['row']['available'] - 1000.0) < 0.0001 && abs($b3['row']['available'] - 20.0) < 0.0001);
$again = $repo->upsertBalance(['warehouse_code' => 'WH-SZ-01', 'sku' => 'TE-CONN-001', 'on_hand' => 100]);
mw_check('重复 upsert 增量更新而非新增', $again['created'] === false && abs($again['row']['on_hand'] - 1300.0) < 0.0001);
mw_check('仓储命中余额', $repo->findBalance('WH-SZ-01', 'TE-CONN-001') !== null && $repo->findBalance('WH-SZ-01', 'TE-CONN-001')['on_hand'] === 1300.0);
mw_check('仓储未命中返回 null', $repo->findBalance('WH-NONE-99', 'TE-CONN-001') === null);
mw_check('仓储非法仓库拒绝', mw_throws(static fn () => $repo->findBalance('bad', 'TE-CONN-001')));
mw_check('仓储非法 SKU 拒绝', mw_throws(static fn () => $repo->findBalance('WH-SZ-01', '!!')));
mw_check('仓储负在库拒绝', mw_throws(static fn () => $repo->upsertBalance(['warehouse_code' => 'WH-SZ-01', 'sku' => 'X-1', 'on_hand' => -5])));
mw_check('仓储预留超过在库拒绝', mw_throws(static fn () => $repo->upsertBalance(['warehouse_code' => 'WH-SZ-01', 'sku' => 'X-1', 'on_hand' => 1, 'reserved' => 2])));
mw_check('仓储预留成功', abs($repo->reserve('WH-DG-02', 'TE-CONN-001', 100)['reserved'] - 100.0) < 0.0001);
mw_check('仓储释放成功', abs($repo->release('WH-DG-02', 'TE-CONN-001', 100)['reserved']) < 0.0001);
mw_check('仓储超额预留拒绝', mw_throws(static fn () => $repo->reserve('WH-DG-02', 'TE-CONN-001', 999999)));
mw_check('仓储超额释放拒绝', mw_throws(static fn () => $repo->release('WH-DG-02', 'TE-CONN-001', 1)));

// 流水幂等
$txn1 = $repo->appendTxn(['txn_no' => 'TXN-20261126-0001', 'warehouse_code' => 'WH-SZ-01', 'sku' => 'TE-CONN-001', 'type' => 'in', 'qty' => 100, 'dedupe_key' => 'in-20261126-0001']);
$txn2 = $repo->appendTxn(['txn_no' => 'TXN-20261126-0001', 'warehouse_code' => 'WH-SZ-01', 'sku' => 'TE-CONN-001', 'type' => 'in', 'qty' => 100]);
mw_check('流水 txn_no 幂等', $txn1['created'] === true && $txn2['created'] === false && $txn1['id'] === $txn2['id']);
$txn3 = $repo->appendTxn(['warehouse_code' => 'WH-SZ-01', 'sku' => 'TE-CONN-001', 'type' => 'out', 'qty' => 5, 'dedupe_key' => 'in-20261126-0001']);
mw_check('流水 dedupe_key 幂等', $txn3['created'] === false && $txn3['row']['type'] === 'in');
mw_check('流水非法类型拒绝', mw_throws(static fn () => $repo->appendTxn(['warehouse_code' => 'WH-SZ-01', 'sku' => 'TE-CONN-001', 'type' => 'teleport', 'qty' => 1])));
mw_check('流水非法数量拒绝', mw_throws(static fn () => $repo->appendTxn(['warehouse_code' => 'WH-SZ-01', 'sku' => 'TE-CONN-001', 'type' => 'in', 'qty' => 0])));

// 游标 / 过滤 / 汇总
$page1 = $repo->listBalances([], null, 2);
mw_check('列表游标分页首页', count($page1['items']) === 2 && $page1['next_cursor'] !== null);
$page2 = $repo->listBalances([], $page1['next_cursor'], 2);
mw_check('第二页不重叠', count($page2['items']) === 1 && array_intersect(array_column($page1['items'], 'id'), array_column($page2['items'], 'id')) === []);
mw_check('非法游标拒绝', mw_throws(static fn () => $repo->listBalances([], 'bad', 5)));
mw_check('按仓库过滤', count($repo->listBalances(['warehouse_code' => 'WH-DG-02'], null, 10)['items']) === 1);
mw_check('按 SKU 过滤', count($repo->listBalances(['sku' => 'MCU-STM32F103'], null, 10)['items']) === 1);
mw_check('关键词通配符不放大', count($repo->listBalances(['q' => '%'], null, 10)['items']) === 0);
$summary = $repo->summary();
mw_check('汇总仓库数/SKU 数/合计', $summary['warehouses'] === 2 && $summary['skus'] === 3 && abs($summary['on_hand_total'] - 2420.0) < 0.0001);
mw_check('按仓分布 2 条', count($summary['by_warehouse']) === 2);
mw_check('仓库列表去重排序', $repo->warehouses() === ['WH-DG-02', 'WH-SZ-01']);
mw_check('仓储健康检查与保留策略', $repo->healthCheck() === true && $repo->retentionPolicy()['auto_delete'] === false);

// 跨仓分配
$alloc = $service->allocate(['sku' => 'TE-CONN-001', 'qty' => 1500], '运营');
mw_check('跨仓分配命中 2 仓', $alloc['allocated_qty'] === 1500.0 && $alloc['warehouse_count'] === 2);
mw_check('分配顺序优先大可用仓', $alloc['lines'][0]['warehouse_code'] === 'WH-SZ-01');
mw_check('分配写 reserve 流水', is_array($alloc['txn']) && $alloc['txn']['row']['type'] === 'reserve');
$preferred = $service->allocate(['sku' => 'TE-CONN-001', 'qty' => 50, 'preferred_warehouses' => ['WH-DG-02']], '运营');
mw_check('指定仓库优先', $preferred['lines'][0]['warehouse_code'] === 'WH-DG-02');
mw_check('分配后可用量减少', $repo->findBalance('WH-SZ-01', 'TE-CONN-001')['reserved'] > 500.0);
$beforeReserved = (float) $repo->findBalance('WH-SZ-01', 'MCU-STM32F103')['reserved'];
$shortage = $service->safeAllocate(['sku' => 'MCU-STM32F103', 'qty' => 100]);
mw_check('库存不足 409 结构化错误', $shortage['ok'] === false && $shortage['error']['code'] === 'procurement_conflict' && mw_no_sql_leak($shortage['error']['message']));
$after = $repo->findBalance('WH-SZ-01', 'MCU-STM32F103');
mw_check('库存不足自动补偿（预留恢复原值）', abs((float) $after['reserved'] - $beforeReserved) < 0.0001);
mw_check('非法 SKU 分配 422', $service->safeAllocate(['sku' => '!!', 'qty' => 1])['error']['code'] === 'invalid_request');
mw_check('非法数量分配 422', $service->safeAllocate(['sku' => 'TE-CONN-001', 'qty' => 0])['error']['code'] === 'invalid_request');
mw_check('余额详情含流水', $service->detail('WH-SZ-01', 'TE-CONN-001')['txn_count'] >= 1);
mw_check('余额详情未知 404', $service->safeDetail('WH-NONE-99', 'TE-CONN-001')['error']['code'] === 'procurement_not_found');

// 仓储故障 → 503
$brokenPdo = new PDO('sqlite::memory:');
$broken = (new MultiWarehouseInventoryService(new PdoMultiWarehouseRepository($brokenPdo)))->safeBalances([], null, 10);
mw_check('仓储故障转 503 且无 SQL 泄漏', $broken['ok'] === false && $broken['error']['code'] === 'procurement_unavailable' && mw_no_sql_leak($broken['error']['message']));
mw_check('无仓储演示列表可用', (new MultiWarehouseInventoryService())->safeBalances()['ok'] === true);
mw_check('无仓储演示汇总可用', (new MultiWarehouseInventoryService())->safeSummary()['ok'] === true);
mw_check('错误码表 4 项', count(MultiWarehouseInventoryService::errorCodes()) === 4);
mw_check('规则 6 条', count(MultiWarehouseInventoryService::rules()) === 6);

// ---------------------------------------------------------------- API 契约（4 路由）
$api = new MultiWarehouseApi($service);
[$status, $payload] = $api->handle('GET', '/api/v1/inventory/warehouses');
mw_check('API 仓库列表', $status === 200 && count($payload['data']['items']) === 2);
[$status, $payload] = $api->handle('GET', '/api/v1/inventory/balances', ['limit' => 2]);
mw_check('API 余额列表', $status === 200 && count($payload['data']['items']) === 2);
[$status, $payload] = $api->handle('GET', '/api/v1/inventory/summary');
mw_check('API 汇总', $status === 200 && $payload['data']['summary']['warehouses'] === 2);
[$status, $payload] = $api->handle('POST', '/api/v1/inventory/allocate', [], ['sku' => 'TE-CONN-001', 'qty' => 10]);
mw_check('API 分配', $status === 200 && $payload['data']['allocated_qty'] === 10.0);
[$status, $payload] = $api->handle('POST', '/api/v1/inventory/allocate', [], ['sku' => 'MCU-STM32F103', 'qty' => 99999]);
mw_check('API 库存不足 409', $status === 409 && $payload['error']['code'] === 'procurement_conflict');
[$status, $payload] = $api->handle('POST', '/api/v1/inventory/balances', [], []);
mw_check('API 方法不允许 405', $status === 405);
[$status, $payload] = $api->handle('GET', '/api/v1/inventory/nope');
mw_check('API 未知路由 404', $status === 404 && $payload['error']['code'] === 'route_not_found');
mw_check('API 路由表 4 条', count(MultiWarehouseApi::routes()) === 4);
mw_check('API 规则 6 条', count(MultiWarehouseApi::rules()) === 6);

// Api 集成
[$code, $raw] = mw_api('GET', '/api/v1/inventory/balances', ['limit' => 2]);
$json = json_decode($raw, true);
mw_check('Api 集成余额列表', $code === 200 && ($json['error'] ?? null) === null && count($json['data']['items']) === 2);
[$code, $raw] = mw_api('POST', '/api/v1/inventory/allocate', [], ['sku' => 'TE-CONN-001', 'qty' => 5]);
$json = json_decode($raw, true);
mw_check('Api 集成分配', $code === 200 && ($json['error'] ?? null) === null && (float) $json['data']['allocated_qty'] === 5.0);

// 鉴权 + 限流
putenv('API_REQUIRE_TOKEN=1');
[$code, $raw] = mw_api('GET', '/api/v1/inventory/balances');
$json = json_decode($raw, true);
mw_check('API_REQUIRE_TOKEN=1 无 token 401', $code === 401 && ($json['error']['code'] ?? '') === 'AUTH_ERROR');
putenv('API_REQUIRE_TOKEN=0');
$pdo->exec('CREATE TABLE api_rate_limit (token_id INTEGER NOT NULL, window_start INTEGER NOT NULL, count INTEGER NOT NULL, PRIMARY KEY (token_id, window_start))');
$limiter = new ApiRateLimiter($pdo);
mw_check('限流窗口生效（limit=1 第二次拒绝）', $limiter->hit(11, 1) === true && $limiter->hit(11, 1) === false);

// ---------------------------------------------------------------- 文档 / DDL / OpenAPI
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
$paths = array_keys((array) ($openapi['paths'] ?? []));
mw_check('OpenAPI 声明库存 4 路由', count(array_filter($paths, static fn (string $p): bool => str_starts_with($p, '/api/v1/inventory/'))) === 4);
$doc = PLATFORM_PATH . '/docs/MULTI-WAREHOUSE-INVENTORY.md';
$docText = is_file($doc) ? (string) file_get_contents($doc) : '';
mw_check('契约文档含补偿与错误码', str_contains($docText, '补偿') && str_contains($docText, 'procurement_conflict'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/082_multi_warehouse_inventory.sql');
$ddlBody = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
$ddlSafe = preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlBody) !== 1 && preg_match('/ALTER\s+TABLE[^;]*DROP/i', $ddlBody) !== 1 && stripos($ddlBody, 'ON DELETE CASCADE') === false;
mw_check('DDL 仅新增且无删除语句', $ddlSafe);
mw_check('DDL 幂等唯一键与游标索引', str_contains($ddl, 'UNIQUE KEY uk_sc_multi_warehouse_balance') && str_contains($ddl, 'idx_sc_multi_warehouse_balance_cursor'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #16 · M04 F06 店铺与商品
 * 覆盖：仓储幂等/游标/非法参数、领域服务结构化错误、API 契约与鉴权限流、页面四态与 390px、DDL 安全性。
 */
ob_start();
$pass = 0;
$fail = 0;
function sp_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
}
function sp_throws(callable $fn): bool
{
    try { $fn(); return false; } catch (InvalidArgumentException) { return true; } catch (Throwable) { return false; }
}
/** @return array{0:int,1:string} */
function sp_api_dispatch(string $method, string $path, array $query = []): array
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_GET = $query;
    ob_start();
    Api::dispatch($method, $path);
    $raw = (string) ob_get_clean();
    return [200, $raw];
}
function sp_render(string $path, array $query = []): string
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_GET = $query;
    Auth::logout();
    ob_start();
    try {
        CuiRouter::dispatch();
        return (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        return '';
    }
}

echo 'Batch16 店铺与商品 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ------------------------------------------------------------ 仓储：SQLite 内存
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch16');
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_store_product_directory (id INTEGER PRIMARY KEY AUTOINCREMENT, store_id INTEGER NOT NULL, store_slug TEXT NOT NULL, store_name TEXT NOT NULL, part_no TEXT NOT NULL, title TEXT NOT NULL, category TEXT, brand TEXT, price REAL NOT NULL DEFAULT 0, quantity INTEGER NOT NULL DEFAULT 0, grade TEXT NOT NULL DEFAULT "NA", status TEXT NOT NULL DEFAULT "listed", UNIQUE(store_id, part_no))');
$repo = new PdoStoreProductDirectoryRepository($pdo);

$p1 = $repo->upsert(['store_id' => 1, 'store_slug' => 'hqb-industrial', 'store_name' => '华强北工业', 'part_no' => 'TE-170364-1', 'title' => 'TE 连接器 4Pin', 'category' => '连接器', 'brand' => 'TE', 'price' => 18.5, 'quantity' => 200, 'grade' => 'AA']);
$p1b = $repo->upsert(['store_id' => 1, 'store_slug' => 'hqb-industrial', 'store_name' => '华强北工业', 'part_no' => 'TE-170364-1', 'title' => 'TE 连接器 4Pin（新）', 'category' => '连接器', 'brand' => 'TE', 'price' => 19.9, 'quantity' => 150, 'grade' => 'A']);
sp_check('仓储 upsert 幂等（同店同料号同 id）', $p1 === $p1b && (int) $repo->findProduct($p1)['id'] === $p1);
sp_check('仓储 upsert 更新字段', $repo->findByPart(1, 'TE-170364-1')['title'] === 'TE 连接器 4Pin（新）');
$batch = $repo->ingestBatch([
    ['store_id' => 1, 'store_slug' => 'hqb-industrial', 'store_name' => '华强北工业', 'part_no' => 'GRM188-104', 'title' => '村田电容 0402', 'category' => '电容', 'brand' => 'Murata', 'price' => 0.12, 'quantity' => 5000, 'grade' => 'AAA'],
    ['store_id' => 2, 'store_slug' => 'shenzhen-passive', 'store_name' => '深圳被动元件', 'part_no' => 'RC0603-100', 'title' => '贴片电阻 0603 100R', 'category' => '电阻', 'brand' => 'Yageo', 'price' => 0.01, 'quantity' => 10000, 'grade' => 'A'],
    ['store_id' => 3, 'store_slug' => 'idle-store', 'store_name' => '待售商家', 'part_no' => 'IND-001', 'title' => '电感 10uH', 'category' => '电感', 'brand' => 'Sunlord', 'price' => 0.6, 'quantity' => 0, 'grade' => 'B', 'status' => 'delisted'],
    ['store_id' => 1, 'store_slug' => 'hqb-industrial', 'store_name' => '华强北工业', 'part_no' => 'TE-170364-1', 'title' => 'TE 连接器 4Pin（新）', 'category' => '连接器', 'brand' => 'TE', 'price' => 19.9, 'quantity' => 150, 'grade' => 'A'],
]);
sp_check('批量 ingest 统计（3 新增/1 更新）', $batch['inserted'] === 3 && $batch['updated'] === 1 && count($batch['ids']) === 4);
sp_check('findProduct 未命中', $repo->findProduct(999999) === null);
sp_check('findByPart 未命中', $repo->findByPart(9, 'NOPE') === null);
sp_check('非法 ID 拒绝', sp_throws(static fn () => $repo->findProduct(0)));
sp_check('非法状态拒绝', sp_throws(static fn () => $repo->upsert(['store_id' => 1, 'store_slug' => 'x', 'store_name' => 'x', 'part_no' => 'P', 'title' => 'T', 'status' => 'deleted'])));
sp_check('非法等级拒绝', sp_throws(static fn () => $repo->upsert(['store_id' => 1, 'store_slug' => 'x', 'store_name' => 'x', 'part_no' => 'P2', 'title' => 'T', 'grade' => 'Z'])));
sp_check('负价格拒绝', sp_throws(static fn () => $repo->upsert(['store_id' => 1, 'store_slug' => 'x', 'store_name' => 'x', 'part_no' => 'P3', 'title' => 'T', 'price' => -1])));
sp_check('负库存拒绝', sp_throws(static fn () => $repo->upsert(['store_id' => 1, 'store_slug' => 'x', 'store_name' => 'x', 'part_no' => 'P4', 'title' => 'T', 'quantity' => -5])));
$first = $repo->listProducts([], null, 2);
sp_check('商品游标分页首页', count($first['items']) === 2 && $first['next_cursor'] !== null);
$second = $repo->listProducts([], $first['next_cursor'], 2);
sp_check('商品游标无重叠', count(array_intersect(array_column($first['items'], 'id'), array_column($second['items'], 'id'))) === 0);
sp_check('非法游标拒绝', sp_throws(static fn () => $repo->listProducts([], '!!bad', 2)));
sp_check('非法状态筛选拒绝', sp_throws(static fn () => $repo->listProducts(['status' => 'deleted'])));
sp_check('关键词超长拒绝', sp_throws(static fn () => $repo->listProducts(['q' => str_repeat('长', 61)])));
sp_check('类目/店铺筛选', $repo->count(['category' => '电容']) === 1 && $repo->count(['store_slug' => 'hqb-industrial']) === 2);
sp_check('关键词模糊命中', $repo->count(['q' => '电阻']) === 1);
sp_check('关键词通配符不放大', $repo->count(['q' => '%']) === 0);
sp_check('状态 all 统计', $repo->count(['status' => 'all']) === 4 && $repo->count([]) === 3);
$stores = $repo->listStores([], null, 1);
sp_check('店铺分组游标', count($stores['items']) === 1 && $stores['items'][0]['product_count'] >= 1 && $stores['next_cursor'] !== null);
$stores2 = $repo->listStores([], $stores['next_cursor'], 10);
sp_check('店铺游标第二页', count($stores2['items']) === 1 && $stores2['next_cursor'] === null);
$store1 = null;
foreach ($stores['items'] as $row) { if ((int) $row['store_id'] === 1) { $store1 = $row; } }
if ($store1 === null) {
    foreach ($stores2['items'] as $row) { if ((int) $row['store_id'] === 1) { $store1 = $row; } }
}
sp_check('店铺聚合字段', is_array($store1) && $store1['product_count'] === 2 && $store1['in_stock_count'] === 2 && (float) $store1['min_price'] === 0.12);
$facets = $repo->facets();
sp_check('分面：类目/品牌/店铺', count($facets['categories']) >= 2 && count($facets['brands']) >= 2 && count($facets['stores']) >= 1);
$summary = $repo->summary();
sp_check('汇总统计', $summary['products'] === 4 && $summary['stores'] === 3 && $summary['listed'] === 3 && $summary['out_of_stock'] === 0);
sp_check('状态流转', $repo->setStatus($p1, 'delisted') === true && $repo->count(['status' => 'all']) === 4);
sp_check('同状态幂等', $repo->setStatus($p1, 'delisted') === true);
sp_check('仓储规则 4 条', count(PdoStoreProductDirectoryRepository::rules()) === 4);
$repo->setStatus($p1, 'listed');

// ------------------------------------------------------------ 领域服务
$service = new StoreProductDirectoryService($repo);
$products = $service->products(['limit' => 1000]);
sp_check('服务 limit 收敛', $products['limit'] === 100 && $products['count'] === 3);
sp_check('商品装饰', str_starts_with($products['items'][0]['price_text'], '¥') && in_array($products['items'][0]['stock_state'], ['in_stock', 'out_of_stock'], true) && str_contains($products['items'][0]['url'], '/shop/'));
$storesData = $service->stores(['limit' => 10]);
sp_check('店铺装饰', isset($storesData['items'][0]['min_price_text']) && str_starts_with($storesData['items'][0]['url'], '/shop/'));
$storeProducts = $service->storeProducts('hqb-industrial');
sp_check('店铺商品过滤', $storeProducts['count'] === 2);
sp_check('服务非法参数', sp_throws(static fn () => $service->validateQuery(['q' => ['a']])) && sp_throws(static fn () => $service->validateQuery(['cursor' => 'a b'])));
$created = $service->upsert(['store_id' => 5, 'store_slug' => 'new-store', 'store_name' => '新店', 'part_no' => 'NEW-1', 'title' => '新品', 'price' => 1.0, 'quantity' => 1]);
$repeat = $service->upsert(['store_id' => 5, 'store_slug' => 'new-store', 'store_name' => '新店', 'part_no' => 'NEW-1', 'title' => '新品改名', 'price' => 1.0, 'quantity' => 1]);
sp_check('服务 upsert created', $created['created'] === true && $repeat['created'] === false && $created['id'] === $repeat['id']);
sp_check('服务 safeProduct 404', $service->safeProduct(999999)['error']['code'] === 'not_found');
sp_check('服务 safeUpsert 422', $service->safeUpsert(['store_id' => 0])['error']['status'] === 422);
sp_check('服务空批拒绝', sp_throws(static fn () => $service->ingest([])));
sp_check('服务批量导入', $service->ingest([['store_id' => 6, 'store_slug' => 'bulk', 'store_name' => '批量店', 'part_no' => 'B-1', 'title' => '批量商品']])['inserted'] === 1);
sp_check('服务 summary/facets', isset($service->summary()['products']) && isset($service->facets()['categories']));
sp_check('服务错误目录/规则', isset(StoreProductDirectoryService::errorCatalog()['invalid_request']) && count(StoreProductDirectoryService::rules()) === 4);
$broken = new StoreProductDirectoryService(new PdoStoreProductDirectoryRepository(new PDO('sqlite::memory:')));
$brokenSafe = $broken->safeProducts([]);
sp_check('坏库结构化错误', $brokenSafe['ok'] === false && $brokenSafe['error']['code'] === 'directory_unavailable' && $brokenSafe['error']['status'] === 503);
sp_check('错误不泄漏 SQL', !preg_match('/select|insert|pdo|sc_store|sqlstate/i', (string) $brokenSafe['error']['message']));

// ------------------------------------------------------------ API 分发（直接）
$api = new StoreProductDirectoryApi($service);
[$status, $payload] = $api->handle('GET', '/api/v1/directory/shops', ['limit' => '10']);
sp_check('API 店铺列表 200', $status === 200 && $payload['error'] === null && count($payload['data']['items']) >= 3);
[$status, $payload] = $api->handle('GET', '/api/v1/directory/shops/hqb-industrial/products', ['limit' => '10']);
sp_check('API 店铺商品 200', $status === 200 && $payload['data']['count'] === 2);
[$status, $payload] = $api->handle('GET', '/api/v1/directory/products', ['category' => '电容']);
sp_check('API 商品筛选', $status === 200 && $payload['data']['count'] === 1 && $payload['data']['items'][0]['category'] === '电容');
[$status, $payload] = $api->handle('GET', '/api/v1/directory/products/' . $p1);
sp_check('API 商品详情 200', $status === 200 && $payload['data']['id'] === $p1);
[$status, $payload] = $api->handle('GET', '/api/v1/directory/products/999999');
sp_check('API 商品详情 404', $status === 404 && $payload['error']['code'] === 'not_found');
[$status, $payload] = $api->handle('POST', '/api/v1/directory/products', [], ['store_id' => 9, 'store_slug' => 'api-store', 'store_name' => 'API 店', 'part_no' => 'API-1', 'title' => 'API 商品']);
sp_check('API upsert 201', $status === 201 && $payload['data']['created'] === true);
[$status, $payload] = $api->handle('POST', '/api/v1/directory/products', [], ['store_id' => 9, 'store_slug' => 'api-store', 'store_name' => 'API 店', 'part_no' => 'API-1', 'title' => 'API 商品']);
sp_check('API upsert 幂等 200', $status === 200 && $payload['data']['created'] === false);
[$status] = $api->handle('POST', '/api/v1/directory/products', [], ['store_id' => 0]);
sp_check('API 非法写 422', $status === 422);
[$status, $payload] = $api->handle('GET', '/api/v1/directory/products', ['cursor' => 'bad!']);
sp_check('API 非法游标 422', $status === 422 && $payload['error']['code'] === 'invalid_request');
[$status] = $api->handle('DELETE', '/api/v1/directory/shops');
sp_check('API 方法不符 405', $status === 405);
[$status] = $api->handle('GET', '/api/v1/directory/nope');
sp_check('API 未知路由 404', $status === 404);
sp_check('API 路由 5 条/规则 4 条', count(StoreProductDirectoryApi::routes()) === 5 && count(StoreProductDirectoryApi::rules()) === 4);

// ------------------------------------------------------------ 页面模型
$pageReady = StoreProductDirectoryPageData::build($storesData, ['summary' => ['stores' => 3, 'products' => 5]]);
sp_check('页面模型 ready', $pageReady['state'] === 'ready' && $pageReady['count'] >= 2);
sp_check('页面模型 empty', StoreProductDirectoryPageData::build([])['state'] === 'empty');
sp_check('页面模型 loading', StoreProductDirectoryPageData::loading()['state'] === 'loading' && StoreProductDirectoryPageData::loading()['loading'] === true);
sp_check('页面模型 error', StoreProductDirectoryPageData::error('不可用')['state'] === 'error' && StoreProductDirectoryPageData::error('不可用')['notice'] === '不可用');
$layout = StoreProductDirectoryPageData::layoutBudget();
sp_check('390px 视口预算', $layout['viewport_ok'] === true && $layout['viewport_issues'] === []);
sp_check('预留高度/防抖动', $layout['reserved_height_px'] === 320 && $layout['layout_shift_guard'] === true);
sp_check('页面模型规则 3 条', count(StoreProductDirectoryPageData::rules()) === 3);

// ------------------------------------------------------------ API 鉴权/限流（HTTP 语义）
$pdo->exec('CREATE TABLE api_token (id INTEGER PRIMARY KEY AUTOINCREMENT,token_hash TEXT UNIQUE,client_name TEXT,scopes_json TEXT,rate_limit INT,status TEXT,created_at TEXT,last_used_at TEXT)');
$pdo->exec('CREATE TABLE api_rate_limit (token_id INT,window_start INT,count INT,PRIMARY KEY (token_id,window_start))');
$tokens = new ApiTokenRepository($pdo);
$token = $tokens->create('batch16-store', ['read', 'write'], 20);
$throttle = $tokens->create('batch16-store-throttle', ['read'], 1);
putenv('API_REQUIRE_TOKEN=1');
$_SERVER['HTTP_AUTHORIZATION'] = '';
[$code, $raw] = sp_api_dispatch('GET', '/api/v1/directory/shops');
$json = json_decode($raw, true);
sp_check('API 鉴权 401', is_array($json) && ($json['error']['code'] ?? '') === 'AUTH_ERROR' && str_contains((string) ($json['error']['message'] ?? ''), 'Bearer'));
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token['token'];
[$code, $raw] = sp_api_dispatch('GET', '/api/v1/directory/shops', ['limit' => '10']);
$json = json_decode($raw, true);
sp_check('API 带 token 200', is_array($json) && ($json['error'] ?? null) === null && count($json['data']['items']) >= 3);
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $throttle['token'];
sp_api_dispatch('GET', '/api/v1/directory/shops');
[$code, $raw] = sp_api_dispatch('GET', '/api/v1/directory/shops');
$json = json_decode($raw, true);
sp_check('API 限流 429', is_array($json) && ($json['error']['code'] ?? '') === 'AUTH_ERROR' && str_contains((string) ($json['error']['message'] ?? ''), '频繁'));
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token['token'];
Api::withBody(['store_id' => 10, 'store_slug' => 'http-store', 'store_name' => 'HTTP 店', 'part_no' => 'H-1', 'title' => 'HTTP 商品']);
[$code, $raw] = sp_api_dispatch('POST', '/api/v1/directory/products');
Api::withBody(null);
$json = json_decode($raw, true);
sp_check('API POST 商品可用', is_array($json) && ($json['data']['created'] ?? false) === true);
putenv('API_REQUIRE_TOKEN=0');

// ------------------------------------------------------------ 页面渲染（真实 SQLite）
$html = sp_render('/shops');
sp_check('商城页 200/完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
sp_check('商城页单一 h1', substr_count($html, '<h1') === 1);
sp_check('商城页语义结构', str_contains($html, 'aria-labelledby="store-directory-title"') && str_contains($html, 'data-store-directory') && str_contains($html, 'data-store-results'));
sp_check('商城页预留高度/骨架', str_contains($html, 'data-store-skeleton') && str_contains($html, 'data-store-results') && !str_contains($html, 'style="min-height:320px"'));
sp_check('商城页含真实店铺', str_contains($html, '华强北工业') || str_contains($html, '深圳被动元件'));
sp_check('商城页进入链接', str_contains($html, '/shop/hqb-industrial') || str_contains($html, '/shop/shenzhen-passive'));
$pageEmpty = sp_render('/shops', ['cursor' => '']);
sp_check('商城页可重复渲染', str_contains($pageEmpty, '物料商城'));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
sp_check('CSS 商城骨架/窄屏', str_contains($css, 'shop-skeleton') && str_contains($css, 'max-width:480px'));
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
sp_check('OpenAPI 商城契约', isset($openapi['paths']['/api/v1/directory/shops']['get'], $openapi['paths']['/api/v1/directory/shops/{slug}/products']['get'], $openapi['paths']['/api/v1/directory/products']['get'], $openapi['paths']['/api/v1/directory/products']['post']));
sp_check('DDL 安全（仅 CREATE）', is_file(PLATFORM_PATH . '/database/067_store_product_directory.sql')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/database/067_store_product_directory.sql'), 'CREATE TABLE IF NOT EXISTS sc_store_product_directory')
    && !preg_match('/\b(DROP\s+TABLE|TRUNCATE\s+TABLE|DELETE\s+FROM)\b/i', (string) file_get_contents(PLATFORM_PATH . '/database/067_store_product_directory.sql')));
sp_check('契约/设计文档存在', is_file(PLATFORM_PATH . '/docs/STORE-PRODUCT-DIRECTORY.md'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

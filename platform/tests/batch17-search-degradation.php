<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #17 · M04 F10 降级与兜底
 * 覆盖：健康快照/结果快照仓储（幂等/TTL/游标/非法参数）、降级链路（normal→cache→db→filters）、
 *      API 契约、页面四态与模式预览、390px、键盘交互接线、JS/CSS、OpenAPI/文档、DDL 安全性。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');

$pass = 0;
$fail = 0;
function sd_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
}
function sd_throws(callable $fn): bool
{
    try { $fn(); return false; } catch (InvalidArgumentException) { return true; } catch (Throwable) { return false; }
}
function sd_render(string $path, array $query = [], bool $login = true): string
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_GET = $query;
    if ($login) {
        Auth::attempt('admin@demo', 'demo123');
    }
    ob_start();
    try {
        CuiRouter::dispatch();
        return (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        return '';
    }
}
/** @param array<string,mixed>|null $body @return array{0:int,1:string} */
function sd_api(string $method, string $path, array $query = [], ?array $body = null): array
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

echo 'Batch17 降级与兜底 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 页面（无数据库）
$html = sd_render('/admin/search-degradation');
sd_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
sd_check('页面单一 h1', substr_count($html, '<h1') === 1);
sd_check('页面标题', str_contains($html, '降级与兜底'));
sd_check('模式横幅与 health 矩阵', str_contains($html, 'data-degradation-banner') && substr_count($html, 'data-health="') === 4);
sd_check('模式 Tab 四项', substr_count($html, 'data-degradation-mode-tab') === 4 && str_contains($html, 'role="tablist"'));
sd_check('结果区 aria-busy + 预留高度', str_contains($html, 'data-degradation-results') && str_contains($html, 'aria-busy="false"') && str_contains($html, 'min-height:460px'));
sd_check('快照表语义', str_contains($html, '<caption class="sr-only">最近可用结果快照') && str_contains($html, 'scope="col"'));
sd_check('探针历史语义', str_contains($html, 'data-degradation-history') && str_contains($html, '<time datetime='));
sd_check('live region', str_contains($html, 'degradation-live') && str_contains($html, 'aria-live="polite"'));
sd_check('键盘提示', str_contains($html, '←/→ 切换预览') && str_contains($html, 'r 刷新'));
sd_check('演示数据源标记', str_contains($html, '<code>demo</code>'));
$preview = sd_render('/admin/search-degradation', ['preview' => 'filters_only']);
sd_check('预览 filters_only 生效', str_contains($preview, 'data-mode="filters_only"') && str_contains($preview, '>预览<'));
sd_check('预览 Tab 选中态', preg_match('/data-mode="filters_only"[^>]*aria-selected="true"/s', $preview) === 1);
$previewDb = sd_render('/admin/search-degradation', ['preview' => 'db_fallback']);
sd_check('预览 db_fallback 文案', str_contains($previewDb, '数据库直查'));
sd_check('非法预览回退正常模式', str_contains(sd_render('/admin/search-degradation', ['preview' => 'bogus']), 'data-mode="normal"'));
Auth::logout();
sd_check('未登录不渲染降级页', !str_contains(sd_render('/admin/search-degradation', [], false), '降级与兜底'));
Auth::attempt('admin@demo', 'demo123');

// ---------------------------------------------------------------- 视图模型
$model = SearchDegradationPageData::build(SearchDegradationPageData::demoDashboard());
sd_check('ready 态 + 快照/探针', $model['state'] === 'ready' && $model['snapshot_count'] === 3 && $model['history_count'] === 2);
sd_check('KPI 四项', count($model['kpis']) === 4 && $model['kpis'][0]['key'] === 'mode');
sd_check('四态声明', SearchDegradationPageData::states() === ['ready', 'loading', 'empty', 'error']);
$empty = SearchDegradationPageData::build(SearchDegradationPageData::emptyDashboard());
sd_check('空态', $empty['state'] === 'empty' && $empty['snapshot_rows'] === []);
$loading = SearchDegradationPageData::build(SearchDegradationPageData::demoDashboard(), [], ['state' => 'loading']);
sd_check('加载态 aria-busy', $loading['loading'] === true && $loading['aria']['busy'] === 'true');
$error = SearchDegradationPageData::build(SearchDegradationPageData::emptyDashboard(), [], ['error' => '降级服务不可用']);
sd_check('错误态可重试', $error['state'] === 'error' && $error['error'] === '降级服务不可用');
$layout = $model['layout'];
sd_check('390px 预算通过', $layout['viewport_ok'] === true && $layout['viewport_issues'] === []);
sd_check('移动端转卡片 + 防抖动', $layout['table_to_cards'] === true && $layout['layout_shift_guard'] === true);
sd_check('键盘映射 6 键', count(SearchDegradationPageData::keyboardMap()) === 6 && SearchDegradationPageData::keyboardMap()['r'] === 'refresh_status');
sd_check('模式 Tab 描述完整', count(SearchDegradationPageData::PREVIEWS) === 4 && str_contains($model['mode_description'], '主搜索'));
sd_check('规则 5 条', count(SearchDegradationPageData::rules()) === 5);
sd_check('模式文案 4 档', count(SearchFallbackService::modeLabels()) === 4 && array_keys(SearchFallbackService::modeDescriptions()) === ['normal', 'cache_only', 'db_fallback', 'filters_only']);

// ---------------------------------------------------------------- 仓储（SQLite 内存）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch17');
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_search_health_snapshot (id INTEGER PRIMARY KEY AUTOINCREMENT, snapshot_id TEXT NOT NULL UNIQUE, search_ok INTEGER NOT NULL DEFAULT 1, cache_ok INTEGER NOT NULL DEFAULT 1, db_ok INTEGER NOT NULL DEFAULT 1, index_lag_seconds INTEGER NOT NULL DEFAULT 0, mode TEXT NOT NULL DEFAULT \'normal\', notice TEXT NOT NULL DEFAULT \'\', shard_key TEXT NOT NULL DEFAULT \'\', captured_at TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec('CREATE TABLE sc_search_fallback_result (id INTEGER PRIMARY KEY AUTOINCREMENT, cache_key TEXT NOT NULL UNIQUE, query_text TEXT NOT NULL DEFAULT \'\', mode TEXT NOT NULL DEFAULT \'cache_only\', payload TEXT NOT NULL, result_count INTEGER NOT NULL DEFAULT 0, expires_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
$repo = new PdoSearchFallbackRepository($pdo);
$now = time();
$keyA = SearchCachePolicy::key(['q' => '降级测试', 'surface' => 'search', 'role' => 'public']);
$keyB = SearchCachePolicy::key(['q' => '数据库查询', 'surface' => 'page', 'role' => 'public']);

$h1 = $repo->recordHealth(['snapshot_id' => 'hs_batch17_0001', 'search_ok' => true, 'cache_ok' => true, 'db_ok' => true, 'index_lag_seconds' => 5]);
$h1b = $repo->recordHealth(['snapshot_id' => 'hs_batch17_0001', 'search_ok' => false, 'cache_ok' => false, 'db_ok' => false]);
sd_check('健康探针幂等（同 snapshot_id 同 id）', $h1['created'] === true && $h1b['created'] === false && $h1['id'] === $h1b['id']);
sd_check('健康探针值不被覆盖', $repo->findHealthBySnapshotId('hs_batch17_0001')['search_ok'] === true);
$repo->recordHealth(['snapshot_id' => 'hs_batch17_0002', 'search_ok' => false, 'cache_ok' => true, 'db_ok' => true, 'index_lag_seconds' => 0]);
sd_check('latestHealth 取最新', (int) $repo->latestHealth()['id'] > (int) $h1['id'] && $repo->latestHealth()['age_seconds'] >= 0);
$historyPage = $repo->listHealth(null, 1);
sd_check('健康历史游标分页', count($historyPage['items']) === 1 && $historyPage['next_cursor'] !== null);
$historyPage2 = $repo->listHealth($historyPage['next_cursor'], 5);
sd_check('健康历史无重叠', count(array_intersect(array_column($historyPage['items'], 'id'), array_column($historyPage2['items'], 'id'))) === 0);
sd_check('健康历史非法游标拒绝', sd_throws(static fn () => $repo->listHealth('bad-cursor', 5)));
sd_check('健康探针缺字段拒绝', sd_throws(static fn () => $repo->recordHealth(['snapshot_id' => 'hs_x_0001'])));
sd_check('健康探针非法延迟拒绝', sd_throws(static fn () => $repo->recordHealth(['snapshot_id' => 'hs_x_0002', 'search_ok' => 1, 'cache_ok' => 1, 'db_ok' => 1, 'index_lag_seconds' => 999999])));
sd_check('健康探针非法模式拒绝', sd_throws(static fn () => $repo->recordHealth(['snapshot_id' => 'hs_x_0003', 'search_ok' => 1, 'cache_ok' => 1, 'db_ok' => 1, 'mode' => 'weird'])));

$s1 = $repo->upsertSnapshot(['cache_key' => $keyA, 'query' => '降级测试', 'mode' => 'cache_only', 'items' => [['id' => 1], ['id' => 2]], 'ttl' => 30]);
$s1b = $repo->upsertSnapshot(['cache_key' => $keyA, 'query' => '降级测试', 'mode' => 'cache_only', 'items' => [['id' => 1], ['id' => 2], ['id' => 3]], 'ttl' => 30]);
sd_check('结果快照幂等 upsert', $s1['created'] === true && $s1b['created'] === false && $s1['id'] === $s1b['id'] && $s1b['result_count'] === 3);
$fresh = $repo->findSnapshot($keyA);
sd_check('结果快照命中 + payload', $fresh !== null && $fresh['expired'] === false && count($fresh['payload']['items']) === 3 && $fresh['expires_in'] > 0);
$repo->upsertSnapshot(['cache_key' => $keyB, 'query' => '数据库查询', 'mode' => 'db_fallback', 'items' => [], 'ttl' => 5, 'now' => date('Y-m-d H:i:s', $now - 600)]);
sd_check('过期快照读时未命中', $repo->findSnapshot($keyB) === null);
$expired = $repo->findSnapshot($keyB, false);
sd_check('过期快照可审计读取', $expired !== null && $expired['expired'] === true);
$page1 = $repo->listSnapshots([], null, 1);
sd_check('快照游标分页', count($page1['items']) === 1 && $page1['next_cursor'] !== null);
sd_check('快照按模式过滤', count($repo->listSnapshots(['mode' => 'db_fallback'], null, 10)['items']) === 1);
sd_check('快照按查询词过滤', count($repo->listSnapshots(['q' => '降级'], null, 10)['items']) === 1);
sd_check('快照非法模式拒绝', sd_throws(static fn () => $repo->listSnapshots(['mode' => 'weird'])));
sd_check('快照非法 cache_key 拒绝', sd_throws(static fn () => $repo->upsertSnapshot(['cache_key' => 'raw-key', 'items' => []])));
sd_check('快照非法 TTL 拒绝', sd_throws(static fn () => $repo->upsertSnapshot(['cache_key' => $keyA, 'items' => [], 'ttl' => 0])));
sd_check('快照 payload 非法拒绝', sd_throws(static fn () => $repo->upsertSnapshot(['cache_key' => $keyA, 'payload' => 'x', 'ttl' => 10])));
$sum = $repo->summary();
sd_check('仓储汇总计数', $sum['snapshots_total'] === 2 && $sum['snapshots_active'] === 1 && $sum['snapshots_expired'] === 1 && $sum['health_snapshots'] === 2);
sd_check('快照计数', $repo->countSnapshots() === 2);
$keyC = SearchCachePolicy::key(['q' => '100%测试', 'surface' => 'search', 'role' => 'public']);
$repo->upsertSnapshot(['cache_key' => $keyC, 'query' => '100%测试', 'mode' => 'cache_only', 'items' => [], 'ttl' => 30]);
sd_check('快照 LIKE 通配符转义', count($repo->listSnapshots(['q' => '100%'], null, 10)['items']) === 1 && $repo->countSnapshots(['q' => '100%']) === 1);
sd_check('仓储健康检查', $repo->healthCheck() === true);
sd_check('保留策略不自动删除', $repo->retentionPolicy()['auto_delete'] === false);

// ---------------------------------------------------------------- 领域服务：降级链路
$service = new SearchFallbackService($repo);
$defaultHealth = (new SearchFallbackService())->health();
sd_check('默认健康全绿', $defaultHealth['search_ok'] === true && $defaultHealth['source'] === 'default');
$latestHealth = $service->health();
sd_check('健康优先取最新探针', $latestHealth['source'] === 'health_snapshot' && $latestHealth['search_ok'] === false);
sd_check('健康覆盖非法字段拒绝', sd_throws(static fn () => $service->health(['search_ok' => true])));
sd_check('健康覆盖延迟上限拒绝', sd_throws(static fn () => $service->health(['search_ok' => true, 'cache_ok' => true, 'db_ok' => true, 'index_lag_seconds' => -1])));

$primaryOk = static fn (): array => ['items' => [['id' => 7], ['id' => 8]], 'total' => 2];
$normal = $service->resolve(['q' => '正常搜索'], $primaryOk, null, ['search_ok' => true, 'cache_ok' => true, 'db_ok' => true]);
sd_check('normal 模式走主搜索', $normal['mode'] === 'normal' && $normal['degraded'] === false && $normal['source'] === 'primary' && $normal['count'] === 2 && $normal['attempts'] === ['primary_ok']);
$cacheHit = $service->resolve(['q' => '降级测试'], static function (): array { throw new RuntimeException('主搜索超时'); }, static fn (): array => ['items' => [['id' => 99]], 'total' => 1], ['search_ok' => true, 'cache_ok' => true, 'db_ok' => true]);
sd_check('主搜索失败降级缓存快照', $cacheHit['mode'] === 'cache_only' && $cacheHit['source'] === 'cache_snapshot' && $cacheHit['count'] === 3 && in_array('primary_failed', $cacheHit['attempts'], true) && in_array('cache_hit', $cacheHit['attempts'], true));
$dbFallback = $service->resolve(['q' => '数据库查询'], static function (): array { throw new RuntimeException('down'); }, static fn (): array => ['items' => [['id' => 5]], 'total' => 1], ['search_ok' => true, 'cache_ok' => true, 'db_ok' => true]);
sd_check('缓存未命中降级 DB 直查', $dbFallback['mode'] === 'db_fallback' && $dbFallback['source'] === 'db_query' && in_array('cache_miss', $dbFallback['attempts'], true) && in_array('db_hit', $dbFallback['attempts'], true));
$filtersOnly = $service->resolve(['q' => '全挂'], static function (): array { throw new RuntimeException('down'); }, static function (): array { throw new RuntimeException('db down'); }, ['search_ok' => true, 'cache_ok' => true, 'db_ok' => true]);
sd_check('全部失败兜底 filters_only', $filtersOnly['mode'] === 'filters_only' && $filtersOnly['degraded'] === true && $filtersOnly['items'] === [] && $filtersOnly['notice'] !== '');
$directFilters = $service->resolve(['q' => 'x'], $primaryOk, null, ['search_ok' => false, 'cache_ok' => false, 'db_ok' => false]);
sd_check('健康全红直接 filters_only', $directFilters['mode'] === 'filters_only' && $directFilters['count'] === 0);
sd_check('非法查询结构错误', $service->safeResolve(['q' => str_repeat('长', 201)], $primaryOk)['error']['code'] === 'invalid_request');
sd_check('非法 surface 结构错误', $service->safeResolve(['q' => 'x', 'surface' => 'bad surface!'], $primaryOk)['error']['code'] === 'invalid_request');

$recorded = $service->recordSnapshot(['query' => ['q' => '快照写入'], 'items' => [['id' => 11], ['id' => 12]], 'ttl' => 20, 'mode' => 'cache_only']);
sd_check('服务写入结果快照', $recorded['created'] === true && $recorded['result_count'] === 2 && $recorded['ttl'] === 20);
$recorded2 = $service->recordSnapshot(['cache_key' => $recorded['cache_key'], 'query' => ['q' => '快照写入'], 'items' => [['id' => 11]], 'ttl' => 20]);
sd_check('服务快照二次写入幂等', $recorded2['created'] === false && $recorded2['id'] === $recorded['id']);
sd_check('服务快照非法 items 拒绝', $service->safeRecordSnapshot(['query' => ['q' => 'x'], 'items' => 'bad'])['error']['code'] === 'invalid_request');
$snaps = $service->safeSnapshots(['limit' => 10]);
sd_check('服务快照列表', $snaps['ok'] === true && $snaps['data']['count'] >= 2 && $snaps['data']['summary']['snapshots_total'] >= 2);
sd_check('服务快照非法模式错误', $service->safeSnapshots(['mode' => 'weird'])['error']['code'] === 'invalid_request');
$hist = $service->safeHistory(['limit' => 5]);
sd_check('服务探针历史', $hist['ok'] === true && $hist['data']['count'] >= 2);
$probe = $service->safeProbe(['snapshot_id' => 'hs_batch17_0900', 'search_ok' => false, 'cache_ok' => true, 'db_ok' => true, 'notice' => '主搜索超时']);
sd_check('服务探针写入并返回状态', $probe['ok'] === true && $probe['data']['snapshot']['created'] === true && $probe['data']['status']['mode'] === 'cache_only');
$probeDup = $service->safeProbe(['snapshot_id' => 'hs_batch17_0900', 'search_ok' => true, 'cache_ok' => true, 'db_ok' => true]);
sd_check('服务探针幂等', $probeDup['data']['snapshot']['duplicate'] === true);
$statusSvc = $service->safeStatus(['search_ok' => false, 'cache_ok' => false, 'db_ok' => true]);
sd_check('服务状态 db_fallback', $statusSvc['ok'] === true && $statusSvc['data']['mode'] === 'db_fallback' && $statusSvc['data']['max_results'] === 20 && $statusSvc['data']['notice'] !== '');
$statusFilters = $service->status(['search_ok' => false, 'cache_ok' => false, 'db_ok' => false]);
sd_check('服务状态 filters_only', $statusFilters['mode'] === 'filters_only' && $statusFilters['allow_keyword'] === false && $statusFilters['max_results'] === 0);
sd_check('服务诊断四块', isset($service->diagnostics()['status'], $service->diagnostics()['snapshots'], $service->diagnostics()['history'], $service->diagnostics()['policy']));
sd_check('服务规则 5 条', count(SearchFallbackService::rules()) === 5);
sd_check('错误码声明', isset(SearchFallbackService::errorCodes()['degradation_unavailable'], SearchFallbackService::errorCodes()['invalid_request']));

// ---------------------------------------------------------------- API
$api = new SearchFallbackApi($service, static fn (): array => ['items' => [['id' => 1]], 'total' => 1], static fn (): array => ['items' => [['id' => 2]], 'total' => 1]);
[$status, $payload] = $api->handle('GET', '/api/v1/search/degradation/status');
sd_check('API 降级状态', $status === 200 && ($payload['error'] ?? null) === null && in_array($payload['data']['mode'], SearchDegradationPolicy::MODES, true));
[$status, $payload] = $api->handle('GET', '/api/v1/search/degradation/snapshots', ['limit' => 2]);
sd_check('API 快照列表', $status === 200 && count($payload['data']['items']) === 2 && $payload['data']['summary']['snapshots_total'] >= 2);
[$status, $payload] = $api->handle('GET', '/api/v1/search/degradation/history', ['limit' => 2]);
sd_check('API 探针历史', $status === 200 && count($payload['data']['items']) === 2);
[$status, $payload] = $api->handle('POST', '/api/v1/search/degradation/snapshots', [], ['query' => ['q' => 'API 快照'], 'items' => [['id' => 3]], 'ttl' => 15, 'mode' => 'db_fallback']);
sd_check('API 快照新建 201', $status === 201 && $payload['data']['created'] === true);
$apiKey = $payload['data']['cache_key'];
[$status, $payload] = $api->handle('POST', '/api/v1/search/degradation/snapshots', [], ['cache_key' => $apiKey, 'query' => ['q' => 'API 快照'], 'items' => [['id' => 3]], 'ttl' => 15, 'mode' => 'db_fallback']);
sd_check('API 快照幂等 200', $status === 200 && $payload['data']['created'] === false);
[$status, $payload] = $api->handle('POST', '/api/v1/search/degradation/probe', [], ['snapshot_id' => 'hs_batch17_api01', 'search_ok' => true, 'cache_ok' => true, 'db_ok' => true, 'index_lag_seconds' => 30]);
sd_check('API 探针记录 201', $status === 201 && $payload['data']['snapshot']['created'] === true);
[$status, $payload] = $api->handle('GET', '/api/v1/search/fallback', ['q' => 'API 正常']);
sd_check('API fallback 主搜索', $status === 200 && $payload['data']['mode'] === 'normal' && $payload['data']['source'] === 'primary');
$apiDegraded = new SearchFallbackApi($service, static function (): array { throw new RuntimeException('down'); }, static fn (): array => ['items' => [['id' => 9]], 'total' => 1]);
[$status, $payload] = $apiDegraded->handle('GET', '/api/v1/search/fallback', ['q' => 'API 降级链路']);
sd_check('API fallback 降级仍 200', $status === 200 && $payload['data']['degraded'] === true && in_array($payload['data']['mode'], ['cache_only', 'db_fallback', 'filters_only'], true));
[$status, $payload] = $api->handle('GET', '/api/v1/search/degradation/unknown');
sd_check('API 未知路由 404', $status === 404 && $payload['error']['code'] === 'route_not_found');
[$status, $payload] = $api->handle('DELETE', '/api/v1/search/degradation/status');
sd_check('API 方法不允许 405', $status === 405 && $payload['error']['code'] === 'method_not_allowed');
sd_check('API 路由表 6 条', count(SearchFallbackApi::routes()) === 6);
sd_check('API 规则 5 条', count(SearchFallbackApi::rules()) === 5);

// ---------------------------------------------------------------- Api 集成（SQLite）
[$status, $raw] = sd_api('GET', '/api/v1/search/degradation/status');
$json = json_decode($raw, true);
sd_check('Api 集成降级状态', is_array($json) && ($json['error'] ?? null) === null && isset($json['data']['health'], $json['data']['snapshots']));
[$status, $raw] = sd_api('GET', '/api/v1/search/degradation/snapshots', ['limit' => 2]);
$json = json_decode($raw, true);
sd_check('Api 集成快照列表', is_array($json) && ($json['error'] ?? null) === null && count($json['data']['items']) === 2);
[$status, $raw] = sd_api('POST', '/api/v1/search/degradation/probe', [], ['snapshot_id' => 'hs_batch17_api02', 'search_ok' => true, 'cache_ok' => true, 'db_ok' => true]);
$json = json_decode($raw, true);
sd_check('Api 集成探针写入', is_array($json) && ($json['error'] ?? null) === null && $json['data']['snapshot']['created'] === true);
[$status, $raw] = sd_api('GET', '/api/v1/search/fallback', ['q' => 'API 集成降级']);
$json = json_decode($raw, true);
sd_check('Api 集成 fallback 降级兜底', is_array($json) && ($json['error'] ?? null) === null && $json['data']['degraded'] === true && $json['data']['notice'] !== '');

// ---------------------------------------------------------------- 页面（SQLite 真实数据）
$dbHtml = sd_render('/admin/search-degradation');
sd_check('页面走真实快照表', str_contains($dbHtml, '<code>sc_search_fallback_result</code>'));
sd_check('页面展示真实快照查询词', str_contains($dbHtml, 'API 快照') || str_contains($dbHtml, '降级测试'));
$historyHtml = sd_render('/admin/search-degradation', ['preview' => 'db_fallback']);
sd_check('预览页可访问且模式写入 data 属性', str_contains($historyHtml, 'data-mode="db_fallback"'));

// ---------------------------------------------------------------- 前端接线 / 契约 / DDL
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
sd_check('JS 降级页实现', str_contains($js, 'data-search-degradation') && str_contains($js, 'initSearchDegradation'));
sd_check('JS 模式 Tab 键盘', str_contains($js, 'data-degradation-mode-tab') && str_contains($js, 'activateTab') && str_contains($js, 'ArrowLeft'));
sd_check('JS 刷新与播报', str_contains($js, 'data-degradation-refresh') && str_contains($js, 'data-degradation-live'));
sd_check('JS 异步加载快照', str_contains($js, 'data-degradation-more') && str_contains($js, 'snapshotsEndpoint'));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
sd_check('CSS 降级页与 390px', str_contains($css, '.degradation-tabs') && str_contains($css, '.degradation-health') && str_contains($css, '@media (max-width:480px)'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    sd_check('app.js 语法通过 node --check', $jsCode === 0);
} else {
    sd_check('app.js 语法检查（node 不可用跳过）', true);
}
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
sd_check('OpenAPI 声明降级接口', is_array($openapi) && isset($openapi['paths']['/api/v1/search/degradation/status']['get'], $openapi['paths']['/api/v1/search/degradation/snapshots']['post'], $openapi['paths']['/api/v1/search/fallback']['get']));
sd_check('契约文档存在且含降级模式', is_file(PLATFORM_PATH . '/docs/SEARCH-DEGRADATION.md') && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/SEARCH-DEGRADATION.md'), 'db_fallback'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/069_search_degradation.sql');
$ddlStatements = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
$ddlSafe = preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlStatements) !== 1 && preg_match('/ALTER\s+TABLE[^;]*DROP/i', $ddlStatements) !== 1;
sd_check('DDL 仅新增且无删除语句', $ddlSafe && str_contains($ddl, 'CREATE TABLE IF NOT EXISTS sc_search_health_snapshot') && str_contains($ddl, 'CREATE TABLE IF NOT EXISTS sc_search_fallback_result'));
sd_check('DDL 幂等唯一键', str_contains($ddl, 'UNIQUE KEY uk_sc_search_health_snapshot') && str_contains($ddl, 'UNIQUE KEY uk_sc_search_fallback_result'));
sd_check('DDL 过期索引', str_contains($ddl, 'idx_sc_search_fallback_expiry'));
$pdo->exec("INSERT INTO sc_search_health_snapshot (snapshot_id,search_ok,cache_ok,db_ok,index_lag_seconds,mode,notice,shard_key,captured_at) VALUES ('hs_bad_age',1,1,1,0,'normal','','','bad-date')");
$badAge = $repo->latestHealth();
sd_check('损坏探活年龄为未知', is_array($badAge) && $badAge['age_seconds'] === null);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

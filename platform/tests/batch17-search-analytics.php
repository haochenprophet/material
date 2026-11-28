<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #17 · M04 F09 搜索埋点
 * 覆盖：仓储幂等/游标/非法参数、领域服务结构化错误、API 契约、页面四态与 390px、
 *      键盘交互接线、前端 JS/CSS、OpenAPI 与契约文档、DDL 安全性。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');

$pass = 0;
$fail = 0;
function sa_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
}
function sa_throws(callable $fn): bool
{
    try { $fn(); return false; } catch (InvalidArgumentException) { return true; } catch (Throwable) { return false; }
}
function sa_render(string $path, array $query = [], bool $login = true): string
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
function sa_api(string $method, string $path, array $query = [], ?array $body = null): array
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

echo 'Batch17 搜索埋点 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 页面（无数据库 / 演示数据）
$html = sa_render('/admin/search-analytics');
sa_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
sa_check('页面单一 h1', substr_count($html, '<h1') === 1);
sa_check('页面标题', str_contains($html, '搜索埋点看板'));
sa_check('KPI 四项', substr_count($html, 'data-kpi="') === 4 && str_contains($html, '事件总量') && str_contains($html, '零结果率') && str_contains($html, '点击率'));
sa_check('看板数据属性', str_contains($html, 'data-search-analytics') && str_contains($html, 'data-analytics-endpoint="/admin/search-analytics/events.json"'));
sa_check('四态容器 aria-busy', str_contains($html, 'data-analytics-results') && str_contains($html, 'aria-busy="false"'));
sa_check('事件表语义 caption', str_contains($html, '<caption class="sr-only">搜索埋点事件明细') && str_contains($html, 'scope="col"'));
sa_check('Tab 语义', str_contains($html, 'role="tablist"') && substr_count($html, 'role="tab"') === 3 && str_contains($html, 'aria-selected='));
sa_check('行可键盘聚焦', str_contains($html, 'data-analytics-row') && str_contains($html, 'tabindex="-1"') && str_contains($html, 'data-analytics-open'));
sa_check('live region', str_contains($html, 'aria-live="polite"') && str_contains($html, 'analytics-live'));
sa_check('预留高度防抖动', str_contains($html, 'min-height:520px') && str_contains($html, 'data-analytics-skeleton'));
sa_check('键盘提示', str_contains($html, '键盘：/ 聚焦') && str_contains($html, 'Enter 打开'));
sa_check('演示数据源标记', str_contains($html, '<code>demo</code>'));
$filtered = sa_render('/admin/search-analytics', ['event' => 'zero_result', 'q' => '连接器']);
sa_check('筛选页可访问', str_contains($filtered, '搜索埋点看板') && str_contains($filtered, 'value="连接器"'));
sa_check('筛选 Tab 选中态', preg_match('/data-event="zero_result"[^>]*aria-selected="true"/s', $filtered) === 1);
Auth::logout();
$guest = sa_render('/admin/search-analytics', [], false);
sa_check('未登录不渲染看板（重定向登录）', !str_contains($guest, '搜索埋点看板'));
Auth::attempt('admin@demo', 'demo123');

// ---------------------------------------------------------------- 视图模型
$demo = SearchAnalyticsPageData::demoDashboard();
$model = SearchAnalyticsPageData::build($demo, $demo['query']);
sa_check('ready 态 + 6 行', $model['state'] === 'ready' && $model['count'] === 6 && $model['rows'][0]['event_label'] === '结果点击');
sa_check('KPI 值格式化', $model['kpis'][0]['value'] === '6' && $model['kpis'][2]['value'] === '33.3%');
sa_check('四态声明', SearchAnalyticsPageData::states() === ['ready', 'loading', 'empty', 'error']);
$empty = SearchAnalyticsPageData::build(SearchAnalyticsPageData::emptyDashboard(), []);
sa_check('空态', $empty['state'] === 'empty' && $empty['rows'] === [] && $empty['notice'] !== '');
$loading = SearchAnalyticsPageData::build($demo, $demo['query'], ['state' => 'loading']);
sa_check('加载态 aria-busy=true', $loading['loading'] === true && $loading['aria']['busy'] === 'true');
$error = SearchAnalyticsPageData::build(SearchAnalyticsPageData::emptyDashboard(), [], ['error' => '埋点服务不可用']);
sa_check('错误态可重试', $error['state'] === 'error' && $error['error'] === '埋点服务不可用');
$layout = $model['layout'];
sa_check('390px 预算通过', $layout['viewport_ok'] === true && $layout['viewport_issues'] === []);
sa_check('移动端转卡片 + 防抖动', $layout['table_to_cards'] === true && $layout['layout_shift_guard'] === true && $layout['columns_mobile'] === 2);
sa_check('键盘映射 9 键', count(SearchAnalyticsPageData::keyboardMap()) === 9 && SearchAnalyticsPageData::keyboardMap()['Enter'] === 'open_row');
sa_check('窗口选项 5 档', array_keys(SearchAnalyticsPageData::windowOptions()) === ['1h', '24h', '7d', '30d', 'all']);
sa_check('百分比工具', SearchAnalyticsPageData::percent(0.3333) === '33.3%' && SearchAnalyticsPageData::percent(-1.0) === '0.0%' && SearchAnalyticsPageData::percent(2.0) === '100.0%');
sa_check('规则 5 条', count(SearchAnalyticsPageData::rules()) === 5);

// ---------------------------------------------------------------- 仓储（SQLite 内存）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch17');
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_search_event (id INTEGER PRIMARY KEY AUTOINCREMENT, event_id TEXT NOT NULL UNIQUE, event_type TEXT NOT NULL, query_text TEXT NOT NULL DEFAULT \'\', surface TEXT NOT NULL DEFAULT \'search\', result_id INTEGER NOT NULL DEFAULT 0, position INTEGER NOT NULL DEFAULT 0, user_hash TEXT NOT NULL DEFAULT \'anon\', shard_key TEXT NOT NULL DEFAULT \'\', occurred_at TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$repo = new PdoSearchEventRepository($pdo);
$now = time();
$t = static fn (int $offset): string => date('Y-m-d H:i:s', $now - $offset);

$e1 = $repo->record(['event_id' => 'evt_batch17_0001', 'event' => 'search_query', 'query' => '电阻 0603', 'surface' => 'search', 'occurred_at' => $t(300)]);
$e1b = $repo->record(['event_id' => 'evt_batch17_0001', 'event' => 'search_query', 'query' => '电阻 0603', 'surface' => 'search', 'occurred_at' => $t(300)]);
sa_check('仓储幂等写入（重复 event_id 同一行）', $e1['created'] === true && $e1b['created'] === false && $e1['id'] === $e1b['id']);
sa_check('幂等重复标记 duplicate', $e1b['duplicate'] === true);
sa_check('findByEventId 命中', (int) $repo->findByEventId('evt_batch17_0001')['id'] === $e1['id']);
sa_check('findByEventId 未命中', $repo->findByEventId('evt_batch17_9999') === null);
$repo->record(['event_id' => 'evt_batch17_0002', 'event' => 'result_click', 'query' => '电阻 0603', 'surface' => 'search', 'result_id' => 42, 'position' => 1, 'occurred_at' => $t(240), 'user_hash' => 'u-abc-123']);
$repo->record(['event_id' => 'evt_batch17_0003', 'event' => 'zero_result', 'query' => 'TE 连接器 12Pin', 'surface' => 'suggest', 'occurred_at' => $t(180)]);
$repo->record(['event_id' => 'evt_batch17_0004', 'event' => 'search_query', 'query' => '电容 0805', 'surface' => 'page', 'occurred_at' => $t(120)]);
$repo->record(['event_id' => 'evt_batch17_0005', 'event' => 'search_query', 'query' => '电阻 0603', 'surface' => 'search', 'occurred_at' => $t(60)]);
$repo->record(['event_id' => 'evt_batch17_0006', 'event' => 'zero_result', 'query' => '不存在料号', 'surface' => 'api', 'occurred_at' => $t(30)]);
sa_check('事件总数 6', $repo->count() === 6);
sa_check('按事件类型过滤', $repo->count(['event' => 'search_query']) === 3);
sa_check('按场景过滤', $repo->count(['surface' => 'suggest']) === 1);
sa_check('按查询词模糊过滤', $repo->count(['q' => '电阻']) === 3);
sa_check('按时间窗口过滤', $repo->count(['since' => $t(100)]) === 2);
$firstPage = $repo->list([], null, 2);
sa_check('游标分页首页', count($firstPage['items']) === 2 && $firstPage['next_cursor'] !== null && $firstPage['cursor_applied'] === false);
$secondPage = $repo->list([], $firstPage['next_cursor'], 2);
sa_check('游标分页无重叠', count(array_intersect(array_column($firstPage['items'], 'id'), array_column($secondPage['items'], 'id'))) === 0);
sa_check('游标分页有下一页', $secondPage['next_cursor'] !== null);
sa_check('非法游标拒绝', sa_throws(static fn () => $repo->list([], 'not-a-cursor', 2)));
sa_check('非法事件类型拒绝', sa_throws(static fn () => $repo->record(['event_id' => 'evt_bad_0001', 'event' => 'unknown'])));
sa_check('非法 event_id 拒绝', sa_throws(static fn () => $repo->record(['event_id' => 'x', 'event' => 'search_query'])));
sa_check('非法 occurred_at 拒绝', sa_throws(static fn () => $repo->record(['event_id' => 'evt_bad_0002', 'event' => 'search_query', 'occurred_at' => '2026/01/01'])));
sa_check('非法日期筛选拒绝', sa_throws(static fn () => $repo->count(['since' => '2026-02-30 00:00:00'])));
sa_check('position 上限拒绝', sa_throws(static fn () => $repo->record(['event_id' => 'evt_bad_0003', 'event' => 'result_click', 'position' => 5000])));
$summary = $repo->summary();
sa_check('汇总事件分类', $summary['total'] === 6 && $summary['by_event']['search_query'] === 3 && $summary['by_event']['result_click'] === 1 && $summary['by_event']['zero_result'] === 2);
sa_check('零结果率 2/3', abs($summary['zero_result_rate'] - 0.6667) < 0.0001);
sa_check('点击率 1/3', abs($summary['click_through_rate'] - 0.3333) < 0.0001);
sa_check('独立查询词 4', $summary['unique_queries'] === 4);
$top = $repo->topQueries([], 3);
sa_check('高频词排序', $top[0]['query'] === '电阻 0603' && $top[0]['count'] === 3);
sa_check('高频词零结果计数', $top[0]['zero_results'] === 0);
$zero = $repo->zeroResultQueries([], 5);
sa_check('零结果词表', count($zero) === 2 && $zero[0]['count'] === 1);
sa_check('健康检查', $repo->healthCheck() === true);
sa_check('保留策略不自动删除', $repo->retentionPolicy()['auto_delete'] === false && $repo->retentionPolicy()['retention_days'] === 90);

// ---------------------------------------------------------------- 领域服务
$service = new SearchAnalyticsService($repo);
$recorded = $service->record(['event_id' => 'evt_batch17_0100', 'event' => 'search_query', 'query' => '张三@example.com 13800001111', 'surface' => 'search']);
sa_check('服务受理事件并清洗 PII', $recorded['created'] === true && $recorded['query'] === '[email] [phone]');
$recordedDup = $service->record(['event_id' => 'evt_batch17_0100', 'event' => 'search_query', 'query' => 'x']);
sa_check('服务重复受理幂等', $recordedDup['duplicate'] === true && $recordedDup['created'] === false);
$sampled = $service->record(['event_id' => 'evt_batch17_0101', 'event' => 'result_click', 'query' => 'x', 'sample_rate' => 0.0]);
sa_check('采样率为 0 时丢弃', $sampled['stored'] === false && $sampled['reason'] === 'sampled_out');
$badRecord = $service->safeRecord(['event' => 'bogus']);
sa_check('非法事件结构化错误 422', $badRecord['ok'] === false && $badRecord['error']['code'] === 'event_rejected' && $badRecord['error']['status'] === 422);
$badSample = $service->safeRecord(['event' => 'search_query', 'sample_rate' => 2.0]);
sa_check('非法采样率结构化错误', $badSample['ok'] === false && $badSample['error']['code'] === 'event_rejected');
$list = $service->safeList(['limit' => 3]);
sa_check('服务列表游标', $list['ok'] === true && count($list['data']['items']) === 3 && $list['data']['query']['limit'] === 3);
$badList = $service->safeList(['cursor' => 'bad-cursor']);
sa_check('非法游标结构化错误', $badList['ok'] === false && $badList['error']['code'] === 'invalid_request');
$windowNorm = $service->validateQuery(['window' => 'bogus', 'limit' => 999, 'event' => 'zero_result']);
sa_check('窗口回退 24h + limit 收敛 100', $windowNorm['window'] === '24h' && $windowNorm['limit'] === 100 && $windowNorm['event'] === 'zero_result');
$dash = $service->safeDashboard(['window' => 'all']);
sa_check('服务看板四块齐全', $dash['ok'] === true && isset($dash['data']['summary'], $dash['data']['events'], $dash['data']['top_queries'], $dash['data']['zero_results']));
$summarySvc = $service->safeSummary(['window' => 'all']);
sa_check('服务汇总与仓储一致', $summarySvc['ok'] === true && $summarySvc['data']['summary']['total'] === $repo->count());
sa_check('服务规则 5 条', count(SearchAnalyticsService::rules()) === 5);
sa_check('错误码声明', isset(SearchAnalyticsService::errorCodes()['event_rejected'], SearchAnalyticsService::errorCodes()['analytics_unavailable']));
sa_check('服务场景白名单', in_array('suggest', SearchAnalyticsService::surfaces(), true));

// ---------------------------------------------------------------- API（类 + Api 集成）
$api = new SearchAnalyticsApi($service);
[$status, $payload] = $api->handle('GET', '/api/v1/search/analytics/events', ['limit' => 2]);
sa_check('API 事件列表', $status === 200 && ($payload['error'] ?? null) === null && count($payload['data']['items']) === 2);
[$status, $payload] = $api->handle('POST', '/api/v1/search/analytics/events', [], ['event_id' => 'evt_batch17_api01', 'event' => 'search_query', 'query' => 'API 事件']);
sa_check('API 新建事件 201', $status === 201 && $payload['data']['created'] === true);
[$status, $payload] = $api->handle('POST', '/api/v1/search/analytics/events', [], ['event_id' => 'evt_batch17_api01', 'event' => 'search_query', 'query' => 'API 事件']);
sa_check('API 重复事件 200', $status === 200 && $payload['data']['duplicate'] === true);
[$status, $payload] = $api->handle('GET', '/api/v1/search/analytics/summary', ['window' => 'all']);
sa_check('API 汇总', $status === 200 && $payload['data']['summary']['total'] >= 7);
[$status, $payload] = $api->handle('GET', '/api/v1/search/analytics/queries', ['window' => 'all']);
sa_check('API 高频查询词', $status === 200 && $payload['data']['count'] >= 1);
[$status, $payload] = $api->handle('GET', '/api/v1/search/analytics/zero-results', ['window' => 'all']);
sa_check('API 零结果榜', $status === 200 && $payload['data']['count'] === 2);
[$status, $payload] = $api->handle('GET', '/api/v1/search/analytics/unknown');
sa_check('API 未知路由 404', $status === 404 && $payload['error']['code'] === 'route_not_found');
[$status, $payload] = $api->handle('DELETE', '/api/v1/search/analytics/events');
sa_check('API 方法不允许 405', $status === 405 && $payload['error']['code'] === 'method_not_allowed');
sa_check('API 路由表 5 条', count(SearchAnalyticsApi::routes()) === 5);
sa_check('API 规则 4 条', count(SearchAnalyticsApi::rules()) === 4);
[$status, $raw] = sa_api('GET', '/api/v1/search/analytics/events', ['limit' => 2]);
$json = json_decode($raw, true);
sa_check('Api 集成 GET 埋点事件', is_array($json) && ($json['error'] ?? null) === null && count($json['data']['items']) === 2);
[$status, $raw] = sa_api('GET', '/api/v1/search/analytics/summary', ['window' => 'all']);
$json = json_decode($raw, true);
sa_check('Api 集成 GET 埋点汇总', is_array($json) && ($json['error'] ?? null) === null && $json['data']['summary']['total'] >= 7);

// ---------------------------------------------------------------- 页面（SQLite 真实数据）
$dbHtml = sa_render('/admin/search-analytics', ['window' => 'all']);
sa_check('页面走真实埋点表', str_contains($dbHtml, '<code>sc_search_event</code>') && str_contains($dbHtml, '电阻 0603'));
sa_check('页面数据源不再演示', !str_contains($dbHtml, '<code>demo</code>'));
$emptyHtml = sa_render('/admin/search-analytics', ['q' => '绝不存在的查询词xyz']);
sa_check('页面空态可见', str_contains($emptyHtml, '暂无埋点事件') && str_contains($emptyHtml, 'data-analytics-empty') || str_contains($emptyHtml, '重置筛选'));

// ---------------------------------------------------------------- 前端接线 / 契约 / DDL
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
sa_check('JS 埋点看板实现', str_contains($js, 'data-search-analytics') && str_contains($js, 'initSearchAnalytics'));
sa_check('JS Tab 键盘', str_contains($js, 'ArrowRight') && str_contains($js, 'activateTab') && str_contains($js, 'aria-selected'));
sa_check('JS 行导航', str_contains($js, 'focusRow') && str_contains($js, 'data-analytics-open'));
sa_check('JS 异步翻页', str_contains($js, "'/admin/search-analytics/events.json'") === false && str_contains($js, 'data-analytics-more'));
sa_check('JS live 播报', str_contains($js, 'announce') && str_contains($js, 'data-analytics-live'));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
sa_check('CSS 看板与 390px', str_contains($css, '.analytics-tabs') && str_contains($css, '@media (max-width:480px)') && str_contains($css, '.analytics-skeleton'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    sa_check('app.js 语法通过 node --check', $jsCode === 0);
} else {
    sa_check('app.js 语法检查（node 不可用跳过）', true);
}
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
sa_check('OpenAPI 声明埋点接口', is_array($openapi) && isset($openapi['paths']['/api/v1/search/analytics/events']['get'], $openapi['paths']['/api/v1/search/analytics/events']['post'], $openapi['paths']['/api/v1/search/analytics/summary']['get']));
sa_check('契约文档存在且含错误码', is_file(PLATFORM_PATH . '/docs/SEARCH-ANALYTICS.md') && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/SEARCH-ANALYTICS.md'), 'event_rejected'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/068_search_event.sql');
$ddlStatements = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
$ddlSafe = preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlStatements) !== 1 && preg_match('/ALTER\s+TABLE[^;]*DROP/i', $ddlStatements) !== 1;
sa_check('DDL 仅新增且无删除语句', $ddlSafe && str_contains($ddl, 'CREATE TABLE IF NOT EXISTS sc_search_event'));
sa_check('DDL 幂等唯一键与游标索引', str_contains($ddl, 'UNIQUE KEY uk_sc_search_event_event_id') && str_contains($ddl, 'KEY idx_sc_search_event_cursor'));
$repo->record(['event_id' => 'evt_batch17_0007', 'event' => 'search_query', 'query' => '100%电阻', 'surface' => 'search', 'occurred_at' => $t(20)]);
sa_check('LIKE 通配符转义', $repo->count(['q' => '100%']) === 1);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

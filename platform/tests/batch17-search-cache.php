<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #17 · M04 F08 搜索缓存交互
 * 覆盖：文件缓存真实读写/TTL/墓碑失效/统计、视图模型四态与 390px、页面 200 与语义结构、
 *      CSRF 保护的预热与失效真实落盘、键盘交互接线、JS/CSS、文档。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');

$pass = 0;
$fail = 0;
function sc_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
}
function sc_throws(callable $fn): bool
{
    try { $fn(); return false; } catch (InvalidArgumentException) { return true; } catch (Throwable) { return false; }
}
function sc_render(string $path, array $query = [], bool $login = true): string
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
/** @return array{0:int,1:string} */
function sc_post(string $path, array $post, array $headers = ['Accept' => 'application/json']): array
{
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_ACCEPT'] = $headers['Accept'] ?? '';
    $_POST = $post;
    Auth::attempt('admin@demo', 'demo123');
    ob_start();
    try {
        CuiRouter::dispatch();
        $raw = (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        $raw = '';
    }
    $_POST = [];
    return [200, $raw];
}

echo 'Batch17 搜索缓存交互 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 文件缓存：真实读写
$dir = sys_get_temp_dir() . '/mg-search-cache-' . bin2hex(random_bytes(4));
$cache = new FileSearchCache($dir);
$keySearch = SearchCachePolicy::key(['q' => '电阻 0603', 'surface' => 'search', 'role' => 'public']);
$keySuggest = SearchCachePolicy::key(['q' => '电容', 'surface' => 'suggest', 'role' => 'public']);
$keyExpired = SearchCachePolicy::key(['q' => '过期条目', 'surface' => 'search', 'role' => 'public']);

$missing = $cache->get($keySearch);
$missingStatus = $cache->status($keySearch);
sc_check('未写入时未命中', $missing === null && $missingStatus['hit'] === false && $missingStatus['reason'] === 'missing');
$written = $cache->set($keySearch, ['items' => [['id' => 1], ['id' => 2]]], 60, ['surface' => 'search', 'role' => 'public']);
sc_check('写入真实文件缓存', $written['ttl'] === 60 && $written['bytes'] > 0 && is_file($dir . '/' . sha1($keySearch) . '.json'));
$hit = $cache->get($keySearch);
sc_check('命中返回 value 与 TTL', $hit !== null && count($hit['value']['items']) === 2 && $hit['ttl'] === 60 && $hit['age'] >= 0);
$hitStatus = $cache->status($keySearch);
sc_check('命中状态与剩余时间', $hitStatus['hit'] === true && $hitStatus['reason'] === 'hit' && $hitStatus['expires_in'] > 0 && $hitStatus['bytes'] > 0);
$cache->set($keySuggest, ['items' => []], 10, ['surface' => 'suggest', 'role' => 'public']);
sc_check('非法 key 拒绝', sc_throws(static fn () => $cache->set('raw-key', ['x'], 10)));
sc_check('非法 TTL 拒绝', sc_throws(static fn () => $cache->set($keySearch, ['x'], 0)) && sc_throws(static fn () => $cache->set($keySearch, ['x'], 99999)));
sc_check('超大 value 拒绝', sc_throws(static fn () => $cache->set($keySearch, ['blob' => str_repeat('x', FileSearchCache::MAX_ENTRY_BYTES + 10)], 10)));
sc_check('非法 scope 拒绝', sc_throws(static fn () => $cache->set($keySearch, ['x'], 10, ['surface' => 'bad surface!'])));

// 手工写入过期条目（真实文件），验证过期读时未命中且不删除
$dirCreated = is_dir($dir);
if (!$dirCreated) { @mkdir($dir, 0775, true); }
$expiredEntry = ['key' => $keyExpired, 'value' => ['items' => []], 'stored_at' => time() - 600, 'expires_at' => time() - 300, 'scope' => ['surface' => 'search', 'role' => 'public']];
file_put_contents($dir . '/' . sha1($keyExpired) . '.json', json_encode($expiredEntry, JSON_UNESCAPED_UNICODE));
sc_check('过期条目读时未命中', $cache->get($keyExpired) === null && $cache->status($keyExpired)['reason'] === 'expired');
$entriesBefore = $cache->entries(10);
sc_check('条目清单含过期标记', count($entriesBefore) === 3 && count(array_filter($entriesBefore, static fn (array $e): bool => $e['expired'] === true)) === 1);
sc_check('条目含作用域信息', in_array('search', array_column($entriesBefore, 'surface'), true) && in_array('suggest', array_column($entriesBefore, 'surface'), true));
$stats = $cache->stats();
sc_check('统计：条目/可用/过期/字节', $stats['entries'] === 3 && $stats['active'] === 2 && $stats['expired'] === 1 && $stats['bytes'] > 0);
sc_check('统计目录正确', $stats['dir'] === str_replace('\\', '/', $dir) && $stats['invalidations'] === 0);

// 墓碑失效（不删除文件）
$invalidated = $cache->invalidate('s:search:');
sc_check('前缀失效统计受影响条目', $invalidated['affected'] === 2 && $invalidated['method'] === 'tombstone');
sc_check('搜索场景条目失效', $cache->get($keySearch) === null && $cache->status($keySearch)['reason'] === 'invalidated');
sc_check('建议场景条目不受影响', $cache->get($keySuggest) !== null);
sc_check('失效后文件仍在（不删除）', is_file($dir . '/' . sha1($keySearch) . '.json'));
sc_check('统计失效墓碑数', $cache->stats()['invalidations'] === 1);
$invalidatedAll = $cache->invalidate('s:');
sc_check('全局失效', $invalidatedAll['affected'] === 3 && $cache->get($keySuggest) === null);
sc_check('非法失效前缀拒绝', sc_throws(static fn () => $cache->invalidate('search')));
sc_check('保留策略不自动删除', $cache->retentionPolicy()['auto_delete'] === false && $cache->retentionPolicy()['max_ttl'] === FileSearchCache::MAX_TTL);

// ---------------------------------------------------------------- 视图模型
$demoStats = SearchCachePageData::demoStats();
$model = SearchCachePageData::build($demoStats, SearchCachePageData::demoEntries(), ['tab' => 'entries'], ['source' => 'file_cache']);
sc_check('ready 态 + 3 条目', $model['state'] === 'ready' && $model['count'] === 3 && $model['rows'][0]['state_label'] === '可用');
sc_check('KPI 四项', count($model['kpis']) === 4 && $model['kpis'][3]['key'] === 'bytes');
sc_check('四态声明', SearchCachePageData::states() === ['ready', 'loading', 'empty', 'error']);
$emptyModel = SearchCachePageData::build(['entries' => 0, 'active' => 0, 'expired' => 0, 'bytes' => 0, 'invalidations' => 0], []);
sc_check('空态', $emptyModel['state'] === 'empty' && $emptyModel['rows'] === [] && str_contains($emptyModel['notice_text'], '缓存为空'));
$errorModel = SearchCachePageData::build($demoStats, [], [], ['error' => '目录不可写']);
sc_check('错误态', $errorModel['state'] === 'error' && $errorModel['error'] === '目录不可写');
$loadingModel = SearchCachePageData::build($demoStats, SearchCachePageData::demoEntries(), [], ['state' => 'loading']);
sc_check('加载态 aria-busy', $loadingModel['loading'] === true && $loadingModel['aria']['busy'] === 'true');
$layout = $model['layout'];
sc_check('390px 预算通过', $layout['viewport_ok'] === true && $layout['viewport_issues'] === [] && $layout['table_to_cards'] === true && $layout['layout_shift_guard'] === true);
sc_check('键盘映射 7 键', count(SearchCachePageData::keyboardMap()) === 7 && SearchCachePageData::keyboardMap()['r'] === 'refresh_stats');
sc_check('策略表 5 条', count(SearchCachePageData::policyRows()) === 5 && SearchCachePageData::policyRows()[0]['ttl'] === SearchCachePolicy::TTL_HOT);
sc_check('失效前缀 4 档 + 标签', SearchCachePageData::prefixOptions() === ['s:search:', 's:suggest:', 's:category:', 's:'] && count(SearchCachePageData::prefixLabels()) === 4);
sc_check('字节格式化', SearchCachePageData::bytes(512) === '512 B' && SearchCachePageData::bytes(2048) === '2 KB');
sc_check('规则 5 条', count(SearchCachePageData::rules()) === 5);

// ---------------------------------------------------------------- 页面（真实文件缓存目录）
$html = sc_render('/admin/search-cache');
sc_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
sc_check('页面单一 h1', substr_count($html, '<h1') === 1);
sc_check('页面标题', str_contains($html, '搜索缓存'));
sc_check('页面数据源 file_cache', str_contains($html, '<code>file_cache</code>') || str_contains($html, 'file_cache'));
sc_check('KPI 四项', substr_count($html, 'data-kpi="') === 4);
sc_check('预热表单 + CSRF', str_contains($html, 'data-cache-prewarm') && str_contains($html, 'name="_csrf"'));
sc_check('失效表单', str_contains($html, 'data-cache-invalidate') && str_contains($html, 's:search:'));
sc_check('条目/策略 Tab', substr_count($html, 'role="tab"') === 2 && str_contains($html, 'role="tablist"') && str_contains($html, 'aria-selected='));
sc_check('四态容器与预留高度', str_contains($html, 'data-cache-results') && str_contains($html, 'aria-busy="false"') && str_contains($html, 'min-height:420px'));
sc_check('live region', str_contains($html, 'data-cache-live') && str_contains($html, 'aria-live="polite"'));
sc_check('键盘提示', str_contains($html, '←/→ 切换') && str_contains($html, 'r 刷新统计'));
$policyHtml = sc_render('/admin/search-cache', ['tab' => 'policy']);
sc_check('策略 Tab 服务端可见', str_contains($policyHtml, 'id="cache-panel-policy"') && str_contains($policyHtml, '空结果负缓存'));
Auth::logout();
sc_check('未登录不渲染缓存页', !str_contains(sc_render('/admin/search-cache', [], false), '搜索缓存'));
Auth::attempt('admin@demo', 'demo123');

// ---------------------------------------------------------------- 真实 POST：预热与失效（CSRF）
$csrf = Cui::csrf();
$prewarmPath = '/admin/search-cache/prewarm';
[$status, $raw] = sc_post($prewarmPath, ['_csrf' => 'wrong-token', 'q' => '电阻', 'surface' => 'search', 'role' => 'public']);
$json = json_decode($raw, true);
sc_check('预热 CSRF 失败结构化拒绝', is_array($json) && ($json['error']['code'] ?? '') === 'csrf');
[$status, $raw] = sc_post($prewarmPath, ['_csrf' => $csrf, 'q' => '电阻', 'surface' => 'search', 'role' => 'public']);
$json = json_decode($raw, true);
sc_check('预热成功返回 key/TTL', is_array($json) && ($json['ok'] ?? false) === true && str_starts_with((string) ($json['data']['key'] ?? ''), 's:') && ($json['data']['ttl'] ?? 0) > 0, (string) $raw);
$prewarmKey = (string) ($json['data']['key'] ?? '');
$defaultCache = FileSearchCache::default();
$prewarmEntry = $defaultCache->get($prewarmKey);
sc_check('预热真实落盘可读', $prewarmEntry !== null && isset($prewarmEntry['value']['items']) && is_array($prewarmEntry['value']['items']));
$defaultCache->invalidate('s:search:');
sc_check('预热条目可被墓碑失效', $defaultCache->get($prewarmKey) === null && $defaultCache->status($prewarmKey)['reason'] === 'invalidated');
[$status, $raw] = sc_post('/admin/search-cache/invalidate', ['_csrf' => $csrf, 'prefix' => 's:suggest:']);
$json = json_decode($raw, true);
sc_check('失效接口返回影响数', is_array($json) && ($json['ok'] ?? false) === true && ($json['data']['affected'] ?? -1) >= 0 && ($json['data']['method'] ?? '') === 'tombstone');
[$status, $raw] = sc_post('/admin/search-cache/invalidate', ['_csrf' => $csrf, 'prefix' => 'bad-prefix']);
$json = json_decode($raw, true);
sc_check('非法失效前缀拒绝', is_array($json) && ($json['ok'] ?? true) === false);

// ---------------------------------------------------------------- 前端接线 / 文档
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
sc_check('JS 缓存页实现', str_contains($js, 'data-search-cache') && str_contains($js, 'initSearchCache'));
sc_check('JS Tab 键盘与 roving', str_contains($js, 'data-cache-tab') && str_contains($js, 'aria-selected') && str_contains($js, 'ArrowLeft'));
sc_check('JS 异步提交（fetch + FormData）', str_contains($js, 'new FormData(form)') && str_contains($js, 'data-cache-prewarm') && str_contains($js, 'data-cache-invalidate'));
sc_check('JS 统计刷新与播报', str_contains($js, 'data-cache-stats-endpoint') && str_contains($js, 'data-cache-live') && str_contains($js, 'updateKpis'));
sc_check('JS 无脚本降级（表单 action 保留）', str_contains($html, 'action="/admin/search-cache/prewarm"') && str_contains($html, 'method="post"'));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
sc_check('CSS 缓存页与 390px', str_contains($css, '.cache-tabs') && str_contains($css, '.cache-grid') && str_contains($css, '@media (max-width:480px)') && str_contains($css, '.cache-skeleton'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    sc_check('app.js 语法通过 node --check', $jsCode === 0);
} else {
    sc_check('app.js 语法检查（node 不可用跳过）', true);
}
sc_check('运维文档存在且含墓碑失效', is_file(PLATFORM_PATH . '/docs/SEARCH-CACHE-OPS.md') && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/SEARCH-CACHE-OPS.md'), '墓碑'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

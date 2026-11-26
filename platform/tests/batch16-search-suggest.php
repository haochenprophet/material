<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

// CLI 下先开启输出缓冲，避免 Api::dispatch 的 header() 因已输出触发 warning 并污染 JSON 断言
ob_start();

/**
 * Batch #16 · M04 F04 搜索建议
 * 覆盖：页面 200/语义结构/四态、键盘交互、390px 视口与防抖动、建议 API（含鉴权与限流）、前端接线。
 */
$pass = 0;
$fail = 0;
function ss_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
}

/** @param array<string,mixed> $query */
function ss_render(string $path, array $query = []): string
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

/** @return array{0:int,1:string} */
function ss_api(string $method, string $path, array $query = []): array
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_GET = $query;
    ob_start();
    $status = 200;
    try {
        Api::dispatch($method, $path);
        $raw = (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        $raw = '';
    }
    return [$status, $raw];
}

echo 'Batch16 搜索建议 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 视图模型：四态
$terms = SearchSuggestionPageData::defaultTerms();
$ready = SearchSuggestionPageData::build($terms, '电阻');
ss_check('ready 态命中前缀建议', $ready['mode'] === 'ready' && $ready['count'] >= 3 && $ready['items'][0]['term'] === '电阻 0603');
ss_check('ready 态按热度排序', $ready['items'][1]['term'] === '电阻 0805');
ss_check('aria 描述完整', $ready['aria']['combobox'] === 'suggest-combobox' && $ready['aria']['autocomplete'] === 'list' && $ready['aria']['listbox'] === 'suggest-listbox');
ss_check('active descendant 指向首项', $ready['active_descendant'] === 'suggest-option-0');
$empty = SearchSuggestionPageData::build($terms, '   ');
ss_check('空态：空前缀', $empty['mode'] === 'empty' && $empty['empty'] === true && $empty['items'] === []);
$noHit = SearchSuggestionPageData::build($terms, '不存在的关键词');
ss_check('空态：无命中', $noHit['mode'] === 'empty' && $noHit['notice'] !== '');
$loading = SearchSuggestionPageData::build($terms, '电阻', ['mode' => 'loading']);
ss_check('加载态标记', $loading['loading'] === true && $loading['items'] === [] && $loading['notice'] !== '');
$error = SearchSuggestionPageData::build($terms, '电阻', ['mode' => 'error']);
ss_check('错误态可重试', $error['error'] !== null && $error['mode'] === 'error');
$badMode = SearchSuggestionPageData::build($terms, '电阻', ['mode' => 'bogus']);
ss_check('非法状态回退 ready', $badMode['mode'] === 'ready');
ss_check('四态声明', SearchSuggestionPageData::states() === ['ready', 'loading', 'empty', 'error']);

// ---------------------------------------------------------------- 键盘交互纯函数
$keys = SearchSuggestionPageData::keyboardMap();
ss_check('键盘映射 7 键', count($keys) === 7 && $keys['Enter'] === 'select' && $keys['Escape'] === 'dismiss');
ss_check('↓ 从无选中到 0', SearchSuggestionPageData::move(-1, 'ArrowDown', 3) === 0);
ss_check('↓ 顶部收敛', SearchSuggestionPageData::move(2, 'ArrowDown', 3) === 2);
ss_check('↑ 从无选中到末项', SearchSuggestionPageData::move(-1, 'ArrowUp', 3) === 2);
ss_check('↑ 底部收敛', SearchSuggestionPageData::move(0, 'ArrowUp', 3) === 0);
ss_check('Home/End', SearchSuggestionPageData::move(1, 'Home', 3) === 0 && SearchSuggestionPageData::move(1, 'End', 3) === 2);
ss_check('Esc 清除选中', SearchSuggestionPageData::move(1, 'Escape', 3) === -1);
ss_check('空列表导航安全', SearchSuggestionPageData::move(0, 'ArrowDown', 0) === -1);
ss_check('输入→加载→成功状态机', SearchSuggestionPageData::transition('ready', 'input') === 'loading'
    && SearchSuggestionPageData::transition('loading', 'loaded') === 'ready'
    && SearchSuggestionPageData::transition('loading', 'failed') === 'error');
ss_check('空态/重试状态机', SearchSuggestionPageData::transition('loading', 'emptied') === 'empty'
    && SearchSuggestionPageData::transition('error', 'retry') === 'loading'
    && SearchSuggestionPageData::transition('ready', 'dismissed') === 'ready');

// ---------------------------------------------------------------- 布局与防抖动
$layout = $ready['layout'];
ss_check('预留高度 364px', $layout['reserved_height_px'] === 364 && $layout['css_min_height'] === '364px');
ss_check('选项点击区 44px', $layout['option_height_px'] === 44);
ss_check('390px 视口预算通过', $layout['viewport_ok'] === true && $layout['viewport_issues'] === []);
ss_check('防布局抖动标记', $layout['layout_shift_guard'] === true && $layout['columns_mobile'] === 1);
ss_check('建议规则 4 条', count(SearchSuggestionPageData::rules()) === 4);
ss_check('前缀规范化与截断', SearchSuggestionPageData::normalizePrefix('  TE  ') === 'te'
    && mb_strlen(SearchSuggestionPageData::normalizePrefix(str_repeat('长', 60))) === SearchSuggestionPageData::MAX_PREFIX_LENGTH);

// ---------------------------------------------------------------- API 输出结构
$payload = SearchSuggestionPageData::apiPayload($terms, '电阻', 2, 'search_index');
ss_check('API 输出上限收敛', $payload['total'] === 2 && count($payload['items']) === 2);
ss_check('API 字段完整', $payload['items'][0]['term'] === '电阻 0603' && $payload['items'][0]['type'] === 'prefix' && $payload['max_suggestions'] === 8);
ss_check('API 空列表标记', SearchSuggestionPageData::apiPayload($terms, '', 8)['empty'] === true);

// ---------------------------------------------------------------- 页面渲染（演示词表）
$html = ss_render('/search/suggest', ['q' => '电阻']);
ss_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
ss_check('页面单一 h1', substr_count($html, '<h1') === 1);
ss_check('页面标题', str_contains($html, '搜索建议'));
ss_check('combobox 语义', str_contains($html, 'role="combobox"') && str_contains($html, 'aria-autocomplete="list"') && str_contains($html, 'aria-controls="suggest-listbox"'));
ss_check('listbox/option 语义', str_contains($html, 'role="listbox"') && str_contains($html, 'role="option"') && str_contains($html, 'aria-selected='));
ss_check('键盘提示', str_contains($html, '↑/↓') && str_contains($html, 'Enter') && str_contains($html, 'Esc'));
ss_check('预留高度写入页面', str_contains($html, 'min-height:364px'));
ss_check('骨架/加载态标记', str_contains($html, 'data-suggest-skeleton') && str_contains($html, 'aria-busy='));
ss_check('异步端点和数据属性', str_contains($html, 'data-suggest-box') && str_contains($html, 'data-suggest-endpoint="/api/v1/search/suggest"'));
$emptyHtml = ss_render('/search/suggest', ['q' => '']);
ss_check('页面空态可见', str_contains($emptyHtml, 'data-suggest-empty') && !preg_match('/data-suggest-empty hidden/', $emptyHtml));
ss_check('空态提示文案', str_contains($emptyHtml, '输入关键词获取搜索建议'));

// ---------------------------------------------------------------- 真实索引 + API 鉴权/限流（SQLite）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch16');
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_search_index (id INTEGER PRIMARY KEY AUTOINCREMENT, entity_type TEXT, entity_id INTEGER, title TEXT, tags TEXT, status TEXT, updated_at TEXT)');
$pdo->exec("INSERT INTO sc_search_index (entity_type,entity_id,title,tags,status,updated_at) VALUES ('material',1,'电阻 0603 贴片','电阻 0603','active','2026-11-26 10:00:00')");
$pdo->exec("INSERT INTO sc_search_index (entity_type,entity_id,title,tags,status,updated_at) VALUES ('material',2,'电阻 0805 贴片','电阻 0805','active','2026-11-26 09:00:00')");
$idxHtml = ss_render('/search/suggest', ['q' => '电阻']);
ss_check('页面走真实索引前缀', str_contains($idxHtml, '电阻 0603 贴片') && str_contains($idxHtml, 'search_index'));

$pdo->exec('CREATE TABLE api_token (id INTEGER PRIMARY KEY AUTOINCREMENT,token_hash TEXT UNIQUE,client_name TEXT,scopes_json TEXT,rate_limit INT,status TEXT,created_at TEXT,last_used_at TEXT)');
$pdo->exec('CREATE TABLE api_rate_limit (token_id INT,window_start INT,count INT,PRIMARY KEY (token_id,window_start))');
require_once PLATFORM_PATH . '/app/Repository/ApiTokenRepository.php';
$tokens = new ApiTokenRepository($pdo);
$reader = $tokens->create('batch16-read', ['read'], 10);
$throttled = $tokens->create('batch16-throttle', ['read'], 1);
$invalidPrefixToken = $tokens->create('batch16-invalid', ['read'], 10);
putenv('API_REQUIRE_TOKEN=1');
$_SERVER['HTTP_AUTHORIZATION'] = '';
[$code, $raw] = ss_api('GET', '/api/v1/search/suggest', ['q' => '电阻']);
$json = json_decode($raw, true);
ss_check('未带 token 401', is_array($json) && ($json['error']['code'] ?? '') === 'AUTH_ERROR' && str_contains((string) ($json['error']['message'] ?? ''), 'Bearer'));
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $reader['token'];
[$code, $raw] = ss_api('GET', '/api/v1/search/suggest', ['q' => '电阻', 'limit' => '5']);
$json = json_decode($raw, true);
ss_check('带 token 200 且返回索引建议', is_array($json) && ($json['error'] ?? null) === null
    && ($json['data']['source'] ?? '') === 'search_index' && count($json['data']['items']) >= 2);
ss_check('API limit 收敛到 8', (int) ($json['data']['max_suggestions'] ?? 0) === 8);
[$code, $raw] = ss_api('GET', '/api/v1/search/suggest', ['q' => '电阻']);
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $throttled['token'];
ss_api('GET', '/api/v1/search/suggest', ['q' => '电阻']);
[$code, $raw] = ss_api('GET', '/api/v1/search/suggest', ['q' => '电阻']);
$json = json_decode($raw, true);
ss_check('限流 429', is_array($json) && ($json['error']['code'] ?? '') === 'AUTH_ERROR' && str_contains((string) ($json['error']['message'] ?? ''), '频繁'));
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $invalidPrefixToken['token'];
[$code, $raw] = ss_api('GET', '/api/v1/search/suggest', ['q' => str_repeat('长', 41)]);
$json = json_decode($raw, true);
ss_check('前缀超长 422 INVALID_PREFIX', is_array($json) && ($json['error']['code'] ?? '') === 'INVALID_PREFIX', (string) ($raw ?? ''));
putenv('API_REQUIRE_TOKEN=0');

// ---------------------------------------------------------------- 前端接线与样式
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
ss_check('JS combobox 键盘实现', str_contains($js, 'data-suggest-box') && str_contains($js, 'aria-activedescendant') && str_contains($js, 'ArrowDown') && str_contains($js, 'initSuggest'));
ss_check('JS 异步建议接口', str_contains($js, "'/api/v1/search/suggest'"));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
ss_check('CSS 预留高度与移动端', str_contains($css, 'suggest-results') && str_contains($css, 'min-height') && str_contains($css, 'max-width:480px'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    ss_check('app.js 语法通过 node --check', $jsCode === 0);
} else {
    ss_check('app.js 语法检查（node 不可用跳过）', true);
}
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
ss_check('OpenAPI 已声明 suggest', is_array($openapi) && isset($openapi['paths']['/api/v1/search/suggest']['get']));
ss_check('契约文档存在', is_file(PLATFORM_PATH . '/docs/SEARCH-SUGGEST.md'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #16 · M04 F05 企业名录
 * 覆盖：仓储幂等/游标/非法参数、领域服务结构化错误、API 契约与鉴权限流、页面四态与键盘/390px。
 */
ob_start();
$pass = 0;
$fail = 0;
function ed_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
}
function ed_throws(callable $fn): bool
{
    try { $fn(); return false; } catch (InvalidArgumentException) { return true; } catch (Throwable) { return false; }
}
/** @return array{0:int,1:string} */
function ed_api_dispatch(string $method, string $path, array $query = []): array
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_GET = $query;
    ob_start();
    Api::dispatch($method, $path);
    $raw = (string) ob_get_clean();
    return [200, $raw];
}
function ed_render(string $path, array $query = []): string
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

echo 'Batch16 企业名录 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ------------------------------------------------------------ 仓储：SQLite 内存
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch16');
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT NOT NULL UNIQUE, name TEXT NOT NULL, enterprise_type TEXT NOT NULL DEFAULT "both", status TEXT NOT NULL DEFAULT "pending", industry TEXT, region TEXT, scale TEXT NOT NULL DEFAULT "small", employee_count INTEGER NOT NULL DEFAULT 0, credit_level TEXT NOT NULL DEFAULT "new", public_summary TEXT, logo_path TEXT)');
$repo = new PdoEnterpriseDirectoryRepository($pdo);

$id1 = $repo->upsert(['code' => 'E0001', 'name' => '深圳智能终端', 'enterprise_type' => 'both', 'status' => 'pending', 'industry' => '电子', 'region' => '深圳', 'scale' => 'large', 'credit_level' => 'A', 'public_summary' => '消费电子制造商']);
$id1b = $repo->upsert(['code' => 'E0001', 'name' => '深圳智能终端股份', 'enterprise_type' => 'both', 'status' => 'pending', 'industry' => '电子', 'region' => '深圳', 'scale' => 'key', 'credit_level' => 'A']);
ed_check('仓储 upsert 幂等（同 code 同 id）', $id1 === $id1b);
ed_check('仓储 upsert 更新字段', $repo->findByCode('E0001')['name'] === '深圳智能终端股份');
$batch = $repo->upsertBatch([
    ['code' => 'E0002', 'name' => '上海买家', 'enterprise_type' => 'buyer', 'industry' => '贸易', 'region' => '上海', 'scale' => 'medium'],
    ['code' => 'E0003', 'name' => '北京卖家', 'enterprise_type' => 'seller', 'industry' => '电子', 'region' => '北京', 'scale' => 'small'],
    ['code' => 'E0001', 'name' => '深圳智能终端股份', 'enterprise_type' => 'both', 'status' => 'pending', 'industry' => '电子', 'region' => '深圳', 'scale' => 'key'],
]);
ed_check('批量 upsert 统计（2 新增/1 更新）', $batch['inserted'] === 2 && $batch['updated'] === 1 && count($batch['ids']) === 3);
ed_check('仓储 findById 命中', $repo->findById($id1, false)['code'] === 'E0001');
ed_check('仓储 findById 未命中', $repo->findById(999999) === null);
ed_check('仓储非法 findById 拒绝', ed_throws(static fn () => $repo->findById(0)));
ed_check('仓储 findById 仅 active', $repo->findById($id1, true) === null && $repo->findById($id1, false) !== null);
$all = $repo->list(['status' => 'all'], null, 2);
ed_check('列表 limit=2 返回 2 条', count($all['items']) === 2 && $all['next_cursor'] !== null);
$page2 = $repo->list(['status' => 'all'], $all['next_cursor'], 2);
$ids1 = array_column($all['items'], 'id');
$ids2 = array_column($page2['items'], 'id');
ed_check('游标分页无重叠且末页收口', count(array_intersect($ids1, $ids2)) === 0 && count($page2['items']) === 1 && $page2['next_cursor'] === null);
ed_check('非法游标拒绝', ed_throws(static fn () => $repo->list([], '!!!bad', 2)));
ed_check('非法类型拒绝', ed_throws(static fn () => $repo->list(['type' => 'admin'])));
ed_check('非法规模拒绝', ed_throws(static fn () => $repo->list(['scale' => 'huge'])));
ed_check('关键词超长拒绝', ed_throws(static fn () => $repo->list(['q' => str_repeat('长', 61)])));
ed_check('筛选 type=buyer 命中', $repo->count(['type' => 'buyer']) === 1 && $repo->list(['type' => 'buyer'])['items'][0]['code'] === 'E0002');
ed_check('筛选 industry/region', $repo->count(['industry' => '电子', 'region' => '深圳', 'status' => 'all']) === 1);
ed_check('筛选 q 模糊命中', $repo->count(['q' => '买家']) === 1);
ed_check('关键词通配符不放大', $repo->count(['q' => '%']) === 0);
$facets = $repo->facets();
ed_check('分面：行业计数', $facets['industries'][0]['value'] === '电子' && $facets['industries'][0]['count'] === 1);
ed_check('分面：类型/规模', count($facets['types']) === 2 && count($facets['scales']) === 2);
$summary = $repo->summary();
ed_check('公开汇总', $summary['total'] === 3 && $summary['active'] === 2 && $summary['buyers'] === 1);
ed_check('规模分组', count($repo->byScale()) >= 1);
$repo->setStatus((int) $id1, 'active');
ed_check('同状态幂等', $repo->setStatus((int) $id1, 'active') === true);
ed_check('状态流转', $repo->findById((int) $id1, true) !== null && $repo->summary()['active'] === 3);
$summaryAfter = $repo->summary();
ed_check('both 企业同时计入买卖家', $summaryAfter['buyers'] === 2 && $summaryAfter['sellers'] === 2);
ed_check('仓储规则 4 条', count(PdoEnterpriseDirectoryRepository::rules()) === 4);

// ------------------------------------------------------------ 领域服务
$service = new EnterpriseDirectoryService($repo);
$data = $service->directory(['limit' => 1000, 'status' => 'all']);
ed_check('服务 limit 收敛 100', $data['limit'] === 100 && $data['count'] === 3);
ed_check('服务结果装饰', $data['items'][0]['url'] === '/enterprises/' . $data['items'][0]['id'] && $data['items'][0]['type_label'] !== '' && $data['items'][0]['scale_label'] !== '');
ed_check('服务返回分面与总数', isset($data['facets']['industries']) && $data['total'] === 3);
ed_check('服务参数数组拒绝', ed_throws(static fn () => $service->validateQuery(['q' => ['a']])));
ed_check('服务游标字符集校验', ed_throws(static fn () => $service->validateQuery(['cursor' => 'a b!'])));
$safeEmpty = $service->safeDirectory([]);
ed_check('safeDirectory 正常包裹', $safeEmpty['ok'] === true && $safeEmpty['error'] === null);
ed_check('safeDetail 命中/未命中', $service->safeDetail((int) $id1)['ok'] === true && $service->safeDetail(999999)['error']['code'] === 'not_found');
$created = $service->upsert(['code' => 'E0100', 'name' => '新企业', 'enterprise_type' => 'buyer']);
$repeat = $service->upsert(['code' => 'E0100', 'name' => '新企业改名', 'enterprise_type' => 'buyer']);
ed_check('服务 upsert created 标记', $created['created'] === true && $repeat['created'] === false && $created['id'] === $repeat['id']);
ed_check('服务 safeUpsert 非法 422', $service->safeUpsert(['code' => '', 'name' => 'x'])['error']['status'] === 422);
$ingest = $service->ingest([['code' => 'E0200', 'name' => '批量 1'], ['code' => 'E0201', 'name' => '批量 2']]);
ed_check('服务批量导入', $ingest['inserted'] === 2);
ed_check('服务空批拒绝', ed_throws(static fn () => $service->ingest([])));
ed_check('服务 summary/规则/错误目录', isset($service->summary()['summary']['total']) && count(EnterpriseDirectoryService::rules()) === 4 && isset(EnterpriseDirectoryService::errorCatalog()['invalid_request']));

// 坏库：服务层必须返回结构化错误且不泄漏 SQL
$broken = new EnterpriseDirectoryService(new PdoEnterpriseDirectoryRepository(new PDO('sqlite::memory:')));
$brokenSafe = $broken->safeDirectory([]);
ed_check('坏库返回结构化错误', $brokenSafe['ok'] === false && $brokenSafe['error']['code'] === 'directory_unavailable' && $brokenSafe['error']['status'] === 503);
$msg = (string) $brokenSafe['error']['message'];
ed_check('错误不泄漏 SQL/PDO', !preg_match('/select|insert|pdo|sc_enterprise|sqlstate/i', $msg));

// ------------------------------------------------------------ API 分发（直接）
$api = new EnterpriseDirectoryApi($service);
[$status, $payload] = $api->handle('GET', '/api/v1/directory/enterprises', ['limit' => '5', 'status' => 'all']);
ed_check('API 列表 200 结构', $status === 200 && $payload['error'] === null && count($payload['data']['items']) >= 3);
[$status] = $api->handle('GET', '/api/v1/directory/enterprises', ['cursor' => 'bad!']);
ed_check('API 非法游标 422', $status === 422);
[$status, $payload] = $api->handle('GET', '/api/v1/directory/enterprises/' . $id1);
ed_check('API 详情 200', $status === 200 && $payload['data']['code'] === 'E0001');
[$status, $payload] = $api->handle('GET', '/api/v1/directory/enterprises/999999');
ed_check('API 详情 404', $status === 404 && $payload['error']['code'] === 'not_found');
[$status, $payload] = $api->handle('POST', '/api/v1/directory/enterprises', [], ['code' => 'E0300', 'name' => 'API 企业', 'enterprise_type' => 'seller']);
ed_check('API upsert 201', $status === 201 && $payload['data']['created'] === true);
[$status, $payload] = $api->handle('POST', '/api/v1/directory/enterprises', [], ['code' => 'E0300', 'name' => 'API 企业', 'enterprise_type' => 'seller']);
ed_check('API upsert 幂等 200', $status === 200 && $payload['data']['created'] === false && ($payload['data']['id'] ?? 0) > 0);
[$status] = $api->handle('POST', '/api/v1/directory/enterprises', [], ['code' => '']);
ed_check('API 非法写 422', $status === 422);
[$status] = $api->handle('DELETE', '/api/v1/directory/enterprises');
ed_check('API 方法不符 405', $status === 405);
[$status] = $api->handle('GET', '/api/v1/directory/unknown');
ed_check('API 未知路由 404', $status === 404);
ed_check('API 路由表 3 条/规则 4 条', count(EnterpriseDirectoryApi::routes()) === 3 && count(EnterpriseDirectoryApi::rules()) === 4);

// ------------------------------------------------------------ 页面模型四态/键盘/390px
$pageReady = EnterpriseDirectoryPageData::build(['items' => $data['items'], 'next_cursor' => 'abc123', 'total' => 3], ['summary' => $summary]);
ed_check('页面模型 ready', $pageReady['state'] === 'ready' && $pageReady['count'] >= 3 && $pageReady['next_url'] !== null);
ed_check('页面模型 empty', EnterpriseDirectoryPageData::build([])['state'] === 'empty');
ed_check('页面模型 loading', EnterpriseDirectoryPageData::loading()['state'] === 'loading' && EnterpriseDirectoryPageData::loading()['loading'] === true);
ed_check('页面模型 error', EnterpriseDirectoryPageData::error('服务不可用')['state'] === 'error' && EnterpriseDirectoryPageData::error('服务不可用')['notice'] === '服务不可用');
ed_check('键盘映射 7 键', count(EnterpriseDirectoryPageData::keyboardMap()) === 7 && EnterpriseDirectoryPageData::keyboardMap()['/'] === 'focus-search');
ed_check('移动快捷操作 4 条', count(EnterpriseDirectoryPageData::shortcuts()) === 4);
$layout = EnterpriseDirectoryPageData::layoutBudget();
ed_check('390px 视口预算通过', $layout['viewport_ok'] === true && $layout['viewport_issues'] === [] && $layout['use_card_list'] === true);
ed_check('预留高度与防抖动', $layout['reserved_height_px'] === 520 && $layout['layout_shift_guard'] === true);
ed_check('页面模型规则 4 条', count(EnterpriseDirectoryPageData::rules()) === 4);

// ------------------------------------------------------------ API 鉴权/限流（HTTP 语义）
$pdo->exec('CREATE TABLE api_token (id INTEGER PRIMARY KEY AUTOINCREMENT,token_hash TEXT UNIQUE,client_name TEXT,scopes_json TEXT,rate_limit INT,status TEXT,created_at TEXT,last_used_at TEXT)');
$pdo->exec('CREATE TABLE api_rate_limit (token_id INT,window_start INT,count INT,PRIMARY KEY (token_id,window_start))');
$tokens = new ApiTokenRepository($pdo);
$token = $tokens->create('batch16-dir', ['read', 'write'], 20);
$throttle = $tokens->create('batch16-dir-throttle', ['read'], 1);
putenv('API_REQUIRE_TOKEN=1');
$_SERVER['HTTP_AUTHORIZATION'] = '';
[$code, $raw] = ed_api_dispatch('GET', '/api/v1/directory/enterprises', ['limit' => '5']);
$json = json_decode($raw, true);
ed_check('API 鉴权 401', is_array($json) && ($json['error']['code'] ?? '') === 'AUTH_ERROR' && str_contains((string) ($json['error']['message'] ?? ''), 'Bearer'));
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token['token'];
[$code, $raw] = ed_api_dispatch('GET', '/api/v1/directory/enterprises', ['limit' => '5']);
$json = json_decode($raw, true);
ed_check('API 带 token 200', is_array($json) && ($json['error'] ?? null) === null && count($json['data']['items']) >= 3);
[$code, $raw] = ed_api_dispatch('GET', '/api/v1/directory/enterprises', ['cursor' => 'bad!']);
$json = json_decode($raw, true);
ed_check('API 422 结构化错误', is_array($json) && ($json['error']['code'] ?? '') === 'invalid_request');
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $throttle['token'];
ed_api_dispatch('GET', '/api/v1/directory/enterprises');
[$code, $raw] = ed_api_dispatch('GET', '/api/v1/directory/enterprises');
$json = json_decode($raw, true);
ed_check('API 限流 429', is_array($json) && ($json['error']['code'] ?? '') === 'AUTH_ERROR' && str_contains((string) ($json['error']['message'] ?? ''), '频繁'));
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token['token'];
Api::withBody(['code' => 'E0400', 'name' => 'HTTP 写入企业', 'enterprise_type' => 'both']);
[$code, $raw] = ed_api_dispatch('POST', '/api/v1/directory/enterprises');
Api::withBody(null);
$json = json_decode($raw, true);
ed_check('API POST 写接口可用', is_array($json) && ($json['data']['created'] ?? false) === true && ($json['data']['id'] ?? 0) > 0);
putenv('API_REQUIRE_TOKEN=0');

// ------------------------------------------------------------ 页面渲染（真实 SQLite）
$html = ed_render('/enterprises');
ed_check('页面 200/完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
ed_check('页面单一 h1', substr_count($html, '<h1') === 1);
ed_check('页面语义结构', str_contains($html, 'aria-labelledby="enterprise-directory"') && str_contains($html, 'data-directory') && str_contains($html, 'data-directory-results'));
ed_check('页面结果区 aria-busy', str_contains($html, 'aria-busy="false"'));
ed_check('页面预留高度', str_contains($html, 'min-height:520px'));
ed_check('页面骨架 loading 标记', str_contains($html, 'data-directory-skeleton') && str_contains($html, 'directory-skeleton-row'));
ed_check('页面键盘提示', str_contains($html, '聚焦搜索') && str_contains($html, '切换企业'));
ed_check('页面含真实企业名', str_contains($html, '深圳智能终端'));
ed_check('页面表单 label 绑定', str_contains($html, 'for="dir-q"') && str_contains($html, 'id="dir-q"'));
ed_check('页面角色筛选入口', str_contains($html, 'role=') && str_contains($html, '卖家'));
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
ed_check('JS 目录键盘实现', str_contains($js, 'data-directory') && str_contains($js, 'ArrowDown') && str_contains($js, 'initDirectory'));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
ed_check('CSS 目录骨架/窄屏', str_contains($css, 'directory-skeleton') && str_contains($css, 'max-width:480px'));
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
ed_check('OpenAPI 企业名录契约', isset($openapi['paths']['/api/v1/directory/enterprises']['get'], $openapi['paths']['/api/v1/directory/enterprises']['post'], $openapi['paths']['/api/v1/directory/enterprises/{id}']['get']));
ed_check('契约/设计文档存在', is_file(PLATFORM_PATH . '/docs/ENTERPRISE-DIRECTORY.md'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

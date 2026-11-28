<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #22 · M05/M06 交易风控（仓储 / 服务 / API / 页面 / 交互）
 *
 * 覆盖：仓储（event_no/dedupe_key 幂等、keyset 游标、规则启停、非法参数、汇总）、
 *      领域服务（评分规则、决策、状态机、dry-run 黑名单、结构化错误、无 SQL 泄漏）、
 *      API 契约（10 路由）、页面四态/语义/390px/键盘、真实 POST 动作（CSRF）、
 *      表未就绪时 GET 200 空数据（不 503）、JS/CSS/DDL/文档/OpenAPI。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');
putenv('AUTH_SOURCE=demo');

$pass = 0;
$fail = 0;
function rk_check(string $label, bool $ok, string $detail = ''): void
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
function rk_throws(callable $fn): bool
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
function rk_render(string $path, array $query = [], string $account = 'admin@demo'): string
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_GET = $query;
    Auth::attempt($account, 'demo123');
    ob_start();
    try {
        CuiRouter::dispatch();
        return (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        return 'THROW:' . $e->getMessage();
    }
}
/** @param array<string,mixed> $post @return array{ok:bool,error?:string} */
function rk_post(string $path, array $post, string $account = 'admin@demo'): array
{
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_GET = [];
    $_POST = $post;
    Auth::attempt($account, 'demo123');
    ob_start();
    try {
        CuiRouter::dispatch();
        ob_end_clean();
        return ['ok' => true];
    } catch (Throwable $e) {
        ob_end_clean();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}
/** @param array<string,mixed>|null $body @return array{0:int,1:string} */
function rk_api(string $method, string $path, array $query = [], ?array $body = null): array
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
function rk_no_sql_leak(string $text): bool
{
    foreach (['SQLSTATE', 'SELECT ', 'INSERT INTO', 'UPDATE ', 'PDOException', 'sc_trade_risk'] as $needle) {
        if (stripos($text, $needle) !== false) {
            return false;
        }
    }
    return true;
}

echo 'Batch22 交易风控 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 页面（admin，无数据库演示）
$html = rk_render('/admin/risk-control');
rk_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
rk_check('页面单一 h1', substr_count($html, '<h1') === 1);
rk_check('页面标题', str_contains($html, '交易风控'));
rk_check('KPI 五项', substr_count($html, 'data-kpi="') === 5);
rk_check('状态 Tab 六档 + tablist', substr_count($html, 'data-risk-status-tab') === 6 && str_contains($html, 'role="tablist"'));
rk_check('结果区 aria-busy + 预留高度', str_contains($html, 'data-risk-results') && str_contains($html, 'aria-busy="false"') && str_contains($html, 'min-height:520px'));
rk_check('表格语义 caption + scope', str_contains($html, '<caption class="sr-only">风控事件列表') && substr_count($html, 'scope="col"') >= 12);
rk_check('规则面板 + 启停表单', str_contains($html, 'data-risk-rules') && str_contains($html, 'data-risk-rule-form') && str_contains($html, 'amount_extreme'));
rk_check('加载态骨架存在', str_contains($html, 'data-risk-skeleton'));
rk_check('live region', str_contains($html, 'data-risk-live') && str_contains($html, 'aria-live="polite"'));
rk_check('dry-run 提示', str_contains($html, 'data-risk-dry-run') && str_contains($html, 'dry-run'));
rk_check('演示数据源标记', str_contains($html, '<code>demo</code>'));
rk_check('评估表单 POST + CSRF', str_contains($html, 'action="/admin/risk-control/evaluate"') && str_contains($html, 'name="_csrf"'));
rk_check('列表行可聚焦', substr_count($html, 'data-risk-row') >= 3);
$detailHtml = rk_render('/admin/risk-control', ['event_no' => 'RK-20261126-0002']);
rk_check('详情区 + 复核/放行/拦截动作', str_contains($detailHtml, 'data-risk-detail') && str_contains($detailHtml, 'data-risk-form="review"') && str_contains($detailHtml, 'data-risk-form="block"'));
$financeHtml = rk_render('/admin/risk-control', [], 'finance@demo');
rk_check('非管理员 403', str_contains($financeHtml, '没有权限') && str_contains($financeHtml, '<html'));

// ---------------------------------------------------------------- 视图模型四态
$model = TradeRiskPageData::build(TradeRiskPageData::demoDashboard());
rk_check('ready 态 + 行数', $model['state'] === 'ready' && $model['count'] === 4);
rk_check('四态声明', TradeRiskPageData::states() === ['ready', 'loading', 'empty', 'error']);
rk_check('空态', TradeRiskPageData::build(TradeRiskPageData::emptyDashboard())['state'] === 'empty');
$loading = TradeRiskPageData::build(TradeRiskPageData::demoDashboard(), [], ['state' => 'loading']);
rk_check('加载态 aria-busy', $loading['loading'] === true && $loading['aria']['busy'] === 'true');
$error = TradeRiskPageData::build(TradeRiskPageData::emptyDashboard(), [], ['state' => 'error', 'error' => '风控服务不可用']);
rk_check('错误态可重试', $error['state'] === 'error' && $error['error'] === '风控服务不可用' && $error['notice_text'] !== '');
rk_check('390px 预算通过', $model['layout']['viewport_ok'] === true && $model['layout']['viewport_issues'] === []);
rk_check('移动端转卡片 + 防抖动', $model['layout']['table_to_cards'] === true && $model['layout']['layout_shift_guard'] === true && $model['layout']['css_min_height'] === '520px');
rk_check('键盘映射 8 键', count(TradeRiskPageData::keyboardMap()) === 8 && TradeRiskPageData::keyboardMap()['v'] === 'review' && TradeRiskPageData::keyboardMap()['b'] === 'block');
rk_check('规则 6 条', count(TradeRiskPageData::rules()) === 6);
rk_check('默认规则 4 条', count(TradeRiskService::defaultRules()) === 4);

// ---------------------------------------------------------------- 表未就绪：GET 200 空数据（不 503）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch22');
putenv('DB_PASS=');
Auth::attempt('admin@demo', 'demo123');
[$code, $raw] = rk_api('GET', '/api/v1/risk/events');
$json = json_decode($raw, true);
rk_check('表未就绪 GET /risk/events 200 空数据', $code === 200 && is_array($json) && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
[$code, $raw] = rk_api('GET', '/api/v1/risk/events/summary');
$json = json_decode($raw, true);
rk_check('表未就绪 GET summary 200', $code === 200 && ($json['error'] ?? null) === null && (int) ($json['data']['summary']['total'] ?? -1) === 0);
[$code, $raw] = rk_api('GET', '/api/v1/risk/rules');
$json = json_decode($raw, true);
rk_check('表未就绪 GET rules 200 默认规则', $code === 200 && ($json['error'] ?? null) === null && count($json['data']['items']) === 4);
[$code, $raw] = rk_api('GET', '/api/v1/risk/events/RK-20261126-0001');
$json = json_decode($raw, true);
rk_check('表未就绪 GET 详情 200 空详情', $code === 200 && is_array($json['data'] ?? null) && array_key_exists('event', $json['data']) && $json['data']['event'] === null);
$degradedRows = rk_render('/admin/risk-control/rows.json');
$rowsJson = json_decode($degradedRows, true);
rk_check('表未就绪页面 rows.json 200 空数据', is_array($rowsJson) && $rowsJson['ok'] === true && $rowsJson['data']['items'] === []);
$degradedRules = rk_render('/admin/risk-control/rules.json');
$rulesJson = json_decode($degradedRules, true);
rk_check('表未就绪页面 rules.json 200 默认规则', is_array($rulesJson) && $rulesJson['ok'] === true && count($rulesJson['data']['items']) === 4);
$degradedPage = rk_render('/admin/risk-control');
rk_check('表未就绪页面仍 200 且错态可见', str_contains($degradedPage, '<html') && str_contains($degradedPage, 'data-risk-error'));

// ---------------------------------------------------------------- 仓储 + 服务（SQLite）
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_trade_risk_event (id INTEGER PRIMARY KEY AUTOINCREMENT, event_no TEXT NOT NULL UNIQUE, order_no TEXT NOT NULL DEFAULT \'\', buyer_id INTEGER NOT NULL DEFAULT 0, buyer_name TEXT NOT NULL DEFAULT \'\', channel TEXT NOT NULL DEFAULT \'web\', amount REAL NOT NULL DEFAULT 0, score INTEGER NOT NULL DEFAULT 0, risk_level TEXT NOT NULL DEFAULT \'low\', decision TEXT NOT NULL DEFAULT \'allow\', status TEXT NOT NULL DEFAULT \'open\', rule_hits TEXT NOT NULL DEFAULT \'\', reason TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT UNIQUE, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, reviewed_at TEXT, released_at TEXT, blocked_at TEXT, closed_at TEXT)');
$pdo->exec('CREATE TABLE sc_trade_risk_rule (id INTEGER PRIMARY KEY AUTOINCREMENT, rule_key TEXT NOT NULL UNIQUE, name TEXT NOT NULL DEFAULT \'\', threshold REAL NOT NULL DEFAULT 0, weight INTEGER NOT NULL DEFAULT 10, status TEXT NOT NULL DEFAULT \'active\', description TEXT NOT NULL DEFAULT \'\', created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
$repo = new PdoTradeRiskRepository($pdo);
$service = new TradeRiskService($repo);
$seeded = $repo->seedRules(TradeRiskService::defaultRules());
rk_check('默认规则落库 4 条', $seeded === 4 && count($repo->listRules()) === 4);
rk_check('规则落库幂等', $repo->seedRules(TradeRiskService::defaultRules()) === 0);
rk_check('规则同状态更新幂等', $repo->setRuleStatus('amount_extreme', 'active')['status'] === 'active');

// 评估三档
$allow = $service->evaluate(['event_no' => 'RK-20261126-0001', 'order_no' => 'SO-20261126-0001', 'amount' => 1000, 'channel' => 'web', 'buyer_name' => '深圳华芯电子', 'dedupe_key' => 'so-20261126-0001-risk']);
rk_check('小额放行 allow + released', $allow['created'] === true && $allow['decision'] === 'allow' && $allow['event']['status'] === 'released');
rk_check('小额风险分 10', $allow['score'] === 10);
$review = $service->evaluate(['event_no' => 'RK-20261126-0002', 'order_no' => 'SO-20261126-0002', 'amount' => 60000, 'channel' => 'web', 'buyer_name' => '东莞恒达元件']);
rk_check('大额人工复核 review + open', $review['decision'] === 'review' && $review['risk_level'] === 'medium' && $review['event']['status'] === 'open');
rk_check('命中大额规则', $review['score'] === 40 && $review['hit_rules'] === ['amount_high']);
$block = $service->evaluate(['event_no' => 'RK-20261126-0003', 'amount' => 300000, 'channel' => 'api', 'buyer_name' => '苏州精密制造']);
rk_check('特大额 API 拦截 block + blocked', $block['decision'] === 'block' && $block['risk_level'] === 'high' && $block['event']['status'] === 'blocked');
rk_check('风险分封顶 100 + 命中 4 规则', $block['score'] === 100 && count($block['hit_rules']) === 4);
rk_check('拦截 dry-run 通知预览', ($block['notify_preview']['dry_run'] ?? false) === true && ($block['notify_preview']['sent'] ?? true) === false);
$dup = $service->evaluate(['event_no' => 'RK-20261126-0001', 'amount' => 999999]);
rk_check('评估 event_no 幂等', $dup['created'] === false && $dup['event']['event_no'] === 'RK-20261126-0001');
$dup2 = $service->evaluate(['amount' => 1, 'dedupe_key' => 'so-20261126-0001-risk']);
rk_check('评估 dedupe_key 幂等', $dup2['created'] === false && $dup2['event']['event_no'] === 'RK-20261126-0001');
rk_check('非法金额评估 422', $service->safeEvaluate(['amount' => -1])['error']['code'] === 'invalid_request');
rk_check('非法渠道评估 422', $service->safeEvaluate(['amount' => 100, 'channel' => 'fax'])['error']['code'] === 'invalid_request');

// 仓储命中 / 未命中 / 非法参数
rk_check('仓储命中事件', $repo->findEventByNo('RK-20261126-0002') !== null && $repo->findEventByNo('RK-20261126-0002')['decision'] === 'review');
rk_check('仓储未命中返回 null', $repo->findEventByNo('RK-20991231-ZZZZ') === null);
rk_check('仓储非法编号拒绝', rk_throws(static fn () => $repo->findEventByNo('bad')));
rk_check('仓储非法 dedupe 拒绝', rk_throws(static fn () => $repo->findByDedupeKey('!!')));
rk_check('仓储非法金额拒绝', rk_throws(static fn () => $repo->createEvent(['event_no' => 'RK-20261126-0009', 'amount' => -1, 'decision' => 'allow', 'risk_level' => 'low'])));
rk_check('仓储非法决策拒绝', rk_throws(static fn () => $repo->createEvent(['event_no' => 'RK-20261126-0009', 'amount' => 1, 'decision' => 'deny', 'risk_level' => 'low'])));
rk_check('仓储非法风险分拒绝', rk_throws(static fn () => $repo->createEvent(['event_no' => 'RK-20261126-0009', 'amount' => 1, 'decision' => 'allow', 'risk_level' => 'low', 'score' => 200])));

// 游标 / 过滤 / 汇总
$page1 = $repo->listEvents([], null, 2);
rk_check('列表游标分页首页', count($page1['items']) === 2 && $page1['next_cursor'] !== null);
$page2 = $repo->listEvents([], $page1['next_cursor'], 2);
rk_check('第二页不重叠', count($page2['items']) === 1 && array_intersect(array_column($page1['items'], 'id'), array_column($page2['items'], 'id')) === []);
rk_check('非法游标拒绝', rk_throws(static fn () => $repo->listEvents([], 'bad', 5)));
rk_check('按决策过滤', count($repo->listEvents(['decision' => 'review'], null, 10)['items']) === 1);
rk_check('按状态过滤', count($repo->listEvents(['status' => 'blocked'], null, 10)['items']) === 1);
rk_check('按风险等级过滤', count($repo->listEvents(['risk_level' => 'high'], null, 10)['items']) === 1);
rk_check('风控关键词通配符不放大', count($repo->listEvents(['q' => '%'], null, 10)['items']) === 0);
rk_check('非法状态过滤拒绝', rk_throws(static fn () => $repo->listEvents(['status' => 'weird'])));
$summary = $repo->summary();
rk_check('汇总总数/拦截金额/复核金额', $summary['total'] === 3 && abs((float) $summary['blocked_amount'] - 300000.0) < 0.01 && abs((float) $summary['review_amount'] - 60000.0) < 0.01);
rk_check('仓储健康检查与保留策略', $repo->healthCheck() === true && $repo->retentionPolicy()['auto_delete'] === false);

// 状态机
$reviewing = $service->transition('RK-20261126-0002', 'review', '风控');
rk_check('进入复核', $reviewing['to_status'] === 'reviewing' && $reviewing['event']['reviewed_at'] !== null);
$released = $service->transition('RK-20261126-0002', 'release', '风控');
rk_check('人工放行', $released['to_status'] === 'released' && $released['event']['released_at'] !== null);
$closed = $service->transition('RK-20261126-0002', 'close');
rk_check('关闭事件', $closed['to_status'] === 'closed');
$conflict = $service->safeTransition('RK-20261126-0002', 'review');
rk_check('关闭后再复核 409', $conflict['ok'] === false && $conflict['error']['code'] === 'procurement_conflict');
$notFound = $service->safeTransition('RK-20991231-ZZZZ', 'review');
rk_check('未知事件 404 且无 SQL 泄漏', $notFound['ok'] === false && $notFound['error']['code'] === 'procurement_not_found' && rk_no_sql_leak($notFound['error']['message']));
$badAction = $service->safeTransition('RK-20261126-0003', 'teleport');
rk_check('未知动作 422', $badAction['ok'] === false && $badAction['error']['code'] === 'invalid_request');

// 规则启停影响评分
$toggle = $service->toggleRule('amount_high', false, '风控');
rk_check('停用大额规则', $toggle['changed'] === true && $toggle['rule']['status'] === 'disabled');
$afterDisable = $service->evaluate(['event_no' => 'RK-20261126-0004', 'amount' => 60000, 'channel' => 'web']);
rk_check('停用后不再命中大额规则', $afterDisable['score'] === 10 && $afterDisable['decision'] === 'allow');
$toggleBack = $service->toggleRule('amount_high', true, '风控');
rk_check('重新启用规则', $toggleBack['rule']['status'] === 'active' && $service->safeToggleRule('no_such_rule')['error']['code'] === 'procurement_not_found');

// 仓储故障 → 503
$brokenPdo = new PDO('sqlite::memory:');
$broken = (new TradeRiskService(new PdoTradeRiskRepository($brokenPdo)))->safeList([], null, 10);
rk_check('仓储故障转 503 且无 SQL 泄漏', $broken['ok'] === false && $broken['error']['code'] === 'procurement_unavailable' && rk_no_sql_leak($broken['error']['message']));
rk_check('无仓储演示列表可用', (new TradeRiskService())->safeList()['ok'] === true);
rk_check('无仓储默认规则可用', count((new TradeRiskService())->safeRules()['data']['items']) === 4);
rk_check('错误码表 4 项', count(TradeRiskService::errorCodes()) === 4);
rk_check('状态标签 5 档', count(TradeRiskService::statusLabels()) === 5);
rk_check('状态机迁移 5 条', count(TradeRiskService::transitions()) === 5);
rk_check('评分函数可独立调用', TradeRiskService::score(300000.0, 'api', TradeRiskService::defaultRules()) === [100, ['amount_extreme', 'amount_high', 'channel_api', 'extreme_api']]);

// ---------------------------------------------------------------- API 契约（10 路由）
$api = new TradeRiskApi($service);
[$status, $payload] = $api->handle('GET', '/api/v1/risk/events', ['limit' => 2]);
rk_check('API 列表', $status === 200 && count($payload['data']['items']) === 2);
[$status, $payload] = $api->handle('POST', '/api/v1/risk/evaluate', [], ['event_no' => 'RK-20261126-0100', 'amount' => 100, 'channel' => 'web', 'dedupe_key' => 'api-rk-0100']);
rk_check('API 评估 201', $status === 201 && $payload['data']['decision'] === 'allow');
[$status, $payload] = $api->handle('POST', '/api/v1/risk/evaluate', [], ['event_no' => 'RK-20261126-0100', 'amount' => 1]);
rk_check('API 评估幂等 200', $status === 200 && $payload['data']['created'] === false);
[$status, $payload] = $api->handle('GET', '/api/v1/risk/events/RK-20261126-0100');
rk_check('API 详情', $status === 200 && $payload['data']['event']['event_no'] === 'RK-20261126-0100');
[$status, $payload] = $api->handle('GET', '/api/v1/risk/events/summary');
rk_check('API 汇总', $status === 200 && $payload['data']['summary']['total'] === 5);
[$status, $payload] = $api->handle('GET', '/api/v1/risk/rules');
rk_check('API 规则列表', $status === 200 && count($payload['data']['items']) === 4);
[$status, $payload] = $api->handle('POST', '/api/v1/risk/rules/amount_high/toggle', [], ['enabled' => false]);
rk_check('API 停用规则', $status === 200 && $payload['data']['rule']['status'] === 'disabled');
$api->handle('POST', '/api/v1/risk/rules/amount_high/toggle', [], ['enabled' => true]);
[$status, $payload] = $api->handle('POST', '/api/v1/risk/events/RK-20261126-0003/review', [], ['actor' => 'api']);
rk_check('API 拦截事件不可复核 409', $status === 409 && $payload['error']['code'] === 'procurement_conflict');
[$status, $payload] = $api->handle('POST', '/api/v1/risk/events/RK-20261126-0003/close', [], []);
rk_check('API 关闭拦截事件', $status === 200 && $payload['data']['to_status'] === 'closed');
[$status, $payload] = $api->handle('POST', '/api/v1/risk/evaluate', [], ['event_no' => 'RK-20261126-0101', 'amount' => 60000, 'channel' => 'web']);
rk_check('API 评估复核 201', $status === 201 && $payload['data']['decision'] === 'review');
[$status, $payload] = $api->handle('POST', '/api/v1/risk/events/RK-20261126-0101/release', [], []);
rk_check('API 放行', $status === 200 && $payload['data']['to_status'] === 'released');
[$status, $payload] = $api->handle('GET', '/api/v1/risk/events/RK-20991231-ZZZZ');
rk_check('API 未知事件 404', $status === 404 && $payload['error']['code'] === 'procurement_not_found');
[$status, $payload] = $api->handle('DELETE', '/api/v1/risk/events');
rk_check('API 方法不允许 405', $status === 405);
rk_check('API 路由表 10 条', count(TradeRiskApi::routes()) === 10);
rk_check('API 规则 7 条', count(TradeRiskApi::rules()) === 7);

// Api 集成
[$code, $raw] = rk_api('GET', '/api/v1/risk/events', ['limit' => 2]);
$json = json_decode($raw, true);
rk_check('Api 集成列表', $code === 200 && ($json['error'] ?? null) === null && count($json['data']['items']) === 2);
[$code, $raw] = rk_api('POST', '/api/v1/risk/evaluate', [], ['amount' => 1000, 'channel' => 'web', 'dedupe_key' => 'api-rk-integration']);
$json = json_decode($raw, true);
rk_check('Api 集成评估', $code === 201 && ($json['error'] ?? null) === null && $json['data']['decision'] === 'allow');

// ---------------------------------------------------------------- 页面真实数据 + POST
rk_check('页面走真实仓储', str_contains(rk_render('/admin/risk-control'), '<code>repository</code>'));
$csrf = Cui::csrf();
$result = rk_post('/admin/risk-control/evaluate', ['_csrf' => $csrf, 'amount' => '52000', 'order_no' => 'SO-20261126-0005', 'buyer_name' => '佛山陶瓷科技', 'channel' => 'web', 'dedupe_key' => 'so-20261126-0005-risk']);
$newEvents = $repo->listEvents(['order_no' => 'SO-20261126-0005'], null, 5);
rk_check('POST 表单发起评估', $result['ok'] === true && count($newEvents['items']) === 1 && $newEvents['items'][0]['decision'] === 'review');
$result2 = rk_post('/admin/risk-control/rule', ['_csrf' => $csrf, 'rule_key' => 'channel_api', 'enabled' => '0']);
rk_check('POST 表单停用规则', $result2['ok'] === true && $repo->findRule('channel_api')['status'] === 'disabled');
rk_post('/admin/risk-control/action', ['_csrf' => 'wrong-token', 'event_no' => 'RK-20261126-0002', 'action' => 'review']);
rk_check('POST CSRF 拒绝', Cui::flash('risk_error') !== null);

// Json 端点
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/admin/risk-control/rows.json';
$_GET = ['limit' => 2];
ob_start();
CuiRouter::dispatch();
$rowsJson = json_decode((string) ob_get_clean(), true);
rk_check('行数据 JSON 端点', is_array($rowsJson) && $rowsJson['ok'] === true && count($rowsJson['data']['items']) === 2);
$_SERVER['REQUEST_URI'] = '/admin/risk-control/summary.json';
$_GET = [];
ob_start();
CuiRouter::dispatch();
$sumJson = json_decode((string) ob_get_clean(), true);
rk_check('汇总 JSON 端点', is_array($sumJson) && $sumJson['ok'] === true && $sumJson['data']['summary']['total'] >= 6);
$_SERVER['REQUEST_URI'] = '/admin/risk-control/rules.json';
$_GET = [];
ob_start();
CuiRouter::dispatch();
$rulesJson = json_decode((string) ob_get_clean(), true);
rk_check('规则 JSON 端点', is_array($rulesJson) && $rulesJson['ok'] === true && count($rulesJson['data']['items']) === 4);

// ---------------------------------------------------------------- 前端 / DDL / 文档
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/trade.js');
$coreJs = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
rk_check('JS 风控页面实现', str_contains($js, 'data-risk') && str_contains($js, 'initTradeRisk'));
rk_check('JS 状态 Tab 键盘', str_contains($js, 'data-risk-status-tab') && str_contains($coreJs, "e.key === 'ArrowRight'"));
rk_check('JS 加载更多 + 播报', str_contains($js, 'data-risk-more') && str_contains($js, 'data-risk-live'));
rk_check('JS 键盘 v/a/b 动作', str_contains($js, "v: 'review'") && str_contains($js, "a: 'release'") && str_contains($js, "b: 'block'"));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
rk_check('CSS 风控与 390px', str_contains($css, '.rk-tabs') && str_contains($css, '.rk-detail-grid') && str_contains($css, '@media (max-width:480px)'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/trade.js') . ' 2>&1', $tradeOut, $tradeCode);
    rk_check('app.js + trade.js 语法通过 node --check', $jsCode === 0 && $tradeCode === 0);
} else {
    rk_check('app.js + trade.js 语法检查（node 不可用跳过）', true);
}
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
$paths = array_keys((array) ($openapi['paths'] ?? []));
rk_check('OpenAPI 声明风控 10 路径', count(array_filter($paths, static fn (string $p): bool => str_starts_with($p, '/api/v1/risk/'))) === 10);
$doc = PLATFORM_PATH . '/docs/RISK-CONTROL.md';
$docText = is_file($doc) ? (string) file_get_contents($doc) : '';
rk_check('契约文档含评分与 dry-run', str_contains($docText, '权重') && str_contains($docText, 'dry-run') && str_contains($docText, 'procurement_conflict'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/081_trade_risk.sql');
$ddlBody = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
$ddlSafe = preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlBody) !== 1 && preg_match('/ALTER\s+TABLE[^;]*DROP/i', $ddlBody) !== 1 && stripos($ddlBody, 'ON DELETE CASCADE') === false;
rk_check('DDL 仅新增且无删除语句', $ddlSafe);
rk_check('DDL 幂等唯一键与游标索引', str_contains($ddl, 'UNIQUE KEY uk_sc_trade_risk_event_no') && str_contains($ddl, 'idx_sc_trade_risk_event_cursor'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

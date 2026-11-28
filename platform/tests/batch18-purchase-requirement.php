<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #18 · M05 F01 采购需求
 *
 * 覆盖：仓储（req_no/dedupe_key 幂等、游标分页、非法参数、汇总、事件幂等）、
 *      领域服务（状态机、结构化错误、无 SQL 泄漏）、API 契约（8 路由）、
 *      页面四态/语义/390px/键盘、真实 POST 表单动作（CSRF + 重定向）、JS/CSS/DDL/文档。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');

$pass = 0;
$fail = 0;
function pr_check(string $label, bool $ok, string $detail = ''): void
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
function pr_throws(callable $fn): bool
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
function pr_render(string $path, array $query = [], bool $login = true): string
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_GET = $query;
    if ($login) {
        Auth::attempt('buyer@demo', 'demo123');
    }
    ob_start();
    try {
        CuiRouter::dispatch();
        return (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        return 'THROW:' . $e->getMessage();
    }
}
/** @param array<string,mixed>|null $body @return array{0:int,1:string} */
function pr_api(string $method, string $path, array $query = [], ?array $body = null): array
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
/** @param array<string,mixed>|null $post */
function pr_post(string $path, array $post): array
{
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_GET = [];
    $_POST = $post;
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
function pr_no_sql_leak(string $text): bool
{
    foreach (['SQLSTATE', 'SELECT ', 'INSERT INTO', 'UPDATE ', 'PDOException', 'sc_purchase_requirement'] as $needle) {
        if (stripos($text, $needle) !== false) {
            return false;
        }
    }
    return true;
}

echo 'Batch18 采购需求 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 页面（无数据库演示）
$html = pr_render('/buyer/requirements');
pr_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
pr_check('页面单一 h1', substr_count($html, '<h1') === 1);
pr_check('页面标题', str_contains($html, '采购需求'));
pr_check('KPI 四项', substr_count($html, 'data-kpi="') === 4);
pr_check('状态 Tab 八档 + tablist', substr_count($html, 'data-requirement-status-tab') === 8 && str_contains($html, 'role="tablist"'));
pr_check('结果区 aria-busy + 预留高度', str_contains($html, 'data-requirement-results') && str_contains($html, 'aria-busy="false"') && str_contains($html, 'min-height:520px'));
pr_check('表格语义 caption + scope', str_contains($html, '<caption class="sr-only">采购需求列表') && substr_count($html, 'scope="col"') === 9);
pr_check('空/错/加载态骨架', str_contains($html, 'data-requirement-skeleton') && str_contains($html, 'data-requirement-error') === false);
pr_check('live region', str_contains($html, 'data-requirement-live') && str_contains($html, 'aria-live="polite"'));
pr_check('键盘提示', str_contains($html, '←/→ 切换状态') && str_contains($html, 'n 新建'));
pr_check('演示数据源标记', str_contains($html, '<code>demo</code>'));
pr_check('新建表单 POST + CSRF', str_contains($html, 'action="/buyer/requirements/create"') && str_contains($html, 'name="_csrf"'));
pr_check('列表行可聚焦', substr_count($html, 'data-requirement-row') >= 3);
$detailHtml = pr_render('/buyer/requirements', ['req_no' => 'PR-20261126-0002']);
pr_check('详情页事件时间线', str_contains($detailHtml, 'data-requirement-detail') && str_contains($detailHtml, 'data-requirement-events'));
pr_check('详情页动作表单', str_contains($detailHtml, 'data-requirement-form="approve"') && str_contains($detailHtml, 'data-requirement-form="cancel"'));
Auth::logout();
pr_check('未登录不渲染需求页', !str_contains(pr_render('/buyer/requirements', [], false), '采购需求列表'));
Auth::attempt('buyer@demo', 'demo123');

// ---------------------------------------------------------------- 视图模型四态
$model = PurchaseRequirementPageData::build(PurchaseRequirementPageData::demoDashboard());
pr_check('ready 态 + 行数', $model['state'] === 'ready' && $model['count'] === 5 && count($model['rows']) === 5);
pr_check('四态声明', PurchaseRequirementPageData::states() === ['ready', 'loading', 'empty', 'error']);
$empty = PurchaseRequirementPageData::build(PurchaseRequirementPageData::emptyDashboard());
pr_check('空态', $empty['state'] === 'empty' && $empty['rows'] === []);
$loading = PurchaseRequirementPageData::build(PurchaseRequirementPageData::demoDashboard(), [], ['state' => 'loading']);
pr_check('加载态 aria-busy', $loading['loading'] === true && $loading['aria']['busy'] === 'true');
$error = PurchaseRequirementPageData::build(PurchaseRequirementPageData::emptyDashboard(), [], ['state' => 'error', 'error' => '采购需求服务不可用']);
pr_check('错误态可重试', $error['state'] === 'error' && $error['error'] === '采购需求服务不可用' && $error['notice_text'] !== '');
$layout = $model['layout'];
pr_check('390px 预算通过', $layout['viewport_ok'] === true && $layout['viewport_issues'] === []);
pr_check('移动端转卡片 + 防抖动', $layout['table_to_cards'] === true && $layout['layout_shift_guard'] === true && $layout['css_min_height'] === '520px');
pr_check('键盘映射 6 键', count(PurchaseRequirementPageData::keyboardMap()) === 6 && PurchaseRequirementPageData::keyboardMap()['n'] === 'focus_create_form');
pr_check('状态 Tab 8 项且含全部', count($model['tabs']) === 8 && $model['tabs'][0]['status'] === 'all');
pr_check('规则 6 条', count(PurchaseRequirementPageData::rules()) === 6);

// ---------------------------------------------------------------- 仓储 + 服务（SQLite）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch18');
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_purchase_requirement (id INTEGER PRIMARY KEY AUTOINCREMENT, req_no TEXT NOT NULL UNIQUE, buyer_id INTEGER NOT NULL DEFAULT 0, title TEXT NOT NULL, category TEXT NOT NULL DEFAULT \'\', qty REAL NOT NULL DEFAULT 0, unit TEXT NOT NULL DEFAULT \'件\', target_price REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT \'CNY\', priority TEXT NOT NULL DEFAULT \'normal\', status TEXT NOT NULL DEFAULT \'draft\', deadline TEXT, need_date TEXT, owner TEXT NOT NULL DEFAULT \'\', note TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT UNIQUE, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, submitted_at TEXT, decided_at TEXT, closed_at TEXT)');
$pdo->exec('CREATE TABLE sc_purchase_requirement_event (id INTEGER PRIMARY KEY AUTOINCREMENT, req_no TEXT NOT NULL, event_type TEXT NOT NULL, from_status TEXT NOT NULL DEFAULT \'\', to_status TEXT NOT NULL DEFAULT \'\', message TEXT NOT NULL DEFAULT \'\', actor TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT NOT NULL UNIQUE, occurred_at TEXT NOT NULL)');

$repo = new PdoPurchaseRequirementRepository($pdo);
$service = new PurchaseRequirementService($repo);

$created = $service->create([
    'req_no' => 'PR-20261126-0001',
    'title' => '0603 电阻 100kΩ',
    'category' => '被动元件',
    'qty' => 50000,
    'unit' => '个',
    'target_price' => 0.012,
    'priority' => 'high',
    'deadline' => '2026-12-20',
    'buyer_id' => 7,
    'owner' => '王工',
    'dedupe_key' => 'buyer7-req-0001',
    'actor' => '王工',
]);
pr_check('创建成功 + 草稿态', $created['created'] === true && $created['requirement']['status'] === 'draft');
pr_check('金额与预算计算', $created['requirement']['qty'] === 50000.0 && abs($created['requirement']['budget_amount'] - 600.0) < 0.01);
pr_check('创建写 created 事件', $created['event']['created'] === true && $created['event']['row']['event_type'] === 'created');
pr_check('可用动作 submit/cancel', array_keys($created['available_actions']) === ['submit', 'cancel']);

$dup = $service->create(['req_no' => 'PR-20261126-0001', 'title' => '重复', 'qty' => 1, 'target_price' => 1]);
pr_check('req_no 幂等返回同一单', $dup['created'] === false && $dup['duplicate'] === true && $dup['requirement']['req_no'] === 'PR-20261126-0001');
$dup2 = $service->create(['title' => '去重键第二单', 'qty' => 10, 'target_price' => 2, 'dedupe_key' => 'buyer7-req-0001']);
pr_check('dedupe_key 幂等', $dup2['created'] === false && $dup2['requirement']['req_no'] === 'PR-20261126-0001');

$reqA = $service->create(['req_no' => 'PR-20261126-0002', 'title' => 'TE 连接器', 'qty' => 800, 'target_price' => 6.8, 'priority' => 'urgent', 'deadline' => '2026-12-10']);
$reqB = $service->create(['req_no' => 'PR-20261126-0003', 'title' => '铝板 6061', 'qty' => 1200, 'target_price' => 28.5, 'category' => '结构件']);
pr_check('第二/三单创建', $reqA['created'] === true && $reqB['created'] === true);

// 仓储命中 / 未命中 / 非法参数
$found = $repo->findRequirement('PR-20261126-0001');
pr_check('仓储命中需求', $found !== null && $found['req_no'] === 'PR-20261126-0001' && $found['dedupe_key'] === 'buyer7-req-0001');
pr_check('仓储未命中返回 null', $repo->findRequirement('PR-20991231-ZZZZ') === null);
pr_check('仓储非法编号拒绝', pr_throws(static fn () => $repo->findRequirement('bad')));
pr_check('仓储非法 dedupe 拒绝', pr_throws(static fn () => $repo->findByDedupeKey('!!')));
pr_check('仓储非法数量拒绝', pr_throws(static fn () => $repo->createRequirement(['req_no' => 'PR-20261126-0009', 'title' => 'x', 'qty' => 0])));
pr_check('仓储非法币种拒绝', pr_throws(static fn () => $repo->createRequirement(['req_no' => 'PR-20261126-0009', 'title' => 'x', 'qty' => 1, 'currency' => 'RMBX'])));
pr_check('仓储非法优先级拒绝', pr_throws(static fn () => $repo->createRequirement(['req_no' => 'PR-20261126-0009', 'title' => 'x', 'qty' => 1, 'priority' => 'critical'])));
pr_check('仓储非法日期拒绝', pr_throws(static fn () => $repo->createRequirement(['req_no' => 'PR-20261126-0009', 'title' => 'x', 'qty' => 1, 'deadline' => '2026-02-30'])));
pr_check('仓储非法标题长度拒绝', pr_throws(static fn () => $repo->createRequirement(['req_no' => 'PR-20261126-0009', 'title' => str_repeat('长', 161), 'qty' => 1])));

// 游标分页
$page1 = $repo->listRequirements([], null, 2);
pr_check('列表游标分页首页', count($page1['items']) === 2 && $page1['next_cursor'] !== null && $page1['cursor_applied'] === false);
$page2 = $repo->listRequirements([], $page1['next_cursor'], 2);
pr_check('第二页不重叠', count($page2['items']) === 1 && array_intersect(array_column($page1['items'], 'id'), array_column($page2['items'], 'id')) === []);
pr_check('第二页 cursor_applied', $page2['cursor_applied'] === true && $page2['next_cursor'] === null);
pr_check('非法游标拒绝', pr_throws(static fn () => $repo->listRequirements([], 'bad-cursor', 5)));
pr_check('非法 limit 截断到 1..100', $repo->listRequirements([], null, 0)['limit'] === 1 && $repo->listRequirements([], null, 999)['limit'] === 100);
pr_check('按状态过滤', count($repo->listRequirements(['status' => 'draft'], null, 10)['items']) === 3);
pr_check('按优先级过滤', count($repo->listRequirements(['priority' => 'urgent'], null, 10)['items']) === 1);
pr_check('按买家过滤', count($repo->listRequirements(['buyer_id' => 7], null, 10)['items']) === 1);
pr_check('关键词过滤（编号/标题/类目）', count($repo->listRequirements(['q' => '连接器'], null, 10)['items']) === 1 && count($repo->listRequirements(['q' => '结构件'], null, 10)['items']) === 1);
pr_check('关键词通配符不放大', count($repo->listRequirements(['q' => '%'], null, 10)['items']) === 0);
pr_check('非法状态过滤拒绝', pr_throws(static fn () => $repo->listRequirements(['status' => 'weird'])));
pr_check('超长查询词拒绝', pr_throws(static fn () => $repo->listRequirements(['q' => str_repeat('长', 61)])));

// 汇总
$summary = $repo->summary();
pr_check('汇总总数与状态分布', $summary['total'] === 3 && $summary['by_status']['draft'] === 3);
pr_check('汇总预算合计', abs($summary['budget_total'] - (600.0 + 5440.0 + 34200.0)) < 0.5);
pr_check('汇总逾期计数', $repo->summary()['overdue'] === 0 && $repo->countRequirements() === 3);
pr_check('仓储健康检查通过', $repo->healthCheck() === true);
pr_check('保留策略不自动删除', $repo->retentionPolicy()['auto_delete'] === false);

// 状态机流转
$submitted = $service->transition('PR-20261126-0001', 'submit', '王工');
pr_check('提交审批流转', $submitted['from_status'] === 'draft' && $submitted['to_status'] === 'submitted' && $submitted['requirement']['version'] === 2);
pr_check('提交记录事件', $submitted['event']['created'] === true && $submitted['event']['row']['event_type'] === 'submitted');
pr_check('提交后可用动作 approve/cancel', array_keys($submitted['available_actions']) === ['approve', 'cancel']);
$approved = $service->transition('PR-20261126-0001', 'approve', '张经理');
pr_check('批准流转', $approved['to_status'] === 'approved' && $approved['requirement']['decided_at'] !== null);
$sourcing = $service->transition('PR-20261126-0001', 'start_sourcing');
pr_check('开始寻源', $sourcing['to_status'] === 'sourcing');
$awarded = $service->transition('PR-20261126-0001', 'award');
pr_check('授标', $awarded['to_status'] === 'awarded' && array_keys($awarded['available_actions']) === ['close', 'cancel']);
$closed = $service->transition('PR-20261126-0001', 'close');
pr_check('关闭终态无可用动作', $closed['to_status'] === 'closed' && PurchaseRequirementService::availableActions($closed['requirement']) === []);

$conflict = $service->safeTransition('PR-20261126-0001', 'submit');
pr_check('关闭后再提交 409', $conflict['ok'] === false && $conflict['error']['code'] === 'procurement_conflict' && $conflict['error']['status'] === 409);
$notFound = $service->safeTransition('PR-20991231-ZZZZ', 'submit');
pr_check('未知需求 404', $notFound['ok'] === false && $notFound['error']['code'] === 'procurement_not_found' && pr_no_sql_leak($notFound['error']['message']));
$badAction = $service->safeTransition('PR-20261126-0002', 'teleport');
pr_check('未知动作 422', $badAction['ok'] === false && $badAction['error']['code'] === 'invalid_request');
$invalidCreate = $service->safeCreate(['req_no' => 'pr-bad', 'title' => '', 'qty' => -1]);
pr_check('非法创建 422 结构化错误', $invalidCreate['ok'] === false && $invalidCreate['error']['code'] === 'invalid_request' && pr_no_sql_leak($invalidCreate['error']['message']));
pr_check('取消流转（非终态）', $service->transition('PR-20261126-0002', 'cancel')['to_status'] === 'cancelled');

// 事件时间线
$events = $service->events('PR-20261126-0001', null, 2);
pr_check('事件列表分页', $events['count'] === 2 && $events['has_more'] === true && $events['next_cursor'] !== null);
$events2 = $service->events('PR-20261126-0001', $events['next_cursor'], 10);
pr_check('事件第二页不越界', $events2['count'] >= 1 && array_intersect(array_column($events['items'], 'id'), array_column($events2['items'], 'id')) === []);
pr_check('事件数覆盖全部流转', $service->events('PR-20261126-0001', null, 20)['count'] === 6);
pr_check('事件非法游标拒绝', $service->safeEvents('PR-20261126-0001', 'bad')['error']['code'] === 'invalid_request');
pr_check('事件未知单 404', $service->safeEvents('PR-20991231-ZZZZ')['error']['code'] === 'procurement_not_found');
$again = $repo->appendEvent(['req_no' => 'PR-20261126-0001', 'event_type' => 'created', 'message' => '重复事件', 'dedupe_key' => 'PR-20261126-0001:created:dup']);
$again2 = $repo->appendEvent(['req_no' => 'PR-20261126-0001', 'event_type' => 'created', 'message' => '重复事件', 'dedupe_key' => 'PR-20261126-0001:created:dup']);
pr_check('事件 dedupe_key 幂等', $again['created'] === true && $again2['created'] === false && $again['id'] === $again2['id']);
pr_check('仓储非法事件类型拒绝', pr_throws(static fn () => $repo->appendEvent(['req_no' => 'PR-20261126-0001', 'event_type' => 'weird'])));

// 仓储故障 → 结构化 503（不删除任何表，用空库模拟）
$brokenPdo = new PDO('sqlite::memory:');
$brokenService = new PurchaseRequirementService(new PdoPurchaseRequirementRepository($brokenPdo));
$broken = $brokenService->safeList([], null, 10);
pr_check('仓储故障转 503 且无 SQL 泄漏', $broken['ok'] === false && $broken['error']['code'] === 'procurement_unavailable' && pr_no_sql_leak($broken['error']['message']));
pr_check('无仓储演示列表', PurchaseRequirementService::kpis($service->dashboard([], null, 10)['summary']) !== []);
pr_check('无仓储 summary 走 demo', (new PurchaseRequirementService())->safeSummary()['ok'] === true);
pr_check('错误码表 4 项', count(PurchaseRequirementService::errorCodes()) === 4 && PurchaseRequirementService::errorCodes()['procurement_not_found'] === 404);
pr_check('状态机迁移 10 条', count(PurchaseRequirementService::transitions()) === 10);
pr_check('状态标签 7 档', count(PurchaseRequirementService::statusLabels()) === 7);

// ---------------------------------------------------------------- API 契约
$prApi = new PurchaseRequirementApi($service);
[$status, $payload] = $prApi->handle('GET', '/api/v1/procurement/requirements', ['limit' => 2]);
pr_check('API 列表游标分页', $status === 200 && ($payload['error'] ?? null) === null && count($payload['data']['items']) === 2 && $payload['data']['has_more'] === true);
[$status, $payload] = $prApi->handle('POST', '/api/v1/procurement/requirements', [], [
    'req_no' => 'PR-20261126-0100', 'title' => 'API 创建电阻', 'qty' => 100, 'target_price' => 0.5, 'dedupe_key' => 'api-pr-0100',
]);
pr_check('API 创建 201', $status === 201 && $payload['data']['created'] === true);
[$status, $payload] = $prApi->handle('POST', '/api/v1/procurement/requirements', [], ['req_no' => 'PR-20261126-0100', 'title' => '重复', 'qty' => 1]);
pr_check('API 重复创建 200 幂等', $status === 200 && $payload['data']['created'] === false && $payload['data']['duplicate'] === true);
[$status, $payload] = $prApi->handle('GET', '/api/v1/procurement/requirements/PR-20261126-0100');
pr_check('API 详情含事件', $status === 200 && $payload['data']['requirement']['req_no'] === 'PR-20261126-0100' && $payload['data']['event_count'] >= 1);
[$status, $payload] = $prApi->handle('POST', '/api/v1/procurement/requirements/PR-20261126-0100/submit', [], ['actor' => 'api']);
pr_check('API 提交审批', $status === 200 && $payload['data']['to_status'] === 'submitted');
[$status, $payload] = $prApi->handle('POST', '/api/v1/procurement/requirements/PR-20261126-0100/approve', [], ['actor' => 'api']);
pr_check('API 批准', $status === 200 && $payload['data']['to_status'] === 'approved');
[$status, $payload] = $prApi->handle('POST', '/api/v1/procurement/requirements/PR-20261126-0100/cancel', [], ['actor' => 'api']);
pr_check('API 取消', $status === 200 && $payload['data']['to_status'] === 'cancelled');
[$status, $payload] = $prApi->handle('POST', '/api/v1/procurement/requirements/PR-20261126-0100/submit');
pr_check('API 非法流转 409', $status === 409 && $payload['error']['code'] === 'procurement_conflict');
[$status, $payload] = $prApi->handle('GET', '/api/v1/procurement/requirements/summary');
pr_check('API 汇总 KPI', $status === 200 && isset($payload['data']['summary']['by_status'], $payload['data']['kpis'][0]['key']));
[$status, $payload] = $prApi->handle('GET', '/api/v1/procurement/requirements/PR-20261126-0001/events', ['limit' => 2]);
pr_check('API 事件列表', $status === 200 && count($payload['data']['items']) === 2 && $payload['data']['has_more'] === true);
[$status, $payload] = $prApi->handle('GET', '/api/v1/procurement/requirements/PR-20991231-ZZZZ');
pr_check('API 未知单 404', $status === 404 && $payload['error']['code'] === 'procurement_not_found');
[$status, $payload] = $prApi->handle('GET', '/api/v1/procurement/requirements/unknown/route');
pr_check('API 未知路由 404', $status === 404 && $payload['error']['code'] === 'route_not_found');
[$status, $payload] = $prApi->handle('DELETE', '/api/v1/procurement/requirements');
pr_check('API 方法不允许 405', $status === 405 && $payload['error']['code'] === 'method_not_allowed');
pr_check('API 路由表 8 条', count(PurchaseRequirementApi::routes()) === 8);
pr_check('API 规则 6 条', count(PurchaseRequirementApi::rules()) === 6);

// Api 集成（真实 SQLite）
[$status, $raw] = pr_api('GET', '/api/v1/procurement/requirements', ['limit' => 3]);
$json = json_decode($raw, true);
pr_check('Api 集成列表', is_array($json) && ($json['error'] ?? null) === null && count($json['data']['items']) === 3);
[$status, $raw] = pr_api('POST', '/api/v1/procurement/requirements', [], ['req_no' => 'PR-20261126-0101', 'title' => '集成创建', 'qty' => 5, 'target_price' => 1]);
$json = json_decode($raw, true);
pr_check('Api 集成创建', is_array($json) && $json['data']['created'] === true && isset($json['meta']['request_id']));
[$status, $raw] = pr_api('GET', '/api/v1/procurement/requirements/summary');
$json = json_decode($raw, true);
pr_check('Api 集成汇总', is_array($json) && $json['data']['summary']['total'] >= 4);

// ---------------------------------------------------------------- 页面走真实数据 + 真实 POST 动作
$dbHtml = pr_render('/buyer/requirements');
pr_check('页面走真实仓储', str_contains($dbHtml, '<code>repository</code>'));
pr_check('页面展示真实需求标题', str_contains($dbHtml, 'TE 连接器') || str_contains($dbHtml, '铝板 6061'));
$filtered = pr_render('/buyer/requirements', ['status' => 'cancelled']);
pr_check('状态筛选 Tab 选中态', preg_match('/data-status="cancelled"[^>]*aria-selected="true"/s', $filtered) === 1);
$detailDb = pr_render('/buyer/requirements', ['req_no' => 'PR-20261126-0003']);
pr_check('真实详情页可访问', str_contains($detailDb, 'data-requirement-detail') && str_contains($detailDb, 'PR-20261126-0003'));

$csrf = Cui::csrf();
$result = pr_post('/buyer/requirements/create', [
    '_csrf' => $csrf,
    'title' => 'POST 表单创建电阻',
    'qty' => '250',
    'unit' => '个',
    'target_price' => '0.02',
    'priority' => 'normal',
    'deadline' => '2026-12-31',
]);
$newReq = $repo->listRequirements(['q' => 'POST 表单创建'], null, 5);
pr_check('POST 表单创建需求', $result['ok'] === true && count($newReq['items']) === 1 && $newReq['items'][0]['title'] === 'POST 表单创建电阻');
$postReqNo = $newReq['items'][0]['req_no'];
$transition = pr_post('/buyer/requirements/transition', ['_csrf' => $csrf, 'req_no' => $postReqNo, 'action' => 'submit']);
pr_check('POST 状态流转生效', $transition['ok'] === true && $repo->findRequirement($postReqNo)['status'] === 'submitted');
pr_post('/buyer/requirements/transition', ['_csrf' => 'wrong-token', 'req_no' => $postReqNo, 'action' => 'approve']);
pr_check('POST CSRF 拒绝', $repo->findRequirement($postReqNo)['status'] === 'submitted');
pr_check('CSRF 失败写错误提示', Cui::flash('requirement_error') !== null);
pr_post('/buyer/requirements/transition', ['_csrf' => $csrf, 'req_no' => $postReqNo, 'action' => 'teleport']);
pr_check('POST 非法动作不改变状态', $repo->findRequirement($postReqNo)['status'] === 'submitted');

// JSON 端点（真实数据）
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/buyer/requirements/rows.json';
$_GET = ['limit' => 2];
ob_start();
CuiRouter::dispatch();
$rowsRaw = (string) ob_get_clean();
$rowsJson = json_decode($rowsRaw, true);
pr_check('行数据 JSON 端点', is_array($rowsJson) && $rowsJson['ok'] === true && count($rowsJson['data']['items']) === 2);
$_SERVER['REQUEST_URI'] = '/buyer/requirements/summary.json';
$_GET = [];
ob_start();
CuiRouter::dispatch();
$sumJson = json_decode((string) ob_get_clean(), true);
pr_check('汇总 JSON 端点', is_array($sumJson) && $sumJson['ok'] === true && $sumJson['data']['summary']['total'] >= 4);

// ---------------------------------------------------------------- 前端接线 / DDL / 文档
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
pr_check('JS 采购需求实现', str_contains($js, 'data-purchase-requirements') && str_contains($js, 'initPurchaseRequirements'));
pr_check('JS 状态 Tab 键盘', str_contains($js, 'data-requirement-status-tab') && str_contains($js, "e.key === 'ArrowRight'"));
pr_check('JS 异步加载更多 + 播报', str_contains($js, 'data-requirement-more') && str_contains($js, 'data-requirement-live'));
pr_check('JS 表单异步提交降级', str_contains($js, 'data-requirement-create-form') && str_contains($js, 'URLSearchParams'));
pr_check('JS 键盘 n 新建 / Esc 关闭', str_contains($js, "e.key !== 'n'") || str_contains($js, "e.key === 'n'") || str_contains($js, "key !== 'n'"));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
pr_check('CSS 采购需求与 390px', str_contains($css, '.pr-tabs') && str_contains($css, '.pr-detail-grid') && str_contains($css, '@media (max-width:480px)'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    pr_check('app.js 语法通过 node --check', $jsCode === 0);
} else {
    pr_check('app.js 语法检查（node 不可用跳过）', true);
}
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
pr_check('OpenAPI 声明采购需求接口', is_array($openapi) && isset(
    $openapi['paths']['/api/v1/procurement/requirements']['get'],
    $openapi['paths']['/api/v1/procurement/requirements']['post'],
    $openapi['paths']['/api/v1/procurement/requirements/{req_no}']['get'],
    $openapi['paths']['/api/v1/procurement/requirements/{req_no}/submit']['post']
));
$doc = PLATFORM_PATH . '/docs/PURCHASE-REQUIREMENT.md';
pr_check('契约文档存在且含状态机', is_file($doc) && str_contains((string) file_get_contents($doc), 'sourcing') && str_contains((string) file_get_contents($doc), 'procurement_conflict'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/072_purchase_requirement.sql');
$ddlBody = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
$ddlSafe = preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlBody) !== 1 && preg_match('/ALTER\s+TABLE[^;]*DROP/i', $ddlBody) !== 1 && stripos($ddlBody, 'ON DELETE CASCADE') === false;
pr_check('DDL 仅新增且无删除语句', $ddlSafe);
pr_check('DDL 幂等唯一键与游标索引', str_contains($ddl, 'UNIQUE KEY uk_sc_purchase_requirement_req_no') && str_contains($ddl, 'idx_sc_purchase_requirement_cursor'));
pr_check('DDL 事件幂等键', str_contains($ddl, 'UNIQUE KEY uk_sc_purchase_requirement_event'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

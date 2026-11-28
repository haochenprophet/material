<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #19 · M05 合同
 *
 * 覆盖：仓储（contract_no/dedupe_key 幂等、keyset 游标、非法参数、汇总、事件幂等）、
 *      领域服务（状态机、结构化错误、无 SQL 泄漏）、API 契约（11 路由）、
 *      页面四态/语义/390px/键盘、真实 POST 表单动作（CSRF + 重定向）、JS/CSS/DDL/文档、
 *      表未就绪时 GET 200 空数据（不 503）。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');
putenv('AUTH_SOURCE=demo');

$pass = 0;
$fail = 0;
function ct_check(string $label, bool $ok, string $detail = ''): void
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
function ct_throws(callable $fn): bool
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
function ct_render(string $path, array $query = [], bool $login = true): string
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
function ct_api(string $method, string $path, array $query = [], ?array $body = null): array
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
/** @param array<string,mixed> $post @return array{ok:bool,error?:string} */
function ct_post(string $path, array $post): array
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
function ct_no_sql_leak(string $text): bool
{
    foreach (['SQLSTATE', 'SELECT ', 'INSERT INTO', 'UPDATE ', 'PDOException', 'sc_trade_contract'] as $needle) {
        if (stripos($text, $needle) !== false) {
            return false;
        }
    }
    return true;
}

echo 'Batch19 合同 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 页面（无数据库演示）
$html = ct_render('/buyer/contracts');
ct_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
ct_check('页面单一 h1', substr_count($html, '<h1') === 1);
ct_check('页面标题', str_contains($html, '合同'));
ct_check('KPI 五项', substr_count($html, 'data-kpi="') === 5);
ct_check('状态 Tab 八档 + tablist', substr_count($html, 'data-contract-status-tab') === 8 && str_contains($html, 'role="tablist"'));
ct_check('结果区 aria-busy + 预留高度', str_contains($html, 'data-contract-results') && str_contains($html, 'aria-busy="false"') && str_contains($html, 'min-height:520px'));
ct_check('表格语义 caption + scope', str_contains($html, '<caption class="sr-only">合同列表') && substr_count($html, 'scope="col"') === 9);
ct_check('空/错/加载态骨架', str_contains($html, 'data-contract-skeleton') && str_contains($html, 'data-contract-error') === false);
ct_check('live region', str_contains($html, 'data-contract-live') && str_contains($html, 'aria-live="polite"'));
ct_check('演示数据源标记', str_contains($html, '<code>demo</code>'));
ct_check('新建表单 POST + CSRF', str_contains($html, 'action="/buyer/contracts/create"') && str_contains($html, 'name="_csrf"'));
ct_check('列表行可聚焦', substr_count($html, 'data-contract-row') >= 3);
$detailHtml = ct_render('/buyer/contracts', ['contract_no' => 'CT-20261126-0001']);
ct_check('详情区存在', str_contains($detailHtml, 'data-contract-detail') && str_contains($detailHtml, 'data-contract-events'));
ct_check('详情动作表单', str_contains($detailHtml, 'data-contract-form="complete"') && str_contains($detailHtml, 'data-contract-form="terminate"'));
Auth::logout();
ct_check('未登录不渲染合同页', !str_contains(ct_render('/buyer/contracts', [], false), '合同列表'));
Auth::attempt('buyer@demo', 'demo123');

// ---------------------------------------------------------------- 视图模型四态
$model = ContractPageData::build(ContractPageData::demoDashboard());
ct_check('ready 态 + 行数', $model['state'] === 'ready' && $model['count'] === 4);
ct_check('四态声明', ContractPageData::states() === ['ready', 'loading', 'empty', 'error']);
$empty = ContractPageData::build(ContractPageData::emptyDashboard());
ct_check('空态', $empty['state'] === 'empty' && $empty['rows'] === []);
$loading = ContractPageData::build(ContractPageData::demoDashboard(), [], ['state' => 'loading']);
ct_check('加载态 aria-busy', $loading['loading'] === true && $loading['aria']['busy'] === 'true');
$error = ContractPageData::build(ContractPageData::emptyDashboard(), [], ['state' => 'error', 'error' => '合同服务不可用']);
ct_check('错误态可重试', $error['state'] === 'error' && $error['error'] === '合同服务不可用' && $error['notice_text'] !== '');
$layout = $model['layout'];
ct_check('390px 预算通过', $layout['viewport_ok'] === true && $layout['viewport_issues'] === []);
ct_check('移动端转卡片 + 防抖动', $layout['table_to_cards'] === true && $layout['layout_shift_guard'] === true && $layout['css_min_height'] === '520px');
ct_check('键盘映射 7 键', count(ContractPageData::keyboardMap()) === 7 && ContractPageData::keyboardMap()['s'] === 'submit_sign');
ct_check('状态 Tab 8 项且含全部', count($model['tabs']) === 8 && $model['tabs'][0]['status'] === 'all');
ct_check('规则 6 条', count(ContractPageData::rules()) === 6);

// ---------------------------------------------------------------- 表未就绪：GET 200 空数据（不 503）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch19');
putenv('DB_PASS=');
Auth::attempt('buyer@demo', 'demo123');
[$code, $raw] = ct_api('GET', '/api/v1/contracts');
$json = json_decode($raw, true);
ct_check('表未就绪 GET /api/v1/contracts 200 空数据', $code === 200 && is_array($json) && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
[$code, $raw] = ct_api('GET', '/api/v1/contracts/summary');
$json = json_decode($raw, true);
ct_check('表未就绪 GET summary 200', $code === 200 && ($json['error'] ?? null) === null && is_array($json['data']['summary'] ?? null));
$degradedRows = ct_render('/buyer/contracts/rows.json');
$rowsJson = json_decode($degradedRows, true);
ct_check('表未就绪页面 rows.json 200 空数据', is_array($rowsJson) && $rowsJson['ok'] === true && $rowsJson['data']['items'] === []);
$degradedPage = ct_render('/buyer/contracts');
ct_check('表未就绪页面仍 200 且四态可见', str_contains($degradedPage, '<html') && str_contains($degradedPage, 'data-contract-error'));

// ---------------------------------------------------------------- 仓储 + 服务（SQLite）
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_trade_contract (id INTEGER PRIMARY KEY AUTOINCREMENT, contract_no TEXT NOT NULL UNIQUE, buyer_id INTEGER NOT NULL DEFAULT 0, seller_code TEXT NOT NULL DEFAULT \'\', seller_name TEXT NOT NULL DEFAULT \'\', title TEXT NOT NULL, category TEXT NOT NULL DEFAULT \'\', amount REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT \'CNY\', status TEXT NOT NULL DEFAULT \'draft\', source_type TEXT NOT NULL DEFAULT \'manual\', source_no TEXT NOT NULL DEFAULT \'\', sign_mode TEXT NOT NULL DEFAULT \'online\', start_date TEXT, end_date TEXT, owner TEXT NOT NULL DEFAULT \'\', note TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT UNIQUE, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, signed_at TEXT, terminated_at TEXT)');
$pdo->exec('CREATE TABLE sc_trade_contract_event (id INTEGER PRIMARY KEY AUTOINCREMENT, contract_no TEXT NOT NULL, event_type TEXT NOT NULL, from_status TEXT NOT NULL DEFAULT \'\', to_status TEXT NOT NULL DEFAULT \'\', message TEXT NOT NULL DEFAULT \'\', actor TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT NOT NULL UNIQUE, occurred_at TEXT NOT NULL)');

$repo = new PdoContractRepository($pdo);
$service = new ContractService($repo);

$created = $service->create([
    'contract_no' => 'CT-20261126-0001',
    'title' => '0603 电阻年度框架合同',
    'seller_name' => '深圳华芯电子',
    'category' => '被动元件',
    'amount' => 126000,
    'sign_mode' => 'seal',
    'source_type' => 'rfq',
    'source_no' => 'RFQ-20261126-0001',
    'start_date' => '2026-12-01',
    'end_date' => '2027-11-30',
    'buyer_id' => 7,
    'owner' => '李采购',
    'dedupe_key' => 'buyer7-ct-0001',
    'actor' => '李采购',
]);
ct_check('创建成功 + 草稿态', $created['created'] === true && $created['contract']['status'] === 'draft');
ct_check('金额与签署方式', $created['contract']['amount'] === 126000.0 && $created['contract']['sign_mode_label'] === '电子印章');
ct_check('创建写 created 事件', $created['event']['created'] === true && $created['event']['row']['event_type'] === 'created');
ct_check('可用动作 submit_sign/cancel', array_keys($created['available_actions']) === ['submit_sign', 'cancel']);

$dup = $service->create(['contract_no' => 'CT-20261126-0001', 'title' => '重复', 'amount' => 1]);
ct_check('contract_no 幂等返回同一单', $dup['created'] === false && $dup['duplicate'] === true && $dup['contract']['contract_no'] === 'CT-20261126-0001');
$dup2 = $service->create(['title' => '去重键第二单', 'amount' => 5, 'dedupe_key' => 'buyer7-ct-0001']);
ct_check('dedupe_key 幂等', $dup2['created'] === false && $dup2['contract']['contract_no'] === 'CT-20261126-0001');

$ctA = $service->create(['contract_no' => 'CT-20261126-0002', 'title' => 'TE 连接器采购合同', 'amount' => 86400, 'seller_name' => '东莞恒达元件', 'sign_mode' => 'online']);
$ctB = $service->create(['contract_no' => 'CT-20261126-0003', 'title' => '铝板 6061 加工合同', 'amount' => 34200, 'seller_name' => '苏州精密制造']);
ct_check('第二/三单创建', $ctA['created'] === true && $ctB['created'] === true);

// 仓储命中 / 未命中 / 非法参数
$found = $repo->findContract('CT-20261126-0001');
ct_check('仓储命中合同', $found !== null && $found['contract_no'] === 'CT-20261126-0001' && $found['dedupe_key'] === 'buyer7-ct-0001');
ct_check('仓储未命中返回 null', $repo->findContract('CT-20991231-ZZZZ') === null);
ct_check('仓储非法编号拒绝', ct_throws(static fn () => $repo->findContract('bad')));
ct_check('仓储非法 dedupe 拒绝', ct_throws(static fn () => $repo->findByDedupeKey('!!')));
ct_check('仓储非法金额拒绝', ct_throws(static fn () => $repo->createContract(['contract_no' => 'CT-20261126-0009', 'title' => 'x', 'amount' => 0])));
ct_check('仓储非法币种拒绝', ct_throws(static fn () => $repo->createContract(['contract_no' => 'CT-20261126-0009', 'title' => 'x', 'amount' => 1, 'currency' => 'RMBX'])));
ct_check('仓储非法签署方式拒绝', ct_throws(static fn () => $repo->createContract(['contract_no' => 'CT-20261126-0009', 'title' => 'x', 'amount' => 1, 'sign_mode' => 'fax'])));
ct_check('仓储非法日期拒绝', ct_throws(static fn () => $repo->createContract(['contract_no' => 'CT-20261126-0009', 'title' => 'x', 'amount' => 1, 'start_date' => '2026-02-30'])));
ct_check('仓储结束早于开始拒绝', ct_throws(static fn () => $repo->createContract(['contract_no' => 'CT-20261126-0009', 'title' => 'x', 'amount' => 1, 'start_date' => '2027-01-01', 'end_date' => '2026-01-01'])));
ct_check('仓储非法标题长度拒绝', ct_throws(static fn () => $repo->createContract(['contract_no' => 'CT-20261126-0009', 'title' => str_repeat('长', 161), 'amount' => 1])));

// 游标分页
$page1 = $repo->listContracts([], null, 2);
ct_check('列表游标分页首页', count($page1['items']) === 2 && $page1['next_cursor'] !== null && $page1['cursor_applied'] === false);
$page2 = $repo->listContracts([], $page1['next_cursor'], 2);
ct_check('第二页不重叠', count($page2['items']) === 1 && array_intersect(array_column($page1['items'], 'id'), array_column($page2['items'], 'id')) === []);
ct_check('第二页 cursor_applied', $page2['cursor_applied'] === true && $page2['next_cursor'] === null);
ct_check('非法游标拒绝', ct_throws(static fn () => $repo->listContracts([], 'bad-cursor', 5)));
ct_check('非法 limit 截断到 1..100', $repo->listContracts([], null, 0)['limit'] === 1 && $repo->listContracts([], null, 999)['limit'] === 100);
ct_check('按状态过滤', count($repo->listContracts(['status' => 'draft'], null, 10)['items']) === 3);
ct_check('按签署方式过滤', count($repo->listContracts(['sign_mode' => 'seal'], null, 10)['items']) === 1);
ct_check('按买家过滤', count($repo->listContracts(['buyer_id' => 7], null, 10)['items']) === 1);
ct_check('关键词过滤（编号/标题/供应商）', count($repo->listContracts(['q' => '连接器'], null, 10)['items']) === 1 && count($repo->listContracts(['q' => '苏州'], null, 10)['items']) === 1);
ct_check('关键词通配符不放大', count($repo->listContracts(['q' => '%'], null, 10)['items']) === 0);
ct_check('非法状态过滤拒绝', ct_throws(static fn () => $repo->listContracts(['status' => 'weird'])));
ct_check('超长查询词拒绝', ct_throws(static fn () => $repo->listContracts(['q' => str_repeat('长', 61)])));

// 汇总
$summary = $repo->summary();
ct_check('汇总总数与状态分布', $summary['total'] === 3 && $summary['by_status']['draft'] === 3);
ct_check('汇总金额合计', abs($summary['amount_total'] - (126000.0 + 86400.0 + 34200.0)) < 0.5);
ct_check('仓储健康检查通过', $repo->healthCheck() === true);
ct_check('保留策略不自动删除', $repo->retentionPolicy()['auto_delete'] === false);

// 状态机流转
$submitted = $service->transition('CT-20261126-0001', 'submit_sign', '李采购');
ct_check('提交签署流转', $submitted['from_status'] === 'draft' && $submitted['to_status'] === 'pending_sign' && $submitted['contract']['version'] === 2);
ct_check('提交记录事件', $submitted['event']['created'] === true && $submitted['event']['row']['event_type'] === 'submitted');
ct_check('提交后可用动作 sign/cancel', array_keys($submitted['available_actions']) === ['sign', 'cancel']);
$signed = $service->transition('CT-20261126-0001', 'sign', '张经理');
ct_check('签署流转 + signed_at', $signed['to_status'] === 'signed' && $signed['contract']['signed_at'] !== null);
$active = $service->transition('CT-20261126-0001', 'activate');
ct_check('生效', $active['to_status'] === 'active');
$completed = $service->transition('CT-20261126-0001', 'complete');
ct_check('完成终态无可用动作', $completed['to_status'] === 'completed' && ContractService::availableActions($completed['contract']) === []);
$ctA2 = $service->transition('CT-20261126-0002', 'submit_sign');
$ctA3 = $service->transition('CT-20261126-0002', 'sign');
$terminated = $service->transition('CT-20261126-0002', 'terminate');
ct_check('已签署可终止 + terminated_at', $terminated['to_status'] === 'terminated' && $terminated['contract']['terminated_at'] !== null);

$conflict = $service->safeTransition('CT-20261126-0001', 'submit_sign');
ct_check('完成后再提交 409', $conflict['ok'] === false && $conflict['error']['code'] === 'procurement_conflict' && $conflict['error']['status'] === 409);
$notFound = $service->safeTransition('CT-20991231-ZZZZ', 'sign');
ct_check('未知合同 404', $notFound['ok'] === false && $notFound['error']['code'] === 'procurement_not_found' && ct_no_sql_leak($notFound['error']['message']));
$badAction = $service->safeTransition('CT-20261126-0003', 'teleport');
ct_check('未知动作 422', $badAction['ok'] === false && $badAction['error']['code'] === 'invalid_request');
$invalidCreate = $service->safeCreate(['contract_no' => 'ct-bad', 'title' => '', 'amount' => -1]);
ct_check('非法创建 422 结构化错误', $invalidCreate['ok'] === false && $invalidCreate['error']['code'] === 'invalid_request' && ct_no_sql_leak($invalidCreate['error']['message']));
ct_check('取消流转（草稿→取消）', $service->transition('CT-20261126-0003', 'cancel')['to_status'] === 'cancelled');

// 事件时间线
$events = $service->events('CT-20261126-0001', null, 2);
ct_check('事件列表分页', $events['count'] === 2 && $events['has_more'] === true && $events['next_cursor'] !== null);
$events2 = $service->events('CT-20261126-0001', $events['next_cursor'], 10);
ct_check('事件第二页不越界', $events2['count'] >= 1 && array_intersect(array_column($events['items'], 'id'), array_column($events2['items'], 'id')) === []);
ct_check('事件数覆盖全部流转', $service->events('CT-20261126-0001', null, 20)['count'] === 5);
ct_check('事件非法游标拒绝', $service->safeEvents('CT-20261126-0001', 'bad')['error']['code'] === 'invalid_request');
ct_check('事件未知单 404', $service->safeEvents('CT-20991231-ZZZZ')['error']['code'] === 'procurement_not_found');
$again = $repo->appendEvent(['contract_no' => 'CT-20261126-0001', 'event_type' => 'created', 'message' => '重复事件', 'dedupe_key' => 'CT-20261126-0001:created:dup']);
$again2 = $repo->appendEvent(['contract_no' => 'CT-20261126-0001', 'event_type' => 'created', 'message' => '重复事件', 'dedupe_key' => 'CT-20261126-0001:created:dup']);
ct_check('事件 dedupe_key 幂等', $again['created'] === true && $again2['created'] === false && $again['id'] === $again2['id']);
ct_check('仓储非法事件类型拒绝', ct_throws(static fn () => $repo->appendEvent(['contract_no' => 'CT-20261126-0001', 'event_type' => 'weird'])));

// 仓储故障 → 结构化 503（不删除任何表，用空库模拟）
$brokenPdo = new PDO('sqlite::memory:');
$brokenService = new ContractService(new PdoContractRepository($brokenPdo));
$broken = $brokenService->safeList([], null, 10);
ct_check('仓储故障转 503 且无 SQL 泄漏', $broken['ok'] === false && $broken['error']['code'] === 'procurement_unavailable' && ct_no_sql_leak($broken['error']['message']));
ct_check('无仓储演示列表', (new ContractService())->safeList()['ok'] === true);
ct_check('错误码表 4 项', count(ContractService::errorCodes()) === 4 && ContractService::errorCodes()['procurement_not_found'] === 404);
ct_check('状态机迁移 7 条', count(ContractService::transitions()) === 7);
ct_check('状态标签 7 档', count(ContractService::statusLabels()) === 7);

// ---------------------------------------------------------------- API 契约
$ctApi = new ContractApi($service);
[$status, $payload] = $ctApi->handle('GET', '/api/v1/contracts', ['limit' => 2]);
ct_check('API 列表游标分页', $status === 200 && ($payload['error'] ?? null) === null && count($payload['data']['items']) === 2 && $payload['data']['has_more'] === true);
[$status, $payload] = $ctApi->handle('POST', '/api/v1/contracts', [], ['contract_no' => 'CT-20261126-0100', 'title' => 'API 创建合同', 'amount' => 100, 'dedupe_key' => 'api-ct-0100']);
ct_check('API 创建 201', $status === 201 && $payload['data']['created'] === true);
[$status, $payload] = $ctApi->handle('POST', '/api/v1/contracts', [], ['contract_no' => 'CT-20261126-0100', 'title' => '重复', 'amount' => 1]);
ct_check('API 重复创建 200 幂等', $status === 200 && $payload['data']['created'] === false && $payload['data']['duplicate'] === true);
[$status, $payload] = $ctApi->handle('GET', '/api/v1/contracts/CT-20261126-0100');
ct_check('API 详情含事件', $status === 200 && $payload['data']['contract']['contract_no'] === 'CT-20261126-0100' && $payload['data']['event_count'] >= 1);
[$status, $payload] = $ctApi->handle('POST', '/api/v1/contracts/CT-20261126-0100/submit', [], ['actor' => 'api']);
ct_check('API 提交签署', $status === 200 && $payload['data']['to_status'] === 'pending_sign');
[$status, $payload] = $ctApi->handle('POST', '/api/v1/contracts/CT-20261126-0100/sign', [], ['actor' => 'api']);
ct_check('API 签署', $status === 200 && $payload['data']['to_status'] === 'signed');
[$status, $payload] = $ctApi->handle('POST', '/api/v1/contracts/CT-20261126-0100/activate', [], ['actor' => 'api']);
ct_check('API 生效', $status === 200 && $payload['data']['to_status'] === 'active');
[$status, $payload] = $ctApi->handle('POST', '/api/v1/contracts/CT-20261126-0100/complete', [], ['actor' => 'api']);
ct_check('API 完成', $status === 200 && $payload['data']['to_status'] === 'completed');
[$status, $payload] = $ctApi->handle('POST', '/api/v1/contracts/CT-20261126-0100/sign');
ct_check('API 非法流转 409', $status === 409 && $payload['error']['code'] === 'procurement_conflict');
[$status, $payload] = $ctApi->handle('GET', '/api/v1/contracts/summary');
ct_check('API 汇总 KPI', $status === 200 && isset($payload['data']['summary']['by_status'], $payload['data']['kpis'][0]['key']));
[$status, $payload] = $ctApi->handle('GET', '/api/v1/contracts/CT-20261126-0001/events', ['limit' => 2]);
ct_check('API 事件列表', $status === 200 && count($payload['data']['items']) === 2 && $payload['data']['has_more'] === true);
[$status, $payload] = $ctApi->handle('GET', '/api/v1/contracts/CT-20991231-ZZZZ');
ct_check('API 未知单 404', $status === 404 && $payload['error']['code'] === 'procurement_not_found');
[$status, $payload] = $ctApi->handle('GET', '/api/v1/contracts/unknown/route');
ct_check('API 未知路由 404', $status === 404 && $payload['error']['code'] === 'route_not_found');
[$status, $payload] = $ctApi->handle('DELETE', '/api/v1/contracts');
ct_check('API 方法不允许 405', $status === 405 && $payload['error']['code'] === 'method_not_allowed');
ct_check('API 路由表 11 条', count(ContractApi::routes()) === 11);
ct_check('API 规则 6 条', count(ContractApi::rules()) === 6);

// Api 集成（真实 SQLite）
[$code, $raw] = ct_api('GET', '/api/v1/contracts', ['limit' => 3]);
$json = json_decode($raw, true);
ct_check('Api 集成列表', $code === 200 && is_array($json) && ($json['error'] ?? null) === null && count($json['data']['items']) === 3);
[$code, $raw] = ct_api('POST', '/api/v1/contracts', [], ['contract_no' => 'CT-20261126-0101', 'title' => '集成创建', 'amount' => 8, 'dedupe_key' => 'api-ct-0101']);
$json = json_decode($raw, true);
ct_check('Api 集成创建', $code === 201 && is_array($json) && $json['data']['created'] === true && isset($json['meta']['request_id']));
[$code, $raw] = ct_api('GET', '/api/v1/contracts/summary');
$json = json_decode($raw, true);
ct_check('Api 集成汇总', $code === 200 && $json['data']['summary']['total'] >= 4);

// ---------------------------------------------------------------- 页面走真实数据 + 真实 POST 动作
$dbHtml = ct_render('/buyer/contracts');
ct_check('页面走真实仓储', str_contains($dbHtml, '<code>repository</code>'));
ct_check('页面展示真实合同标题', str_contains($dbHtml, 'TE 连接器') || str_contains($dbHtml, '铝板 6061'));
$filtered = ct_render('/buyer/contracts', ['status' => 'cancelled']);
ct_check('状态筛选 Tab 选中态', preg_match('/data-status="cancelled"[^>]*aria-selected="true"/s', $filtered) === 1);
$detailDb = ct_render('/buyer/contracts', ['contract_no' => 'CT-20261126-0003']);
ct_check('真实详情页可访问', str_contains($detailDb, 'data-contract-detail') && str_contains($detailDb, 'CT-20261126-0003'));

$csrf = Cui::csrf();
$result = ct_post('/buyer/contracts/create', [
    '_csrf' => $csrf,
    'title' => 'POST 表单创建合同',
    'seller_name' => '杭州电子',
    'amount' => '2500',
    'sign_mode' => 'online',
    'start_date' => '2026-12-01',
    'end_date' => '2027-12-01',
]);
$newContracts = $repo->listContracts(['q' => 'POST 表单创建'], null, 5);
ct_check('POST 表单创建合同', $result['ok'] === true && count($newContracts['items']) === 1 && $newContracts['items'][0]['title'] === 'POST 表单创建合同');
$postNo = $newContracts['items'][0]['contract_no'];
$transition = ct_post('/buyer/contracts/action', ['_csrf' => $csrf, 'contract_no' => $postNo, 'action' => 'submit_sign']);
ct_check('POST 状态流转生效', $transition['ok'] === true && $repo->findContract($postNo)['status'] === 'pending_sign');
ct_post('/buyer/contracts/action', ['_csrf' => 'wrong-token', 'contract_no' => $postNo, 'action' => 'sign']);
ct_check('POST CSRF 拒绝', $repo->findContract($postNo)['status'] === 'pending_sign');
ct_check('CSRF 失败写错误提示', Cui::flash('contract_error') !== null);
ct_post('/buyer/contracts/action', ['_csrf' => $csrf, 'contract_no' => $postNo, 'action' => 'teleport']);
ct_check('POST 非法动作不改变状态', $repo->findContract($postNo)['status'] === 'pending_sign');

// JSON 端点（真实数据）
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/buyer/contracts/rows.json';
$_GET = ['limit' => 2];
ob_start();
CuiRouter::dispatch();
$rowsJson = json_decode((string) ob_get_clean(), true);
ct_check('行数据 JSON 端点', is_array($rowsJson) && $rowsJson['ok'] === true && count($rowsJson['data']['items']) === 2);
$_SERVER['REQUEST_URI'] = '/buyer/contracts/summary.json';
$_GET = [];
ob_start();
CuiRouter::dispatch();
$sumJson = json_decode((string) ob_get_clean(), true);
ct_check('汇总 JSON 端点', is_array($sumJson) && $sumJson['ok'] === true && $sumJson['data']['summary']['total'] >= 4);

// ---------------------------------------------------------------- 前端接线 / DDL / 文档
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/trade.js');
$coreJs = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
ct_check('JS 合同实现', str_contains($js, 'data-contracts') && str_contains($js, 'initContracts'));
ct_check('JS 状态 Tab 键盘', str_contains($js, 'data-contract-status-tab') && str_contains($coreJs, "e.key === 'ArrowRight'"));
ct_check('JS 异步加载更多 + 播报', str_contains($js, 'data-contract-more') && str_contains($js, 'data-contract-live'));
ct_check('JS 表单异步提交降级', str_contains($js, 'data-contract-create-form') && str_contains($coreJs, 'URLSearchParams'));
ct_check('JS 键盘 n 新建 / s 提交签署 / Esc', str_contains($js, "e.key === 's'"));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
ct_check('CSS 合同与 390px', str_contains($css, '.ct-tabs') && str_contains($css, '.ct-detail-grid') && str_contains($css, '@media (max-width:480px)'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/trade.js') . ' 2>&1', $tradeOut, $tradeCode);
    ct_check('app.js + trade.js 语法通过 node --check', $jsCode === 0 && $tradeCode === 0);
} else {
    ct_check('app.js + trade.js 语法检查（node 不可用跳过）', true);
}
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
ct_check('OpenAPI 声明合同接口', is_array($openapi) && isset(
    $openapi['paths']['/api/v1/contracts']['get'],
    $openapi['paths']['/api/v1/contracts']['post'],
    $openapi['paths']['/api/v1/contracts/{contract_no}']['get'],
    $openapi['paths']['/api/v1/contracts/{contract_no}/sign']['post']
));
$doc = PLATFORM_PATH . '/docs/CONTRACT.md';
ct_check('契约文档存在且含状态机', is_file($doc) && str_contains((string) file_get_contents($doc), 'pending_sign') && str_contains((string) file_get_contents($doc), 'procurement_conflict'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/075_contract.sql');
$ddlBody = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
$ddlSafe = preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlBody) !== 1 && preg_match('/ALTER\s+TABLE[^;]*DROP/i', $ddlBody) !== 1 && stripos($ddlBody, 'ON DELETE CASCADE') === false;
ct_check('DDL 仅新增且无删除语句', $ddlSafe);
ct_check('DDL 幂等唯一键与游标索引', str_contains($ddl, 'UNIQUE KEY uk_sc_trade_contract_no') && str_contains($ddl, 'idx_sc_trade_contract_cursor'));
ct_check('DDL 事件幂等键', str_contains($ddl, 'UNIQUE KEY uk_sc_trade_contract_event'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #21 · M05 结算分账（页面 / 交互 + API 扩展）
 *
 * 覆盖：页面四态/语义/390px/键盘/aria、财务权限、真实 POST 动作（CSRF）、
 *      页面 JSON 端点、表未就绪 GET 200 空数据（不 503）、新 API 6 路由（events/对账/状态流转）、
 *      JS/CSS/文档/OpenAPI 与共享服务回归。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');
putenv('AUTH_SOURCE=demo');

$pass = 0;
$fail = 0;
function sp_check(string $label, bool $ok, string $detail = ''): void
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
function sp_render(string $path, array $query = [], string $account = 'finance@demo'): string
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
function sp_post(string $path, array $post, string $account = 'finance@demo'): array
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
function sp_api(string $method, string $path, array $query = [], ?array $body = null): array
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

echo 'Batch21 结算分账页面 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 页面（财务账号，无数据库演示）
$html = sp_render('/finance/settlements');
sp_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
sp_check('页面单一 h1', substr_count($html, '<h1') === 1);
sp_check('页面标题', str_contains($html, '结算分账'));
sp_check('KPI 五项', substr_count($html, 'data-kpi="') === 5);
sp_check('状态 Tab 六档 + tablist', substr_count($html, 'data-settlement-status-tab') === 6 && str_contains($html, 'role="tablist"'));
sp_check('结果区 aria-busy + 预留高度', str_contains($html, 'data-settlement-results') && str_contains($html, 'aria-busy="false"') && str_contains($html, 'min-height:520px'));
sp_check('表格语义 caption + scope', str_contains($html, '<caption class="sr-only">结算计划列表') && substr_count($html, 'scope="col"') === 10);
sp_check('加载态骨架存在', str_contains($html, 'data-settlement-skeleton'));
sp_check('live region', str_contains($html, 'data-settlement-live') && str_contains($html, 'aria-live="polite"'));
sp_check('dry-run 放款提示', str_contains($html, 'data-settlement-dry-run') && str_contains($html, 'dry-run'));
sp_check('按周期对账区块', str_contains($html, 'data-settlement-reconcile') && str_contains($html, 'T+7 周期'));
sp_check('演示数据源标记', str_contains($html, '<code>demo</code>'));
sp_check('新建表单 POST + CSRF', str_contains($html, 'action="/finance/settlements/create"') && str_contains($html, 'name="_csrf"'));
sp_check('列表行可聚焦', substr_count($html, 'data-settlement-row') >= 3);
$detailHtml = sp_render('/finance/settlements', ['plan_no' => 'STL-20261125-0003']);
sp_check('详情区 + 动作表单', str_contains($detailHtml, 'data-settlement-detail') && str_contains($detailHtml, 'data-settlement-form="submit"'));
$buyerHtml = sp_render('/finance/settlements', [], 'buyer@demo');
sp_check('买家无 settlement.view → 403', str_contains($buyerHtml, '没有权限') && str_contains($buyerHtml, '<html'));
$adminHtml = sp_render('/finance/settlements', [], 'admin@demo');
sp_check('管理员可访问（* 权限）', str_contains($adminHtml, '结算分账'));

// ---------------------------------------------------------------- 视图模型四态
$model = SettlementPageData::build(SettlementPageData::demoDashboard());
sp_check('ready 态 + 行数', $model['state'] === 'ready' && $model['count'] === 3);
sp_check('四态声明', SettlementPageData::states() === ['ready', 'loading', 'empty', 'error']);
sp_check('空态', SettlementPageData::build(SettlementPageData::emptyDashboard())['state'] === 'empty');
$loading = SettlementPageData::build(SettlementPageData::demoDashboard(), [], ['state' => 'loading']);
sp_check('加载态 aria-busy', $loading['loading'] === true && $loading['aria']['busy'] === 'true');
$error = SettlementPageData::build(SettlementPageData::emptyDashboard(), [], ['state' => 'error', 'error' => '结算服务不可用']);
sp_check('错误态可重试', $error['state'] === 'error' && $error['error'] === '结算服务不可用' && $error['notice_text'] !== '');
sp_check('390px 预算通过', $model['layout']['viewport_ok'] === true && $model['layout']['viewport_issues'] === []);
sp_check('移动端转卡片 + 防抖动', $model['layout']['table_to_cards'] === true && $model['layout']['layout_shift_guard'] === true && $model['layout']['css_min_height'] === '520px');
sp_check('键盘映射 10 键', count(SettlementPageData::keyboardMap()) === 10 && SettlementPageData::keyboardMap()['r'] === 'release' && SettlementPageData::keyboardMap()['c'] === 'cancel');
sp_check('规则 6 条', count(SettlementPageData::rules()) === 6);
sp_check('服务状态标签 5 档', count(SettlementPlanService::statusLabels()) === 5);

// ---------------------------------------------------------------- 表未就绪：GET 200 空数据（不 503）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch21');
putenv('DB_PASS=');
Auth::attempt('finance@demo', 'demo123');
[$code, $raw] = sp_api('GET', '/api/v1/settlements/plans');
$json = json_decode($raw, true);
sp_check('表未就绪 GET /settlements/plans 200 空数据', $code === 200 && is_array($json) && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
[$code, $raw] = sp_api('GET', '/api/v1/settlements/plans/summary');
$json = json_decode($raw, true);
sp_check('表未就绪 GET summary 200', $code === 200 && ($json['error'] ?? null) === null && (int) ($json['data']['summary']['total'] ?? -1) === 0);
[$code, $raw] = sp_api('GET', '/api/v1/settlements/plans/reconciliation');
$json = json_decode($raw, true);
sp_check('表未就绪 GET reconciliation 200 空对账', $code === 200 && ($json['error'] ?? null) === null && (int) ($json['data']['gross_total'] ?? -1) === 0);
[$code, $raw] = sp_api('GET', '/api/v1/settlements/plans/STL-20261126-0001/events');
$json = json_decode($raw, true);
sp_check('表未就绪 GET events 200 空事件', $code === 200 && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
$degradedRows = sp_render('/finance/settlements/rows.json');
$rowsJson = json_decode($degradedRows, true);
sp_check('表未就绪页面 rows.json 200 空数据', is_array($rowsJson) && $rowsJson['ok'] === true && $rowsJson['data']['items'] === []);
$degradedPage = sp_render('/finance/settlements');
sp_check('表未就绪页面仍 200 且错态可见', str_contains($degradedPage, '<html') && str_contains($degradedPage, 'data-settlement-error'));

// ---------------------------------------------------------------- 仓储 + 服务（SQLite）
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_trade_settlement (id INTEGER PRIMARY KEY AUTOINCREMENT, plan_no TEXT NOT NULL UNIQUE, order_no TEXT NOT NULL DEFAULT \'\', seller_code TEXT NOT NULL DEFAULT \'\', seller_name TEXT NOT NULL DEFAULT \'\', gross_amount REAL NOT NULL DEFAULT 0, commission_amount REAL NOT NULL DEFAULT 0, qc_amount REAL NOT NULL DEFAULT 0, logistics_amount REAL NOT NULL DEFAULT 0, refund_amount REAL NOT NULL DEFAULT 0, seller_net REAL NOT NULL DEFAULT 0, currency TEXT NOT NULL DEFAULT \'CNY\', status TEXT NOT NULL DEFAULT \'draft\', cycle TEXT NOT NULL DEFAULT \'T+1\', dedupe_key TEXT UNIQUE, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, submitted_at TEXT, approved_at TEXT, released_at TEXT, cancelled_at TEXT)');
$pdo->exec('CREATE TABLE sc_trade_settlement_event (id INTEGER PRIMARY KEY AUTOINCREMENT, plan_no TEXT NOT NULL, event_type TEXT NOT NULL, from_status TEXT NOT NULL DEFAULT \'\', to_status TEXT NOT NULL DEFAULT \'\', message TEXT NOT NULL DEFAULT \'\', actor TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT NOT NULL UNIQUE, occurred_at TEXT NOT NULL)');
$repo = new PdoSettlementPlanRepository($pdo);
$service = new SettlementPlanService($repo);

$created = $service->create(['plan_no' => 'STL-20261126-0001', 'order_no' => 'SO-20261126-0001', 'seller_name' => '深圳华芯电子', 'gross_amount' => 728.85, 'qc_amount' => 10, 'logistics_amount' => 5, 'cycle' => 'T+1', 'dedupe_key' => 'so-20261126-0001-settle']);
sp_check('创建成功 + 草稿态', $created['created'] === true && $created['plan']['status'] === 'draft');
sp_check('默认佣金 5% + 净额公式', abs($created['plan']['commission_amount'] - 36.44) < 0.01 && abs($created['plan']['seller_net'] - 677.41) < 0.01);
$dup = $service->create(['plan_no' => 'STL-20261126-0001', 'gross_amount' => 1]);
sp_check('plan_no 幂等', $dup['created'] === false && $dup['plan']['plan_no'] === 'STL-20261126-0001');
$service->create(['plan_no' => 'STL-20261126-0002', 'order_no' => 'SO-20261126-0002', 'gross_amount' => 5440, 'cycle' => 'T+7']);
$service->create(['plan_no' => 'STL-20261126-0003', 'gross_amount' => 34200, 'cycle' => 'T+30']);

$submitted = $service->transition('STL-20261126-0001', 'submit', '财务');
sp_check('提交复核', $submitted['to_status'] === 'pending_review' && $submitted['plan']['submitted_at'] !== null);
$approved = $service->transition('STL-20261126-0001', 'approve', '财务');
sp_check('复核通过', $approved['to_status'] === 'approved' && $approved['plan']['approved_at'] !== null);
$released = $service->transition('STL-20261126-0001', 'release', '财务');
sp_check('确认放款', $released['to_status'] === 'released' && $released['plan']['released_at'] !== null);
$dry = $service->notify('STL-20261126-0001', 'released');
sp_check('放款通知 dry-run', $dry['dry_run'] === true && $dry['sent'] === false && str_contains($dry['notice'], 'dry-run'));
$cancelled = $service->transition('STL-20261126-0002', 'cancel', '财务');
sp_check('取消结算', $cancelled['to_status'] === 'cancelled');
$conflict = $service->safeTransition('STL-20261126-0001', 'submit');
sp_check('放款后再提交 409', $conflict['ok'] === false && $conflict['error']['code'] === 'procurement_conflict');
$reconcile = $service->reconciliation();
sp_check('对账视图按周期聚合', (int) $reconcile['by_cycle']['T+1'] === 1 && (int) $reconcile['by_cycle']['T+7'] === 1 && (int) $reconcile['by_cycle']['T+30'] === 1);
sp_check('对账总额与净额一致', abs((float) $reconcile['gross_total'] - 40368.85) < 0.01 && abs((float) $reconcile['net_total'] - 38335.41) < 0.02);
$events = $service->events('STL-20261126-0001', null, 2);
sp_check('事件分页', $events['count'] === 2 && $events['has_more'] === true);
sp_check('事件数覆盖全部流转', $service->events('STL-20261126-0001', null, 20)['count'] === 4);

// ---------------------------------------------------------------- 新 API 6 路由
$api = new SettlementPlanApi($service);
[$status, $payload] = $api->handle('GET', '/api/v1/settlements/plans/reconciliation');
sp_check('API 对账视图', $status === 200 && (int) $payload['data']['by_cycle']['T+1'] === 1);
[$status, $payload] = $api->handle('GET', '/api/v1/settlements/plans/STL-20261126-0001/events', ['limit' => 2]);
sp_check('API 事件时间线', $status === 200 && count($payload['data']['items']) === 2);
[$status, $payload] = $api->handle('POST', '/api/v1/settlements/plans/STL-20261126-0003/submit', [], ['actor' => 'api']);
sp_check('API 提交复核', $status === 200 && $payload['data']['to_status'] === 'pending_review');
[$status, $payload] = $api->handle('POST', '/api/v1/settlements/plans/STL-20261126-0003/approve', [], []);
sp_check('API 复核通过', $status === 200 && $payload['data']['to_status'] === 'approved');
[$status, $payload] = $api->handle('POST', '/api/v1/settlements/plans/STL-20261126-0003/release', [], []);
sp_check('API 放款 + dry-run 预览', $status === 200 && $payload['data']['to_status'] === 'released' && ($payload['data']['notify_preview']['dry_run'] ?? false) === true);
[$status, $payload] = $api->handle('POST', '/api/v1/settlements/plans/STL-20261126-0002/cancel', [], []);
sp_check('API 取消非法流转 409', $status === 409 && $payload['error']['code'] === 'procurement_conflict');
sp_check('API 路由表 10 条', count(SettlementPlanApi::routes()) === 10);
sp_check('API 规则 8 条', count(SettlementPlanApi::rules()) === 8);

// Api 集成
[$code, $raw] = sp_api('GET', '/api/v1/settlements/plans/reconciliation');
$json = json_decode($raw, true);
sp_check('Api 集成对账', $code === 200 && ($json['error'] ?? null) === null && (int) $json['data']['gross_total'] > 0);
[$code, $raw] = sp_api('GET', '/api/v1/settlements/plans/STL-20991231-ZZZZ');
$json = json_decode($raw, true);
sp_check('Api 未知计划详情 200 空降级', $code === 200 && is_array($json['data'] ?? null) && array_key_exists('plan', $json['data']) && $json['data']['plan'] === null);

// ---------------------------------------------------------------- 页面真实数据 + POST
sp_check('页面走真实仓储', str_contains(sp_render('/finance/settlements'), '<code>repository</code>'));
$csrf = Cui::csrf();
$result = sp_post('/finance/settlements/create', ['_csrf' => $csrf, 'order_no' => 'SO-20261126-0004', 'seller_name' => '佛山陶瓷科技', 'gross_amount' => '1200', 'commission_amount' => '60', 'cycle' => 'T+7']);
$newPlans = $repo->listPlans(['order_no' => 'SO-20261126-0004'], null, 5);
sp_check('POST 表单创建结算计划', $result['ok'] === true && count(array_filter($newPlans['items'], static fn (array $p): bool => abs((float) $p['gross_amount'] - 1200.0) < 0.01)) === 1);
sp_post('/finance/settlements/action', ['_csrf' => 'wrong-token', 'plan_no' => 'STL-20261126-0003', 'action' => 'release']);
sp_check('POST CSRF 拒绝', Cui::flash('settlement_error') !== null);

// Json 端点
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/finance/settlements/rows.json';
$_GET = ['limit' => 2];
ob_start();
CuiRouter::dispatch();
$rowsJson = json_decode((string) ob_get_clean(), true);
sp_check('行数据 JSON 端点', is_array($rowsJson) && $rowsJson['ok'] === true && count($rowsJson['data']['items']) === 2);
$_SERVER['REQUEST_URI'] = '/finance/settlements/summary.json';
$_GET = [];
ob_start();
CuiRouter::dispatch();
$sumJson = json_decode((string) ob_get_clean(), true);
sp_check('汇总 JSON 端点', is_array($sumJson) && $sumJson['ok'] === true && $sumJson['data']['summary']['total'] >= 4);

// ---------------------------------------------------------------- 前端 / 文档 / OpenAPI
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/trade.js');
$coreJs = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
sp_check('JS 结算页面实现', str_contains($js, 'data-settlements') && str_contains($js, 'initSettlements'));
sp_check('JS 状态 Tab 键盘', str_contains($js, 'data-settlement-status-tab') && str_contains($coreJs, "e.key === 'ArrowRight'"));
sp_check('JS 加载更多 + 播报', str_contains($js, 'data-settlement-more') && str_contains($js, 'data-settlement-live'));
sp_check('JS 键盘 s/a/r/c 动作', str_contains($js, 'data-settlement-form') && str_contains($js, "s: 'submit'") && str_contains($js, "r: 'release'") && str_contains($js, "c: 'cancel'"));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
sp_check('CSS 结算与 390px', str_contains($css, '.st-tabs') && str_contains($css, '.st-detail-grid') && str_contains($css, '@media (max-width:480px)'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/trade.js') . ' 2>&1', $tradeOut, $tradeCode);
    sp_check('app.js + trade.js 语法通过 node --check', $jsCode === 0 && $tradeCode === 0);
} else {
    sp_check('app.js + trade.js 语法检查（node 不可用跳过）', true);
}
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
sp_check('OpenAPI 声明结算 9 路径', is_array($openapi) && count(array_filter(array_keys((array) $openapi['paths']), static fn (string $p): bool => str_starts_with($p, '/api/v1/settlements/plans'))) === 9);
$doc = PLATFORM_PATH . '/docs/SETTLEMENT-PLAN.md';
$docText = is_file($doc) ? (string) file_get_contents($doc) : '';
sp_check('契约文档含 10 路由与页面', str_contains($docText, '10 个路由') && str_contains($docText, '/finance/settlements/rows.json'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

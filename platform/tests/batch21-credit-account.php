<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #21 · M05 信用与账期（仓储 / 服务 / API）
 *
 * 覆盖：仓储（account_no/dedupe_key 幂等、keyset 游标、额度校验、非法参数、汇总、账龄、事件幂等）、
 *      领域服务（状态机、调额、还款、结构化错误、无 SQL 泄漏）、API 契约（4 路由）、Api 集成、
 *      表未就绪时 GET 200 空数据（不 503）、鉴权与限流生效、DDL / OpenAPI / 文档。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');
putenv('AUTH_SOURCE=demo');

$pass = 0;
$fail = 0;
function ca_check(string $label, bool $ok, string $detail = ''): void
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
function ca_throws(callable $fn): bool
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
/** @param array<string,mixed>|null $body @return array{0:int,1:string} */
function ca_api(string $method, string $path, array $query = [], ?array $body = null): array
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
function ca_no_sql_leak(string $text): bool
{
    foreach (['SQLSTATE', 'SELECT ', 'INSERT INTO', 'UPDATE ', 'PDOException', 'sc_trade_credit_account'] as $needle) {
        if (stripos($text, $needle) !== false) {
            return false;
        }
    }
    return true;
}

echo 'Batch21 信用与账期 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 表未就绪：GET 200 空数据（不 503）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch21');
putenv('DB_PASS=');
Auth::attempt('buyer@demo', 'demo123');
[$code, $raw] = ca_api('GET', '/api/v1/credit/accounts');
$json = json_decode($raw, true);
ca_check('表未就绪 GET /credit/accounts 200 空数据', $code === 200 && is_array($json) && ($json['error'] ?? null) === null && ($json['data']['items'] ?? null) === []);
[$code, $raw] = ca_api('GET', '/api/v1/credit/accounts/summary');
$json = json_decode($raw, true);
ca_check('表未就绪 GET summary 200', $code === 200 && ($json['error'] ?? null) === null && (int) ($json['data']['summary']['total'] ?? -1) === 0);
[$code, $raw] = ca_api('GET', '/api/v1/credit/accounts/CR-20261126-0001');
$json = json_decode($raw, true);
ca_check('表未就绪 GET 详情 200 空详情', $code === 200 && is_array($json['data'] ?? null) && array_key_exists('account', $json['data']) && $json['data']['account'] === null);

// ---------------------------------------------------------------- 仓储 + 服务（SQLite）
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_trade_credit_account (id INTEGER PRIMARY KEY AUTOINCREMENT, account_no TEXT NOT NULL UNIQUE, buyer_id INTEGER NOT NULL DEFAULT 0, buyer_name TEXT NOT NULL DEFAULT \'\', org_name TEXT NOT NULL DEFAULT \'\', credit_limit REAL NOT NULL DEFAULT 0, used_amount REAL NOT NULL DEFAULT 0, due_days INTEGER NOT NULL DEFAULT 30, status TEXT NOT NULL DEFAULT \'active\', risk_level TEXT NOT NULL DEFAULT \'low\', score INTEGER NOT NULL DEFAULT 600, currency TEXT NOT NULL DEFAULT \'CNY\', dedupe_key TEXT UNIQUE, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, opened_at TEXT, frozen_at TEXT, overdue_at TEXT, closed_at TEXT, last_repay_at TEXT)');
$pdo->exec('CREATE TABLE sc_trade_credit_event (id INTEGER PRIMARY KEY AUTOINCREMENT, account_no TEXT NOT NULL, event_type TEXT NOT NULL, amount REAL NOT NULL DEFAULT 0, from_status TEXT NOT NULL DEFAULT \'\', to_status TEXT NOT NULL DEFAULT \'\', message TEXT NOT NULL DEFAULT \'\', actor TEXT NOT NULL DEFAULT \'\', dedupe_key TEXT NOT NULL UNIQUE, occurred_at TEXT NOT NULL)');
$repo = new PdoCreditAccountRepository($pdo);
$service = new CreditAccountService($repo);

$opened = $service->open([
    'account_no' => 'CR-20261126-0001',
    'buyer_id' => 7,
    'buyer_name' => '李采购',
    'org_name' => '深圳华芯电子有限公司',
    'credit_limit' => 200000,
    'used_amount' => 68000,
    'due_days' => 45,
    'risk_level' => 'low',
    'score' => 782,
    'dedupe_key' => 'buyer7-credit-open',
]);
ca_check('开户成功 + 正常态', $opened['created'] === true && $opened['account']['status'] === 'active');
ca_check('可用额度 = 授信 − 已用', abs($opened['account']['available_amount'] - 132000.0) < 0.01 && $opened['account']['available_display'] === '¥132,000.00');
ca_check('开户写 opened 事件', $opened['event']['created'] === true);
ca_check('可用动作 repay/freeze/mark_overdue/close', array_keys($opened['available_actions']) === ['freeze', 'mark_overdue', 'close', 'repay']);
$dup = $service->open(['account_no' => 'CR-20261126-0001', 'credit_limit' => 1]);
ca_check('account_no 幂等', $dup['created'] === false && $dup['account']['account_no'] === 'CR-20261126-0001');
$dup2 = $service->open(['credit_limit' => 2, 'dedupe_key' => 'buyer7-credit-open']);
ca_check('dedupe_key 幂等', $dup2['created'] === false && $dup2['account']['account_no'] === 'CR-20261126-0001');
$accA = $service->open(['account_no' => 'CR-20261126-0002', 'credit_limit' => 120000, 'used_amount' => 118000, 'due_days' => 60, 'risk_level' => 'high', 'score' => 512, 'buyer_name' => '东莞恒达元件']);
$accB = $service->open(['account_no' => 'CR-20261126-0003', 'credit_limit' => 500000, 'used_amount' => 90000, 'due_days' => 90, 'risk_level' => 'medium', 'score' => 641, 'buyer_name' => '苏州精密制造']);
ca_check('第二/三账户开户', $accA['created'] === true && $accB['created'] === true);

// 仓储命中 / 未命中 / 非法参数
ca_check('仓储命中账户', $repo->findAccount('CR-20261126-0001') !== null && $repo->findAccount('CR-20261126-0001')['score'] === 782);
ca_check('仓储未命中返回 null', $repo->findAccount('CR-20991231-ZZZZ') === null);
ca_check('仓储非法编号拒绝', ca_throws(static fn () => $repo->findAccount('bad')));
ca_check('仓储非法 dedupe 拒绝', ca_throws(static fn () => $repo->findByDedupeKey('!!')));
ca_check('仓储零额度拒绝', ca_throws(static fn () => $repo->openAccount(['account_no' => 'CR-20261126-0009', 'credit_limit' => 0])));
ca_check('仓储已用超过额度拒绝', ca_throws(static fn () => $repo->openAccount(['account_no' => 'CR-20261126-0009', 'credit_limit' => 10, 'used_amount' => 11])));
ca_check('仓储非法账期拒绝', ca_throws(static fn () => $repo->openAccount(['account_no' => 'CR-20261126-0009', 'credit_limit' => 10, 'due_days' => 999])));
ca_check('仓储非法风险等级拒绝', ca_throws(static fn () => $repo->openAccount(['account_no' => 'CR-20261126-0009', 'credit_limit' => 10, 'risk_level' => 'extreme'])));
ca_check('仓储非法信用分拒绝', ca_throws(static fn () => $repo->openAccount(['account_no' => 'CR-20261126-0009', 'credit_limit' => 10, 'score' => 1200])));
ca_check('仓储非法币种拒绝', ca_throws(static fn () => $repo->openAccount(['account_no' => 'CR-20261126-0009', 'credit_limit' => 10, 'currency' => 'RMBX'])));

// 游标分页 / 过滤 / 汇总 / 账龄
$page1 = $repo->listAccounts([], null, 2);
ca_check('列表游标分页首页', count($page1['items']) === 2 && $page1['next_cursor'] !== null);
$page2 = $repo->listAccounts([], $page1['next_cursor'], 2);
ca_check('第二页不重叠', count($page2['items']) === 1 && array_intersect(array_column($page1['items'], 'id'), array_column($page2['items'], 'id')) === []);
ca_check('非法游标拒绝', ca_throws(static fn () => $repo->listAccounts([], 'bad', 5)));
ca_check('按风险等级过滤', count($repo->listAccounts(['risk_level' => 'high'], null, 10)['items']) === 1);
ca_check('按买家过滤', count($repo->listAccounts(['buyer_id' => 7], null, 10)['items']) === 1);
ca_check('信用账户关键词通配符不放大', count($repo->listAccounts(['q' => '%'], null, 10)['items']) === 0);
ca_check('非法状态过滤拒绝', ca_throws(static fn () => $repo->listAccounts(['status' => 'weird'])));
$summary = $repo->summary();
ca_check('汇总总数与额度口径', $summary['total'] === 3 && abs($summary['limit_total'] - 820000.0) < 0.01 && abs($summary['available_total'] - 544000.0) < 0.01);
$aging = $repo->aging();
ca_check('账龄分桶 4 档', count($aging['buckets']) === 4 && $aging['buckets']['31-60']['accounts'] === 2 && $aging['buckets']['61-90']['accounts'] === 1);
ca_check('仓储健康检查与保留策略', $repo->healthCheck() === true && $repo->retentionPolicy()['auto_delete'] === false);

// 状态机 / 调额 / 还款
$limit = $service->adjustLimit('CR-20261126-0001', ['credit_limit' => 250000], '风控');
ca_check('调额成功 + adjusted 事件', abs($limit['account']['credit_limit'] - 250000.0) < 0.01 && $limit['event']['created'] === true);
$overAdjust = $service->safeAdjustLimit('CR-20261126-0002', ['credit_limit' => 100000]);
ca_check('调额低于已用 422', $overAdjust['ok'] === false && $overAdjust['error']['code'] === 'invalid_request' && ca_no_sql_leak($overAdjust['error']['message']));
$repay = $service->repay('CR-20261126-0001', 8000, '财务');
ca_check('还款减少已用额度', abs($repay['account']['used_amount'] - 60000.0) < 0.01 && $repay['event']['created'] === true && $repay['event']['row']['event_type'] === 'repaid');
$overRepay = $service->safeTransition('CR-20261126-0001', 'repay', '财务', ['amount' => 999999]);
ca_check('超额还款 422', $overRepay['ok'] === false && $overRepay['error']['code'] === 'invalid_request');
$freeze = $service->transition('CR-20261126-0001', 'freeze', '风控');
ca_check('冻结账户 + frozen_at', $freeze['to_status'] === 'frozen' && $freeze['account']['frozen_at'] !== null);
$frozenRepay = $service->safeTransition('CR-20261126-0001', 'repay', '财务', ['amount' => 100]);
ca_check('冻结账户还款 409', $frozenRepay['ok'] === false && $frozenRepay['error']['code'] === 'procurement_conflict');
$unfreeze = $service->transition('CR-20261126-0001', 'unfreeze', '风控');
ca_check('解冻恢复 active', $unfreeze['to_status'] === 'active');
$overdue = $service->transition('CR-20261126-0002', 'mark_overdue', '风控');
ca_check('标记逾期', $overdue['to_status'] === 'overdue' && $overdue['account']['overdue_at'] !== null);
$repayAll = $service->repay('CR-20261126-0002', 118000, '财务');
ca_check('逾期还清自动恢复 active', $repayAll['to_status'] === 'active' && abs($repayAll['account']['used_amount']) < 0.01);
$conflict = $service->safeTransition('CR-20261126-0003', 'unfreeze');
ca_check('正常账户解冻 409', $conflict['ok'] === false && $conflict['error']['code'] === 'procurement_conflict');
$notFound = $service->safeTransition('CR-20991231-ZZZZ', 'freeze');
ca_check('未知账户 404', $notFound['ok'] === false && $notFound['error']['code'] === 'procurement_not_found' && ca_no_sql_leak($notFound['error']['message']));
$badAction = $service->safeTransition('CR-20261126-0003', 'teleport');
ca_check('未知动作 422', $badAction['ok'] === false && $badAction['error']['code'] === 'invalid_request');
$invalidOpen = $service->safeOpen(['account_no' => 'cr-bad', 'credit_limit' => -1]);
ca_check('非法开户 422 结构化错误', $invalidOpen['ok'] === false && $invalidOpen['error']['code'] === 'invalid_request' && ca_no_sql_leak($invalidOpen['error']['message']));
$close = $service->transition('CR-20261126-0003', 'close');
ca_check('关闭账户 + 终态', $close['to_status'] === 'closed' && $close['available_actions'] === []);

// 事件
$events = $service->events('CR-20261126-0001', null, 2);
ca_check('事件分页', $events['count'] === 2 && $events['has_more'] === true);
ca_check('事件数覆盖全部流转', $service->events('CR-20261126-0001', null, 20)['count'] === 5);
ca_check('事件非法游标拒绝', $service->safeEvents('CR-20261126-0001', 'bad')['error']['code'] === 'invalid_request');
$again = $repo->appendEvent(['account_no' => 'CR-20261126-0001', 'event_type' => 'opened', 'dedupe_key' => 'CR-20261126-0001:dup:x']);
$again2 = $repo->appendEvent(['account_no' => 'CR-20261126-0001', 'event_type' => 'opened', 'dedupe_key' => 'CR-20261126-0001:dup:x']);
ca_check('事件 dedupe_key 幂等', $again['created'] === true && $again2['created'] === false && $again['id'] === $again2['id']);

// 仓储故障 → 结构化 503
$brokenPdo = new PDO('sqlite::memory:');
$broken = (new CreditAccountService(new PdoCreditAccountRepository($brokenPdo)))->safeList([], null, 10);
ca_check('仓储故障转 503 且无 SQL 泄漏', $broken['ok'] === false && $broken['error']['code'] === 'procurement_unavailable' && ca_no_sql_leak($broken['error']['message']));
ca_check('无仓储演示列表可用', (new CreditAccountService())->safeList()['ok'] === true);
ca_check('无仓储演示账龄可用', (new CreditAccountService())->safeAging()['ok'] === true);
ca_check('错误码表 4 项', count(CreditAccountService::errorCodes()) === 4);
ca_check('状态标签 4 档', count(CreditAccountService::statusLabels()) === 4);
ca_check('状态机迁移 4 条', count(CreditAccountService::transitions()) === 4);

// ---------------------------------------------------------------- API 契约（4 路由）
$caApi = new CreditAccountApi($service);
[$status, $payload] = $caApi->handle('GET', '/api/v1/credit/accounts', ['limit' => 2]);
ca_check('API 列表', $status === 200 && count($payload['data']['items']) === 2);
[$status, $payload] = $caApi->handle('POST', '/api/v1/credit/accounts', [], ['account_no' => 'CR-20261126-0100', 'credit_limit' => 30000, 'dedupe_key' => 'api-cr-0100']);
ca_check('API 开户 201', $status === 201 && $payload['data']['created'] === true);
[$status, $payload] = $caApi->handle('POST', '/api/v1/credit/accounts', [], ['account_no' => 'CR-20261126-0100', 'credit_limit' => 1]);
ca_check('API 幂等重复 200', $status === 200 && $payload['data']['created'] === false);
[$status, $payload] = $caApi->handle('GET', '/api/v1/credit/accounts/CR-20261126-0100');
ca_check('API 详情', $status === 200 && $payload['data']['account']['account_no'] === 'CR-20261126-0100' && $payload['data']['event_count'] >= 1);
[$status, $payload] = $caApi->handle('GET', '/api/v1/credit/accounts/summary');
ca_check('API 汇总', $status === 200 && $payload['data']['summary']['total'] === 4);
[$status, $payload] = $caApi->handle('GET', '/api/v1/credit/accounts/CR-20991231-ZZZZ');
ca_check('API 未知账户 404', $status === 404 && $payload['error']['code'] === 'procurement_not_found');
[$status, $payload] = $caApi->handle('DELETE', '/api/v1/credit/accounts');
ca_check('API 方法不允许 405', $status === 405);
ca_check('API 路由表 10 条（Batch22 扩展）', count(CreditAccountApi::routes()) === 10);
ca_check('API 规则 8 条（Batch22 扩展）', count(CreditAccountApi::rules()) === 8);

// Api 集成
[$code, $raw] = ca_api('GET', '/api/v1/credit/accounts', ['limit' => 2]);
$json = json_decode($raw, true);
ca_check('Api 集成列表', $code === 200 && ($json['error'] ?? null) === null && count($json['data']['items']) === 2);
[$code, $raw] = ca_api('GET', '/api/v1/credit/accounts/summary');
$json = json_decode($raw, true);
ca_check('Api 集成汇总', $code === 200 && $json['data']['summary']['total'] === 4);

// 鉴权 + 限流（Api 层统一处理）
putenv('API_REQUIRE_TOKEN=1');
[$code, $raw] = ca_api('GET', '/api/v1/credit/accounts');
$json = json_decode($raw, true);
ca_check('API_REQUIRE_TOKEN=1 无 token 401', $code === 401 && ($json['error']['code'] ?? '') === 'AUTH_ERROR');
putenv('API_REQUIRE_TOKEN=0');
$pdo->exec('CREATE TABLE api_rate_limit (token_id INTEGER NOT NULL, window_start INTEGER NOT NULL, count INTEGER NOT NULL, PRIMARY KEY (token_id, window_start))');
$limiter = new ApiRateLimiter($pdo);
ca_check('限流窗口生效（limit=1 第二次拒绝）', $limiter->hit(9, 1) === true && $limiter->hit(9, 1) === false);

// ---------------------------------------------------------------- 文档 / DDL / OpenAPI
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
$paths = array_keys((array) ($openapi['paths'] ?? []));
ca_check('OpenAPI 声明信用 9 路径（Batch22 扩展）', count(array_filter($paths, static fn (string $p): bool => str_starts_with($p, '/api/v1/credit/'))) === 9);
$doc = PLATFORM_PATH . '/docs/CREDIT-ACCOUNT.md';
$docText = is_file($doc) ? (string) file_get_contents($doc) : '';
ca_check('契约文档含额度公式与错误码', str_contains($docText, 'available = credit_limit − used_amount') && str_contains($docText, 'procurement_conflict'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/080_credit_account.sql');
$ddlBody = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
$ddlSafe = preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlBody) !== 1 && preg_match('/ALTER\s+TABLE[^;]*DROP/i', $ddlBody) !== 1 && stripos($ddlBody, 'ON DELETE CASCADE') === false;
ca_check('DDL 仅新增且无删除语句', $ddlSafe);
ca_check('DDL 幂等唯一键与游标索引', str_contains($ddl, 'UNIQUE KEY uk_sc_trade_credit_account_no') && str_contains($ddl, 'idx_sc_trade_credit_account_cursor'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

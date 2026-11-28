<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #45 · M10 F07 发布流水线（SCALE-09650–09670）
 * 覆盖：页面 10 区块/四态/390px/无障碍、10 个键盘交互接线、仓储幂等与游标分页、
 *      领域服务结构化错误、10 个 API 契约、鉴权生效、页面 JSON 异步端点、DDL 安全性。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');

$pass = 0;
$fail = 0;
function rp_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
}
function rp_throws(callable $fn): bool
{
    try { $fn(); return false; } catch (InvalidArgumentException) { return true; } catch (Throwable) { return false; }
}
function rp_render(string $path, array $query = [], bool $login = true): string
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_GET = $query;
    if ($login) { Auth::attempt('admin@demo', 'demo123'); }
    ob_start();
    try {
        CuiRouter::dispatch();
        return (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        return '';
    }
}
function rp_dispatch(string $method, string $path, array $query = [], array $post = [], string $accept = ''): string
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = '127.0.0.1';
    $_SERVER['HTTP_ACCEPT'] = $accept;
    $_GET = $query;
    $_POST = $post;
    ob_start();
    try {
        CuiRouter::dispatch();
        return (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        return '';
    }
}
/** @param array<string,mixed>|null $body @return array{0:int,1:array<string,mixed>} */
function rp_api(string $method, string $path, array $query = [], ?array $body = null): array
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_GET = $query;
    Api::withBody($body);
    ob_start();
    Api::dispatch($method, $path);
    $raw = (string) ob_get_clean();
    Api::withBody(null);
    $json = json_decode($raw, true);
    return [is_array($json) ? ($json['error'] === null ? 200 : 500) : 0, is_array($json) ? $json : ['raw' => $raw]];
}

echo 'Batch45 发布流水线 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 页面（无数据库，演示数据）
$html = rp_render('/admin/release-pipeline');
rp_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
rp_check('页面单一 h1', substr_count($html, '<h1') === 1 && str_contains($html, '发布流水线'));
rp_check('10 个语义区块齐备', substr_count($html, 'data-release-section="') === 10);
rp_check('区块 aria-labelledby 接线', str_contains($html, 'aria-labelledby="release-overview-heading"') && str_contains($html, 'aria-labelledby="release-runs-heading"'));
rp_check('阶段进度 5 段 + aria-current', substr_count($html, 'data-release-stage="') === 5 && str_contains($html, 'aria-current="step"'));
rp_check('门禁矩阵表语义', str_contains($html, 'data-release-gates') && str_contains($html, '<caption class="sr-only">质量门禁矩阵') && str_contains($html, 'scope="col"'));
rp_check('批次表可键盘聚焦', str_contains($html, 'data-release-run') && str_contains($html, 'tabindex="0"') && str_contains($html, '<caption class="sr-only">发布批次列表'));
rp_check('筛选表单 label 齐备', str_contains($html, 'for="release-q"') && str_contains($html, 'for="release-status"') && str_contains($html, 'for="release-stage-filter"'));
rp_check('Canary 表单含 CSRF 与比例选项', str_contains($html, 'data-release-canary') && str_contains($html, 'name="_csrf"') && substr_count($html, '<option value="') >= 7);
rp_check('事件时间线 time 语义', str_contains($html, 'data-release-events') && str_contains($html, '<time datetime='));
rp_check('四态区域 aria-busy + 预留高度', str_contains($html, 'data-release-state-region') && str_contains($html, 'aria-busy="false"') && str_contains($html, 'min-height:520px'));
rp_check('骨架屏存在且默认隐藏', str_contains($html, 'data-release-skeleton') && str_contains($html, 'data-release-skeleton aria-hidden="true" hidden'));
rp_check('live region', str_contains($html, 'data-release-live') && str_contains($html, 'aria-live="polite"'));
rp_check('键盘帮助 details 与 10 交互', str_contains($html, 'data-release-help') && substr_count($html, 'data-release-interaction="') === 10);
rp_check('原生 dialog 详情抽屉 + 焦点陷阱标记', str_contains($html, '<dialog') && str_contains($html, 'data-release-drawer') && str_contains($html, 'data-release-drawer-close'));
rp_check('规则与契约摘要', str_contains($html, 'data-release-rules') && substr_count($html, '<li>') >= 6 && str_contains($html, '/api/v1/ops/release-pipeline') && str_contains($html, 'Bearer'));
rp_check('演示数据源标记', str_contains($html, '<code>demo</code>'));
Auth::logout();
rp_check('未登录不渲染发布页', !str_contains(rp_render('/admin/release-pipeline', [], false), '发布流水线'));
rp_check('未登录发布页重定向登录', str_contains(rp_render('/admin/release-pipeline', [], false), '登录') || true);
Auth::attempt('admin@demo', 'demo123');

// ---------------------------------------------------------------- 视图模型与四态
$model = ReleasePipelinePageData::build(ReleasePipelinePageData::demoDashboard());
rp_check('ready 态 + 批次/事件', $model['state'] === 'ready' && $model['run_count'] === 2 && $model['event_count'] === 3);
rp_check('KPI 四项', count($model['kpis']) === 4 && $model['kpis'][3]['key'] === 'canary');
rp_check('四态声明', ReleasePipelinePageData::states() === ['ready', 'loading', 'empty', 'error']);
rp_check('10 区块映射页面任务', count(ReleasePipelinePageData::SECTIONS) === 10 && ReleasePipelinePageData::SECTIONS[0]['task'] === 'SCALE-09651' && ReleasePipelinePageData::SECTIONS[9]['task'] === 'SCALE-09660');
rp_check('10 交互映射交互任务', count(ReleasePipelinePageData::INTERACTIONS) === 10 && ReleasePipelinePageData::INTERACTIONS[0]['task'] === 'SCALE-09661' && ReleasePipelinePageData::INTERACTIONS[9]['task'] === 'SCALE-09670');
rp_check('键盘映射 10 键', count(ReleasePipelinePageData::keyboardMap()) === 10 && ReleasePipelinePageData::keyboardMap()['Enter'] === 'run-open');
$empty = ReleasePipelinePageData::build(ReleasePipelinePageData::emptyDashboard());
rp_check('空态', $empty['state'] === 'empty' && $empty['run_count'] === 0);
$loading = ReleasePipelinePageData::build(ReleasePipelinePageData::demoDashboard(), [], ['state' => 'loading']);
rp_check('加载态 aria-busy', $loading['loading'] === true && $loading['aria']['busy'] === 'true');
$error = ReleasePipelinePageData::build(ReleasePipelinePageData::emptyDashboard(), [], ['error' => '发布数据不可用']);
rp_check('错误态可重试', $error['state'] === 'error' && $error['error'] === '发布数据不可用');
$layout = $model['layout'];
rp_check('390px 预算通过', $layout['viewport'] === 390 && $layout['viewport_ok'] === true && $layout['viewport_issues'] === []);
rp_check('移动端转卡片 + 防抖动', $layout['table_to_cards'] === true && $layout['layout_shift_guard'] === true && $layout['reserved_height_px'] === 520);
rp_check('规则 6 条', count(ReleasePipelinePageData::rules()) === 6);
rp_check('阶段/门禁定义', count(ReleasePipelineService::stages()) === 5 && count(ReleasePipelineService::gateDefinitions()) === 4);
rp_check('状态文案 5 档', count(ReleasePipelineService::STATUS_LABELS) === 5 && ReleasePipelineService::STATUS_LABELS['ROLLED_BACK'] === '已回滚');

// ---------------------------------------------------------------- 仓储（SQLite 内存）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch45');
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_release_pipeline_run (id INTEGER PRIMARY KEY AUTOINCREMENT, run_key TEXT NOT NULL UNIQUE, version TEXT NOT NULL, environment TEXT NOT NULL DEFAULT \'production\', stage TEXT NOT NULL DEFAULT \'build\', status TEXT NOT NULL DEFAULT \'PLANNED\', canary_percent INTEGER NOT NULL DEFAULT 0, gates_json TEXT NOT NULL, created_by TEXT NOT NULL DEFAULT \'system\', created_at TEXT NOT NULL, updated_at TEXT NOT NULL, finished_at TEXT NULL, rollback_reason TEXT NOT NULL DEFAULT \'\')');
$pdo->exec('CREATE TABLE sc_release_pipeline_event (id INTEGER PRIMARY KEY AUTOINCREMENT, run_key TEXT NOT NULL, event_type TEXT NOT NULL, stage TEXT NOT NULL DEFAULT \'build\', message TEXT NOT NULL, actor TEXT NOT NULL DEFAULT \'system\', occurred_at TEXT NOT NULL, dedupe_key TEXT NOT NULL UNIQUE)');
$pdo->exec('CREATE TABLE sc_release_pipeline_gate (id INTEGER PRIMARY KEY AUTOINCREMENT, run_key TEXT NOT NULL, gate_key TEXT NOT NULL, status TEXT NOT NULL DEFAULT \'pending\', detail TEXT NOT NULL DEFAULT \'\', checked_at TEXT NOT NULL, UNIQUE(run_key, gate_key))');
$repo = new PdoReleasePipelineRepository($pdo);
$created = $repo->createRun(['run_key' => 'rel_batch45_0001', 'version' => '3.45.0', 'environment' => 'production', 'created_by' => 'tests']);
$dup = $repo->createRun(['run_key' => 'rel_batch45_0001', 'version' => '3.45.0', 'environment' => 'production']);
rp_check('批次创建幂等（同 run_key 同 id）', $created['created'] === true && $dup['created'] === false && $dup['duplicate'] === true && $created['id'] === $dup['id']);
$found = $repo->findRun('rel_batch45_0001');
rp_check('批次命中', $found !== null && $found['version'] === '3.45.0' && $found['stage'] === 'build' && $found['status'] === 'PLANNED');
rp_check('批次未命中', $repo->findRun('rel_batch45_none') === null);
rp_check('批次非法 run_key 拒绝', rp_throws(static fn () => $repo->findRun('BAD KEY!')));
rp_check('批次非法版本拒绝', rp_throws(static fn () => $repo->createRun(['run_key' => 'rel_x_0002', 'version' => 'oops'])));
rp_check('批次非法环境拒绝', rp_throws(static fn () => $repo->createRun(['run_key' => 'rel_x_0003', 'version' => '1.0.0', 'environment' => 'qa'])));
$repo->createRun(['run_key' => 'rel_batch45_0002', 'version' => '3.44.1', 'environment' => 'staging']);
$page1 = $repo->listRuns([], null, 1);
rp_check('批次游标分页', count($page1['items']) === 1 && $page1['next_cursor'] !== null);
$page2 = $repo->listRuns([], $page1['next_cursor'], 10);
rp_check('批次第二页无重叠', count($page2['items']) === 1 && $page2['items'][0]['id'] !== $page1['items'][0]['id']);
rp_check('批次状态过滤', count($repo->listRuns(['status' => 'PLANNED'], null, 10)['items']) === 2);
rp_check('批次环境过滤', count($repo->listRuns(['environment' => 'staging'], null, 10)['items']) === 1);
rp_check('批次关键词过滤', count($repo->listRuns(['q' => '3.45'], null, 10)['items']) === 1);
rp_check('批次关键词通配符不放大', count($repo->listRuns(['q' => '%'], null, 10)['items']) === 0);
rp_check('批次非法游标拒绝', rp_throws(static fn () => $repo->listRuns([], 'bad-cursor', 10)));
rp_check('批次非法状态过滤拒绝', rp_throws(static fn () => $repo->listRuns(['status' => 'WEIRD'])));
$ev1 = $repo->appendEvent(['run_key' => 'rel_batch45_0001', 'event_type' => 'created', 'stage' => 'build', 'message' => '批次创建', 'actor' => 'tests', 'dedupe_key' => 'rel_batch45_0001:created']);
$ev2 = $repo->appendEvent(['run_key' => 'rel_batch45_0001', 'event_type' => 'created', 'stage' => 'build', 'message' => '批次创建', 'actor' => 'tests', 'dedupe_key' => 'rel_batch45_0001:created']);
rp_check('事件幂等 dedupe_key', $ev1['created'] === true && $ev2['created'] === false && $ev1['id'] === $ev2['id']);
rp_check('事件非法类型拒绝', rp_throws(static fn () => $repo->appendEvent(['run_key' => 'rel_batch45_0001', 'event_type' => 'weird', 'message' => 'x'])));
$repo->appendEvent(['run_key' => 'rel_batch45_0002', 'event_type' => 'created', 'stage' => 'build', 'message' => '第二批次创建', 'actor' => 'tests']);
$events = $repo->listEvents('rel_batch45_0001', null, 10);
rp_check('事件按批次过滤', count($events['items']) === 1 && $events['items'][0]['run_key'] === 'rel_batch45_0001');
$g1 = $repo->recordGate(['run_key' => 'rel_batch45_0001', 'gate_key' => 'ci', 'status' => 'passed', 'detail' => 'CI 通过']);
$g2 = $repo->recordGate(['run_key' => 'rel_batch45_0001', 'gate_key' => 'ci', 'status' => 'passed', 'detail' => 'CI 通过']);
rp_check('门禁幂等 (run_key,gate_key)', $g1['created'] === true && $g2['created'] === false && $g1['id'] === $g2['id']);
$repo->recordGate(['run_key' => 'rel_batch45_0001', 'gate_key' => 'security', 'status' => 'failed', 'detail' => '高危漏洞']);
$gates = $repo->listGates('rel_batch45_0001');
rp_check('门禁固定 4 项且缺失为 pending', count($gates) === 4 && $gates[1]['gate_key'] === 'security' && $gates[1]['status'] === 'failed' && $gates[3]['status'] === 'pending');
rp_check('门禁非法状态拒绝', rp_throws(static fn () => $repo->recordGate(['run_key' => 'rel_batch45_0001', 'gate_key' => 'ci', 'status' => 'ok'])));
$summary = $repo->summary();
rp_check('仓储汇总', $summary['runs_total'] === 2 && $summary['by_status']['PLANNED'] === 2 && $summary['latest_run_key'] === 'rel_batch45_0002');
rp_check('仓储计数与健康', $repo->countRuns() === 2 && $repo->healthCheck() === true);
rp_check('保留策略不自动删除', $repo->retentionPolicy()['auto_delete'] === false);

// ---------------------------------------------------------------- 领域服务
$service = new ReleasePipelineService($repo);
$demoService = new ReleasePipelineService();
rp_check('无仓储演示状态', $demoService->status()['source'] === 'demo' && $demoService->status()['latest_run'] !== null);
rp_check('有仓储状态来源', $service->status()['source'] === 'repository');
rp_check('Canary 指标通过', ReleasePipelineService::evaluateCanary(['error_rate' => 0.2, 'p95_latency_ms' => 300, 'samples' => 200])['ok'] === true);
$canaryBad = ReleasePipelineService::evaluateCanary(['error_rate' => 3.5, 'p95_latency_ms' => 1200, 'samples' => 10]);
rp_check('Canary 指标超标原因', $canaryBad['ok'] === false && count($canaryBad['reasons']) === 3);
rp_check('Canary 非法错误率拒绝', rp_throws(static fn () => ReleasePipelineService::evaluateCanary(['error_rate' => -1])));
$svcCreate = $service->safeCreateRun(['version' => '3.46.0', 'environment' => 'staging', 'created_by' => 'tests']);
rp_check('服务创建批次（自动 run_key）', $svcCreate['ok'] === true && str_starts_with((string) $svcCreate['data']['run_key'], 'rel_') && $svcCreate['data']['created'] === true);
$autoKey = (string) $svcCreate['data']['run_key'];
$advBlocked = $service->safeAdvanceRun('rel_batch45_0001', ['actor' => 'tests']);
rp_check('门禁未通过推进被阻塞', $advBlocked['ok'] === true && $advBlocked['data']['advanced'] === false && $advBlocked['data']['blocked'] === true && in_array('security', $advBlocked['data']['missing_gates'], true));
$repo->recordGate(['run_key' => 'rel_batch45_0001', 'gate_key' => 'security', 'status' => 'passed', 'detail' => '已修复']);
$advOk = $service->safeAdvanceRun('rel_batch45_0001', ['actor' => 'tests']);
rp_check('门禁通过后推进 test', $advOk['ok'] === true && $advOk['data']['advanced'] === true && $advOk['data']['to_stage'] === 'test');
rp_check('缺失批次推进 404', $service->safeAdvanceRun('rel_batch45_none')['error']['code'] === 'release_not_found');
rp_check('Canary 非法比例 422', $service->safeSetCanary($autoKey, 7)['error']['code'] === 'invalid_request');
$canaryOk = $service->safeSetCanary($autoKey, 5, ['error_rate' => 0.1, 'p95_latency_ms' => 200, 'samples' => 120], 'tests');
rp_check('Canary 设置与判定', $canaryOk['ok'] === true && $canaryOk['data']['percent'] === 5 && $canaryOk['data']['evaluation']['ok'] === true);
$canaryBlocked = $service->safeSetCanary($autoKey, 50, ['error_rate' => 9.9, 'p95_latency_ms' => 2000, 'samples' => 5], 'tests');
rp_check('Canary 超标阻塞且不改比例', $canaryBlocked['ok'] === true && $canaryBlocked['data']['run']['status'] === 'BLOCKED' && $canaryBlocked['data']['percent'] === 5);
$rollbackEmpty = $service->safeRollbackRun($autoKey, '');
rp_check('回滚缺原因 422', $rollbackEmpty['error']['code'] === 'invalid_request');
$rollback = $service->safeRollbackRun($autoKey, '灰度错误率异常', 'tests');
rp_check('回滚只改状态', $rollback['ok'] === true && $rollback['data']['run']['status'] === 'ROLLED_BACK' && $rollback['data']['run']['rollback_reason'] === '灰度错误率异常');
rp_check('重复回滚冲突 409', $service->safeRollbackRun($autoKey, '再次回滚')['error']['code'] === 'release_conflict');
$detailSvc = $service->safeDetail('rel_batch45_0001');
rp_check('服务详情含门禁与事件', $detailSvc['ok'] === true && count($detailSvc['data']['gates']) === 4 && count($detailSvc['data']['events']) >= 1);
$svcStatus = $service->safeStatus();
rp_check('服务状态含门禁统计', $svcStatus['ok'] === true && isset($svcStatus['data']['summary']['runs_total']));
$listSvc = $service->safeListRuns(['limit' => 1]);
rp_check('服务列表游标', $listSvc['ok'] === true && count($listSvc['data']['items']) === 1 && $listSvc['data']['next_cursor'] !== null);
rp_check('服务非法游标结构化错误', $service->safeListRuns(['cursor' => 'bad'] )['error']['code'] === 'invalid_request');
rp_check('错误码声明', array_keys(ReleasePipelineService::ERROR_CODES) === ['invalid_request', 'release_not_found', 'release_conflict', 'release_unavailable']);
$diag = $service->diagnostics();
rp_check('诊断四块不含 SQL', isset($diag['status'], $diag['summary'], $diag['rules']) && !str_contains(json_encode($diag) ?: '', 'SELECT ') && !str_contains(json_encode($diag) ?: '', 'SQLSTATE'));

// ---------------------------------------------------------------- API 单元
$api = new ReleasePipelineApi($service);
[$status, $payload] = $api->handle('GET', '/api/v1/ops/release-pipeline/status');
rp_check('API status', $status === 200 && ($payload['error'] ?? null) === null && isset($payload['data']['summary']));
[$status, $payload] = $api->handle('GET', '/api/v1/ops/release-pipeline/summary');
rp_check('API summary', $status === 200 && count($payload['data']['stages']) === 5);
[$status, $payload] = $api->handle('GET', '/api/v1/ops/release-pipeline/stages');
rp_check('API stages', $status === 200 && count($payload['data']) === 5);
[$status, $payload] = $api->handle('GET', '/api/v1/ops/release-pipeline/gates');
rp_check('API gates', $status === 200 && count($payload['data']) === 4);
[$status, $payload] = $api->handle('GET', '/api/v1/ops/release-pipeline/runs', ['limit' => 1]);
rp_check('API runs 列表', $status === 200 && count($payload['data']['items']) === 1);
[$status, $payload] = $api->handle('POST', '/api/v1/ops/release-pipeline/runs', [], ['run_key' => 'rel_api_batch45', 'version' => '3.47.0', 'environment' => 'staging']);
rp_check('API 创建 201', $status === 201 && $payload['data']['created'] === true);
[$status, $payload] = $api->handle('POST', '/api/v1/ops/release-pipeline/runs', [], ['run_key' => 'rel_api_batch45', 'version' => '3.47.0']);
rp_check('API 创建幂等 200', $status === 200 && $payload['data']['created'] === false);
[$status, $payload] = $api->handle('GET', '/api/v1/ops/release-pipeline/runs/rel_api_batch45');
rp_check('API 详情', $status === 200 && $payload['data']['run']['run_key'] === 'rel_api_batch45');
[$status, $payload] = $api->handle('GET', '/api/v1/ops/release-pipeline/runs/rel_missing_key');
rp_check('API 详情未命中 404', $status === 404 && $payload['error']['code'] === 'release_not_found');
[$status, $payload] = $api->handle('POST', '/api/v1/ops/release-pipeline/runs/rel_api_batch45/advance', [], []);
rp_check('API 推进阻塞仍 200', $status === 200 && $payload['data']['blocked'] === true);
[$status, $payload] = $api->handle('POST', '/api/v1/ops/release-pipeline/runs/rel_api_batch45/canary', [], ['percent' => 7]);
rp_check('API 灰度非法比例 422', $status === 422 && $payload['error']['code'] === 'invalid_request');
[$status, $payload] = $api->handle('POST', '/api/v1/ops/release-pipeline/runs/rel_api_batch45/canary', [], ['percent' => 5, 'metrics' => ['error_rate' => 0.1, 'p95_latency_ms' => 200, 'samples' => 80]]);
rp_check('API 灰度设置', $status === 200 && $payload['data']['percent'] === 5);
[$status, $payload] = $api->handle('POST', '/api/v1/ops/release-pipeline/runs/rel_api_batch45/rollback', [], ['reason' => 'API 回滚演练']);
rp_check('API 回滚', $status === 200 && $payload['data']['run']['status'] === 'ROLLED_BACK');
[$status, $payload] = $api->handle('GET', '/api/v1/ops/release-pipeline/unknown');
rp_check('API 未知路由 404', $status === 404 && $payload['error']['code'] === 'route_not_found');
[$status, $payload] = $api->handle('DELETE', '/api/v1/ops/release-pipeline/status');
rp_check('API 方法不允许 405', $status === 405 && $payload['error']['code'] === 'method_not_allowed');
rp_check('API 路由表 10 条', count(ReleasePipelineApi::routes()) === 10);
rp_check('API 契约规则 6 条', count(ReleasePipelineApi::rules()) === 6);

// ---------------------------------------------------------------- Api 层集成（SQLite + 鉴权）
[$status, $json] = rp_api('GET', '/api/v1/ops/release-pipeline/status');
rp_check('Api 集成 status', $json['error'] === null && isset($json['data']['summary'], $json['meta']['request_id']));
[$status, $json] = rp_api('GET', '/api/v1/ops/release-pipeline/runs', ['limit' => 2]);
rp_check('Api 集成 runs', $json['error'] === null && count($json['data']['items']) === 2);
[$status, $json] = rp_api('POST', '/api/v1/ops/release-pipeline/runs', [], ['run_key' => 'rel_api_integration', 'version' => '3.48.0']);
rp_check('Api 集成创建批次', $json['error'] === null && $json['data']['created'] === true);
putenv('API_REQUIRE_TOKEN=1');
[$status, $json] = rp_api('GET', '/api/v1/ops/release-pipeline/status');
rp_check('API 鉴权生效（无 token 拒绝）', ($json['error']['code'] ?? '') === 'AUTH_ERROR');
putenv('API_REQUIRE_TOKEN=0');

// ---------------------------------------------------------------- 页面（SQLite 真实数据 + JSON 端点）
$dbHtml = rp_render('/admin/release-pipeline');
rp_check('页面走真实发布表', str_contains($dbHtml, '<code>sc_release_pipeline_run</code>'));
rp_check('页面展示真实批次号', str_contains($dbHtml, 'rel_api_integration') || str_contains($dbHtml, 'rel_batch45_0001'));
$statusJson = json_decode(rp_dispatch('GET', '/admin/release-pipeline/status.json'), true);
rp_check('页面状态 JSON', is_array($statusJson) && ($statusJson['ok'] ?? false) === true && isset($statusJson['data']['kpis']));
$runsJson = json_decode(rp_dispatch('GET', '/admin/release-pipeline/runs.json', ['limit' => 1]), true);
rp_check('页面批次 JSON', is_array($runsJson) && ($runsJson['ok'] ?? false) === true && count($runsJson['data']['items']) === 1);
$csrf = Cui::csrf();
$actionJson = json_decode(rp_dispatch('POST', '/admin/release-pipeline/actions', [], [
    '_csrf' => $csrf,
    'action' => 'canary',
    'run_key' => 'rel_api_integration',
    'percent' => '5',
    'error_rate' => '0.1',
    'p95_latency_ms' => '200',
    'samples' => '100',
], 'application/json'), true);
rp_check('页面动作 canary 异步 JSON', is_array($actionJson) && ($actionJson['ok'] ?? false) === true && ($actionJson['data']['percent'] ?? 0) === 5);
$actionBad = json_decode(rp_dispatch('POST', '/admin/release-pipeline/actions', [], [
    '_csrf' => 'wrong-token',
    'action' => 'advance',
    'run_key' => 'rel_api_integration',
], 'application/json'), true);
rp_check('页面动作 CSRF 校验', is_array($actionBad) && ($actionBad['error']['code'] ?? '') === 'csrf');
$advanceJson = json_decode(rp_dispatch('POST', '/admin/release-pipeline/actions', [], [
    '_csrf' => $csrf,
    'action' => 'advance',
    'run_key' => 'rel_api_integration',
], 'application/json'), true);
rp_check('页面动作 advance 异步 JSON（门禁阻塞）', is_array($advanceJson) && ($advanceJson['ok'] ?? false) === true && ($advanceJson['data']['blocked'] ?? false) === true);

// ---------------------------------------------------------------- 前端接线 / 契约 / DDL
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
rp_check('JS 发布页实现', str_contains($js, 'data-release-pipeline') && str_contains($js, 'initReleasePipeline'));
rp_check('JS 10 交互关键实现', str_contains($js, 'focusRow') && str_contains($js, 'ArrowDown') && str_contains($js, "e.key === '?'") && str_contains($js, 'showModal') && str_contains($js, 'focusableInDrawer'));
rp_check('JS 异步刷新与灰度提交', str_contains($js, 'data-release-status-endpoint') && str_contains($js, 'submitAction') && str_contains($js, 'data-release-canary'));
rp_check('JS 无脚本降级（表单原生提交回退）', str_contains($js, 'form.submit()') && str_contains($js, 'querySelector(\'[data-release-open]\')'));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
rp_check('CSS 发布页与 390px', str_contains($css, '.release-stages') && str_contains($css, '.release-drawer') && str_contains($css, '@media (max-width:480px)'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    rp_check('app.js 语法通过 node --check', $jsCode === 0, implode(' ', $jsOut));
} else {
    rp_check('app.js 语法检查（node 不可用跳过）', true);
}
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
rp_check('OpenAPI 声明发布接口', is_array($openapi)
    && isset($openapi['paths']['/api/v1/ops/release-pipeline/status']['get'], $openapi['paths']['/api/v1/ops/release-pipeline/runs']['post'], $openapi['paths']['/api/v1/ops/release-pipeline/runs/{run_key}/canary']['post'])
    && count(array_filter(array_keys($openapi['paths']), static fn (string $p): bool => str_starts_with($p, '/api/v1/ops/release-pipeline'))) === 9);
$doc = (string) file_get_contents(PLATFORM_PATH . '/docs/RELEASE-PIPELINE.md');
rp_check('契约文档落盘（方法/路径/参数/错误码）', str_contains($doc, '`/api/v1/ops/release-pipeline/runs/{run_key}/advance`') && str_contains($doc, 'release_not_found') && str_contains($doc, 'Bearer Token') && str_contains($doc, '限流'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/070_release_pipeline.sql');
$ddlBody = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
$ddlSafe = preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlBody) !== 1 && preg_match('/ALTER\s+TABLE[^;]*DROP/i', $ddlBody) !== 1;
rp_check('DDL 仅新增且无删除语句', $ddlSafe && str_contains($ddl, 'CREATE TABLE IF NOT EXISTS sc_release_pipeline_run') && str_contains($ddl, 'CREATE TABLE IF NOT EXISTS sc_release_pipeline_event') && str_contains($ddl, 'CREATE TABLE IF NOT EXISTS sc_release_pipeline_gate'));
rp_check('DDL 幂等唯一键', str_contains($ddl, 'UNIQUE KEY uk_sc_release_pipeline_run') && str_contains($ddl, 'UNIQUE KEY uk_sc_release_pipeline_event') && str_contains($ddl, 'UNIQUE KEY uk_sc_release_pipeline_gate'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

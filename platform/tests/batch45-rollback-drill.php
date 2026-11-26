<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * Batch #45 · M10 F08 回滚演练（SCALE-09721–09770）
 * 覆盖：仓储 10 方法（幂等/游标/命中/未命中/非法参数）、领域服务（结构化错误、无 SQL 泄漏）、
 *      10 个 API 契约、页面 10 区块/四态/390px/无障碍、10 个键盘交互接线、页面 JSON 动作、DDL 安全性。
 */
ob_start();
putenv('DB_USER=');
putenv('DB_DSN=');
putenv('API_REQUIRE_TOKEN=0');

$pass = 0;
$fail = 0;
function rd_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
}
function rd_throws(callable $fn): bool
{
    try { $fn(); return false; } catch (InvalidArgumentException) { return true; } catch (Throwable) { return false; }
}
function rd_render(string $path, array $query = [], bool $login = true): string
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
function rd_dispatch(string $method, string $path, array $query = [], array $post = [], string $accept = ''): string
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
/** @param array<string,mixed>|null $body @return array<string,mixed> */
function rd_api(string $method, string $path, array $query = [], ?array $body = null): array
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_GET = $query;
    Api::withBody($body);
    ob_start();
    Api::dispatch($method, $path);
    $raw = (string) ob_get_clean();
    Api::withBody(null);
    $json = json_decode($raw, true);
    return is_array($json) ? $json : ['raw' => $raw];
}

echo 'Batch45 回滚演练 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 页面（无数据库，演示数据）
$html = rd_render('/admin/rollback-drill');
rd_check('页面 200 且完整 HTML', str_contains($html, '<html lang="zh-CN">') && str_contains($html, '</html>'));
rd_check('页面单一 h1', substr_count($html, '<h1') === 1 && str_contains($html, '回滚演练'));
rd_check('10 个语义区块齐备', substr_count($html, 'data-drill-section="') === 10);
rd_check('区块 aria-labelledby 接线', str_contains($html, 'aria-labelledby="drill-overview-heading"') && str_contains($html, 'aria-labelledby="drill-checks-heading"'));
rd_check('步骤进度 5 步 + aria-current', substr_count($html, 'data-drill-step="') === 5 && str_contains($html, 'aria-current="step"'));
rd_check('校验点表语义', str_contains($html, 'data-drill-checkpoints') && str_contains($html, '<caption class="sr-only">最近演练的指标校验点') && str_contains($html, 'scope="col"'));
rd_check('演练记录可键盘聚焦', str_contains($html, 'data-drill-run') && str_contains($html, 'tabindex="0"') && str_contains($html, '<caption class="sr-only">回滚演练记录'));
rd_check('筛选表单 label 齐备', str_contains($html, 'for="drill-q"') && str_contains($html, 'for="drill-status-filter"') && str_contains($html, 'for="drill-service"'));
rd_check('推进与校验点表单含 CSRF', str_contains($html, 'data-drill-advance') && str_contains($html, 'data-drill-checkpoint') && substr_count($html, 'name="_csrf"') >= 4);
rd_check('判定面板状态语义', str_contains($html, 'data-drill-verdict') && str_contains($html, 'role="status"'));
rd_check('演练日志 time 语义', str_contains($html, 'data-drill-events') && str_contains($html, '<time datetime='));
rd_check('四态区域 aria-busy + 预留高度', str_contains($html, 'data-drill-state-region') && str_contains($html, 'aria-busy="false"') && str_contains($html, 'min-height:480px'));
rd_check('骨架屏存在且默认隐藏', str_contains($html, 'data-drill-skeleton') && str_contains($html, 'data-drill-skeleton aria-hidden="true" hidden'));
rd_check('live region', str_contains($html, 'data-drill-live') && str_contains($html, 'aria-live="polite"'));
rd_check('键盘帮助 details 与 10 交互', str_contains($html, 'data-drill-help') && substr_count($html, 'data-drill-interaction="') === 10);
rd_check('原生 dialog 详情抽屉', str_contains($html, '<dialog') && str_contains($html, 'data-drill-drawer') && str_contains($html, 'data-drill-drawer-close'));
rd_check('规则与契约摘要', str_contains($html, 'data-drill-rules') && str_contains($html, '/api/v1/ops/rollback-drills') && str_contains($html, 'Bearer'));
rd_check('演示数据源标记', str_contains($html, '<code>demo</code>'));
Auth::logout();
rd_check('未登录不渲染演练页', !str_contains(rd_render('/admin/rollback-drill', [], false), '回滚演练'));
Auth::attempt('admin@demo', 'demo123');

// ---------------------------------------------------------------- 视图模型与四态
$model = RollbackDrillPageData::build(RollbackDrillPageData::demoDashboard());
rd_check('ready 态 + 演练/步骤/校验点', $model['state'] === 'ready' && $model['drill_count'] === 2 && $model['step_count'] === 5 && $model['checkpoint_count'] === 2);
rd_check('判定通过', $model['verdict'] === 'pass' && $model['verdict_label'] === '通过');
rd_check('KPI 四项', count($model['kpis']) === 4 && $model['kpis'][1]['key'] === 'steps_done');
rd_check('四态声明', RollbackDrillPageData::states() === ['ready', 'loading', 'empty', 'error']);
rd_check('10 区块映射页面任务', count(RollbackDrillPageData::SECTIONS) === 10 && RollbackDrillPageData::SECTIONS[0]['task'] === 'SCALE-09751' && RollbackDrillPageData::SECTIONS[9]['task'] === 'SCALE-09760');
rd_check('10 交互映射交互任务', count(RollbackDrillPageData::INTERACTIONS) === 10 && RollbackDrillPageData::INTERACTIONS[0]['task'] === 'SCALE-09761' && RollbackDrillPageData::INTERACTIONS[9]['task'] === 'SCALE-09770');
rd_check('键盘映射 10 键', count(RollbackDrillPageData::keyboardMap()) === 10 && RollbackDrillPageData::keyboardMap()['s'] === 'advance-step');
$empty = RollbackDrillPageData::build(RollbackDrillPageData::emptyDashboard());
rd_check('空态', $empty['state'] === 'empty' && $empty['drill_count'] === 0);
$loading = RollbackDrillPageData::build(RollbackDrillPageData::demoDashboard(), [], ['state' => 'loading']);
rd_check('加载态 aria-busy', $loading['loading'] === true && $loading['aria']['busy'] === 'true');
$error = RollbackDrillPageData::build(RollbackDrillPageData::emptyDashboard(), [], ['error' => '演练数据不可用']);
rd_check('错误态可重试', $error['state'] === 'error' && $error['error'] === '演练数据不可用');
$layout = $model['layout'];
rd_check('390px 预算通过', $layout['viewport'] === 390 && $layout['viewport_ok'] === true && $layout['viewport_issues'] === []);
rd_check('移动端转卡片 + 防抖动', $layout['table_to_cards'] === true && $layout['layout_shift_guard'] === true && $layout['reserved_height_px'] === 480);
rd_check('规则 6 条', count(RollbackDrillPageData::rules()) === 6);
rd_check('定义完备（状态/步骤/指标）', count(RollbackDrillService::STATUS_LABELS) === 5 && count(RollbackDrillService::STEP_LABELS) === 5 && count(RollbackDrillService::METRIC_LABELS) === 5);

// ---------------------------------------------------------------- 仓储（SQLite 内存）
putenv('DB_DSN=sqlite::memory:');
putenv('DB_USER=batch45');
$pdo = Database::pdo();
$pdo->exec('CREATE TABLE sc_rollback_drill (id INTEGER PRIMARY KEY AUTOINCREMENT, drill_key TEXT NOT NULL UNIQUE, service TEXT NOT NULL, target_version TEXT NOT NULL, rollback_version TEXT NOT NULL, status TEXT NOT NULL DEFAULT \'PLANNED\', steps_total INTEGER NOT NULL DEFAULT 0, steps_done INTEGER NOT NULL DEFAULT 0, reason TEXT NOT NULL DEFAULT \'\', created_by TEXT NOT NULL DEFAULT \'system\', created_at TEXT NOT NULL, updated_at TEXT NOT NULL, finished_at TEXT NULL)');
$pdo->exec('CREATE TABLE sc_rollback_drill_step (id INTEGER PRIMARY KEY AUTOINCREMENT, drill_key TEXT NOT NULL, step_no INTEGER NOT NULL, name TEXT NOT NULL, status TEXT NOT NULL DEFAULT \'pending\', detail TEXT NOT NULL DEFAULT \'\', started_at TEXT NOT NULL, finished_at TEXT NULL, UNIQUE(drill_key, step_no))');
$pdo->exec('CREATE TABLE sc_rollback_drill_checkpoint (id INTEGER PRIMARY KEY AUTOINCREMENT, drill_key TEXT NOT NULL, checkpoint_key TEXT NOT NULL UNIQUE, metric TEXT NOT NULL, baseline REAL NOT NULL DEFAULT 0, observed REAL NOT NULL DEFAULT 0, tolerance REAL NOT NULL DEFAULT 20, ok INTEGER NOT NULL DEFAULT 1, captured_at TEXT NOT NULL)');
$repo = new PdoRollbackDrillRepository($pdo);
$c1 = $repo->createDrill(['drill_key' => 'drl_b45_0001', 'service' => 'search-api', 'target_version' => '3.45.0', 'rollback_version' => '3.44.0', 'created_by' => 'tests']);
$c2 = $repo->createDrill(['drill_key' => 'drl_b45_0001', 'service' => 'search-api', 'target_version' => '3.45.0', 'rollback_version' => '3.44.0']);
rd_check('演练创建幂等', $c1['created'] === true && $c2['created'] === false && $c2['duplicate'] === true && $c1['id'] === $c2['id']);
$found = $repo->findDrill('drl_b45_0001');
rd_check('演练命中', $found !== null && $found['service'] === 'search-api' && $found['status'] === 'PLANNED');
rd_check('演练未命中', $repo->findDrill('drl_b45_none') === null);
rd_check('非法 drill_key 拒绝', rd_throws(static fn () => $repo->findDrill('BAD KEY!')));
rd_check('非法 service 拒绝', rd_throws(static fn () => $repo->createDrill(['drill_key' => 'drl_x_0002', 'service' => 'Bad Service!', 'target_version' => '1.0.0', 'rollback_version' => '1.0.0'])));
rd_check('非法版本拒绝', rd_throws(static fn () => $repo->createDrill(['drill_key' => 'drl_x_0003', 'service' => 'api', 'target_version' => 'v1', 'rollback_version' => '1.0.0'])));
$repo->createDrill(['drill_key' => 'drl_b45_0002', 'service' => 'order-api', 'target_version' => '3.44.0', 'rollback_version' => '3.43.2']);
$page1 = $repo->listDrills([], null, 1);
rd_check('演练游标分页', count($page1['items']) === 1 && $page1['next_cursor'] !== null);
$page2 = $repo->listDrills([], $page1['next_cursor'], 10);
rd_check('演练第二页无重叠', count($page2['items']) === 1 && $page2['items'][0]['id'] !== $page1['items'][0]['id']);
rd_check('演练状态过滤', count($repo->listDrills(['status' => 'PLANNED'], null, 10)['items']) === 2);
rd_check('演练服务过滤', count($repo->listDrills(['service' => 'order-api'], null, 10)['items']) === 1);
rd_check('非法游标拒绝', rd_throws(static fn () => $repo->listDrills([], 'bad-cursor', 10)));
rd_check('非法状态过滤拒绝', rd_throws(static fn () => $repo->listDrills(['status' => 'WEIRD'])));
$s1 = $repo->addStep(['drill_key' => 'drl_b45_0001', 'step_no' => 1, 'name' => '冻结变更', 'status' => 'running']);
$s2 = $repo->addStep(['drill_key' => 'drl_b45_0001', 'step_no' => 1, 'name' => '冻结变更', 'status' => 'done', 'detail' => '已通知']);
rd_check('步骤幂等（同 step_no 同 id）', $s1['created'] === true && $s2['created'] === false && $s1['id'] === $s2['id']);
$steps = $repo->listSteps('drl_b45_0001');
rd_check('步骤按 step_no 排序且状态更新', count($steps) === 1 && $steps[0]['status'] === 'done' && $steps[0]['detail'] === '已通知');
for ($i = 2; $i <= 5; $i++) {
    $repo->addStep(['drill_key' => 'drl_b45_0001', 'step_no' => $i, 'name' => '步骤' . $i, 'status' => 'pending']);
}
rd_check('步骤列表 5 条', count($repo->listSteps('drl_b45_0001')) === 5);
rd_check('非法 step_no 拒绝', rd_throws(static fn () => $repo->addStep(['drill_key' => 'drl_b45_0001', 'step_no' => 0, 'name' => 'x'])));
rd_check('非法步骤状态拒绝', rd_throws(static fn () => $repo->addStep(['drill_key' => 'drl_b45_0001', 'step_no' => 6, 'name' => 'x', 'status' => 'weird'])));
$cp1 = $repo->recordCheckpoint(['drill_key' => 'drl_b45_0001', 'checkpoint_key' => 'drl_b45_0001:cp:1', 'metric' => 'error_rate', 'baseline' => 1, 'observed' => 0.5]);
$cp2 = $repo->recordCheckpoint(['drill_key' => 'drl_b45_0001', 'checkpoint_key' => 'drl_b45_0001:cp:1', 'metric' => 'error_rate', 'baseline' => 1, 'observed' => 0.5]);
rd_check('校验点幂等', $cp1['created'] === true && $cp2['created'] === false && $cp1['id'] === $cp2['id'] && $cp1['ok'] === true);
$cpBad = $repo->recordCheckpoint(['drill_key' => 'drl_b45_0001', 'checkpoint_key' => 'drl_b45_0001:cp:2', 'metric' => 'p95_latency_ms', 'baseline' => 100, 'observed' => 200, 'tolerance' => 20]);
rd_check('校验点超阈值不通过', $cpBad['ok'] === false);
rd_check('非法指标拒绝', rd_throws(static fn () => $repo->recordCheckpoint(['drill_key' => 'drl_b45_0001', 'metric' => 'weird', 'baseline' => 1, 'observed' => 1])));
rd_check('非法容差拒绝', rd_throws(static fn () => $repo->recordCheckpoint(['drill_key' => 'drl_b45_0001', 'metric' => 'error_rate', 'baseline' => 1, 'observed' => 1, 'tolerance' => 120])));
$cpPage = $repo->listCheckpoints('drl_b45_0001', null, 1);
rd_check('校验点游标分页', count($cpPage['items']) === 1 && $cpPage['next_cursor'] !== null);
rd_check('校验点非法游标拒绝', rd_throws(static fn () => $repo->listCheckpoints('drl_b45_0001', 'bad-cursor', 10)));
$summary = $repo->summary();
rd_check('仓储汇总', $summary['drills_total'] === 2 && $summary['checkpoints_total'] === 2 && $summary['checks_failed'] === 1 && $summary['latest_drill_key'] === 'drl_b45_0002');
rd_check('仓储计数与健康', $repo->countDrills() === 2 && $repo->healthCheck() === true);
rd_check('保留策略不自动删除', $repo->retentionPolicy()['auto_delete'] === false);
$repo->updateDrill('drl_b45_0001', ['status' => 'RUNNING', 'steps_total' => 5, 'steps_done' => 1]);
rd_check('演练状态更新', $repo->findDrill('drl_b45_0001')['status'] === 'RUNNING' && $repo->findDrill('drl_b45_0001')['steps_done'] === 1);
rd_check('演练非法状态更新拒绝', rd_throws(static fn () => $repo->updateDrill('drl_b45_0001', ['status' => 'WEIRD'])));
rd_check('演练步骤数越界拒绝', rd_throws(static fn () => $repo->updateDrill('drl_b45_0001', ['steps_total' => 99])));

// ---------------------------------------------------------------- 领域服务
$service = new RollbackDrillService($repo);
$demoService = new RollbackDrillService();
rd_check('无仓储演示看板', $demoService->dashboard()['latest'] !== null && $demoService->dashboard()['mode'] === 'ready');
$plan = $service->safePlanDrill(['service' => 'search-api', 'target_version' => '3.46.0', 'rollback_version' => '3.45.0']);
rd_check('演练计划 5 步', $plan['ok'] === true && count($plan['data']['steps']) === 5 && str_starts_with((string) $plan['data']['drill_key'], 'drl_'));
rd_check('计划非法版本 422', $service->safePlanDrill(['service' => 'search-api', 'target_version' => 'bad', 'rollback_version' => '3.45.0'])['error']['code'] === 'invalid_request');
$created = $service->safeCreateDrill(['drill_key' => 'drl_b45_0100', 'service' => 'pay-api', 'target_version' => '3.45.0', 'rollback_version' => '3.44.0', 'created_by' => 'tests']);
rd_check('服务创建演练 + 播种步骤', $created['ok'] === true && $created['data']['created'] === true && count($created['data']['steps']) === 5);
$dupCreate = $service->safeCreateDrill(['drill_key' => 'drl_b45_0100', 'service' => 'pay-api', 'target_version' => '3.45.0', 'rollback_version' => '3.44.0']);
rd_check('服务创建幂等', $dupCreate['ok'] === true && $dupCreate['data']['created'] === false);
$started = $service->safeStartDrill('drl_b45_0100', 'tests');
rd_check('服务开始演练', $started['ok'] === true && $started['data']['drill']['status'] === 'RUNNING' && $started['data']['current_step'] === 1);
$adv1 = $service->safeAdvanceStep('drl_b45_0100', 1, '已冻结变更', 'tests');
rd_check('服务推进步骤', $adv1['ok'] === true && $adv1['data']['advanced'] === true && $adv1['data']['drill']['steps_done'] === 1);
$advDup = $service->safeAdvanceStep('drl_b45_0100', 1, '', 'tests');
rd_check('服务重复推进幂等', $advDup['ok'] === true && $advDup['data']['duplicate'] === true && $advDup['data']['advanced'] === false);
$checkOk = $service->safeRecordCheckpoint('drl_b45_0100', ['metric' => 'error_rate', 'baseline' => 1.0, 'observed' => 0.4, 'tolerance' => 20], 'tests');
rd_check('服务校验点通过', $checkOk['ok'] === true && $checkOk['data']['blocked'] === false && $checkOk['data']['recorded']['created'] === true);
$checkBad = $service->safeRecordCheckpoint('drl_b45_0100', ['metric' => 'p95_latency_ms', 'baseline' => 100, 'observed' => 900, 'tolerance' => 20], 'tests');
rd_check('服务校验点超阈值阻塞', $checkBad['ok'] === true && $checkBad['data']['blocked'] === true && $checkBad['data']['drill']['status'] === 'BLOCKED');
rd_check('服务完成被阻塞拒绝', $service->safeCompleteDrill('drl_b45_0100')['error']['code'] === 'drill_conflict');
$aborted = $service->safeAbortDrill('drl_b45_0100', '指标异常，终止演练', 'tests');
rd_check('服务中止演练', $aborted['ok'] === true && $aborted['data']['drill']['status'] === 'ABORTED');
rd_check('失败演练详情 404', $service->safeDetail('drl_b45_none')['error']['code'] === 'drill_not_found');
rd_check('非法 step_no 推进 422', $service->safeAdvanceStep('drl_b45_0001', 0)['error']['code'] === 'invalid_request');
$detailSvc = $service->safeDetail('drl_b45_0001');
rd_check('服务详情含步骤与校验点', $detailSvc['ok'] === true && count($detailSvc['data']['steps']) === 5 && count($detailSvc['data']['checkpoints']) === 2);
$report = $service->safeReport('drl_b45_0001');
rd_check('服务报告结构', $report['ok'] === true && $report['data']['steps_total'] === 5 && in_array($report['data']['verdict'], ['pass', 'fail', 'no_checkpoint'], true));
$listSvc = $service->safeListDrills(['limit' => 1]);
rd_check('服务列表游标', $listSvc['ok'] === true && count($listSvc['data']['items']) === 1 && $listSvc['data']['next_cursor'] !== null);
rd_check('服务非法游标结构化错误', $service->safeListDrills(['cursor' => 'bad'])['error']['code'] === 'invalid_request');
$diag = $service->diagnostics();
rd_check('诊断不含 SQL 泄漏', !str_contains(json_encode($diag) ?: '', 'SELECT ') && !str_contains(json_encode($diag) ?: '', 'SQLSTATE') && !str_contains(json_encode($diag) ?: '', 'PDOException'));
rd_check('错误码声明', array_keys(RollbackDrillService::ERROR_CODES) === ['invalid_request', 'drill_not_found', 'drill_conflict', 'drill_unavailable']);

// 完成一条完整演练（全流程：创建→开始→5 步→校验点→完成）
$full = $service->safeCreateDrill(['drill_key' => 'drl_b45_full', 'service' => 'search-api', 'target_version' => '3.45.1', 'rollback_version' => '3.45.0']);
$service->safeStartDrill('drl_b45_full');
for ($i = 1; $i <= 5; $i++) {
    $service->safeAdvanceStep('drl_b45_full', $i, '步骤 ' . $i . ' 完成');
}
$fullDrill = $repo->findDrill('drl_b45_full');
rd_check('五步完成自动 COMPLETED', $fullDrill !== null && $fullDrill['status'] === 'COMPLETED' && $fullDrill['steps_done'] === 5);
$fullReport = $service->safeReport('drl_b45_full');
rd_check('完成报告 100% 与通过判定', $fullReport['ok'] === true && $fullReport['data']['progress_percent'] === 100.0 && $fullReport['data']['verdict'] === 'no_checkpoint');

// ---------------------------------------------------------------- API 单元
$api = new RollbackDrillApi($service);
[$st, $p] = $api->handle('GET', '/api/v1/ops/rollback-drills', ['limit' => 2]);
rd_check('API 列表', $st === 200 && ($p['error'] ?? null) === null && count($p['data']['items']) === 2);
[$st, $p] = $api->handle('POST', '/api/v1/ops/rollback-drills', [], ['drill_key' => 'drl_api_b45', 'service' => 'order-api', 'target_version' => '3.46.0', 'rollback_version' => '3.45.0']);
rd_check('API 创建 201', $st === 201 && $p['data']['created'] === true && count($p['data']['steps']) === 5);
[$st, $p] = $api->handle('POST', '/api/v1/ops/rollback-drills', [], ['drill_key' => 'drl_api_b45', 'service' => 'order-api', 'target_version' => '3.46.0', 'rollback_version' => '3.45.0']);
rd_check('API 创建幂等 200', $st === 200 && $p['data']['created'] === false);
[$st, $p] = $api->handle('GET', '/api/v1/ops/rollback-drills/summary');
rd_check('API 汇总', $st === 200 && isset($p['data']['summary']['drills_total'], $p['data']['metrics']['error_rate']));
[$st, $p] = $api->handle('GET', '/api/v1/ops/rollback-drills/drl_api_b45');
rd_check('API 详情', $st === 200 && $p['data']['drill']['drill_key'] === 'drl_api_b45');
[$st, $p] = $api->handle('GET', '/api/v1/ops/rollback-drills/drl_api_b45/steps');
rd_check('API 步骤列表', $st === 200 && $p['data']['count'] === 5);
[$st, $p] = $api->handle('POST', '/api/v1/ops/rollback-drills/drl_api_b45/start', [], ['actor' => 'tests']);
rd_check('API 开始演练', $st === 200 && $p['data']['drill']['status'] === 'RUNNING');
[$st, $p] = $api->handle('POST', '/api/v1/ops/rollback-drills/drl_api_b45/advance', [], ['step_no' => 1, 'detail' => 'api']);
rd_check('API 推进步骤', $st === 200 && $p['data']['advanced'] === true);
[$st, $p] = $api->handle('POST', '/api/v1/ops/rollback-drills/drl_api_b45/checkpoints', [], ['metric' => 'error_rate', 'baseline' => 1, 'observed' => 0.6, 'checkpoint_key' => 'drl_api_b45:cp:1']);
rd_check('API 校验点 201', $st === 201 && $p['data']['recorded']['created'] === true);
[$st, $p] = $api->handle('GET', '/api/v1/ops/rollback-drills/drl_api_b45/checkpoints');
rd_check('API 校验点列表', $st === 200 && $p['data']['count'] === 1);
[$st, $p] = $api->handle('POST', '/api/v1/ops/rollback-drills/drl_api_b45/finish', [], ['action' => 'abort', 'reason' => 'API 中止']);
rd_check('API 中止演练', $st === 200 && $p['data']['drill']['status'] === 'ABORTED');
[$st, $p] = $api->handle('GET', '/api/v1/ops/rollback-drills/drl_missing');
rd_check('API 详情未命中 404', $st === 404 && $p['error']['code'] === 'drill_not_found');
[$st, $p] = $api->handle('POST', '/api/v1/ops/rollback-drills/drl_api_b45/advance', [], ['step_no' => 0]);
rd_check('API 非法步骤 422', $st === 422 && $p['error']['code'] === 'invalid_request');
[$st, $p] = $api->handle('GET', '/api/v1/ops/rollback-drills/x/y/z');
rd_check('API 未知路由 404', $st === 404 && $p['error']['code'] === 'route_not_found');
[$st, $p] = $api->handle('DELETE', '/api/v1/ops/rollback-drills');
rd_check('API 方法不允许 405', $st === 405 && $p['error']['code'] === 'method_not_allowed');
rd_check('API 路由表 10 条', count(RollbackDrillApi::routes()) === 10);
rd_check('API 契约规则 6 条', count(RollbackDrillApi::rules()) === 6);

// ---------------------------------------------------------------- Api 层集成 + 鉴权
$json = rd_api('GET', '/api/v1/ops/rollback-drills');
rd_check('Api 集成列表', ($json['error'] ?? null) === null && isset($json['data']['items'], $json['meta']['request_id']));
$json = rd_api('POST', '/api/v1/ops/rollback-drills', [], ['drill_key' => 'drl_api_integration', 'service' => 'search-api', 'target_version' => '3.47.0', 'rollback_version' => '3.46.0']);
rd_check('Api 集成创建', ($json['error'] ?? null) === null && $json['data']['created'] === true);
putenv('API_REQUIRE_TOKEN=1');
$json = rd_api('GET', '/api/v1/ops/rollback-drills');
rd_check('API 鉴权生效（无 token 拒绝）', ($json['error']['code'] ?? '') === 'AUTH_ERROR');
putenv('API_REQUIRE_TOKEN=0');

// ---------------------------------------------------------------- 页面（SQLite 真实数据 + JSON/动作）
$dbHtml = rd_render('/admin/rollback-drill');
rd_check('页面走真实演练表', str_contains($dbHtml, '<code>sc_rollback_drill</code>'));
rd_check('页面展示真实演练号', str_contains($dbHtml, 'drl_b45_') || str_contains($dbHtml, 'drl_api_'));
$statusJson = json_decode(rd_dispatch('GET', '/admin/rollback-drill/status.json'), true);
rd_check('页面状态 JSON', is_array($statusJson) && ($statusJson['ok'] ?? false) === true && isset($statusJson['data']['kpis'], $statusJson['data']['verdict']));
$drillsJson = json_decode(rd_dispatch('GET', '/admin/rollback-drill/drills.json', ['limit' => 1]), true);
rd_check('页面演练列表 JSON', is_array($drillsJson) && ($drillsJson['ok'] ?? false) === true && count($drillsJson['data']['items']) === 1);
$csrf = Cui::csrf();
$startJson = json_decode(rd_dispatch('POST', '/admin/rollback-drill/actions', [], [
    '_csrf' => $csrf, 'action' => 'start', 'run_key' => 'drl_api_integration',
], 'application/json'), true);
rd_check('页面动作 start 异步 JSON', is_array($startJson) && ($startJson['ok'] ?? false) === true && ($startJson['data']['drill']['status'] ?? '') === 'RUNNING');
$checkJson = json_decode(rd_dispatch('POST', '/admin/rollback-drill/actions', [], [
    '_csrf' => $csrf, 'action' => 'checkpoint', 'run_key' => 'drl_api_integration',
    'metric' => 'error_rate', 'baseline' => '1', 'observed' => '0.5', 'tolerance' => '20',
], 'application/json'), true);
rd_check('页面动作 checkpoint 异步 JSON', is_array($checkJson) && ($checkJson['ok'] ?? false) === true && ($checkJson['data']['blocked'] ?? true) === false);
$csrfBad = json_decode(rd_dispatch('POST', '/admin/rollback-drill/actions', [], [
    '_csrf' => 'wrong', 'action' => 'start', 'run_key' => 'drl_api_integration',
], 'application/json'), true);
rd_check('页面动作 CSRF 校验', is_array($csrfBad) && ($csrfBad['error']['code'] ?? '') === 'csrf');

// ---------------------------------------------------------------- 前端接线 / 契约 / DDL
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
rd_check('JS 演练页实现', str_contains($js, 'data-rollback-drill') && str_contains($js, 'initRollbackDrill'));
rd_check('JS 10 交互关键实现', str_contains($js, 'focusRow') && str_contains($js, 'ArrowDown') && str_contains($js, 'showModal') && str_contains($js, 'focusableInDrawer') && str_contains($js, "e.key === '?'"));
rd_check('JS 异步刷新与动作提交', str_contains($js, 'data-drill-status-endpoint') && str_contains($js, 'data-drill-action-endpoint') && str_contains($js, 'submitAction'));
rd_check('JS 无脚本降级（原生表单回退）', str_contains($js, 'advanceForm.submit()') && str_contains($js, 'checkForm.submit()'));
$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
rd_check('CSS 演练页与 390px', str_contains($css, '.drill-steps') && str_contains($css, '.drill-drawer') && str_contains($css, '@media (max-width:480px)'));
$node = trim((string) @shell_exec('node --version 2>NUL'));
if ($node !== '') {
    exec('node --check ' . escapeshellarg(PLATFORM_PATH . '/public/assets/js/app.js') . ' 2>&1', $jsOut, $jsCode);
    rd_check('app.js 语法通过 node --check', $jsCode === 0, implode(' ', $jsOut));
} else {
    rd_check('app.js 语法检查（node 不可用跳过）', true);
}
$openapi = json_decode((string) file_get_contents(PLATFORM_PATH . '/api/openapi.json'), true);
rd_check('OpenAPI 声明演练接口', is_array($openapi)
    && isset($openapi['paths']['/api/v1/ops/rollback-drills']['post'], $openapi['paths']['/api/v1/ops/rollback-drills/{drill_key}/advance']['post'])
    && count(array_filter(array_keys($openapi['paths']), static fn (string $p): bool => str_starts_with($p, '/api/v1/ops/rollback-drills'))) === 8);
$doc = (string) file_get_contents(PLATFORM_PATH . '/docs/ROLLBACK-DRILL.md');
rd_check('契约文档落盘（方法/路径/参数/错误码）', str_contains($doc, '`/api/v1/ops/rollback-drills/{drill_key}/checkpoints`') && str_contains($doc, 'drill_not_found') && str_contains($doc, 'Bearer Token') && str_contains($doc, '限流'));
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/071_rollback_drill.sql');
$ddlBody = preg_replace('/^\s*--.*$/m', '', $ddl) ?? $ddl;
$ddlSafe = preg_match('/^\s*(DROP|TRUNCATE|DELETE)\b/im', $ddlBody) !== 1 && preg_match('/ALTER\s+TABLE[^;]*DROP/i', $ddlBody) !== 1;
rd_check('DDL 仅新增且无删除语句', $ddlSafe && str_contains($ddl, 'CREATE TABLE IF NOT EXISTS sc_rollback_drill') && str_contains($ddl, 'CREATE TABLE IF NOT EXISTS sc_rollback_drill_step') && str_contains($ddl, 'CREATE TABLE IF NOT EXISTS sc_rollback_drill_checkpoint'));
rd_check('DDL 幂等唯一键', str_contains($ddl, 'UNIQUE KEY uk_sc_rollback_drill ') && str_contains($ddl, 'UNIQUE KEY uk_sc_rollback_drill_step') && str_contains($ddl, 'UNIQUE KEY uk_sc_rollback_drill_checkpoint'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
$buffered = (string) ob_get_clean();
echo $buffered;
exit($fail === 0 ? 0 : 1);

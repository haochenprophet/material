<?php
declare(strict_types=1);

/**
 * 全球笔记本 NPI 平台 v3.0 · 集成/数据契约/回归 独立验收测试（QA 编写，不复用交付方测试断言）。
 *
 * 覆盖：
 * - 模板单源与引擎/KPI/PageData 数据契约对账（10 画像 / 5 生命周期 / 7 工作流 / 497 检查 / 87 阶段）；
 * - 引擎 gateReadiness/guidance/workstreamReadiness/kpis 契约与评分公式；
 * - 130 迁移（8 表）与 PdoLaptopNpiRepository 静态安全（仅建表/无删除/无外键/预处理）；
 * - 只读集成：RndIntegrationService SQLite 计数 + NPI 集成页映射/深链/演示计数；
 * - Router/RBAC 契约（7 GET npi.view、7 POST 登录+CSRF+npi.manage、templates/copy npi.admin）；
 * - `?profile=`/`?program=` 筛选、既有页面 200 回归、知识库/模板中心数据对账。
 *
 * 用法：php material/platform/tests/laptop-npi-integration.php
 * 退出码：0 = 全部通过；1 = 有失败。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/support/router_slice.php';

ob_start();

$pass = 0;
$fail = 0;
function lnpi_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

/** @return array{html:string,code:int,fatal:string} */
function lnpi_render(string $path): array
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_GET = [];
    if (str_contains($path, '?')) {
        parse_str((string) parse_url($path, PHP_URL_QUERY), $_GET);
    }
    $_POST = [];
    http_response_code(200);
    ob_start();
    $fatal = '';
    try { CuiRouter::dispatch(); } catch (Throwable $t) { $fatal = $t->getMessage(); }
    $html = (string) ob_get_clean();
    return ['html' => $html, 'code' => http_response_code(), 'fatal' => $fatal];
}
function lnpi_kpi(string $html, string $label): string
{
    return preg_match('~<b>([^<]*)</b><span>' . preg_quote($label, '~') . '</span>~', $html, $m) === 1 ? $m[1] : '';
}
function lnpi_section(string $html, string $start, string $end = '</section>'): string
{
    $pos = strpos($html, $start);
    if ($pos === false) { return ''; }
    $stop = strpos($html, $end, $pos + strlen($start));
    return $stop === false ? substr($html, $pos) : substr($html, $pos, $stop - $pos);
}
function lnpi_rows(string $section): int
{
    return max(0, substr_count($section, '<tr>') - 1);
}

echo '全球笔记本 NPI 平台 v3.0 · 集成测试 · v' . APP_VERSION . PHP_EOL . PHP_EOL;
putenv('AUTH_SOURCE=demo');
lnpi_check('admin@demo 登录成功', Auth::attempt('admin@demo', 'demo123'));

// ---------------------------------------------------------------- 1. PageData/引擎/模板数据契约
$loaded = LaptopNpiPageData::engine();
$engine = $loaded['engine'];
$programs = $engine->programs();
lnpi_check('PageData 无库回退演示（demo=true, source=demo_not_configured, 10 项目）',
    $loaded['demo'] === true && $loaded['source'] === 'demo_not_configured' && count($programs) === 10);
$snapshot = LaptopNpiPageData::demoSnapshot();
$snapshot2 = LaptopNpiPageData::demoSnapshot();
lnpi_check('demoSnapshot 确定性：两次快照项目/检查数一致',
    count($snapshot['programs']) === count($snapshot2['programs'])
    && count($snapshot['checks']) === count($snapshot2['checks'])
    && array_column($snapshot['programs'], 'id') === array_column($snapshot2['programs'], 'id'));
$expectedSnapCounts = ['programs' => 10, 'stages' => 87, 'checks' => 497, 'tasks' => 207, 'risks' => 5, 'decisions' => 40, 'events' => 57];
$snapCounts = [];
foreach ($expectedSnapCounts as $key => $want) { $snapCounts[$key] = count($snapshot[$key]); }
lnpi_check('演示快照数量契约（10 项目/87 阶段/497 检查/207 任务/5 风险/40 决策/57 事件）',
    $snapCounts === $expectedSnapCounts, json_encode($snapCounts));
lnpi_check('模板单源：10 画像/5 生命周期/27 阶段/7 工作流/8 市场/6 平台认证',
    count(LaptopNpiTemplates::PROFILES) === 10 && count(LaptopNpiTemplates::LIFECYCLE_MODELS) === 5
    && count(LaptopNpiTemplates::STAGES) === 27 && count(LaptopNpiTemplates::WORKSTREAMS) === 7
    && count(LaptopNpiTemplates::COMPLIANCE) === 8 && count(LaptopNpiTemplates::PLATFORM_CERTS) === 6);
$profileContract = [
    'generic-global' => [12, 67], 'lenovo' => [12, 67], 'asus' => [12, 67], 'dell' => [12, 67], 'hp' => [12, 67],
    'apple' => [6, 35], 'intel' => [5, 29], 'amd' => [5, 29], 'ibm' => [6, 38], 'odm' => [5, 31],
];
$profileBad = [];
foreach ($profileContract as $code => [$stages, $checks]) {
    if (count(LaptopNpiTemplates::stagesForProfile($code)) !== $stages
        || count(LaptopNpiTemplates::allChecksForProfile($code)) !== $checks) {
        $profileBad[] = $code;
    }
}
lnpi_check('10 画像生命周期阶段数/检查数契约（12/67、6/35、5/29、6/38、5/31）', $profileBad === [], implode(',', $profileBad));
$minWs = 99;
$checksBad = [];
foreach (LaptopNpiTemplates::stagesForProfile('generic-global') as $stageCode) {
    $ws = [];
    foreach (LaptopNpiTemplates::checksFor('generic-global', $stageCode) as $check) {
        $ws[(string) $check['workstream']] = true;
        if (($check['role'] ?? '') === '' || ($check['name'] ?? '') === ''
            || ($check['workstream'] ?? '') === '' || !array_key_exists('required', $check)) {
            $checksBad[] = (string) ($check['code'] ?? '?');
        }
    }
    $minWs = min($minWs, count($ws));
}
lnpi_check('每阶段至少覆盖 3 个工作流（契约要求）', $minWs >= 3, 'min=' . $minWs);
lnpi_check('检查项模板字段完整（code/name/workstream/role/required/evidence）', $checksBad === [], implode(',', $checksBad));
$totalStages = 0;
$totalChecks = 0;
foreach ($programs as $program) {
    $pid = (string) $program['id'];
    $totalStages += count($engine->stages($pid));
    $totalChecks += count($engine->checks($pid));
}
lnpi_check('引擎按项目聚合阶段/检查数与快照一致（87/497）', $totalStages === 87 && $totalChecks === 497,
    $totalStages . '/' . $totalChecks);
$kpis = $engine->kpis();
$kpisExpected = ['programs' => 10, 'gates_ready' => 3, 'gates_blocked' => 7, 'checks_total' => 497,
    'verified' => 268, 'tasks_open' => 97, 'overdue' => 20, 'risks' => 5, 'compliance_gaps' => 96];
$kpisActual = [];
foreach ($kpisExpected as $key => $want) { $kpisActual[$key] = (int) ($kpis[$key] ?? -1); }
lnpi_check('引擎 kpis 核心口径（项目/门禁/检查/任务/风险/合规）', $kpisActual === $kpisExpected, json_encode($kpisActual));
lnpi_check('引擎 kpis 契约键齐全（含 by_workstream/by_stage/by_profile）',
    array_key_exists('by_workstream', $kpis) && count($kpis['by_workstream']) === 7
    && array_key_exists('by_stage', $kpis) && array_key_exists('by_profile', $kpis)
    && count(array_filter($kpis['by_profile'], static fn (int $n): bool => $n > 0)) === 10);
$summary = $loaded['summary'];
lnpi_check('PageData summary 与引擎 kpis 核心口径一致',
    (int) $summary['programs'] === (int) $kpis['programs']
    && (int) $summary['gates_ready'] === (int) $kpis['gates_ready']
    && (int) $summary['gates_blocked'] === (int) $kpis['gates_blocked']
    && (int) $summary['checks_total'] === (int) $kpis['checks_total']
    && (int) $summary['verified'] === (int) $kpis['verified']);

// ---------------------------------------------------------------- 2. 引擎门禁/指导/工作流契约
$gateKeys = ['stage', 'label', 'ready', 'score', 'required', 'verified', 'waived', 'blockers', 'warnings', 'by_workstream', 'decision_hint'];
$gateBad = [];
$readyCount = 0;
foreach ($programs as $program) {
    $pid = (string) $program['id'];
    $stage = (string) $program['current_stage'];
    $gate = $engine->gateReadiness($pid, $stage);
    if (array_keys($gate) !== $gateKeys) { $gateBad[] = $pid . '(keys)'; continue; }
    $expectedScore = max(0, min(100, 100 - 10 * count($gate['blockers']) - 5 * count($gate['warnings'])));
    if ((int) $gate['score'] !== $expectedScore) { $gateBad[] = $pid . '(score)'; }
    if ((bool) $gate['ready'] !== ($gate['blockers'] === [])) { $gateBad[] = $pid . '(ready)'; }
    if ($gate['ready']) { $readyCount++; }
}
lnpi_check('10 项目 gateReadiness 契约键/评分公式/ready 与 blockers 一致', $gateBad === [], implode(',', $gateBad));
lnpi_check('kpis.gates_ready 与逐项目门禁就绪数一致', (int) $kpis['gates_ready'] === $readyCount);
$guidance = $engine->guidance('2');
lnpi_check('guidance 契约键齐全（下一步/阻断/风险/逾期/合规/推荐决策/owner 焦点）',
    array_keys($guidance) === ['next_actions', 'blockers', 'risks', 'overdue_tasks', 'compliance_gaps', 'recommended_decision', 'owner_focus']);
$wsReadiness = $engine->workstreamReadiness('2');
$wsCodes = array_map(static fn (array $row): string => (string) ($row['workstream'] ?? ''), $wsReadiness);
$expectedWsCodes = array_keys(LaptopNpiTemplates::WORKSTREAMS);
sort($wsCodes);
sort($expectedWsCodes);
lnpi_check('workstreamReadiness 覆盖 7 工作流（product_design→service）', count($wsReadiness) === 7
    && $wsCodes === $expectedWsCodes, implode(',', $wsCodes));

// ---------------------------------------------------------------- 3. 迁移/仓储静态安全
$ddl = (string) file_get_contents(PLATFORM_PATH . '/database/130_laptop_npi.sql');
preg_match_all('/CREATE TABLE IF NOT EXISTS\s+([a-z0-9_]+)/i', $ddl, $tables);
$expectedTables = ['sc_laptop_npi_template', 'sc_laptop_npi_program', 'sc_laptop_npi_stage', 'sc_laptop_npi_check',
    'sc_laptop_npi_task', 'sc_laptop_npi_risk', 'sc_laptop_npi_decision', 'sc_laptop_npi_event'];
lnpi_check('130 迁移 8 张表均为 CREATE TABLE IF NOT EXISTS', ($tables[1] ?? []) === $expectedTables, implode(',', $tables[1] ?? []));
lnpi_check('130 迁移无外键/级联/删除/truncate/drop/alter',
    preg_match('/\b(FOREIGN\s+KEY|REFERENCES|ON\s+DELETE|DELETE|TRUNCATE|DROP|ALTER)\b/i', $ddl) === 0);
lnpi_check('130 唯一键/索引覆盖（program_no/stage/check/task/risk 等）',
    (static function (string $sql): bool {
        foreach (['uk_laptop_npi_template_code', 'uk_laptop_npi_program_no', 'uk_laptop_npi_stage',
                     'uk_laptop_npi_check', 'uk_laptop_npi_task', 'idx_laptop_npi_program_profile',
                     'idx_laptop_npi_task_status', 'idx_laptop_npi_risk_severity', 'idx_laptop_npi_event_program'] as $key) {
            if (!str_contains($sql, $key)) { return false; }
        }
        return true;
    })($ddl));
$repoSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoLaptopNpiRepository.php');
$repoMethods = ['createProgram', 'programs', 'findProgram', 'stages', 'checks', 'tasks', 'risks', 'decisions',
    'events', 'templates', 'summary', 'submitStage', 'decideStage', 'updateCheck', 'updateTask', 'createTask',
    'updateRisk', 'createRisk'];
$repoMissing = array_values(array_filter($repoMethods, static fn (string $m): bool => !str_contains($repoSrc, 'function ' . $m . '(')));
lnpi_check('仓储契约方法齐全且无 DELETE/DROP/TRUNCATE', $repoMissing === []
    && preg_match('/\b(DELETE|TRUNCATE|DROP)\b/i', $repoSrc) === 0, implode(',', $repoMissing));

// ---------------------------------------------------------------- 4. Router / RBAC 契约（静态）
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
preg_match_all("~'(/laptop-npi[^']*)'\\s*=>\\s*\\[\\s*'view'\\s*=>~", $router, $getRoutes);
$getRouteList = $getRoutes[1] ?? [];
lnpi_check('7 条 NPI GET 路由齐全', $getRouteList === ['/laptop-npi', '/laptop-npi/programs', '/laptop-npi/programs/{id}',
    '/laptop-npi/templates', '/laptop-npi/readiness', '/laptop-npi/knowledge', '/laptop-npi/integration'],
    implode(',', $getRouteList));
lnpi_check('7 条 NPI GET 路由权限均为 npi.view',
    substr_count($router, "'permission' => 'npi.view'") >= 7);
preg_match_all("~case '(/laptop-npi/[^']+)':~", $router, $postCases);
$postList = array_values(array_unique($postCases[1] ?? []));
sort($postList);
$expectedPosts = ['/laptop-npi/check', '/laptop-npi/programs', '/laptop-npi/risk', '/laptop-npi/stage/decide',
    '/laptop-npi/stage/submit', '/laptop-npi/task', '/laptop-npi/templates/copy'];
sort($expectedPosts);
lnpi_check('7 条 NPI POST 分支齐全', $postList === $expectedPosts, implode(',', $postList));
$guardPos = strpos($router, "str_starts_with(\$path, '/laptop-npi/') && \$method === 'POST'");
$guardBlock = $guardPos !== false ? router_slice($router, "str_starts_with(\$path, '/laptop-npi/') && \$method === 'POST'", ["if (\$path === '/files' && \$method === 'POST')"]) : '';
lnpi_check('router_slice 边界提取不越界',
    $guardBlock !== '' && !str_contains($guardBlock, "if (\$path === '/files' && \$method === 'POST')")
    && router_slice("aaa START bbb END ccc", 'START', ['END']) === 'START bbb '
    && router_has_ordered('a X b Y c', ['X', 'Y']) === true
    && router_has_ordered('a Y b X c', ['X', 'Y']) === false
    && router_has_ordered('a X c', ['X', 'Y']) === false);
lnpi_check('NPI POST 守卫含登录+CSRF+npi.manage 且模板复制需 npi.admin',
    $guardBlock !== '' && str_contains($guardBlock, 'Auth::check()')
    && str_contains($guardBlock, "hash_equals(Cui::csrf(), \$token)")
    && str_contains($guardBlock, "Auth::can('npi.manage')")
    && str_contains($guardBlock, "Auth::can('npi.admin')")
    && str_contains($guardBlock, "str_starts_with(\$redirect, '/laptop-npi')"));
$rbac = (string) file_get_contents(PLATFORM_PATH . '/app/Security/Rbac.php');
$authSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Security/Auth.php');
lnpi_check('RBAC/Auth：npi 角色 view+manage、npi@demo 账号、rd 含 npi.view、admin 通配',
    preg_match("/'npi'\\s*=>\\s*\\[[^\\]]*npi\\.view[^\\]]*npi\\.manage/", $rbac) === 1
    && str_contains($authSrc, "'npi@demo' => ['name' => '林 NPI', 'role' => 'npi']")
    && preg_match("/'rd'\\s*=>\\s*\\[[^\\]]*npi\\.view/", $rbac) === 1
    && preg_match("/'admin'\\s*=>\\s*\\[\\s*'\\*'/", $rbac) === 1);

// ---------------------------------------------------------------- 5. 只读集成（SQLite + 页面映射）
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_material (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)');
$pdo->exec('CREATE TABLE sc_bom (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER)');
$pdo->exec('CREATE TABLE sc_bom_line (id INTEGER PRIMARY KEY AUTOINCREMENT, bom_id INTEGER)');
$pdo->exec('CREATE TABLE sc_demand (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER)');
$pdo->exec('CREATE TABLE sc_contract (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER)');
$pdo->exec('CREATE TABLE sc_project (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)');
$pdo->exec('CREATE TABLE sc_task (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE sc_issue (id INTEGER PRIMARY KEY AUTOINCREMENT, state TEXT, severity TEXT, priority TEXT, source_ref_type TEXT, source_ref_id TEXT)');
$pdo->exec("INSERT INTO sc_material (name) VALUES ('M1'),('M2')");
$pdo->exec('INSERT INTO sc_bom (project_id) VALUES (1),(1)');
$pdo->exec('INSERT INTO sc_bom_line (bom_id) VALUES (1),(1),(2)');
$pdo->exec('INSERT INTO sc_demand (project_id) VALUES (1)');
$pdo->exec('INSERT INTO sc_contract (project_id) VALUES (1)');
$pdo->exec("INSERT INTO sc_project (name) VALUES ('P1')");
$pdo->exec("INSERT INTO sc_task (project_id,status) VALUES (1,'open'),(1,'done')");
$pdo->exec("INSERT INTO sc_issue (state,severity,priority,source_ref_type,source_ref_id) VALUES ('open','blocker','normal','project','1')");
$svc = new RndIntegrationService($pdo);
$overview = $svc->overview();
lnpi_check('RndIntegrationService::overview 9 键只读计数（SQLite）',
    array_keys($overview) === ['materials', 'boms', 'demands', 'contracts', 'projects', 'tasks', 'tasks_open', 'issues', 'issues_open']
    && $overview['materials'] === 2 && $overview['boms'] === 2);
lnpi_check('RndIntegrationService::forProject 计数与 signals 只读',
    ($svc->forProject(1)['project']['id'] ?? 0) === 1
    && $svc->forProject(1)['bom_count'] === 2 && $svc->forProject(1)['bom_line_count'] === 3
    && $svc->forProject(1)['task_total'] === 2
    && $svc->signalsForProject(1) === ['open_blockers' => 1, 'open_issues' => 1]);
$v2Loaded = RndProgramPageData::engine();
$demoIntegration = (array) ($v2Loaded['integration'] ?? []);
$int = lnpi_render('/laptop-npi/integration');
lnpi_check('NPI 集成页 8 映射/深链/只读边界且计数与演示集成快照一致',
    lnpi_rows(lnpi_section($int['html'], '<h2>只读映射</h2>')) === 8
    && lnpi_rows(lnpi_section($int['html'], '<h2>深链清单</h2>')) >= 8
    && str_contains($int['html'], '集成边界')
    && lnpi_kpi($int['html'], '物料主数据') === (string) (int) ($demoIntegration['materials'] ?? -1)
    && lnpi_kpi($int['html'], 'BOM 版本') === (string) (int) ($demoIntegration['boms'] ?? -1)
    && lnpi_kpi($int['html'], '任务') === (string) (int) ($demoIntegration['tasks'] ?? -1));

// ---------------------------------------------------------------- 6. 筛选 / 数据对账 / 既有页回归
$dashLenovo = lnpi_render('/laptop-npi?profile=lenovo');
lnpi_check('驾驶舱 ?profile=lenovo 收敛 1 项目且门禁队列 1 行',
    lnpi_kpi($dashLenovo['html'], 'NPI 项目') === '1'
    && lnpi_rows(lnpi_section($dashLenovo['html'], '<h3>门禁队列</h3>')) === 1);
$listApple = lnpi_render('/laptop-npi/programs?profile=apple');
lnpi_check('项目列表 ?profile=apple 收敛 1 行且选中', lnpi_rows(lnpi_section($listApple['html'], 'NPI 项目列表')) === 1
    && str_contains($listApple['html'], 'value="apple" selected'));
$rd1 = lnpi_render('/laptop-npi/readiness?program=1');
lnpi_check('就绪总览 ?program=1 参数被接受且选中（行数/KPI 口径缺陷见矩阵 V-30-1）',
    $rd1['code'] === 200 && str_contains($rd1['html'], 'value="1" selected')
    && str_contains($rd1['html'], '当前：NPI-2026-0001'));
$rdBad = lnpi_render('/laptop-npi/readiness?program=999&profile=zzz');
lnpi_check('就绪总览非法 project/profile 参数安全回退', $rdBad['code'] === 200
    && str_contains($rdBad['html'], '当前：全部项目'));

$tpl = lnpi_render('/laptop-npi/templates');
lnpi_check('模板中心数据契约（10 画像卡片/5 生命周期/8 市场合规/6 平台认证）',
    substr_count(lnpi_section($tpl['html'], '<h2>公司画像'), 'class="account-card"') === 10
    && lnpi_rows(lnpi_section($tpl['html'], '<h2>生命周期模型对比</h2>')) === 5
    && lnpi_rows(lnpi_section($tpl['html'], '<h2>合规矩阵（按市场）</h2>')) === 8
    && lnpi_rows(lnpi_section($tpl['html'], '<h2>平台认证（可选）</h2>')) === 6);
$kn = lnpi_render('/laptop-npi/knowledge');
lnpi_check('知识库 8 公司案例与标准/文档数据对账',
    lnpi_rows(lnpi_section($kn['html'], '<h2>8 家公司公开证据与流程画像</h2>')) === 8
    && substr_count($kn['html'], 'LAPTOP-NPI-') >= 3
    && str_contains($kn['html'], '行业标准与认证'));

$regressionPages = ['/materials', '/bom', '/projects', '/tasks', '/issues', '/rnd', '/rnd/final-items'];
$regressionBad = [];
foreach ($regressionPages as $path) {
    $r = lnpi_render($path);
    if ($r['code'] !== 200 || !str_contains($r['html'], '<html') || $r['fatal'] !== '' || str_contains($r['html'], 'Fatal error')) {
        $regressionBad[] = $path . '(code=' . $r['code'] . ')';
    }
}
lnpi_check('既有页面 200 回归（materials/bom/projects/tasks/issues/rnd/rnd/final-items）', $regressionBad === [], implode(',', $regressionBad));

// RBAC 运行时：rd 角色仅 view、buyer 无 npi.view、npi 角色可 manage
Auth::logout();
Auth::attempt('rd@demo', 'demo123');
$rdView = lnpi_render('/laptop-npi');
lnpi_check('rd 角色（含 npi.view）可读 NPI 驾驶舱、无 npi.manage', $rdView['code'] === 200
    && Auth::can('npi.view') && !Auth::can('npi.manage'));
Auth::logout();
Auth::attempt('buyer@demo', 'demo123');
lnpi_check('buyer 无 npi.view（驾驶舱 403）', lnpi_render('/laptop-npi')['code'] === 403);
Auth::logout();
Auth::attempt('npi@demo', 'demo123');
lnpi_check('npi@demo 角色 view+manage 且非 npi.admin', Auth::can('npi.view') && Auth::can('npi.manage') && !Auth::can('npi.admin'));
Auth::logout();
Auth::attempt('admin@demo', 'demo123');

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
ob_end_flush();
exit($fail === 0 ? 0 : 1);

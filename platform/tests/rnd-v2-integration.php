<?php
declare(strict_types=1);

/**
 * 研发管理系统 v2 · 系统集成与回归 独立验收测试（QA 编写，不复用交付方测试断言）。
 *
 * 覆盖：
 * - RndIntegrationService::overview() 9 键与 SQLite 最小表真实计数；
 * - forProject() 单项目计数（BOM/行/BOM 需求/合同/任务）+ 空项目/缺表降级；
 * - 既有商业/物料页面 200 冒烟：/materials、/bom、/projects、/supply-chain、/tasks、/issues；
 * - 程序详情系统融合面板与 6 个深链；集成页 8 模块计数与深链；
 * - v1 R&D 页面与 v2 新增页面共存不回归；角色权限守卫。
 *
 * 用法：php material/platform/tests/rnd-v2-integration.php
 * 退出码：0 = 全部通过；1 = 有失败。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

ob_start();

$pass = 0;
$fail = 0;
function v2i_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

/** @return array{html:string,code:int,fatal:string} */
function v2i_render(string $path, string $method = 'GET', array $post = []): array
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $path;
    $_GET = [];
    if ($method === 'GET' && str_contains($path, '?')) {
        parse_str((string) parse_url($path, PHP_URL_QUERY), $_GET);
    }
    $_POST = $post;
    http_response_code(200);
    ob_start();
    $fatal = '';
    try { CuiRouter::dispatch(); } catch (Throwable $t) { $fatal = $t->getMessage(); }
    $html = (string) ob_get_clean();
    return ['html' => $html, 'code' => http_response_code(), 'fatal' => $fatal];
}

echo '研发管理系统 v2 · 系统集成与回归测试 · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- SQLite 夹具
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_material (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)');
$pdo->exec('CREATE TABLE sc_bom (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER)');
$pdo->exec('CREATE TABLE sc_bom_line (id INTEGER PRIMARY KEY AUTOINCREMENT, bom_id INTEGER)');
$pdo->exec('CREATE TABLE sc_demand (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER)');
$pdo->exec('CREATE TABLE sc_contract (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER)');
$pdo->exec('CREATE TABLE sc_project (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)');
$pdo->exec('CREATE TABLE sc_task (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE sc_issue (id INTEGER PRIMARY KEY AUTOINCREMENT, state TEXT)');
$pdo->exec("INSERT INTO sc_material (name) VALUES ('M-1'),('M-2'),('M-3')");
$pdo->exec('INSERT INTO sc_bom (project_id) VALUES (1),(1),(2)');
$pdo->exec('INSERT INTO sc_bom_line (bom_id) VALUES (1),(1),(2),(2)');
$pdo->exec('INSERT INTO sc_demand (project_id) VALUES (1),(2)');
$pdo->exec('INSERT INTO sc_contract (project_id) VALUES (1)');
$pdo->exec("INSERT INTO sc_project (name) VALUES ('项目一'),('项目二')");
$pdo->exec("INSERT INTO sc_task (project_id,status) VALUES (1,'open'),(1,'done'),(1,'cancelled'),(2,'open')");
$pdo->exec("INSERT INTO sc_issue (state) VALUES ('open'),('closed'),('open')");

$svc = new RndIntegrationService($pdo);
$overview = $svc->overview();
$overviewKeys = ['materials', 'boms', 'demands', 'contracts', 'projects', 'tasks', 'tasks_open', 'issues', 'issues_open'];
v2i_check('overview() 返回契约 9 键（顺序固定）', array_keys($overview) === $overviewKeys, implode(',', array_keys($overview)));
v2i_check('overview() 计数正确（物料3/BOM3/需求2/合同1/项目2/任务4/未完成2/问题3/未关闭2）',
    $overview['materials'] === 3 && $overview['boms'] === 3 && $overview['demands'] === 2
    && $overview['contracts'] === 1 && $overview['projects'] === 2 && $overview['tasks'] === 4
    && $overview['tasks_open'] === 2 && $overview['issues'] === 3 && $overview['issues_open'] === 2,
    json_encode($overview, JSON_UNESCAPED_UNICODE));

$emptySvc = new RndIntegrationService(new PDO('sqlite::memory:'));
$emptyOverview = $emptySvc->overview();
v2i_check('缺表时 overview() 降级全 0 且不抛异常（8 表白名单）',
    array_sum($emptyOverview) === 0 && array_keys($emptyOverview) === $overviewKeys,
    json_encode($emptyOverview, JSON_UNESCAPED_UNICODE));

$byProject = $svc->forProject(1);
$byProjectKeys = ['project', 'bom_count', 'bom_line_count', 'demand_count', 'contract_count',
    'task_open', 'task_total', 'issue_open', 'issue_total'];
v2i_check('forProject(1) 返回契约 9 键', array_keys($byProject) === $byProjectKeys, implode(',', array_keys($byProject)));
v2i_check('forProject(1) 项目 BOM/行/需求/合同/任务计数正确',
    is_array($byProject['project']) && (int) $byProject['project']['id'] === 1
    && $byProject['bom_count'] === 2 && $byProject['bom_line_count'] === 4
    && $byProject['demand_count'] === 1 && $byProject['contract_count'] === 1
    && $byProject['task_total'] === 3 && $byProject['task_open'] === 1,
    json_encode($byProject, JSON_UNESCAPED_UNICODE));
v2i_check('forProject(1) 问题计数按系统级口径（契约说明：sc_issue 无 project_id）',
    $byProject['issue_total'] === 3 && $byProject['issue_open'] === 2);
$nullProject = $svc->forProject(null);
v2i_check('forProject(null) 项目为空且计数全 0',
    $nullProject['project'] === null && array_sum($nullProject) === 0);
$missingProject = $svc->forProject(999);
v2i_check('forProject(999) 不存在项目返回 project=null 且计数全 0',
    $missingProject['project'] === null && $missingProject['bom_count'] === 0
    && $missingProject['task_total'] === 0 && $missingProject['issue_total'] === 3);

// 白名单与只读约束（静态）
$svcSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Data/RndIntegrationService.php');
$requiredTables = ['sc_material', 'sc_bom', 'sc_bom_line', 'sc_demand', 'sc_contract',
    'sc_project', 'sc_task', 'sc_issue'];
$tableMissing = array_values(array_filter($requiredTables, static fn (string $t): bool => !str_contains($svcSrc, $t)));
v2i_check('集成服务表名白名单 8 张齐全且无 DELETE/UPDATE/INSERT',
    $tableMissing === [] && preg_match('/\b(DELETE|UPDATE|INSERT|TRUNCATE|DROP|ALTER)\b/i', $svcSrc) === 0,
    implode(',', $tableMissing));

// ---------------------------------------------------------------- 页面渲染
putenv('AUTH_SOURCE=demo');
Auth::logout();
v2i_check('admin@demo 登录成功', Auth::attempt('admin@demo', 'demo123'));

$regressionPages = ['/materials', '/bom', '/projects', '/supply-chain', '/tasks', '/issues'];
$regressionBad = [];
foreach ($regressionPages as $path) {
    $r = v2i_render($path);
    if ($r['code'] !== 200 || !str_contains($r['html'], '<html') || $r['fatal'] !== '' || str_contains($r['html'], 'Fatal error')) {
        $regressionBad[] = $path . '(code=' . $r['code'] . ')';
    }
}
v2i_check('既有商业/物料/供应链页面 200 回归（6 页）', $regressionBad === [], implode(',', $regressionBad));

$v1Pages = [
    '/rnd/requirements' => ['需求池', 'action="/rnd/requirements/transition"'],
    '/rnd/releases' => ['发布管理', '就绪'],
];
$v1Bad = [];
foreach ($v1Pages as $path => $must) {
    $r = v2i_render($path);
    foreach ($must as $needle) {
        if ($r['code'] !== 200 || !str_contains($r['html'], $needle)) { $v1Bad[] = $path . '(' . $needle . ')'; }
    }
}
v2i_check('v1 R&D 页面未回归（需求池/发布管理）', $v1Bad === [], implode(',', $v1Bad));

$dash = v2i_render('/rnd');
v2i_check('v1/v2 驾驶舱共存（v1 需求数 + v2 研发程序数）',
    $dash['code'] === 200 && str_contains($dash['html'], '研发项目数') && str_contains($dash['html'], '研发程序数')
    && str_contains($dash['html'], '研发程序概览（v2）'));

$programs = v2i_render('/rnd/programs');
v2i_check('v2 程序列表 200 且含 4 行业演示程序',
    $programs['code'] === 200 && str_contains($programs['html'], '笔记本电脑')
    && str_contains($programs['html'], '手机') && str_contains($programs['html'], '汽车电子')
    && str_contains($programs['html'], '家用电器'));

$detail = v2i_render('/rnd/programs/1');
$links = ['/materials', '/bom', '/demands', '/projects', '/tasks', '/issues'];
$linkMissing = [];
foreach ($links as $link) {
    if (!str_contains($detail['html'], 'href="' . $link . '"')) { $linkMissing[] = $link; }
}
v2i_check('程序详情系统融合面板含 6 个既有系统深链', $detail['code'] === 200
    && str_contains($detail['html'], '系统融合') && $linkMissing === [], implode(',', $linkMissing));
v2i_check('程序详情保留 v2 驾驶舱区块（9 阶段/16×9 矩阵/门禁）',
    str_contains($detail['html'], '九阶段门禁') && str_contains($detail['html'], '16×9 研发职能矩阵')
    && str_contains($detail['html'], '当前阶段门禁'));

$integration = v2i_render('/rnd/integration');
$integrationBad = [];
foreach (['物料主数据', 'BOM 版本', '物料需求', '合同', '业务项目', '任务', '问题单', '研发程序'] as $label) {
    if (!str_contains($integration['html'], $label)) { $integrationBad[] = $label; }
}
foreach ($links as $link) {
    if (!str_contains($integration['html'], 'href="' . $link . '"')) { $integrationBad[] = 'link:' . $link; }
}
v2i_check('集成页 200 且 8 模块计数 + 6 深链齐全', $integration['code'] === 200
    && $integrationBad === [] && str_contains($integration['html'], '1280'), implode(',', $integrationBad));

// 页面数据装配：演示源与集成计数一致性
$loaded = RndProgramPageData::engine();
v2i_check('RndProgramPageData 无库回退演示（4 程序/16 职能/演示集成计数）',
    $loaded['demo'] === true && $loaded['integration']['materials'] === 1280
    && count($loaded['engine']->programs()) === 4
    && count(RndIndustryTemplates::DISCIPLINES) === 16);

// 程序详情深链计数与 program.project_id 关联（演示程序 1 ↔ 项目 1）
$file = PLATFORM_PATH . '/app/Data/RndProgramPageData.php';
$pageDataSrc = (string) file_get_contents($file);
v2i_check('程序页面数据演示快照含 project_id 关联与 4 行业',
    str_contains($pageDataSrc, "'project_id' => 1") && $pageDataSrc !== ''
    && (static function (): bool {
        $loaded = RndProgramPageData::engine();
        $industries = array_map(static fn (array $p): string => (string) $p['industry'], $loaded['engine']->programs());
        return count(array_unique($industries)) === 4;
    })());

// ---------------------------------------------------------------- 权限守卫
Auth::logout();
Auth::attempt('buyer@demo', 'demo123');
$buyer = v2i_render('/rnd/integration');
v2i_check('buyer 无 rnd.view 访问集成页返回 403', $buyer['code'] === 403);
Auth::logout();
$guest = v2i_render('/rnd/programs/1');
v2i_check('未登录访问程序详情被拦截（302/空响应）', $guest['code'] === 302 && $guest['html'] === '');

// 既有页面同样受既有权限守卫（admin 可访问，guest 重定向）
Auth::logout();
$guestMaterials = v2i_render('/materials');
v2i_check('未登录访问 /materials 被既有登录守卫拦截（非 200 正文）',
    $guestMaterials['code'] !== 200 || $guestMaterials['html'] === '', 'code=' . $guestMaterials['code']);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
ob_end_flush();
exit($fail === 0 ? 0 : 1);

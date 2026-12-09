<?php
declare(strict_types=1);
/**
 * 任务中心项目关联/过滤/权限接线契约（demo 模式，不连库）。
 */
putenv('AUTH_SOURCE=demo');
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();

$pass = 0;
$fail = 0;
function tpw_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
function tpw_render(string $path): array
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_GET = [];
    if (str_contains($path, '?')) {
        parse_str((string) parse_url($path, PHP_URL_QUERY), $_GET);
    }
    $_POST = [];
    ob_start();
    $fatal = '';
    try { CuiRouter::dispatch(); } catch (Throwable $e) { $fatal = $e->getMessage(); }
    return ['html' => (string) ob_get_clean(), 'code' => http_response_code(), 'fatal' => $fatal];
}

foreach (['buyer', 'seller', 'qc', 'finance', 'rd', 'npi'] as $role) {
    tpw_check('角色 ' . $role . ' 具备 task.view', Rbac::can($role, 'task.view'));
}

Auth::attempt('rd@demo', 'demo123');
$rdTasks = tpw_render('/tasks');
tpw_check('rd 可访问任务中心且含项目筛选', $rdTasks['fatal'] === '' && str_contains($rdTasks['html'], 'name="project_id"'));
Auth::attempt('npi@demo', 'demo123');
$npiTasks = tpw_render('/tasks');
tpw_check('npi 可访问任务中心', $npiTasks['fatal'] === '' && str_contains($npiTasks['html'], '任务计划中心'));

Auth::logout();
$guestTasks = tpw_render('/tasks');
tpw_check('guest 访问任务中心被重定向', $guestTasks['fatal'] === '' && !str_contains($guestTasks['html'], '任务计划中心'));

Auth::attempt('admin@demo', 'demo123');
$rndTaskPage = tpw_render('/rnd/programs/1');
tpw_check('R&D 程序任务卡带项目过滤深链', $rndTaskPage['fatal'] === '' && str_contains($rndTaskPage['html'], '/tasks?project_id=1'));
$npiTaskPage = tpw_render('/laptop-npi/programs/1');
tpw_check('NPI 程序任务卡带项目过滤深链', $npiTaskPage['fatal'] === '' && str_contains($npiTaskPage['html'], '/tasks?project_id=1'));
$badFilter = tpw_render('/tasks?project_id=abc');
tpw_check('非法 project_id 不 500', $badFilter['fatal'] === '' && $badFilter['html'] !== '');
$quickFilter = tpw_render('/tasks?mine=1&blocked=1&due=overdue');
$tasksSrc = (string) file_get_contents(PLATFORM_PATH . '/views/pages/tasks.php');
tpw_check('我的/阻塞/逾期组合筛选不 500 且有入口', $quickFilter['fatal'] === '' && str_contains($quickFilter['html'], 'My tasks')
    && str_contains($tasksSrc, 'TaskPlanner') && str_contains($tasksSrc, '$ownerFilter'));
tpw_check('任务表展示依赖详情', str_contains($tasksSrc, 'dependencyDetails') && str_contains($tasksSrc, '$depLabel'));
tpw_check('任务筛选有 aria-label', str_contains($tasksSrc, 'aria-label="Project filter"')
    && str_contains($tasksSrc, 'aria-label="Status filter"'));
tpw_check('任务筛选 label 关联控件', str_contains($tasksSrc, 'for="task-project-filter"')
    && str_contains($tasksSrc, 'id="task-project-filter"') && str_contains($tasksSrc, 'for="task-status-filter"'));
tpw_check('mine 筛选在 uid 赋值后计算且 id 唯一', str_contains($tasksSrc, "if(Auth::check()){\$uid=(int)(Auth::user()['id']??0);}\n\$ownerFilter=")
    && substr_count($tasksSrc, 'id="task-project-filter"') === 1
    && substr_count($tasksSrc, 'id="task-new-project-filter"') === 1
    && str_contains($tasksSrc, 'name="mine" value='));
tpw_check('依赖未完成时完成按钮禁用', str_contains($tasksSrc, '$taskDepBlocked')
    && str_contains($tasksSrc, 'Blocked by incomplete dependencies')
    && str_contains($tasksSrc, '$taskAction'));
$taskRouterSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
tpw_check('完成前置校验未完成依赖', str_contains($taskRouterSrc, 'incompleteDependencies')
    && str_contains($taskRouterSrc, '依赖未完成，不能标记完成'));
tpw_check('依赖列含未完成标记与标题 tooltip', str_contains($tasksSrc, '$depMark') && str_contains($tasksSrc, 'title="')
    && str_contains($tasksSrc, 'incomplete dependency'));

echo PHP_EOL . 'task-project-wiring 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
ob_end_flush();
exit($fail === 0 ? 0 : 1);

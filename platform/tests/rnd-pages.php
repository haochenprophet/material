<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

// 整测输出先缓冲：避免 header()/http_response_code() 在 CLI 下因已输出而告警，
// 同时保证 302/403 断言可读取真实状态码。
ob_start();

$pass = 0;
$fail = 0;
function rp_page_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

/** @return string */
function rp_page_render(string $path, string $method = 'GET', array $post = []): string
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $path;
    $_GET = [];
    $_POST = $post;
    http_response_code(200);
    ob_start();
    CuiRouter::dispatch();
    return (string) ob_get_clean();
}

echo '研发管理页面 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

putenv('AUTH_SOURCE=demo');
rp_page_check('admin 登录', Auth::attempt('admin@demo', 'demo123'));

$pageData = RndPageData::engine();
rp_page_check('无库时数据来源标记为 demo_not_configured',
    ($pageData['source'] ?? '') === 'demo_not_configured' && ($pageData['demo'] ?? false) === true);

$dashboard = rp_page_render('/rnd');
rp_page_check('驾驶舱渲染完整 HTML', str_contains($dashboard, '<html') && str_contains($dashboard, '</html>'));
rp_page_check('驾驶舱展示演示横幅', str_contains($dashboard, '演示数据 · 数据库未配置'));
rp_page_check('驾驶舱含研发标题', str_contains($dashboard, '研发驾驶舱'));
rp_page_check('驾驶舱含项目健康表', str_contains($dashboard, '研发项目数') || str_contains($dashboard, '需关注项目'));
rp_page_check('驾驶舱含阶段门矩阵', str_contains($dashboard, '阶段门矩阵'));
rp_page_check('驾驶舱含最近留痕', str_contains($dashboard, '最新研发留痕') || str_contains($dashboard, '最近 5 条研发留痕'));

$projects = rp_page_render('/rnd/projects');
rp_page_check('项目列表含立项表单', str_contains($projects, 'action="' . Cui::url('/rnd/projects') . '"'));
rp_page_check('立项表单带 CSRF', str_contains($projects, 'name="_csrf"'));
rp_page_check('项目列表含演示项目', str_contains($projects, '智能网关 NPI'));

$detail = rp_page_render('/rnd/projects/1');
rp_page_check('项目详情命中演示项目', str_contains($detail, '智能网关 NPI'));
rp_page_check('项目详情含阶段门', str_contains($detail, '阶段门'));
rp_page_check('项目详情含需求清单', str_contains($detail, '需求'));
rp_page_check('项目详情含发布就绪度', str_contains($detail, '发布就绪度'));

$missing = rp_page_render('/rnd/projects/9999');
rp_page_check('不存在项目渲染空态', str_contains($missing, '项目不存在'));
rp_page_check('不存在项目不抛致命错误', !str_contains($missing, 'Fatal error'));

foreach ([
    '/rnd/requirements' => '需求池',
    '/rnd/defects' => '缺陷管理',
    '/rnd/iterations' => '迭代管理',
    '/rnd/releases' => '发布管理',
    '/rnd/metrics' => '研发度量',
] as $path => $label) {
    $html = rp_page_render($path);
    rp_page_check($label . '页面渲染', str_contains($html, $label));
    rp_page_check($label . '子导航命中当前页', str_contains($html, 'class="issue-tab active"') && str_contains($html, 'aria-current="page"'));
}

$requirements = rp_page_render('/rnd/requirements');
rp_page_check('需求页含迁移表单', str_contains($requirements, '/rnd/requirements/transition') && str_contains($requirements, 'name="to"'));
$defects = rp_page_render('/rnd/defects');
rp_page_check('缺陷页含严重级徽标', str_contains($defects, '阻断') && str_contains($defects, '严重'));
$releases = rp_page_render('/rnd/releases');
rp_page_check('发布页含就绪度分数', str_contains($releases, '满分 100') || str_contains($releases, '/ 100'));
$metrics = rp_page_render('/rnd/metrics');
rp_page_check('度量页含 velocity', str_contains($metrics, 'velocity') || str_contains($metrics, 'Velocity'));

$sidebar = CuiSidebar::render('rnd', 'admin');
rp_page_check('后台侧栏含研发管理分组', str_contains($sidebar, '研发管理') && str_contains($sidebar, '/rnd'));
rp_page_check('侧栏研发入口高亮', str_contains($sidebar, 'aria-current="page"'));

// 未登录访问：应 302 到登录（CLI 下 header 不发送，但输出应为空）
Auth::logout();
$guest = rp_page_render('/rnd');
rp_page_check('未登录访问 /rnd 被拦截', $guest === '');

// 已登录但无 CSRF 的写操作应 403
Auth::attempt('admin@demo', 'demo123');
rp_page_render('/rnd/projects', 'POST', ['name' => '测试项目']);
rp_page_check('缺少 CSRF 的写操作返回 403', http_response_code() === 403);

// 演示模式下合法写操作给出明确错误（数据库未配置）
$csrf = Cui::csrf();
rp_page_render('/rnd/projects', 'POST', ['_csrf' => $csrf, 'name' => '测试项目', 'project_type' => 'npi', 'stage' => 'concept', 'owner' => '测试']);
rp_page_check('演示模式写入提示需要数据库', (string) Cui::flash('rnd_error') !== '');

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
ob_end_flush();
exit($fail === 0 ? 0 : 1);

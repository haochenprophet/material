<?php
declare(strict_types=1);

/**
 * 研发管理系统 v2 · 程序域页面/路由 独立验收测试（QA 编写，不复用交付方测试断言）。
 *
 * 覆盖：
 * - 4 个新页面 + v2 升级驾驶舱：/rnd、/rnd/programs、/rnd/programs/{id}、/rnd/disciplines、/rnd/integration；
 * - 主菜单 /rnd 入口、程序子导航 aria-current、演示横幅、未知程序空态、行业筛选；
 * - 16 职能/9 阶段/16×9 矩阵（10 列表头 / 16 数据行 / 不适用单元数与模板一致）；
 * - 门禁就绪度面板与签核表单、CSRF 存在性与运行时拦截、演示模式写保护；
 * - 角色权限（admin/rd/buyer/guest）与页面静态约束（只经 RndProgramPageData、无裸输出）。
 *
 * 用法：php material/platform/tests/rnd-program-pages.php
 * 退出码：0 = 全部通过；1 = 有失败。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

ob_start();

$pass = 0;
$fail = 0;
function v2p_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

/** @return array{html:string,code:int,fatal:string} */
function v2p_render(string $path, string $method = 'GET', array $post = []): array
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

/** 提取指定 nav 块内 active 数 / aria-current 数。 @return array{active:int,current:int,href:string} */
function v2p_nav_state(string $html, string $navClass): array
{
    if (preg_match('~<nav class="' . preg_quote($navClass, '~') . '".*?</nav>~s', $html, $m) !== 1) {
        return ['active' => -1, 'current' => -1, 'href' => ''];
    }
    $nav = $m[0];
    preg_match_all('~class="issue-tab active"~', $nav, $act);
    preg_match_all('~aria-current="page"~', $nav, $cur);
    preg_match('~<a class="issue-tab active" href="([^"]+)"~', $nav, $href);
    return ['active' => count($act[0]), 'current' => count($cur[0]), 'href' => $href[1] ?? ''];
}

function v2p_section(string $html, string $start, string $end): string
{
    $pos = strpos($html, $start);
    if ($pos === false) { return ''; }
    $stop = strpos($html, $end, $pos);
    if ($stop === false) { return substr($html, $pos); }
    return substr($html, $pos, $stop - $pos);
}

echo '研发管理系统 v2 · 程序域页面测试 · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 登录与基础
putenv('AUTH_SOURCE=demo');
v2p_check('admin@demo 登录成功', Auth::attempt('admin@demo', 'demo123'));

$dash = v2p_render('/rnd');
v2p_check('/rnd 渲染完整 HTML 且无致命错误', $dash['code'] === 200 && str_contains($dash['html'], '<html')
    && $dash['fatal'] === '', 'code=' . $dash['code'] . ' len=' . strlen($dash['html']));
v2p_check('/rnd 同时含 v1 交付子导航与 v2 程序子导航',
    str_contains($dash['html'], 'class="issue-tabs rnd-tabs"') && str_contains($dash['html'], 'class="issue-tabs rnd-program-tabs"'));
v2p_check('/rnd 含 v2 驾驶舱四区块（行业组合/9 阶段漏斗/门禁队列/职能负载 TOP）',
    str_contains($dash['html'], '研发程序概览（v2）') && str_contains($dash['html'], '行业组合')
    && str_contains($dash['html'], '9 阶段漏斗') && str_contains($dash['html'], '门禁队列')
    && str_contains($dash['html'], '职能负载 TOP'));
v2p_check('/rnd 保留 v1 KPI 并新增 v2 KPI', str_contains($dash['html'], '研发项目数') && str_contains($dash['html'], '研发程序数')
    && str_contains($dash['html'], '阶段门矩阵'));
v2p_check('/rnd 接入研发×物料统一搜索', str_contains($dash['html'], 'name="scope" value="rnd"') && str_contains($dash['html'], '/search/all') && str_contains($dash['html'], '搜索研发程序 / 项目 / 需求 / 缺陷 / 物料 / BOM'));
$navDash = v2p_nav_state($dash['html'], 'issue-tabs rnd-program-tabs');
v2p_check('/rnd 程序子导航当前页=驾驶舱（aria-current 唯一）', $navDash['active'] === 1 && $navDash['current'] === 1
    && str_ends_with($navDash['href'], '/rnd'), json_encode($navDash, JSON_UNESCAPED_UNICODE));
v2p_check('主菜单含 /rnd（研发管理）入口且当前高亮',
    str_contains($dash['html'], 'class="app-menu-item active" href="/rnd"') && str_contains($dash['html'], '研发管理'));
v2p_check('/rnd 演示横幅（演示数据 · 数据库未配置）', str_contains($dash['html'], '演示数据 · 数据库未配置'));

// ---------------------------------------------------------------- 程序列表
$programs = v2p_render('/rnd/programs');
v2p_check('/rnd/programs 渲染 200 完整 HTML 且无致命错误', $programs['code'] === 200
    && str_contains($programs['html'], '<html') && $programs['fatal'] === '', 'len=' . strlen($programs['html']));
$industryMissing = [];
foreach (RndIndustryTemplates::INDUSTRIES as $code => $label) {
    if (!str_contains($programs['html'], $label)) { $industryMissing[] = $code; }
}
v2p_check('程序列表含 4 行业筛选选项', $industryMissing === [], implode(',', $industryMissing));
$programNames = ['擎云 X1 旗舰超极本', '星曜 S9 折叠屏手机', '智驾域控制器 ADC-3', '云净空气净化器 A6'];
$nameMissing = array_values(array_filter($programNames, static fn (string $n): bool => !str_contains($programs['html'], $n)));
v2p_check('程序列表含 4 个行业演示程序', $nameMissing === [], implode(',', $nameMissing));
$formFields = ['industry', 'product_type', 'name', 'customer', 'pm_owner', 'start_date', 'target_date', 'budget_cents', 'project_id'];
$fieldMissing = array_values(array_filter($formFields, static fn (string $f): bool => !str_contains($programs['html'], 'name="' . $f . '"')));
v2p_check('立项表单 9 个契约字段齐全', $fieldMissing === [], implode(',', $fieldMissing));
v2p_check('立项表单带 CSRF 与返回路径', str_contains($programs['html'], 'name="_csrf"')
    && str_contains($programs['html'], 'name="return"') && str_contains($programs['html'], 'action="/rnd/programs"'));
$navPrograms = v2p_nav_state($programs['html'], 'issue-tabs rnd-program-tabs');
v2p_check('程序列表子导航当前页=研发程序', $navPrograms['active'] === 1 && $navPrograms['current'] === 1
    && str_ends_with($navPrograms['href'], '/rnd/programs'), json_encode($navPrograms, JSON_UNESCAPED_UNICODE));

$phone = v2p_render('/rnd/programs?industry=phone');
v2p_check('行业筛选 industry=phone 命中手机程序且排除笔记本程序',
    str_contains($phone['html'], '星曜 S9 折叠屏手机') && !str_contains($phone['html'], '擎云 X1 旗舰超极本')
    && str_contains($phone['html'], 'value="phone" selected'));
$badIndustry = v2p_render('/rnd/programs?industry=not-a-real-industry');
v2p_check('非法行业筛选参数安全降级（回到全部行业且无致命错误）',
    $badIndustry['code'] === 200 && $badIndustry['fatal'] === ''
    && str_contains($badIndustry['html'], '擎云 X1 旗舰超极本')
    && !str_contains($badIndustry['html'], 'value="not-a-real-industry" selected'));

// ---------------------------------------------------------------- 程序驾驶舱
$detail = v2p_render('/rnd/programs/1');
v2p_check('/rnd/programs/1 渲染 200 完整 HTML 且无致命错误', $detail['code'] === 200
    && str_contains($detail['html'], '<html') && $detail['fatal'] === '', 'len=' . strlen($detail['html']));
v2p_check('程序详情头部含编号/名称/行业', str_contains($detail['html'], 'RDP2-20260601-A1B2C')
    && str_contains($detail['html'], '擎云 X1 旗舰超极本') && str_contains($detail['html'], '笔记本电脑'));
$stepCount = preg_match_all('~<div class="service-step(?: sc-current)?">~', $detail['html'], $stepM);
v2p_check('九阶段步进条渲染 9 个阶段', $stepCount === 9 && str_contains($detail['html'], '九阶段门禁'), 'steps=' . $stepCount);
$phaseMissing = [];
foreach (RndIndustryTemplates::PHASE_LABELS as $label) {
    if (!str_contains($detail['html'], $label)) { $phaseMissing[] = $label; }
}
v2p_check('9 个阶段中文标签齐全', $phaseMissing === [], implode(',', $phaseMissing));
v2p_check('门禁就绪度面板含评分/签核/操作表单',
    str_contains($detail['html'], '当前阶段门禁') && str_contains($detail['html'], '评分')
    && str_contains($detail['html'], 'QA 签核') && str_contains($detail['html'], 'DQA 签核') && str_contains($detail['html'], 'CA 签核')
    && str_contains($detail['html'], 'action="/rnd/programs/submit"') && str_contains($detail['html'], 'action="/rnd/programs/decide"'));
$matrix = v2p_section($detail['html'], '16×9 研发职能矩阵', '当前阶段交付物');
$matrixRows = substr_count($matrix, '<tr>');
$matrixHeaders = preg_match_all('~<th scope="col">(.*?)</th>~', $matrix, $thM);
$naExpected = 16 * 9;
foreach (RndIndustryTemplates::PHASES as $phase) {
    $naExpected -= count(RndIndustryTemplates::disciplinesFor($phase));
}
$matrixNa = substr_count($matrix, 'class="tiny">—');
v2p_check('16×9 矩阵：10 列表头/1 表头行+16 数据行', $matrixHeaders === 10 && $matrixRows === 17,
    'th=' . $matrixHeaders . ' tr=' . $matrixRows);
$matrixDisciplineMissing = [];
foreach (RndIndustryTemplates::DISCIPLINE_LABELS as $label) {
    if (!str_contains($matrix, $label)) { $matrixDisciplineMissing[] = $label; }
}
v2p_check('矩阵含全部 16 职能行标签', $matrixDisciplineMissing === [], implode(',', $matrixDisciplineMissing));
v2p_check('矩阵不适用单元数（—）与模板参与职能一致', $matrixNa === $naExpected, 'na=' . $matrixNa . ' expect=' . $naExpected);
v2p_check('矩阵 9 阶段列头与模板一致',
    (static function (string $matrix): bool {
        $labels = array_values(RndIndustryTemplates::PHASE_LABELS);
        $pos = 0;
        foreach ($labels as $label) {
            $hit = strpos($matrix, $label, $pos);
            if ($hit === false) { return false; }
            $pos = $hit + strlen($label);
        }
        return true;
    })($matrix));
v2p_check('交付物表与更新表单存在', str_contains($detail['html'], '当前阶段交付物')
    && str_contains($detail['html'], 'action="/rnd/programs/deliverable"') && str_contains($detail['html'], 'name="deliverable_id"'));
v2p_check('系统融合面板含 6 个既有系统深链', str_contains($detail['html'], '系统融合')
    && (static function (string $h): bool {
        foreach (['/materials', '/bom', '/demands', '/projects', '/tasks', '/issues'] as $link) {
            if (!str_contains($h, 'href="' . $link . '"')) { return false; }
        }
        return true;
    })($detail['html']));
v2p_check('程序时间线区块存在', str_contains($detail['html'], '程序时间线'));
$detailCsrf = substr_count($detail['html'], 'name="_csrf"');
$f3SignedForForms = RndF3Signoff::signed();
v2p_check('程序详情写操作表单均带 CSRF 且 F3 pending 时锁成员表单', $detailCsrf === ($f3SignedForForms ? 6 : 5)
    && ($f3SignedForForms || str_contains($detail['html'], 'locked until all F3 visibility decisions are signed')), 'csrf=' . $detailCsrf);
$navDetail = v2p_nav_state($detail['html'], 'issue-tabs rnd-program-tabs');
v2p_check('程序详情子导航当前页=研发程序', $navDetail['active'] === 1 && $navDetail['current'] === 1
    && str_ends_with($navDetail['href'], '/rnd/programs'));

// ---------------------------------------------------------------- 未知程序空态
$unknown = v2p_render('/rnd/programs/9999');
v2p_check('未知程序渲染 404 空态且无致命错误', $unknown['code'] === 404 && str_contains($unknown['html'], '程序不存在')
    && $unknown['fatal'] === '' && !str_contains($unknown['html'], '16×9 研发职能矩阵'));
$nonNumeric = v2p_render('/rnd/programs/not-a-number');
v2p_check('非数字程序 ID 渲染 404 空态且无致命错误', $nonNumeric['code'] === 404
    && str_contains($nonNumeric['html'], '程序不存在') && $nonNumeric['fatal'] === '');
v2p_check('未知程序仍保留程序子导航（研发程序高亮）', (static function (string $h): bool {
    $nav = v2p_nav_state($h, 'issue-tabs rnd-program-tabs');
    return $nav['active'] === 1 && str_ends_with($nav['href'], '/rnd/programs');
})($unknown['html']));

// ---------------------------------------------------------------- 职能矩阵页
$disciplines = v2p_render('/rnd/disciplines');
v2p_check('/rnd/disciplines 渲染 200 完整 HTML 且无致命错误', $disciplines['code'] === 200
    && str_contains($disciplines['html'], '<html') && $disciplines['fatal'] === '');
$discLabelMissing = [];
foreach (RndIndustryTemplates::DISCIPLINE_LABELS as $label) {
    if (!str_contains($disciplines['html'], $label)) { $discLabelMissing[] = $label; }
}
$discRoleMissing = [];
foreach (RndIndustryTemplates::DISCIPLINE_ROLES as $role) {
    if (!str_contains($disciplines['html'], $role)) { $discRoleMissing[] = $role; }
}
v2p_check('职能看板含 16 职能标签与 16 职责', $discLabelMissing === [] && $discRoleMissing === [],
    'labels=' . count($discLabelMissing) . ' roles=' . count($discRoleMissing));
$navDisc = v2p_nav_state($disciplines['html'], 'issue-tabs rnd-program-tabs');
v2p_check('职能矩阵子导航当前页=职能矩阵', $navDisc['active'] === 1 && $navDisc['current'] === 1
    && str_ends_with($navDisc['href'], '/rnd/disciplines'));
$filtered = v2p_render('/rnd/disciplines?discipline=ee');
v2p_check('职能筛选 discipline=ee 展示交付物明细与角色说明',
    str_contains($filtered['html'], 'EE 原理图设计 · 交付物明细')
    && str_contains($filtered['html'], '电子原理图、器件选型、信号完整性与平台适配')
    && str_contains($filtered['html'], '交付物'), 'filter-html=' . strlen($filtered['html']));

// ---------------------------------------------------------------- 系统集成页
$integration = v2p_render('/rnd/integration');
v2p_check('/rnd/integration 渲染 200 完整 HTML 且无致命错误', $integration['code'] === 200
    && str_contains($integration['html'], '<html') && $integration['fatal'] === '');
$modules = ['物料主数据', 'BOM 版本', '物料需求', '合同', '业务项目', '任务', '问题单', '研发程序'];
$moduleMissing = array_values(array_filter($modules, static fn (string $m): bool => !str_contains($integration['html'], $m)));
v2p_check('集成页展示 8 类系统模块计数', $moduleMissing === [], implode(',', $moduleMissing));
v2p_check('集成页含 6 个既有系统深链与演示计数', str_contains($integration['html'], '1280')
    && (static function (string $h): bool {
        foreach (['/materials', '/bom', '/demands', '/projects', '/tasks', '/issues'] as $link) {
            if (!str_contains($h, 'href="' . $link . '"')) { return false; }
        }
        return true;
    })($integration['html']));
$navInt = v2p_nav_state($integration['html'], 'issue-tabs rnd-program-tabs');
v2p_check('系统集成子导航当前页=系统集成', $navInt['active'] === 1 && $navInt['current'] === 1
    && str_ends_with($navInt['href'], '/rnd/integration'));

// ---------------------------------------------------------------- 演示横幅与静态约束
$pageSources = glob(PLATFORM_PATH . '/views/pages/rnd*.php') ?: [];
$v2Pages = array_values(array_filter($pageSources, static function (string $file): bool {
    $base = basename($file, '.php');
    return in_array($base, ['rnd', 'rnd-programs', 'rnd-program-detail', 'rnd-disciplines', 'rnd-integration'], true);
}));
$staticBad = [];
foreach ($v2Pages as $file) {
    $src = (string) file_get_contents($file);
    $base = basename($file);
    if (!str_contains($src, 'RndProgramPageData::engine()')) { $staticBad[] = $base . '(未走 PageData)'; }
    if (str_contains($src, 'new PdoRndProgramRepository')) { $staticBad[] = $base . '(直接仓储)'; }
    if (!str_contains($src, 'CuiHtml::e(')) { $staticBad[] = $base . '(缺转义)'; }
    if (preg_match('/<\?=\s*\$/', $src) === 1) { $staticBad[] = $base . '(裸输出)'; }
    if (!str_contains($src, 'rnd-program-tabs.php') && $base !== 'rnd.php') { $staticBad[] = $base . '(缺程序导航)'; }
}
v2p_check('5 个 v2 页面只经 RndProgramPageData + 转义 + 程序导航', $staticBad === [], implode(',', $staticBad));

// ---------------------------------------------------------------- 权限与写保护
Auth::logout();
Auth::attempt('rd@demo', 'demo123');
$rdDetail = v2p_render('/rnd/programs/1');
v2p_check('rd 角色（rnd.view）可访问程序详情', $rdDetail['code'] === 200 && str_contains($rdDetail['html'], '九阶段门禁'));

Auth::logout();
Auth::attempt('buyer@demo', 'demo123');
$buyer = v2p_render('/rnd/programs');
v2p_check('buyer 无 rnd.view 访问程序列表返回 403', $buyer['code'] === 403);

Auth::logout();
$guest = v2p_render('/rnd/programs');
v2p_check('未登录访问程序列表被拦截（302/空响应）', $guest['code'] === 302 && $guest['html'] === '', 'code=' . $guest['code']);

Auth::logout();
Auth::attempt('admin@demo', 'demo123');
$noCsrf = v2p_render('/rnd/programs/decide', 'POST', [
    'program_id' => '1', 'phase' => 'dvt', 'decision' => 'approved',
]);
v2p_check('门禁决策 POST 缺 CSRF 返回 403', $noCsrf['code'] === 403);
$csrfDecide = v2p_render('/rnd/programs/decide', 'POST', [
    '_csrf' => Cui::csrf(), 'return' => '/rnd/programs/1',
    'program_id' => '1', 'phase' => 'dvt', 'decision' => 'approved',
    'reviewer' => '研发评审委员会', 'signoff_qa' => '1', 'signoff_dqa' => '1',
]);
v2p_check('带 CSRF 门禁决策在演示模式被数据库保护', (static function (): bool {
    $flash = (string) Cui::flash('rnd_error');
    return $flash !== '' && str_contains($flash, '数据库');
})());
$csrfCreate = v2p_render('/rnd/programs', 'POST', [
    '_csrf' => Cui::csrf(), 'return' => '/rnd/programs',
    'industry' => 'laptop', 'product_type' => 'notebook', 'name' => 'QA 测试程序', 'pm_owner' => 'QA',
]);
v2p_check('带 CSRF 新建程序在演示模式被数据库保护', (static function (): bool {
    $flash = (string) Cui::flash('rnd_error');
    return $flash !== '' && str_contains($flash, '数据库');
})());
Auth::logout();
Auth::attempt('buyer@demo', 'demo123');
v2p_render('/rnd/programs', 'POST', ['_csrf' => Cui::csrf(), 'name' => 'QA', 'industry' => 'laptop']);
v2p_check('buyer 带 CSRF 写入被权限拒绝', (string) Cui::flash('rnd_error') === '当前账号没有研发管理写入权限');

Auth::logout();
Auth::attempt('npi@demo', 'demo123');
$npiReadonlyDetail = v2p_render('/rnd/programs/1');
v2p_check('npi 只读角色详情页无写表单/CSRF', $npiReadonlyDetail['fatal'] === ''
    && substr_count($npiReadonlyDetail['html'], 'name="_csrf"') === 0
    && !str_contains($npiReadonlyDetail['html'], 'action="/rnd/programs/submit"')
    && !str_contains($npiReadonlyDetail['html'], 'action="/rnd/programs/decide"'));

$rndDetailSrc = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php');
v2p_check('程序成员区块含添加表单/own 说明', str_contains($rndDetailSrc, '/rnd/programs/member')
    && str_contains($rndDetailSrc, 'Program members') && str_contains($rndDetailSrc, 'own-scope finance/data stays fail-closed'));
v2p_check('程序详情展示签核账号状态', str_contains($rndDetailSrc, 'signoffAccounts')
    && str_contains($rndDetailSrc, 'RndSignoffPolicy::evaluate')
    && str_contains($rndDetailSrc, 'Signoff status'));
v2p_check('程序详情逾期提示', str_contains($rndDetailSrc, '$rndOverdueDays')
    && str_contains($rndDetailSrc, 'Overdue by ') && str_contains($rndDetailSrc, '/rnd/programs?overdue=1'));
$rndMatrixCss = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
v2p_check('移动端职能矩阵横向滚动', str_contains($rndDetailSrc, 'rnd-matrix-wrap')
    && str_contains($rndDetailSrc, 'rnd-matrix') && str_contains($rndMatrixCss, '.rnd-matrix-wrap'));
v2p_check('决策失败保留评审意见', str_contains($rndDetailSrc, 'rnd_old_input')
    && str_contains($rndDetailSrc, "\$rndOldInput['note']") && str_contains($rndDetailSrc, 'was not applied'));
v2p_check('R&D 表单有 aria-label', str_contains($rndDetailSrc, 'aria-label="Decision note"')
    && str_contains($rndDetailSrc, 'aria-label="Signoff role"') && str_contains($rndDetailSrc, 'aria-label="Reviewer"'));
$rndProgramsSrc = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php');
v2p_check('程序列表逾期 KPI', str_contains($rndProgramsSrc, '$rndOverduePrograms')
    && str_contains($rndProgramsSrc, "'Overdue', 'active past target'"));
v2p_check('程序创建表单标签关联', str_contains($rndProgramsSrc, 'for="rnd-new-industry"')
    && str_contains($rndProgramsSrc, 'id="rnd-new-industry"')
    && str_contains($rndProgramsSrc, 'for="rnd-new-budget"')
    && !str_contains($rndProgramsSrc, '<span>行业</span>'));
v2p_check('程序预算字段 fail-closed 掩码', str_contains($rndProgramsSrc, '$rndCanViewBudget')
    && str_contains($rndDetailSrc, '$rndCanViewBudget')
    && str_contains($rndProgramsSrc, ": '—')") && str_contains($rndDetailSrc, ": '—']"));
v2p_check('项目域财务金额对非全量角色掩码', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-projects.php'), '$rndCanViewFinance')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-projects.php'), "CuiBadge::render('Restricted'")
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-project-detail.php'), "'Restricted'"));
v2p_check('程序详情跳转函数矩阵', str_contains($rndDetailSrc, '/rnd/disciplines?program_id='));
v2p_check('成员表 caption', str_contains($rndDetailSrc, "'caption' => 'Program members'"));
v2p_check('程序列表 caption', str_contains($rndProgramsSrc, "'caption' => 'R&D programs'"));
v2p_check('程序行业筛选 label 关联控件', str_contains($rndProgramsSrc, 'for="rnd-industry-filter"')
    && str_contains($rndProgramsSrc, 'id="rnd-industry-filter"'));
v2p_check('程序列表逾期/健康筛选入口', str_contains($rndProgramsSrc, 'Overdue programs')
    && str_contains($rndProgramsSrc, '$rndOverdueOnly') && str_contains($rndProgramsSrc, '$rndToday')
    && str_contains($rndProgramsSrc, '$rndFilterUrl') && str_contains($rndProgramsSrc, '$rndHealthFilter')
    && str_contains($rndProgramsSrc, '$rndProgramCount'));
v2p_check('程序状态筛选入口', str_contains($rndProgramsSrc, '$rndStatusFilter')
    && str_contains($rndProgramsSrc, 'Active') && str_contains($rndProgramsSrc, "'paused' => 'Paused'"));
v2p_check('程序筛选链接/表单保持组合条件', str_contains($rndProgramsSrc, '$rndFilterUrl')
    && str_contains($rndProgramsSrc, 'name="overdue" value=')
    && str_contains($rndProgramsSrc, 'name="health" value=')
    && str_contains($rndProgramsSrc, 'name="status" value='));
$rndConfirmSrc = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php');
v2p_check('R&D 批准/驳回 CSP 安全确认', str_contains($rndConfirmSrc, "data-confirm' => 'Confirm R&D gate approval?'")
    && str_contains($rndConfirmSrc, "data-confirm' => 'Confirm R&D gate rejection?'") && !str_contains($rndConfirmSrc, 'onclick'));

// ---------------------------------------------------------------- 汇总
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
ob_end_flush();
exit($fail === 0 ? 0 : 1);

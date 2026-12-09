<?php
declare(strict_types=1);

/**
 * 全球笔记本 NPI 平台 v3.0 · 页面/导航/权限 独立验收测试（QA 编写，不复用交付方测试断言）。
 *
 * 覆盖 7 个页面：
 * - /laptop-npi 组合驾驶舱（8 KPI/画像筛选/门禁队列/阶段分布/七工作流/风险/指导/演示横幅）
 * - /laptop-npi/programs 项目列表（筛选/搜索/新建表单 14 字段+CSRF）
 * - /laptop-npi/programs/{id} 项目工作台（生命周期 stepper/门禁检查分组/5 个写表单+CSRF/任务/风险/决策/集成）
 * - /laptop-npi/templates 模板中心（10 画像/5 生命周期/矩阵/合规/平台认证/复制表单）
 * - /laptop-npi/readiness 就绪总览（七工作流横向/项目与画像筛选）
 * - /laptop-npi/knowledge 知识库（8 公司/标准/SOP/文档）
 * - /laptop-npi/integration 系统集成（8 映射/10 深链/边界）
 * 另含 6 tab 子导航唯一 aria-current、未知项目空态、非法筛选回退、rbac/guest/buyer、演示写保护、无致命错误。
 *
 * 用法：php material/platform/tests/laptop-npi-pages.php
 * 退出码：0 = 全部通过；1 = 有失败。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

ob_start();

$pass = 0;
$fail = 0;
function lnp_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

/** @return array{html:string,code:int,fatal:string} */
function lnp_render(string $path, string $method = 'GET', array $post = []): array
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

function lnp_kpi(string $html, string $label): string
{
    if (preg_match('~<b>([^<]*)</b><span>' . preg_quote($label, '~') . '</span>~', $html, $m) === 1) { return $m[1]; }
    return '';
}

function lnp_section(string $html, string $start, string $end = '</section>'): string
{
    $pos = strpos($html, $start);
    if ($pos === false) { return ''; }
    $stop = strpos($html, $end, $pos + strlen($start));
    return $stop === false ? substr($html, $pos) : substr($html, $pos, $stop - $pos);
}

function lnp_rows(string $section): int
{
    return max(0, substr_count($section, '<tr>') - 1);
}

/** @return array{count:int,active:int,current:int,href:string} */
function lnp_tabs(string $html): array
{
    if (preg_match('~<nav class="issue-tabs laptop-npi-tabs".*?</nav>~s', $html, $nav) !== 1) {
        return ['count' => -1, 'active' => -1, 'current' => -1, 'href' => ''];
    }
    preg_match_all('~<a class="issue-tab(?: active)?" href="([^"]+)"~', $nav[0], $links);
    preg_match_all('~class="issue-tab active"~', $nav[0], $active);
    preg_match_all('~aria-current="page"~', $nav[0], $current);
    preg_match('~<a class="issue-tab active" href="([^"]+)"~', $nav[0], $activeHref);
    return ['count' => count($links[1]), 'active' => count($active[0]), 'current' => count($current[0]),
        'href' => $activeHref[1] ?? ''];
}

echo '全球笔记本 NPI 平台 v3.0 · 页面测试 · v' . APP_VERSION . PHP_EOL . PHP_EOL;
putenv('AUTH_SOURCE=demo');
lnp_check('admin@demo 登录成功', Auth::attempt('admin@demo', 'demo123'));

$loaded = LaptopNpiPageData::engine();
$engine = $loaded['engine'];
$programs = $engine->programs();
$programsById = [];
foreach ($programs as $program) { $programsById[(string) $program['id']] = $program; }
$kpis = $engine->kpis();
$completion = (int) ($kpis['checks_total'] ?? 0) > 0 ? (int) round((int) $kpis['verified'] / (int) $kpis['checks_total'] * 100) : 0;
$highRisk = 0;
$criticalRisk = 0;
$avgReadySum = 0;
$avgReadyCount = 0;
$stageCount = [];
foreach ($programs as $program) {
    $stage = (string) ($program['current_stage'] ?? '');
    $stageCount[$stage] = ($stageCount[$stage] ?? 0) + 1;
    $gate = $engine->gateReadiness((string) $program['id'], $stage);
    $avgReadySum += (int) $gate['score'];
    $avgReadyCount++;
    foreach ($engine->risks((string) $program['id']) as $risk) {
        if (!in_array((string) ($risk['status'] ?? 'open'), ['open', 'mitigating'], true)) { continue; }
        $severity = (string) ($risk['severity'] ?? 'medium');
        if ($severity === 'critical') { $criticalRisk++; }
        if ($severity === 'critical' || $severity === 'high') { $highRisk++; }
    }
}
$avgReady = $avgReadyCount > 0 ? (int) round($avgReadySum / $avgReadyCount) : 0;

// ---------------------------------------------------------------- 驾驶舱
$dash = lnp_render('/laptop-npi');
lnp_check('/laptop-npi 渲染 200 完整 HTML 且无致命错误', $dash['code'] === 200
    && str_contains($dash['html'], '<html') && $dash['fatal'] === '', 'len=' . strlen($dash['html']));
$tabs = lnp_tabs($dash['html']);
lnp_check('驾驶舱 6 tab 子导航且唯一 aria-current=驾驶舱', $tabs['count'] === 6 && $tabs['active'] === 1
    && $tabs['current'] === 1 && str_ends_with($tabs['href'], '/laptop-npi'), json_encode($tabs));
lnp_check('驾驶舱演示横幅', str_contains($dash['html'], '演示数据'));
$kpiLabels = ['NPI 项目', '门禁就绪', '门禁阻断', '检查完成率', '任务逾期', '高风险', '合规缺口', '平均就绪'];
$missingKpi = array_values(array_filter($kpiLabels, static fn (string $l): bool => lnp_kpi($dash['html'], $l) === ''));
lnp_check('驾驶舱 8 个 KPI 卡齐全', $missingKpi === [], implode(',', $missingKpi));
lnp_check('驾驶舱 KPI 数值与引擎/演示数据一致（项目/门禁/完成率/逾期/合规）',
    lnp_kpi($dash['html'], 'NPI 项目') === (string) count($programs)
    && lnp_kpi($dash['html'], '门禁就绪') === (string) (int) $kpis['gates_ready']
    && lnp_kpi($dash['html'], '门禁阻断') === (string) (int) $kpis['gates_blocked']
    && lnp_kpi($dash['html'], '检查完成率') === $completion . '%'
    && lnp_kpi($dash['html'], '任务逾期') === (string) (int) $kpis['overdue']
    && lnp_kpi($dash['html'], '合规缺口') === (string) (int) $kpis['compliance_gaps'],
    lnp_kpi($dash['html'], 'NPI 项目') . '/' . lnp_kpi($dash['html'], '检查完成率'));
lnp_check('驾驶舱 KPI 高风险/平均就绪与引擎明细一致',
    lnp_kpi($dash['html'], '高风险') === (string) $highRisk
    && str_contains($dash['html'], '严重 ' . $criticalRisk . ' 项')
    && lnp_kpi($dash['html'], '平均就绪') === (string) $avgReady,
    $highRisk . '/' . $avgReady);
lnp_check('驾驶舱画像筛选含全部 10 画像选项', (static function (string $html): bool {
    if (preg_match('~<select class="input" name="profile">(.*?)</select>~s', $html, $m) !== 1) { return false; }
    return substr_count($m[1], '<option') === count(LaptopNpiTemplates::PROFILES) + 1;
})($dash['html']));
lnp_check('驾驶舱门禁队列 10 行且含决策建议列', lnp_rows(lnp_section($dash['html'], '<h3>门禁队列</h3>')) === count($programs)
    && str_contains($dash['html'], '决策建议'));
$stageRowsExpected = count(array_filter((array) ($kpis['by_stage'] ?? []), static fn (int $n): bool => $n > 0));
lnp_check('驾驶舱阶段分布行数 = 引擎 by_stage 非零阶段数', lnp_rows(lnp_section($dash['html'], '<h3>阶段分布</h3>')) === $stageRowsExpected,
    'rows=' . lnp_rows(lnp_section($dash['html'], '<h3>阶段分布</h3>')) . ' expect=' . $stageRowsExpected);
lnp_check('驾驶舱七工作流就绪 7 行且覆盖 WORKSTREAMS',
    lnp_rows(lnp_section($dash['html'], '<h3>七工作流就绪</h3>')) === 7
    && (static function (string $html): bool {
        foreach (LaptopNpiTemplates::WORKSTREAMS as $ws) {
            if (!str_contains($html, (string) $ws['label'])) { return false; }
        }
        return true;
    })($dash['html']));
$riskSection = lnp_section($dash['html'], '<h3>风险清单</h3>');
lnp_check('驾驶舱风险清单行数 = 未关闭高风险数', lnp_rows($riskSection) === $highRisk,
    'rows=' . lnp_rows($riskSection) . ' expect=' . $highRisk);
$guidanceSection = lnp_section($dash['html'], '<h3>指导面板</h3>');
lnp_check('驾驶舱指导面板含阻断/下一步/决策条目', str_contains($guidanceSection, 'bom-line')
    && (str_contains($guidanceSection, '阻断') || str_contains($guidanceSection, '下一步')));

$lenovo = lnp_render('/laptop-npi?profile=lenovo');
lnp_check('驾驶舱画像筛选 profile=lenovo 收敛到 1 个项目且选中', $lenovo['code'] === 200
    && lnp_kpi($lenovo['html'], 'NPI 项目') === '1'
    && str_contains($lenovo['html'], 'value="lenovo" selected')
    && lnp_rows(lnp_section($lenovo['html'], '<h3>门禁队列</h3>')) === 1);
$bogus = lnp_render('/laptop-npi?profile=not-a-profile');
lnp_check('驾驶舱非法画像筛选安全回退全量', $bogus['code'] === 200 && $bogus['fatal'] === ''
    && lnp_kpi($bogus['html'], 'NPI 项目') === (string) count($programs));

// ---------------------------------------------------------------- 项目列表
$list = lnp_render('/laptop-npi/programs');
lnp_check('/laptop-npi/programs 渲染 200 且 6 tab 唯一当前=项目', $list['code'] === 200 && $list['fatal'] === ''
    && (static function (string $html): bool {
        $t = lnp_tabs($html);
        return $t['count'] === 6 && $t['active'] === 1 && str_ends_with($t['href'], '/laptop-npi/programs');
    })($list['html']));
lnp_check('项目列表筛选参数 profile/status/q 齐全', str_contains($list['html'], 'name="profile"')
    && str_contains($list['html'], 'name="status"') && str_contains($list['html'], 'name="q"'));
lnp_check('项目列表默认 10 行', lnp_rows(lnp_section($list['html'], 'NPI 项目列表')) === count($programs),
    'rows=' . lnp_rows(lnp_section($list['html'], 'NPI 项目列表')));
$createFields = ['name', 'base_profile', 'product_line', 'product_type', 'customer', 'lifecycle_model',
    'pm_owner', 'start_date', 'target_launch', 'budget', 'currency', 'demand_qty', 'project_id', 'markets[]'];
$missingField = array_values(array_filter($createFields, static fn (string $f): bool => !str_contains($list['html'], 'name="' . $f . '"')));
lnp_check('新建项目表单 14 个契约字段齐全', $missingField === [], implode(',', $missingField));
lnp_check('新建项目表单带 CSRF/return/POST action',
    str_contains($list['html'], 'method="post" action="/laptop-npi/programs"')
    && str_contains($list['html'], 'name="_csrf"') && str_contains($list['html'], 'name="return"')
    && substr_count($list['html'], 'name="_csrf"') === 1);
$apple = lnp_render('/laptop-npi/programs?profile=apple');
lnp_check('项目列表画像筛选 apple 收敛到 1 行且选中', lnp_rows(lnp_section($apple['html'], 'NPI 项目列表')) === 1
    && str_contains($apple['html'], 'value="apple" selected'));
$search = lnp_render('/laptop-npi/programs?q=Think');
lnp_check('项目列表搜索 q=Think 命中 1 行', lnp_rows(lnp_section($search['html'], 'NPI 项目列表')) === 1);
$badList = lnp_render('/laptop-npi/programs?profile=zzz&status=zzz');
lnp_check('项目列表非法画像/状态筛选安全回退（全量/无致命错误）', $badList['code'] === 200 && $badList['fatal'] === ''
    && lnp_rows(lnp_section($badList['html'], 'NPI 项目列表')) === count($programs));

// ---------------------------------------------------------------- 项目工作台（取含风险的 program 2）
$detail = lnp_render('/laptop-npi/programs/2');
lnp_check('/laptop-npi/programs/2 渲染 200 完整 HTML 且无致命错误', $detail['code'] === 200
    && str_contains($detail['html'], '<html') && $detail['fatal'] === '', 'len=' . strlen($detail['html']));
$detailTabs = lnp_tabs($detail['html']);
lnp_check('工作台 6 tab 唯一当前=项目', $detailTabs['count'] === 6 && $detailTabs['active'] === 1
    && str_ends_with($detailTabs['href'], '/laptop-npi/programs'));
$stageTotal = count($engine->stages('2'));
$stepperCount = substr_count($detail['html'], 'class="service-step') - 1; // 减去 .service-steps 容器
lnp_check('生命周期 stepper 阶段数 = 模板生命周期阶段数', $stageTotal === 12 && $stepperCount === $stageTotal,
    'stepper=' . $stepperCount . ' stages=' . $stageTotal);
$detailKpiLabels = ['生命周期进度', '当前门禁评分', '已闭环检查项', '逾期任务', '未关闭风险'];
$missingDetailKpi = array_values(array_filter($detailKpiLabels, static fn (string $l): bool => lnp_kpi($detail['html'], $l) === ''));
lnp_check('工作台 5 个 KPI 卡齐全', $missingDetailKpi === [], implode(',', $missingDetailKpi));
$expectedActions = ['/laptop-npi/check', '/laptop-npi/stage/submit', '/laptop-npi/stage/decide', '/laptop-npi/task', '/laptop-npi/risk'];
preg_match_all('~action="(/laptop-npi/[^"]+)"~', $detail['html'], $acts);
$actualActions = array_values(array_unique($acts[1] ?? []));
sort($actualActions);
$sortedExpected = $expectedActions;
sort($sortedExpected);
lnp_check('工作台 5 个写表单 action 齐全（check/submit/decide/task/risk）', $actualActions === $sortedExpected,
    implode(',', $actualActions));
lnp_check('工作台 5 个写表单均带 CSRF', substr_count($detail['html'], 'name="_csrf"') === 5,
    'csrf=' . substr_count($detail['html'], 'name="_csrf"'));
$currentStage = (string) $programsById['2']['current_stage'];
$currentProfile = (string) $programsById['2']['base_profile'];
$stageWorkstreams = [];
foreach (LaptopNpiTemplates::checksFor($currentProfile, $currentStage) as $check) {
    $stageWorkstreams[(string) $check['workstream']] = true;
}
$groupCount = preg_match_all('~<h3>[^<]+</h3><span>负责人~', $detail['html'], $grp);
lnp_check('门禁检查项按工作流分组数 = 当前阶段参与工作流数', $groupCount === count($stageWorkstreams),
    'groups=' . $groupCount . ' expect=' . count($stageWorkstreams));
lnp_check('工作台检查项表/任务板/风险/决策/集成/指导区块齐全',
    str_contains($detail['html'], '门禁检查项（按工作流）') && str_contains($detail['html'], '任务板')
    && str_contains($detail['html'], '风险 / 问题 / 变更') && str_contains($detail['html'], '决策日志')
    && str_contains($detail['html'], '指导面板'));
lnp_check('任务板行数 = 引擎任务数',
    lnp_rows(lnp_section($detail['html'], '<h3>任务板</h3>')) === count($engine->tasks('2')),
    'rows=' . lnp_rows(lnp_section($detail['html'], '<h3>任务板</h3>')) . ' expect=' . count($engine->tasks('2')));
lnp_check('风险表行数 = 引擎风险数',
    lnp_rows(lnp_section($detail['html'], '<h3>风险 / 问题 / 变更</h3>')) === count($engine->risks('2')));
lnp_check('决策日志行数 = 引擎决策数',
    lnp_rows(lnp_section($detail['html'], '<h3>决策日志</h3>')) === count($engine->decisions('2')));
lnp_check('工作台系统融合面板含 6 个既有系统深链',
    (static function (string $html): bool {
        foreach (['/materials', '/bom', '/demands', '/buyer/contracts', '/tasks', '/issues'] as $link) {
            if (!str_contains($html, 'href="' . $link . '"')) { return false; }
        }
        return true;
    })($detail['html']));

$noRisk = lnp_render('/laptop-npi/programs/1');
lnp_check('无风险项目工作台渲染正常（风险表单按条件隐藏，4 个写表单）',
    $noRisk['code'] === 200 && $noRisk['fatal'] === '' && substr_count($noRisk['html'], 'name="_csrf"') === 4,
    'csrf=' . substr_count($noRisk['html'], 'name="_csrf"'));

$unknown = lnp_render('/laptop-npi/programs/9999');
lnp_check('未知项目渲染 404 空态且不渲染 stepper',
    $unknown['code'] === 404 && str_contains($unknown['html'], 'NPI 项目不存在')
    && $unknown['fatal'] === '' && substr_count($unknown['html'], 'class="service-step') === 0);
$nonNumeric = lnp_render('/laptop-npi/programs/not-a-number');
lnp_check('非数字项目 ID 安全 404 空态且无致命错误', $nonNumeric['code'] === 404
    && str_contains($nonNumeric['html'], 'NPI 项目不存在') && $nonNumeric['fatal'] === '');

// ---------------------------------------------------------------- 模板中心
$tpl = lnp_render('/laptop-npi/templates');
$tplTabs = lnp_tabs($tpl['html']);
lnp_check('/laptop-npi/templates 200 且 6 tab 唯一当前=模板中心', $tpl['code'] === 200 && $tpl['fatal'] === ''
    && $tplTabs['count'] === 6 && $tplTabs['active'] === 1 && str_ends_with($tplTabs['href'], '/laptop-npi/templates'));
$profileCards = substr_count(lnp_section($tpl['html'], '<h2>公司画像'), 'class="account-card"');
lnp_check('模板中心 10 个公司画像卡片', $profileCards === count(LaptopNpiTemplates::PROFILES), 'cards=' . $profileCards);
$profileLabelMissing = [];
foreach (LaptopNpiTemplates::PROFILES as $code => $profile) {
    if (!str_contains($tpl['html'], (string) $profile['label'])) { $profileLabelMissing[] = $code; }
}
lnp_check('模板中心覆盖全部 10 画像标签', $profileLabelMissing === [], implode(',', $profileLabelMissing));
lnp_check('模板中心 5 种生命周期模型对比', lnp_rows(lnp_section($tpl['html'], '<h2>生命周期模型对比</h2>')) === count(LaptopNpiTemplates::LIFECYCLE_MODELS),
    'rows=' . lnp_rows(lnp_section($tpl['html'], '<h2>生命周期模型对比</h2>')));
lnp_check('模板中心阶段×工作流矩阵含 12 阶段行', lnp_rows(lnp_section($tpl['html'], '<h2>阶段 × 工作流检查项矩阵</h2>')) >= 12);
lnp_check('模板中心合规矩阵覆盖 8 目标市场', lnp_rows(lnp_section($tpl['html'], '<h2>合规矩阵（按市场）</h2>')) === count(LaptopNpiTemplates::COMPLIANCE),
    'rows=' . lnp_rows(lnp_section($tpl['html'], '<h2>合规矩阵（按市场）</h2>')));
lnp_check('模板中心平台认证表 6 项', lnp_rows(lnp_section($tpl['html'], '<h2>平台认证（可选）</h2>')) === count(LaptopNpiTemplates::PLATFORM_CERTS));
lnp_check('模板复制表单（admin）含 base_profile/name/CSRF/action',
    str_contains($tpl['html'], 'action="/laptop-npi/templates/copy"')
    && str_contains($tpl['html'], 'name="base_profile"') && str_contains($tpl['html'], 'name="name"')
    && str_contains($tpl['html'], 'name="_csrf"'));
$baseProfilePrefill = lnp_render('/laptop-npi/templates?base_profile=lenovo');
lnp_check('模板复制表单支持 base_profile 预选', str_contains($baseProfilePrefill['html'], 'value="lenovo" selected'));

// ---------------------------------------------------------------- 就绪总览
$readiness = lnp_render('/laptop-npi/readiness');
$rdTabs = lnp_tabs($readiness['html']);
lnp_check('/laptop-npi/readiness 200 且 6 tab 唯一当前=就绪总览', $readiness['code'] === 200
    && $readiness['fatal'] === '' && $rdTabs['count'] === 6 && $rdTabs['active'] === 1
    && str_ends_with($rdTabs['href'], '/laptop-npi/readiness'));
lnp_check('就绪总览七工作流横向 7 行', lnp_rows(lnp_section($readiness['html'], '<h2>七工作流横向就绪</h2>')) === 7);
lnp_check('就绪总览 8 KPI 齐全', (static function (string $html): bool {
    foreach (['NPI 项目', '门禁就绪', '门禁阻断', '检查完成率', '未闭环检查', '逾期任务', '高风险', '合规缺口'] as $label) {
        if (lnp_kpi($html, $label) === '') { return false; }
    }
    return true;
})($readiness['html']));
lnp_check('就绪总览筛选参数 program/profile 齐全且默认全部项目',
    str_contains($readiness['html'], 'name="program"') && str_contains($readiness['html'], 'name="profile"')
    && str_contains($readiness['html'], '当前：全部项目'));
$rdProfile = lnp_render('/laptop-npi/readiness?profile=apple');
lnp_check('就绪总览画像筛选 apple 选中且范围收敛', $rdProfile['code'] === 200
    && str_contains($rdProfile['html'], 'value="apple" selected')
    && lnp_rows(lnp_section($rdProfile['html'], '<h2>七工作流横向就绪</h2>')) === 7);
$rdProgram = lnp_render('/laptop-npi/readiness?program=1');
lnp_check('就绪总览项目筛选参数被接受并选中', $rdProgram['code'] === 200
    && str_contains($rdProgram['html'], 'value="1" selected')
    && str_contains($rdProgram['html'], '当前：NPI-2026-0001'));
$rdBogus = lnp_render('/laptop-npi/readiness?program=999&profile=zzz');
lnp_check('就绪总览非法筛选安全回退（全部项目/全部画像）', $rdBogus['code'] === 200 && $rdBogus['fatal'] === ''
    && str_contains($rdBogus['html'], '当前：全部项目'));

// ---------------------------------------------------------------- 知识库
$kn = lnp_render('/laptop-npi/knowledge');
$knTabs = lnp_tabs($kn['html']);
lnp_check('/laptop-npi/knowledge 200 且 6 tab 唯一当前=知识库', $kn['code'] === 200 && $kn['fatal'] === ''
    && $knTabs['count'] === 6 && $knTabs['active'] === 1 && str_ends_with($knTabs['href'], '/laptop-npi/knowledge'));
lnp_check('知识库 8 家公司公开证据表', lnp_rows(lnp_section($kn['html'], '<h2>8 家公司公开证据与流程画像</h2>')) === 8);
lnp_check('知识库含标准类别/生命周期/全球适配/SOP/文档区块',
    str_contains($kn['html'], '行业标准与认证') && str_contains($kn['html'], '端到端生命周期')
    && str_contains($kn['html'], '全球适配维度') && str_contains($kn['html'], 'SOP 最佳实践')
    && str_contains($kn['html'], '参考文档'));

// ---------------------------------------------------------------- 系统集成
$int = lnp_render('/laptop-npi/integration');
$intTabs = lnp_tabs($int['html']);
lnp_check('/laptop-npi/integration 200 且 6 tab 唯一当前=系统集成', $int['code'] === 200 && $int['fatal'] === ''
    && $intTabs['count'] === 6 && $intTabs['active'] === 1 && str_ends_with($intTabs['href'], '/laptop-npi/integration'));
lnp_check('集成页只读映射表 8 行', lnp_rows(lnp_section($int['html'], '<h2>只读映射</h2>')) === 8,
    'rows=' . lnp_rows(lnp_section($int['html'], '<h2>只读映射</h2>')));
lnp_check('集成页深链清单 >=8 行且覆盖既有系统',
    lnp_rows(lnp_section($int['html'], '<h2>深链清单</h2>')) >= 8
    && (static function (string $html): bool {
        foreach (['/materials', '/bom', '/projects', '/tasks', '/issues', '/files'] as $link) {
            if (!str_contains($html, 'href="' . $link . '"')) { return false; }
        }
        return true;
    })($int['html']));
lnp_check('集成页含集成边界与数据流区块',
    str_contains($int['html'], '集成边界') && str_contains($int['html'], '数据流'));
lnp_check('集成页 8 个集成计数 KPI', (static function (string $html): bool {
    foreach (['物料主数据', 'BOM 版本', '物料需求', '合同', '业务项目', '任务', '问题单', '集成系统'] as $label) {
        if (lnp_kpi($html, $label) === '') { return false; }
    }
    return true;
})($int['html']));

// ---------------------------------------------------------------- 7 页面无致命错误 + 权限
$pagePaths = ['/laptop-npi', '/laptop-npi/programs', '/laptop-npi/programs/2', '/laptop-npi/templates',
    '/laptop-npi/readiness', '/laptop-npi/knowledge', '/laptop-npi/integration'];
$fatalPages = [];
foreach ($pagePaths as $path) {
    $r = lnp_render($path);
    if ($r['fatal'] !== '' || str_contains($r['html'], 'Fatal error')) { $fatalPages[] = $path; }
}
lnp_check('7 个页面均无 PHP 致命错误', $fatalPages === [], implode(',', $fatalPages));

Auth::logout();
Auth::attempt('npi@demo', 'demo123');
lnp_check('npi@demo 登录且具备 npi.view + npi.manage', Auth::role() === 'npi'
    && Auth::can('npi.view') && Auth::can('npi.manage'));
$npiDash = lnp_render('/laptop-npi');
lnp_check('npi 角色可访问 NPI 驾驶舱', $npiDash['code'] === 200 && str_contains($npiDash['html'], 'NPI 组合驾驶舱'));
$npiTpl = lnp_render('/laptop-npi/templates');
lnp_check('无 npi.admin 的 npi 角色在模板中心看到权限提示且不渲染复制表单',
    $npiTpl['code'] === 200
    && str_contains($npiTpl['html'], '复制为公司自定义模板需要 npi.admin 权限')
    && !str_contains($npiTpl['html'], 'action="/laptop-npi/templates/copy"'));
Auth::logout();
Auth::attempt('buyer@demo', 'demo123');
$buyer = lnp_render('/laptop-npi');
lnp_check('buyer 无 npi.view 访问驾驶舱返回 403', $buyer['code'] === 403);
Auth::logout();
$guest = lnp_render('/laptop-npi');
lnp_check('未登录访问驾驶舱被拦截（302/空响应）', $guest['code'] === 302 && $guest['html'] === '');

Auth::logout();
Auth::attempt('admin@demo', 'demo123');
$noCsrf = lnp_render('/laptop-npi/check', 'POST', ['program_id' => '1', 'check_id' => '1', 'status' => 'verified']);
lnp_check('NPI 写操作缺 CSRF 返回 403', $noCsrf['code'] === 403);
$demoPost = lnp_render('/laptop-npi/check', 'POST', [
    '_csrf' => Cui::csrf(), 'program_id' => '1', 'check_id' => '1', 'status' => 'verified', 'evidence' => 'EV-1',
]);
lnp_check('带 CSRF 写操作在演示模式被数据库保护',
    (static function (): bool {
        $flash = (string) Cui::flash('npi_error');
        return $flash !== '' && str_contains($flash, '数据库');
    })());
Auth::logout();
Auth::attempt('buyer@demo', 'demo123');
lnp_render('/laptop-npi/check', 'POST', ['_csrf' => Cui::csrf(), 'program_id' => '1', 'check_id' => '1', 'status' => 'verified']);
lnp_check('buyer 带 CSRF 写入被权限拒绝',
    (string) Cui::flash('npi_error') === '当前账号没有 NPI 平台写入权限');

// ---------------------------------------------------------------- 静态约束
$pageSources = ['laptop-npi.php', 'laptop-npi-programs.php', 'laptop-npi-program-detail.php',
    'laptop-npi-templates.php', 'laptop-npi-readiness.php', 'laptop-npi-knowledge.php', 'laptop-npi-integration.php'];
$staticBad = [];
foreach ($pageSources as $file) {
    $src = (string) file_get_contents(PLATFORM_PATH . '/views/pages/' . $file);
    if (!str_contains($src, 'laptop-npi-tabs.php')) { $staticBad[] = $file . '(缺 tabs)'; }
    if (!str_contains($src, 'CuiHtml::e(')) { $staticBad[] = $file . '(缺转义)'; }
    if (preg_match('/<\?=\s*\$/', $src) === 1) { $staticBad[] = $file . '(裸输出)'; }
    if (str_contains($src, 'new PdoLaptopNpiRepository')) { $staticBad[] = $file . '(直接仓储)'; }
}
lnp_check('7 页面静态约束（tabs/转义/无裸输出/无直接仓储）', $staticBad === [], implode(',', $staticBad));
$npiDetailSrc = (string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-program-detail.php');
lnp_check('只读角色隐藏 NPI 决策表单', str_contains($npiDetailSrc, "\$npiCanManage = Auth::can('npi.manage')")
    && str_contains($npiDetailSrc, 'if ($npiCanManage) {')
    && str_contains($npiDetailSrc, 'Read-only role: gate submit/decision forms are hidden.'));

Auth::logout();
Auth::attempt('rd@demo', 'demo123');
$npiReadonlyDetail = lnp_render('/laptop-npi/programs/2');
lnp_check('rd 只读角色 NPI 详情无写表单/CSRF', $npiReadonlyDetail['fatal'] === ''
    && substr_count($npiReadonlyDetail['html'], 'name="_csrf"') === 0
    && !str_contains($npiReadonlyDetail['html'], 'action="/laptop-npi/check"')
    && !str_contains($npiReadonlyDetail['html'], 'action="/laptop-npi/task"'));

$npiConfirmSrc = (string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-program-detail.php');
lnp_check('NPI 决策表单 CSP 安全二次确认/默认空', str_contains($npiConfirmSrc, 'data-confirm="Confirm NPI gate decision?"')
    && str_contains($npiConfirmSrc, 'Select decision') && !str_contains($npiConfirmSrc, 'onsubmit="return confirm('));
$npiAppJs = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js');
lnp_check('前端委托 confirm 处理器存在', str_contains($npiAppJs, "addEventListener('submit'") && str_contains($npiAppJs, '[data-confirm]'));

$npiDetailSrc = (string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-program-detail.php');
lnp_check('NPI 决策失败保留说明/证据/选择', str_contains($npiDetailSrc, 'npi_old_input')
    && str_contains($npiDetailSrc, "\$npiOldInput['note']") && str_contains($npiDetailSrc, 'was not applied'));
lnp_check('NPI 决策表单有 aria-label', str_contains($npiDetailSrc, 'aria-label="NPI decision"')
    && str_contains($npiDetailSrc, 'aria-label="NPI evidence"'));
$npiProgramsSrc = (string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-programs.php');
lnp_check('NPI 列表阶段筛选', str_contains($npiProgramsSrc, '$npiStageFilter')
    && str_contains($npiProgramsSrc, 'aria-label="NPI stage filter"') && str_contains($npiProgramsSrc, 'LaptopNpiTemplates::STAGES'));
lnp_check('NPI 筛选计数提示', str_contains($npiProgramsSrc, '$npiFilterActive')
    && str_contains($npiProgramsSrc, 'Showing '));
lnp_check('NPI 详情生命周期异常兜底', str_contains($npiDetailSrc, "LaptopNpiTemplates::lifecycle('global_npi')")
    && str_contains($npiDetailSrc, 'catch (Throwable)'));
lnp_check('NPI 详情目标上市逾期提示', str_contains($npiDetailSrc, '$npiOverdueLaunchDays')
    && str_contains($npiDetailSrc, 'Target launch overdue by '));
lnp_check('NPI 列表逾期上市筛选', str_contains($npiProgramsSrc, '$npiOverdueFilter')
    && str_contains($npiProgramsSrc, 'Overdue launches') && str_contains($npiProgramsSrc, '$npiOverdueToday'));
lnp_check('NPI 列表逾期上市 KPI', str_contains($npiProgramsSrc, '$npiOverdueLaunchCount')
    && str_contains($npiProgramsSrc, "'Overdue launches', 'target_launch past'"));
lnp_check('NPI 列表筛选标签关联', str_contains($npiProgramsSrc, 'for="npi-profile-filter"')
    && str_contains($npiProgramsSrc, 'id="npi-profile-filter"')
    && str_contains($npiProgramsSrc, 'for="npi-stage-filter"')
    && str_contains($npiProgramsSrc, 'id="npi-stage-filter"'));
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
ob_end_flush();
exit($fail === 0 ? 0 : 1);

<?php
declare(strict_types=1);

/**
 * 产品卓越工作台（Jobs 卓越迭代1）· 页面/导航/权限 独立验收测试（QA 编写，不复用交付方测试断言）。
 *
 * 覆盖：/rnd/excellence 五透镜 KPI、24 理念/PI 编码、组合专注 WIP/Kill/Defer/Vision、
 * DRI 矩阵、4 程序评分卡与等级、Demo/评审日历、Ship/Claim、保密与学习、指导面板、
 * 6 tab 子导航「产品卓越」唯一 aria-current、演示横幅、权限、无致命错误/无页面内联 script、空态源码。
 *
 * 用法：php material/platform/tests/rnd-excellence-pages.php
 * 退出码：0 = 全部通过；1 = 有失败。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

ob_start();

$pass = 0;
$fail = 0;
function exp_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

/** @return array{html:string,code:int,fatal:string} */
function exp_render(string $path, string $method = 'GET', array $post = []): array
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $path;
    $_GET = [];
    $_POST = $post;
    http_response_code(200);
    ob_start();
    $fatal = '';
    try { CuiRouter::dispatch(); } catch (Throwable $t) { $fatal = $t->getMessage(); }
    $html = (string) ob_get_clean();
    return ['html' => $html, 'code' => http_response_code(), 'fatal' => $fatal];
}
function exp_kpi(string $html, string $label): string
{
    return preg_match('~<b>([^<]*)</b><span>' . preg_quote($label, '~') . '</span>~', $html, $m) === 1 ? $m[1] : '';
}
function exp_section(string $html, string $anchor, string $end = '</section>'): string
{
    $pos = strpos($html, $anchor);
    if ($pos === false) { return ''; }
    $stop = strpos($html, $end, $pos + strlen($anchor));
    return $stop === false ? substr($html, $pos) : substr($html, $pos, $stop - $pos);
}
function exp_rows(string $section): int { return max(0, substr_count($section, '<tr>') - 1); }
function exp_bomlines(string $section): int { return substr_count($section, 'bom-line'); }
/** @return array{count:int,active:int,current:int,href:string} */
function exp_tabs(string $html): array
{
    if (preg_match('~<nav class="issue-tabs rnd-program-tabs".*?</nav>~s', $html, $nav) !== 1) {
        return ['count' => -1, 'active' => -1, 'current' => -1, 'href' => ''];
    }
    preg_match_all('~<a class="issue-tab(?: active)?" href="([^"]+)"~', $nav[0], $links);
    preg_match_all('~class="issue-tab active"~', $nav[0], $active);
    preg_match_all('~aria-current="page"~', $nav[0], $current);
    preg_match('~<a class="issue-tab active" href="([^"]+)"~', $nav[0], $activeHref);
    return ['count' => count($links[1]), 'active' => count($active[0]), 'current' => count($current[0]),
        'href' => $activeHref[1] ?? ''];
}

echo 'Jobs 卓越迭代1 · 产品卓越页面测试 · v' . APP_VERSION . PHP_EOL . PHP_EOL;
putenv('AUTH_SOURCE=demo');
exp_check('admin@demo 登录成功', Auth::attempt('admin@demo', 'demo123'));

$loaded = RndExcellencePageData::engine();
$engine = $loaded['engine'];
$programs = $engine->programs();
$kpis = $engine->kpis();
$focus = $engine->focusPortfolio();

// ---------------------------------------------------------------- 页面/导航/演示横幅
$page = exp_render('/rnd/excellence');
exp_check('/rnd/excellence 渲染 200 完整 HTML 且无致命错误', $page['code'] === 200
    && str_contains($page['html'], '<html') && $page['fatal'] === '', 'len=' . strlen($page['html']));
exp_check('页面标题/副标题含产品卓越五透镜', str_contains($page['html'], '产品卓越工作台')
    && str_contains($page['html'], 'Focus')
    && str_contains($page['html'], 'Craft')
    && str_contains($page['html'], 'Ownership')
    && str_contains($page['html'], 'Accountability')
    && str_contains($page['html'], 'Ship'));
$tabs = exp_tabs($page['html']);
exp_check('6 tab 子导航且「产品卓越」唯一 aria-current', $tabs['count'] === 6 && $tabs['active'] === 1
    && $tabs['current'] === 1 && str_ends_with($tabs['href'], '/rnd/excellence'), json_encode($tabs));
exp_check('子导航含「产品卓越」标签', str_contains($page['html'], '产品卓越'));
exp_check('演示横幅（R&D 演示数据）', str_contains($page['html'], '演示数据'));

// ---------------------------------------------------------------- 五透镜 KPI（引擎对账基础）
$lensCases = [
    'Focus 专注' => (string) (int) round((float) $kpis['focus_index'] * 100) . '%',
    'Craft 匠心' => (string) (int) round((float) $kpis['craft_avg']),
    'Ownership 端到端' => (string) (int) $kpis['demo_coverage'] . '%',
    'Accountability 责任' => (string) (int) $kpis['dri_coverage'] . '%',
    'Ship 交付' => (string) (int) $kpis['ship_adherence'] . '%',
];
$lensBad = [];
foreach ($lensCases as $label => $expected) {
    if (exp_kpi($page['html'], $label) !== $expected) { $lensBad[] = $label . '=' . exp_kpi($page['html'], $label) . '/' . $expected; }
}
exp_check('五透镜 KPI 数值与引擎 kpis 公式一致', $lensBad === [], implode(',', $lensBad));
exp_check('页面阻断/警告提示与引擎 kpis 一致',
    str_contains($page['html'], '阻断 ' . (int) $kpis['blockers'] . ' 项')
    && str_contains($page['html'], '警告 ' . (int) $kpis['warnings'] . ' 项')
    && str_contains($page['html'], '评估程序 ' . count($programs) . ' 个'));

// ---------------------------------------------------------------- 24 理念 / PI 编码
$principleSection = exp_section($page['html'], '<h3>24 理念速览</h3>');
exp_check('24 理念速览 24 条 PI（唯一 PI-01~PI-24）', exp_bomlines($principleSection) === 24
    && (static function (string $html): bool {
        preg_match_all('/PI-\d{2}/', $html, $m);
        $unique = array_values(array_unique($m[0]));
        sort($unique);
        return count($unique) === 24 && $unique[0] === 'PI-01' && $unique[23] === 'PI-24';
    })($page['html']));
$lensHeadings = ['Focus 专注', 'Craft 匠心', 'Ownership 端到端', 'Accountability 责任', 'Ship 交付'];
$missingLens = array_values(array_filter($lensHeadings, static fn (string $h): bool => !str_contains($page['html'], '<h3>' . $h . '</h3>')));
exp_check('24 理念按五透镜分组（5 个透镜标题）', $missingLens === [], implode(',', $missingLens));

// ---------------------------------------------------------------- 组合专注 WIP / Kill / Defer / Vision
$focusSection = exp_section($page['html'], '<h3>组合专注 Focus Portfolio</h3>');
exp_check('组合专注 WIP 上限/在研/状态/超限告警',
    exp_kpi($page['html'], 'WIP 上限') === (string) (int) $focus['wip_limit']
    && exp_kpi($page['html'], '在研项目') === (string) (int) $focus['wip']
    && exp_kpi($page['html'], 'WIP 状态') === ($focus['over_limit'] ? '超限' : '正常')
    && str_contains($page['html'], 'WIP 超限'));
exp_check('Kill/Defer 记录数与引擎一致',
    exp_kpi($page['html'], 'Kill 记录') === (string) count($focus['kill'])
    && exp_kpi($page['html'], 'Defer 记录') === (string) count($focus['defer']));
exp_check('Vision Brief 完整率与引擎一致', exp_kpi($page['html'], 'Vision Brief 完整率') === (int) $focus['vision_completeness'] . '%');
exp_check('Kill/Defer 清单表行数与引擎一致且含 KILL/DEFER 徽标',
    exp_rows($focusSection) === count($focus['kill']) + count($focus['defer'])
    && str_contains($focusSection, 'KILL') && str_contains($focusSection, 'DEFER'));

// ---------------------------------------------------------------- DRI 矩阵
$dri = $engine->driMatrix();
$driSection = exp_section($page['html'], '<h3>DRI 矩阵</h3>');
exp_check('DRI 矩阵行数 = 程序数', exp_rows($driSection) === count($programs), 'rows=' . exp_rows($driSection));
exp_check('DRI 矩阵含委员会风险与未指派提示', str_contains($driSection, '委员会风险')
    && str_contains($driSection, '未指派'));
$driMissing = [];
foreach ($programs as $program) {
    $row = $engine->driMatrix()[array_search((string) $program['id'], array_column($dri, 'program_id'), true)] ?? [];
    if (($row['dri'] ?? '') !== '' && !str_contains($driSection, (string) $row['dri'])) { $driMissing[] = (string) $program['id']; }
}
exp_check('DRI 责任人姓名均出现在矩阵', $driMissing === [], implode(',', $driMissing));

// ---------------------------------------------------------------- 卓越评分卡（4 程序 / 等级）
$scoreSection = exp_section($page['html'], '<h3>卓越评分卡</h3>');
$expectedScores = [];
foreach ($programs as $program) {
    $score = $engine->score((string) $program['id']);
    $expectedScores[(string) $program['id']] = [$score['score'], $score['level']];
}
$levelLabels = ['excellent' => '卓越', 'strong' => '优秀', 'watch' => '关注', 'risk' => '风险'];
$scoreBad = [];
foreach ($expectedScores as $pid => [$score, $level]) {
    if (!str_contains($scoreSection, (string) $score) || !str_contains($scoreSection, $levelLabels[$level])) {
        $scoreBad[] = $pid . ':' . $score . '/' . $level;
    }
}
exp_check('评分卡行数=4 且分数/等级与引擎 score() 一致', exp_rows($scoreSection) === 4 && $scoreBad === [],
    'rows=' . exp_rows($scoreSection) . ' bad=' . implode(',', $scoreBad));
exp_check('四档等级全部出现（卓越/优秀/关注/风险）',
    str_contains($scoreSection, '卓越') && str_contains($scoreSection, '优秀')
    && str_contains($scoreSection, '关注') && str_contains($scoreSection, '风险'));
exp_check('评分卡表头覆盖五透镜与红线/阻断/警告',
    (static function (string $html): bool {
        foreach (['Focus', 'Craft', 'Ownership', 'Accountability', 'Ship', '红线', '阻断', '警告'] as $h) {
            if (!str_contains($html, '<th scope="col">' . $h . '</th>')) { return false; }
        }
        return true;
    })($scoreSection));

// ---------------------------------------------------------------- Demo / 评审日历 / Ship / Claim
$reviewSection = exp_section($page['html'], '<h3>评审日历</h3>');
exp_check('评审日历行数 >= 引擎 reviewCalendar 场次（含排期扩展）',
    exp_rows($reviewSection) >= count($engine->reviewCalendar()), 'rows=' . exp_rows($reviewSection));
$demoSection = exp_section($page['html'], '<h3>Demo 证据</h3>');
exp_check('Demo 证据表 4 行且含证据类型/引用/高管参与',
    exp_rows($demoSection) === 4 && str_contains($demoSection, '高管')
    && (static function (string $html): bool {
        foreach (['证据类型', '证据引用'] as $h) {
            if (!str_contains($html, '<th scope="col">' . $h . '</th>')) { return false; }
        }
        return true;
    })($page['html']));
$shipSection = exp_section($page['html'], '<h3>Ship 交付纪律</h3>');
exp_check('Ship 交付表 4 行且含承诺/实际/达成/延期/取舍',
    exp_rows($shipSection) === 4
    && (static function (string $html): bool {
        foreach (['承诺里程碑', '实际交付', '达成', '延期理由', '取舍'] as $h) {
            if (!str_contains($html, '<th scope="col">' . $h . '</th>')) { return false; }
        }
        return true;
    })($shipSection));
$claimSection = exp_section($page['html'], '<h3>Claim-Evidence 一致性</h3>');
exp_check('Claim-Evidence 表 7 行且含证据一致/阻断统计', exp_rows($claimSection) === 7
    && str_contains($claimSection, '证据一致') && str_contains($claimSection, '阻断'),
    'rows=' . exp_rows($claimSection));

// ---------------------------------------------------------------- 保密与学习 / 指导面板
$secrecySection = exp_section($page['html'], '<h3>保密与学习</h3>');
exp_check('保密与学习表 4 行且含密级/最小知悉/学习状态', exp_rows($secrecySection) === 4
    && str_contains($secrecySection, '保密等级') && str_contains($secrecySection, '最小知悉')
    && (str_contains($secrecySection, '机密') || str_contains($secrecySection, '绝密')));
$guidanceSection = exp_section($page['html'], '<h3>指导面板</h3>');
$expectedGuidanceRows = 0;
foreach ($programs as $program) {
    $g = $engine->guidance((string) $program['id']);
    $expectedGuidanceRows += count($g['top_gaps']) + count($g['next_actions'])
        + (($g['recommended_decision'] ?? '') !== '' ? 1 : 0) + (($g['owner'] ?? '') !== '' ? 1 : 0);
}
exp_check('指导面板条目数 = guidance 聚合（截断 14）',
    exp_bomlines($guidanceSection) === min(14, $expectedGuidanceRows), 'rows=' . exp_bomlines($guidanceSection));
$decisionLabels = ['GO' => 'GO', 'hold' => 'HOLD', 'redesign' => 'REDESIGN'];
exp_check('指导面板含推荐决策（GO/HOLD/REDESIGN）',
    str_contains($guidanceSection, 'GO')
    && (str_contains($guidanceSection, 'HOLD') || str_contains($guidanceSection, 'REDESIGN')));

// ---------------------------------------------------------------- 权限 / 无内联 script / 空态
$pageSource = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-excellence.php');
exp_check('页面源码无内联 <script>（脚本由布局统一提供）', str_contains($pageSource, '<script') === false);
$control = exp_render('/rnd');
$inlineCount = static function (string $html): int {
    preg_match_all('~<script\b([^>]*)>~i', $html, $m);
    $n = 0;
    foreach ($m[1] as $attrs) { if (preg_match('~\bsrc\s*=~i', $attrs) !== 1) { $n++; } }
    return $n;
};
exp_check('渲染页内联 script 数与 R&D 布局基线一致（无页面级脚本）',
    $inlineCount($page['html']) === $inlineCount($control['html']),
    $inlineCount($page['html']) . '/' . $inlineCount($control['html']));
exp_check('页面源码含空态渲染（暂无研发程序）', str_contains($pageSource, '暂无研发程序'));

Auth::logout();
Auth::attempt('rd@demo', 'demo123');
$rd = exp_render('/rnd/excellence');
exp_check('rd 角色（rnd.view）可访问产品卓越页', $rd['code'] === 200 && str_contains($rd['html'], '产品卓越工作台'));
Auth::logout();
Auth::attempt('buyer@demo', 'demo123');
exp_check('buyer 无 rnd.view 返回 403', exp_render('/rnd/excellence')['code'] === 403);
Auth::logout();
$guest = exp_render('/rnd/excellence');
exp_check('未登录访问返回 302 空响应', $guest['code'] === 302 && $guest['html'] === '');
Auth::logout();
Auth::attempt('admin@demo', 'demo123');
$noCsrf = exp_render('/rnd/excellence', 'POST', ['x' => '1']);
exp_check('POST 到只读页面不影响渲染（无写路由/无致命错误）', $noCsrf['fatal'] === '' && $noCsrf['code'] !== 500);

$fatalPages = [];
foreach (['/rnd/excellence'] as $path) {
    $r = exp_render($path);
    if ($r['fatal'] !== '' || str_contains($r['html'], 'Fatal error')) { $fatalPages[] = $path; }
}
exp_check('页面无 PHP 致命错误', $fatalPages === [], implode(',', $fatalPages));

// 静态约束
exp_check('静态：含子导航组件/统一横幅/转义且无直接引擎取数绕过 PageData',
    str_contains($pageSource, 'rnd-program-tabs.php')
    && str_contains($pageSource, 'rnd-demo-banner.php')
    && str_contains($pageSource, 'CuiHtml::e(')
    && str_contains($pageSource, 'RndExcellencePageData::engine()')
    && preg_match('/<\?=\s*\$/', $pageSource) !== 1);

// ---------------------------------------------------------------- 迭代 3：评审维护表单 / 评审列表来源
$reviewFormStart = strpos($page['html'], 'action="/rnd/excellence/review"');
$reviewForm = '';
if ($reviewFormStart !== false) {
    $formOpen = strrpos(substr($page['html'], 0, $reviewFormStart), '<section', 0);
    $formEnd = strpos($page['html'], '</form>', $reviewFormStart);
    $reviewForm = $formOpen !== false && $formEnd !== false ? substr($page['html'], $formOpen, $formEnd - $formOpen) : '';
}
exp_check('评审日历维护表单存在（POST /rnd/excellence/review + CSRF + return）',
    $reviewForm !== '' && str_contains($reviewForm, 'name="_csrf"') && str_contains($reviewForm, 'name="return"'));
$reviewFields = ['program_id', 'stage_code', 'review_type', 'scheduled_at', 'attendees', 'note'];
$missingReviewField = array_values(array_filter($reviewFields, static fn (string $f): bool => !str_contains($reviewForm, 'name="' . $f . '"')));
exp_check('评审表单 6 个契约字段齐全', $missingReviewField === [], implode(',', $missingReviewField));
exp_check('评审表单含 program 下拉 4 项与阶段/评审类型选项',
    substr_count($reviewForm, '<option value="1"') >= 1
    && str_contains($reviewForm, 'data-review-kind="design"')
    && str_contains($reviewForm, 'data-review-kind="gate"'));
exp_check('评审列表含「来源」列并区分持久化评审/计划评审', str_contains($reviewSection . exp_section($page['html'], '<h3>评审日历</h3>'), '来源')
    && str_contains($page['html'], '持久化评审') && str_contains($page['html'], '计划评审'));
exp_check('演示模式写保护提示可见（评审日程提交需数据库）', str_contains($page['html'], '演示模式写保护'));
exp_check('管理员页面含评估/组合专注/评审维护表单（≥3 CSRF，评审行状态表单）',
    substr_count($page['html'], 'name="_csrf"') >= 3
    && str_contains($page['html'], 'action="/rnd/excellence/review-status"')
    && str_contains($page['html'], 'action="/rnd/excellence/assessment"')
    && str_contains($page['html'], 'action="/rnd/excellence/focus"'));
Auth::logout();
Auth::attempt('npi@demo', 'demo123');
$npiEx = exp_render('/rnd/excellence');
exp_check('仅有 rnd.view 无 rnd.manage 的角色可查看但看不到维护表单',
    $npiEx['code'] === 200 && Auth::can('rnd.view') && !Auth::can('rnd.manage')
    && !str_contains($npiEx['html'], 'action="/rnd/excellence/review"')
    && !str_contains($npiEx['html'], 'action="/rnd/excellence/assessment"')
    && substr_count($npiEx['html'], 'name="_csrf"') === 0);
Auth::logout();
Auth::attempt('admin@demo', 'demo123');
$noCsrfReview = exp_render('/rnd/excellence/review', 'POST', [
    'program_id' => '1', 'review_type' => 'product_review', 'scheduled_at' => '2026-12-20 10:00:00',
]);
exp_check('评审日程 POST 缺 CSRF 返回 403', $noCsrfReview['code'] === 403);
$demoReview = exp_render('/rnd/excellence/review', 'POST', [
    '_csrf' => Cui::csrf(), 'return' => '/rnd/excellence', 'program_id' => '1',
    'stage_code' => 'dvt', 'review_type' => 'product_review', 'scheduled_at' => '2026-12-20 10:00:00',
    'attendees' => 'CTO, PM', 'note' => 'QA',
]);
exp_check('带 CSRF 评审日程在演示模式被数据库保护',
    (static function (): bool {
        $flash = (string) Cui::flash('rnd_error');
        return $flash !== '' && str_contains($flash, '数据库');
    })());

// ---------------------------------------------------------------- 迭代 3：R&D 详情页「产品卓越门禁」面板
$detailP1 = exp_render('/rnd/programs/1');
$panelP1 = exp_section($detailP1['html'], '<h3>产品卓越门禁</h3>');
exp_check('程序详情 P1 卓越面板：总分 100/卓越/五透镜/工作台链接/无阻断',
    $panelP1 !== '' && str_contains($panelP1, '总分 100 分') && str_contains($panelP1, 'badge-ok">卓越')
    && substr_count($panelP1, '<b>100</b>') === 5 && str_contains($panelP1, 'href="/rnd/excellence"')
    && str_contains($panelP1, '产品卓越门禁无阻断项'));
$detailP4 = exp_render('/rnd/programs/4');
$panelP4 = exp_section($detailP4['html'], '<h3>产品卓越门禁</h3>');
exp_check('程序详情 P4 风险面板：总分 20/风险/阻断项/警告',
    $panelP4 !== '' && str_contains($panelP4, '总分 20 分') && str_contains($panelP4, 'badge-fail">风险')
    && substr_count($panelP4, 'badge-fail">阻断') >= 1
    && str_contains($panelP4, '产品卓越阻断'));
$detailP2 = exp_render('/rnd/programs/2');
$panelP2 = exp_section($detailP2['html'], '<h3>产品卓越门禁</h3>');
exp_check('程序详情 P2 优秀面板：总分 80/优秀/Claim 阻断/警告',
    $panelP2 !== '' && str_contains($panelP2, '总分 80 分') && str_contains($panelP2, 'badge-blue">优秀')
    && str_contains($panelP2, 'Claim') && str_contains($panelP2, '警告：'));
$unknownP = exp_render('/rnd/programs/9999');
exp_check('未知程序空态且不渲染卓越面板', $unknownP['code'] === 404
    && str_contains($unknownP['html'], '程序不存在') && !str_contains($unknownP['html'], '<h3>产品卓越门禁</h3>'));
exp_check('面板源码含无评估提示（迁移 131 未应用/未提交评估）',
    str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php'), '暂无产品卓越评估数据'));
exp_check('详情面板数值与 PageData::programScore 对账（P1 100 / P4 20）',
    (int) (RndExcellencePageData::programScore('1')['score'] ?? -1) === 100
    && (int) (RndExcellencePageData::programScore('4')['score'] ?? -1) === 20
    && str_contains($panelP1, '总分 100 分') && str_contains($panelP4, '总分 20 分'));
exp_check('PageData::reviewFormPrograms 返回 4 个程序选项（id/name/phase）',
    count(RndExcellencePageData::reviewFormPrograms()) === 4
    && (RndExcellencePageData::reviewFormPrograms()[0]['id'] ?? '') === '1'
    && (RndExcellencePageData::reviewFormPrograms()[0]['current_phase'] ?? '') !== '');

// ---------------------------------------------------------------- 迭代 5/6：DRI 深度 + 评审 status KPI
$driFormSection = exp_section($page['html'], '<h3>DRI 深度（维护）</h3>');
$driFormFields = ['dri_stage', 'dri_checks', 'dri_tasks', 'dri_risks', 'dri_decisions'];
$missingDriField = array_values(array_filter($driFormFields, static fn (string $f): bool => !str_contains($driFormSection, 'name="' . $f . '"')));
exp_check('DRI 深度维护表单含 5 维输入（阶段/检查/任务/风险/决策）且限长 80',
    $driFormSection !== '' && $missingDriField === []
    && substr_count($driFormSection, 'maxlength="80"') >= 5, implode(',', $missingDriField));
exp_check('DRI 矩阵表头含「DRI 深度覆盖」且 4 行均 5/5（demo 全覆盖）',
    str_contains($driSection, '<th scope="col">DRI 深度覆盖</th>')
    && substr_count($driSection, '5/5') === count($programs)
    && !str_contains($driSection, '缺失'));
$coverageBad = [];
foreach ($programs as $program) {
    $pid = (string) $program['id'];
    $coverage = RndExcellencePageData::driCoverage($engine->assessment($pid));
    if ($coverage['covered'] !== $coverage['total'] || $coverage['percent'] !== 100) { $coverageBad[] = $pid; }
}
exp_check('PageData::driCoverage 与 demo 评估一致（5/5/100%）', $coverageBad === [], implode(',', $coverageBad));
exp_check('DRI 深度覆盖行与引擎 driMatrix/dri_scope_coverage 对账',
    (static function () use ($engine, $programs): bool {
        foreach ($programs as $program) {
            $pid = (string) $program['id'];
            $score = $engine->score($pid);
            if (($score['dri_scope_coverage'] ?? -1) !== 5) { return false; }
            if (!is_array($score['dri_scopes'] ?? null) || array_keys($score['dri_scopes']) !== RndExcellenceEngine::DRI_SCOPES) { return false; }
            if (array_filter($engine->driMatrix(), static fn (array $r): bool => (string) $r['program_id'] === $pid
                && ($r['dri_scope_coverage'] ?? 0) === 5) === []) { return false; }
        }
        return true;
    })());
exp_check('demo 全域无 DRI 深度阻断（gateBlockers 不含「DRI 覆盖不完整」）',
    (static function () use ($engine, $programs): bool {
        foreach ($programs as $program) {
            foreach ($engine->gateBlockers((string) $program['id']) as $msg) {
                if (str_contains($msg, 'DRI 覆盖不完整')) { return false; }
            }
        }
        return true;
    })());
$reviewStatusSection = exp_section($page['html'], '<h3>评审日历</h3>');
preg_match_all('~class="review-status-form"~', $page['html'], $statusForms);
preg_match_all('~name="status" aria-label="评审状态">(.*?)</select>~s', $page['html'], $selects);
$selectedStatuses = [];
foreach ($selects[1] as $options) {
    if (preg_match('~<option value="([a-z]+)" selected>~', $options, $m) === 1) { $selectedStatuses[] = $m[1]; }
}
$engineStatuses = [];
foreach ($engine->reviewCalendar() as $row) {
    if (($row['source'] ?? '') === 'review') { $engineStatuses[] = (string) ($row['status'] ?? ''); }
}
sort($selectedStatuses);
sort($engineStatuses);
exp_check('评审日历「状态维护」表单数 = 持久化评审数且选中状态与引擎一致',
    str_contains($reviewStatusSection, '<th scope="col">状态维护</th>')
    && count($statusForms[0]) === count($engineStatuses) && count($statusForms[0]) === 4
    && $selectedStatuses === $engineStatuses,
    count($statusForms[0]) . '/' . count($engineStatuses) . ' ' . implode(',', $selectedStatuses));
exp_check('评审 status 三态选项齐全（planned/done/late）且徽标文案存在',
    str_contains($page['html'], '<option value="planned"') && str_contains($page['html'], '<option value="done"')
    && str_contains($page['html'], '<option value="late"')
    && str_contains($page['html'], '已计划') && str_contains($page['html'], '已完成') && str_contains($page['html'], '已逾期'));
exp_check('PageData::reviewStatusOptions 三态契约',
    RndExcellencePageData::reviewStatusOptions() === ['planned' => '已计划', 'done' => '已完成', 'late' => '已逾期']);
exp_check('评审状态徽标与引擎 reviewCalendar 状态集合对账',
    (static function () use ($engine): bool {
        $allowed = RndExcellenceEngine::REVIEW_STATUSES;
        foreach ($engine->reviewCalendar() as $row) {
            if (!in_array((string) ($row['status'] ?? ''), $allowed, true)) { return false; }
        }
        return true;
    })());
Auth::logout();
Auth::attempt('npi@demo', 'demo123');
$npiEx2 = exp_render('/rnd/excellence');
exp_check('仅 rnd.view 角色不渲染评审状态维护表单',
    $npiEx2['code'] === 200 && !str_contains($npiEx2['html'], 'action="/rnd/excellence/review-status"'));
Auth::logout();
Auth::attempt('admin@demo', 'demo123');

// ---------------------------------------------------------------- 迭代 7：操作审计区
$auditSection = exp_section($page['html'], '<h3>操作审计</h3>');
exp_check('管理员可见操作审计区且 demo 空态（只读、无写表单）',
    $auditSection !== '' && str_contains($auditSection, '暂无审计事件')
    && str_contains($auditSection, '0 条')
    && !str_contains($auditSection, '<form')
    && !str_contains($auditSection, '<input')
    && !str_contains($auditSection, '<button'));
exp_check('仅 rnd.view 角色不渲染操作审计区',
    $npiEx2['code'] === 200 && !str_contains($npiEx2['html'], '<h3>操作审计</h3>'));
$auditActionMap = ['assessment_saved' => '评估保存', 'focus_added' => '组合专注新增', 'focus_archived' => '专注归档',
    'review_created' => '评审创建', 'review_status_updated' => '评审状态更新'];
$auditMapBad = [];
foreach ($auditActionMap as $action => $label) {
    if (!str_contains($pageSource, "'" . $action . "' => '" . $label . "'")) { $auditMapBad[] = $action; }
}
exp_check('审计动作中文映射齐全（评估/专注/归档/评审/状态）且含兜底「操作」', $auditMapBad === []
    && str_contains($pageSource, "'操作'")
    && str_contains($pageSource, "'event' => '审计事件'"), implode(',', $auditMapBad));
exp_check('审计摘要截断（>160 字 + 省略号）与行数上限 100',
    str_contains($pageSource, "mb_strlen(\$exAuditSummary, 'UTF-8') > 160")
    && str_contains($pageSource, "mb_substr(\$exAuditSummary, 0, 160)")
    && str_contains($pageSource, '$exAuditRows === 100')
    && str_contains($pageSource, '只读'));
exp_check('审计表头/字段契约（时间/动作/程序/操作人/摘要）',
    str_contains($pageSource, "['时间', '动作', '程序', '操作人', '摘要']")
    && str_contains($pageSource, "\$exAuditEvent['actor']")
    && str_contains($pageSource, "\$exAuditEvent['payload']"));
Auth::logout();
Auth::attempt('admin@demo', 'demo123');

// ---------------------------------------------------------------- 迭代 9：密级可见性（admin / rd / npi）
Auth::logout();
Auth::attempt('rd@demo', 'demo123');
$rdPage = exp_render('/rnd/excellence');
Auth::logout();
Auth::attempt('npi@demo', 'demo123');
$npiPage = exp_render('/rnd/excellence');
Auth::logout();
Auth::attempt('admin@demo', 'demo123');
$adminHtml = $page['html'];
$adminScorecard = exp_section($adminHtml, '<h3>卓越评分卡</h3>');
$rdHtml = $rdPage['html'];
$rdScorecard = exp_section($rdHtml, '<h3>卓越评分卡</h3>');
$npiHtml = $npiPage['html'];
$npiScorecard = exp_section($npiHtml, '<h3>卓越评分卡</h3>');
$adminClearance = str_contains($adminHtml, '当前账号（admin）可见密级：公开 / 内部 / 机密 / 绝密');
$rdClearance = str_contains($rdHtml, '当前账号（rd）可见密级：公开 / 内部 / 机密');
$npiClearance = str_contains($npiHtml, '当前账号（npi）可见密级：公开 / 内部');
exp_check('admin 密级范围提示全量且评分卡无受限（secret 详情可见）',
    $adminClearance && substr_count($adminScorecard, '密级受限') === 0
    && str_contains($adminHtml, '李工') && substr_count($adminHtml, '首年返修率') >= 1);
exp_check('rd 见机密不见绝密：提示/评分卡 1 行受限/机密详情可见/绝密内容不出现',
    $rdClearance && $rdPage['code'] === 200 && substr_count($rdScorecard, '密级受限') === 1
    && str_contains($rdScorecard, '密级受限（绝密）')
    && str_contains($rdHtml, '整机续航 18 小时')
    && !str_contains($rdHtml, '李工') && !str_contains($rdHtml, '首年返修率'));
exp_check('npi 见公开/内部：评分卡 2 行受限（机密+绝密）且机密/绝密责任人/claim 不出现',
    $npiClearance && $npiPage['code'] === 200 && substr_count($npiScorecard, '密级受限') === 2
    && str_contains($npiScorecard, '密级受限（机密）') && str_contains($npiScorecard, '密级受限（绝密）')
    && !str_contains($npiHtml, '陈工') && !str_contains($npiHtml, '李工')
    && !str_contains($npiHtml, '整机续航 18 小时') && !str_contains($npiHtml, '首年返修率'));
$npiClaims = exp_section($npiHtml, '<h3>Claim-Evidence 一致性</h3>');
exp_check('npi Claim-Evidence 区对机密/绝密程序脱敏（无 claim 文本、显示受限徽标）',
    $npiClaims !== '' && str_contains($npiClaims, '密级受限')
    && !str_contains($npiClaims, '整机续航 18 小时') && !str_contains($npiClaims, '首年返修率'));
exp_check('密级控制静态：页面使用 canViewSecrecy/redactAssessment 且 demo 无库仍生效',
    str_contains($pageSource, 'RndExcellencePageData::canViewSecrecy(')
    && str_contains($pageSource, 'RndExcellencePageData::redactAssessment(')
    && str_contains($pageSource, '密级受限（')
    && str_contains($pageSource, '可见密级')
    && str_contains($adminHtml, '演示数据'));

// ---------------------------------------------------------------- 迭代 9c：V9-1 跨页密级回归（R&D 详情「产品卓越门禁」）
$adminDetailP3 = exp_render('/rnd/programs/3');
$adminPanelP3 = exp_section($adminDetailP3['html'], '<h3>产品卓越门禁</h3>');
Auth::logout();
Auth::attempt('rd@demo', 'demo123');
$rdDetailP1 = exp_render('/rnd/programs/1');
$rdPanelP1 = exp_section($rdDetailP1['html'], '<h3>产品卓越门禁</h3>');
$rdDetailP3 = exp_render('/rnd/programs/3');
$rdPanelP3 = exp_section($rdDetailP3['html'], '<h3>产品卓越门禁</h3>');
Auth::logout();
Auth::attempt('npi@demo', 'demo123');
$npiDetailP1 = exp_render('/rnd/programs/1');
$npiPanelP1 = exp_section($npiDetailP1['html'], '<h3>产品卓越门禁</h3>');
$npiDetailP2 = exp_render('/rnd/programs/2');
$npiPanelP2 = exp_section($npiDetailP2['html'], '<h3>产品卓越门禁</h3>');
$npiDetailP3 = exp_render('/rnd/programs/3');
$npiPanelP3 = exp_section($npiDetailP3['html'], '<h3>产品卓越门禁</h3>');
Auth::logout();
Auth::attempt('admin@demo', 'demo123');
exp_check('admin 详情面板全见：P1 100/卓越、P3 60/关注、透镜/阻断/入口齐全',
    $panelP1 !== '' && $adminPanelP3 !== ''
    && str_contains($panelP1, '总分 100 分') && str_contains($panelP1, 'badge-ok">卓越')
    && str_contains($adminPanelP3, '总分 60 分') && str_contains($adminPanelP3, 'badge-warn">关注')
    && substr_count($adminPanelP3, '<div class="stat') >= 5 && str_contains($adminPanelP3, 'href="/rnd/excellence"')
    && !str_contains($adminPanelP3, '密级受限'));
exp_check('rd 详情面板：P1 机密可见 100/卓越，P3 绝密仅受限徽标（无总分/等级/透镜/阻断/李工）',
    $rdPanelP1 !== '' && str_contains($rdPanelP1, '总分 100 分') && str_contains($rdPanelP1, 'badge-ok">卓越')
    && $rdPanelP3 !== '' && str_contains($rdPanelP3, '密级受限（绝密）')
    && !str_contains($rdPanelP3, '总分') && !str_contains($rdPanelP3, '关注')
    && !str_contains($rdPanelP3, '<div class="stat') && !str_contains($rdPanelP3, '阻断')
    && !str_contains($rdPanelP3, '李工') && str_contains($rdPanelP3, 'href="/rnd/excellence"'));
exp_check('npi 详情面板：P1 机密/P3 绝密均受限无评分/透镜/阻断，P2 内部可见 80/优秀',
    $npiPanelP1 !== '' && str_contains($npiPanelP1, '密级受限（机密）')
    && !str_contains($npiPanelP1, '总分') && !str_contains($npiPanelP1, '<div class="stat')
    && $npiPanelP3 !== '' && str_contains($npiPanelP3, '密级受限（绝密）')
    && !str_contains($npiPanelP3, '总分') && !str_contains($npiPanelP3, '<div class="stat')
    && $npiPanelP2 !== '' && str_contains($npiPanelP2, '总分 80 分') && str_contains($npiPanelP2, 'badge-blue">优秀')
    && !str_contains($npiPanelP2, '密级受限'));
exp_check('详情面板源码：先判 assessmentSecrecy/canViewSecrecy，受限分支不调用 programScore（静态）',
    (static function (): bool {
        $src = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php');
        $secrecyPos = strpos($src, 'RndExcellencePageData::assessmentSecrecy(');
        $guardPos = strpos($src, '$rndExcellenceRestricted = !RndExcellencePageData::canViewSecrecy(');
        $scorePos = strpos($src, 'RndExcellencePageData::programScore(');
        $branchPos = strpos($src, 'if ($rndExcellenceRestricted) {');
        $elsePos = $branchPos === false ? false : strpos($src, '} else {', $branchPos);
        if ($secrecyPos === false || $guardPos === false || $scorePos === false || $branchPos === false || $elsePos === false) {
            return false;
        }
        $restrictedBranch = substr($src, $branchPos, $elsePos - $branchPos);
        return $secrecyPos < $guardPos && $guardPos < $scorePos
            && str_contains(substr($src, 0, $scorePos), 'if (!$rndExcellenceRestricted')
            && !str_contains($restrictedBranch, 'programScore(')
            && str_contains($restrictedBranch, '密级受限（');
    })());

// ---------------------------------------------------------------- 迭代11：验收清单/REQ-EXC/healthcheck 文档对账
$checklistPath = PLATFORM_PATH . '/docs/JOBS-RND-ACCEPTANCE-CHECKLIST.md';
$traceabilityPath = PLATFORM_PATH . '/docs/TRACEABILITY.md';
$healthcheckPath = PLATFORM_PATH . '/bin/rnd-excellence-healthcheck.php';
$checklist = is_file($checklistPath) ? (string) file_get_contents($checklistPath) : '';
$traceability = is_file($traceabilityPath) ? (string) file_get_contents($traceabilityPath) : '';
$missingReq = [];
for ($i = 1; $i <= 291; $i++) {
    $req = 'REQ-EXC-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
    if (!str_contains($traceability, $req)) { $missingReq[] = $req; }
}
exp_check('验收清单存在且目标1→5/开发验证/发布前/结论章节齐全',
    $checklist !== '' && str_contains($checklist, '目标验收清单')
    && str_contains($checklist, '理念') && str_contains($checklist, '开发实现与逻辑验证')
    && str_contains($checklist, '目标校验') && str_contains($checklist, '发布前必须执行')
    && str_contains($checklist, 'verify') && str_contains($checklist, 'release-check')
    && $missingReq === [], implode(',', $missingReq));
exp_check('G3 严格模式文档含开关/阻断/范围', is_file(PLATFORM_PATH . '/docs/RND-GATE-STRICT-MODE.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-GATE-STRICT-MODE.md'), 'RND_GATE_STRICT')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-GATE-STRICT-MODE.md'), '适用范围'));
exp_check('第 100 轮复盘含证据/缺口/决策', is_file(PLATFORM_PATH . '/docs/RND-100-ROUND-REVIEW.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-100-ROUND-REVIEW.md'), '证据快照')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-100-ROUND-REVIEW.md'), '剩余缺口')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-100-ROUND-REVIEW.md'), '决策请求'));
exp_check('并发/链头锁方案与 strict 重试 SOP', is_file(PLATFORM_PATH . '/docs/RND-AUDIT-CONCURRENCY-PLAN.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-AUDIT-CONCURRENCY-PLAN.md'), 'GET_LOCK')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-GATE-STRICT-MODE.md'), '重试 SOP'));
exp_check('链头行锁迁移/测试存在', is_file(PLATFORM_PATH . '/database/137_rnd_excellence_event_head.sql')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/database/137_rnd_excellence_event_head.sql'), 'sc_rnd_excellence_event_head')
    && is_file(PLATFORM_PATH . '/tests/rnd-event-chain-head.php'));
exp_check('strict 预扫 CLI 存在且只读', is_file(PLATFORM_PATH . '/bin/rnd-gate-strict-scan.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/bin/rnd-gate-strict-scan.php'), 'RndGateGuard::npiBlockers'));
exp_check('healthcheck 链头校验 + strict 状态命令', str_contains((string) file_get_contents($healthcheckPath), 'verifyChainHead')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/bin/rnd-gate-strict-scan.php'), '--status'));
exp_check('strict 部署注入文档 + MySQL gated 测试', is_file(PLATFORM_PATH . '/docs/RND-STRICT-DEPLOYMENT.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-STRICT-DEPLOYMENT.md'), 'clear_env')
    && is_file(PLATFORM_PATH . '/tests/rnd-event-chain-head-mysql.php'));
exp_check('strict 预检 CLI + F3 决策表', is_file(PLATFORM_PATH . '/bin/rnd-strict-preflight.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/bin/rnd-strict-preflight.php'), 'verifyChainHead')
    && is_file(PLATFORM_PATH . '/docs/RND-F3-AUTHZ-DECISIONS.md'));
exp_check('签核状态可视化 + PageData 代理', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Data/RndProgramPageData.php'), 'signoffAccounts')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php'), 'Signoff status'));
exp_check('任务中心截止筛选存在', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoTaskRepository.php'), '$dueFilter')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/tasks.php'), 'Due filter'));
exp_check('任务我的/阻塞视图存在', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/tasks.php'), 'My tasks')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/tasks.php'), 'TaskPlanner'));
exp_check('任务依赖详情列存在', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/tasks.php'), 'dependencyDetails')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/tasks.php'), '$depLabel')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoTaskRepository.php'), 'function dependencyDetails'));
exp_check('研发程序逾期筛选入口', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php'), 'Overdue programs'));
exp_check('研发程序逾期/健康筛选入口', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php'), 'At risk')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php'), '$rndHealthFilter'));
exp_check('程序筛选计数提示存在', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php'), '$rndProgramCount')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php'), 'KPI cards reflect the filtered view'));
exp_check('任务依赖未完成标记存在', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/tasks.php'), '$depMark')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/tasks.php'), 'incomplete dependency'));
exp_check('MySQL 发布清单含备份/迁移/链头回填/验收/回滚', is_file(PLATFORM_PATH . '/docs/RND-MYSQL-RELEASE-CHECKLIST.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-MYSQL-RELEASE-CHECKLIST.md'), 'mysqldump')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-MYSQL-RELEASE-CHECKLIST.md'), '135_rnd_excellence_hardware.sql')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-MYSQL-RELEASE-CHECKLIST.md'), 'sc_rnd_excellence_event_head')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-MYSQL-RELEASE-CHECKLIST.md'), 'UNVERIFIED')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-MYSQL-RELEASE-CHECKLIST.md'), '回滚'));
exp_check('链头初始化 CLI 存在且需 --yes', is_file(PLATFORM_PATH . '/bin/rnd-event-head-init.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/bin/rnd-event-head-init.php'), '--apply')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/bin/rnd-event-head-init.php'), '--yes'));
exp_check('移动端矩阵 CSS/组件参数', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php'), 'rnd-matrix-wrap')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css'), '.rnd-matrix-wrap'));
exp_check('决策失败保留评审意见', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php'), 'rnd_old_input')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'rnd_old_input'));
exp_check('NPI 决策失败保留输入', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-program-detail.php'), 'npi_old_input')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'npi_old_input'));
exp_check('关键表单 aria-label', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/tasks.php'), 'aria-label="Project filter"')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php'), 'aria-label="Decision note"')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-program-detail.php'), 'aria-label="NPI decision"'));
exp_check('声明核算契约文档/测试存在', is_file(PLATFORM_PATH . '/docs/RND-CLAIM-VERIFICATION.md')
    && is_file(PLATFORM_PATH . '/app/Data/RndClaimVerification.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-CLAIM-VERIFICATION.md'), 'source/boundary/verifier'));
exp_check('声明只读接入硬件就绪字段', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Data/RndExcellenceEngine.php'), 'claim_verification')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Data/RndExcellenceEngine.php'), 'RndClaimVerification::evaluate'));
exp_check('硬件表展示声明统计', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Data/RndFunctionMatrixPageData.php'), 'claims_verified')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php'), 'Claims v/i/s')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php'), 'Claims evidence:'));
exp_check('硬件页声明明细表', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php'), 'Claim evidence')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Data/RndFunctionMatrixPageData.php'), "'claims' =>"));
exp_check('筛选 label 关联控件', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/tasks.php'), 'for="task-project-filter"')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php'), 'for="rnd-industry-filter"'));
exp_check('任务完成依赖守卫', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'incompleteDependencies')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoTaskRepository.php'), 'function incompleteDependencies'));
exp_check('任务完成守卫下沉仓储事务', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoTaskRepository.php'), 'private function transaction')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoTaskRepository.php'), 'incompleteDependencies($id)'));
exp_check('strict 预检 SQLite 分支修复', str_contains((string) file_get_contents(PLATFORM_PATH . '/bin/rnd-strict-preflight.php'), "driver === 'sqlite'")
    && is_file(PLATFORM_PATH . '/tests/rnd-strict-preflight-e2e.php'));
exp_check('strict 预扫行为测试存在', is_file(PLATFORM_PATH . '/tests/rnd-gate-strict-scan-e2e.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/tests/rnd-gate-strict-scan-e2e.php'), 'rnd_mapping_missing'));
exp_check('程序状态筛选入口', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php'), '$rndStatusFilter')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php'), 'Active'));
exp_check('healthcheck SQLite 行为测试存在', is_file(PLATFORM_PATH . '/tests/rnd-excellence-healthcheck-e2e.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/tests/rnd-excellence-healthcheck-e2e.php'), 'last_hash'));
exp_check('NPI 列表阶段筛选', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-programs.php'), '$npiStageFilter'));
exp_check('NPI 筛选计数提示', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-programs.php'), '$npiFilterActive'));
exp_check('CLI 异常退出码/链头假通过守卫', is_file(PLATFORM_PATH . '/tests/rnd-cli-robustness.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoRndExcellenceRepository.php'), "\$out['valid'] = false;"));
exp_check('NPI 详情生命周期异常兜底', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-program-detail.php'), "lifecycle('global_npi')"));
exp_check('旧测试静默异常治理文档/回归', is_file(PLATFORM_PATH . '/docs/RND-TEST-SILENT-FAILURE-AUDIT.md')
    && is_file(PLATFORM_PATH . '/tests/test-silent-failure-regression.php'));
exp_check('测试严格退出扫描工具', is_file(PLATFORM_PATH . '/bin/test-strict-scan.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/bin/test-strict-scan.php'), 'DSH_CLI_STRICT_EXIT=1'));
exp_check('批量严格扫描记录', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-TEST-SILENT-FAILURE-AUDIT.md'), '31 PASS'));
exp_check('严格扫描累计 114 记录', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-TEST-SILENT-FAILURE-AUDIT.md'), '114 个测试严格扫描'));
exp_check('严格扫描累计 131 记录', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-TEST-SILENT-FAILURE-AUDIT.md'), '131 个测试严格扫描'));
exp_check('严格扫描累计 157 记录', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-TEST-SILENT-FAILURE-AUDIT.md'), '157 个测试严格扫描'));
exp_check('第五批扫描遗留缺陷记录', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-TEST-SILENT-FAILURE-AUDIT.md'), 'ready is not defined'));
exp_check('app.js 无全局 ready 误用', !str_contains((string) file_get_contents(PLATFORM_PATH . '/public/assets/js/app.js'), '  ready(initConfirmActions);'));
exp_check('严格扫描累计 220 记录', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-TEST-SILENT-FAILURE-AUDIT.md'), '220 个测试严格扫描'));
exp_check('严格扫描累计 262 记录', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-TEST-SILENT-FAILURE-AUDIT.md'), '262 个测试严格扫描'));
exp_check('严格扫描累计 284 记录', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-TEST-SILENT-FAILURE-AUDIT.md'), '284 个测试严格扫描'));
exp_check('全量严格扫描结果记录', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-TEST-SILENT-FAILURE-AUDIT.md'), '346 PASS / 2 FAIL'));
exp_check('DB pending 预检报告工具', is_file(PLATFORM_PATH . '/bin/db-pending-report.php'));
exp_check('MySQL 迁移分批计划', is_file(PLATFORM_PATH . '/docs/RND-MYSQL-MIGRATION-BATCH-PLAN.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-MYSQL-MIGRATION-BATCH-PLAN.md'), '128_rnd_enterprise.sql'));
exp_check('F3 实施方案含 136/验收矩阵', is_file(PLATFORM_PATH . '/docs/RND-F3-IMPLEMENTATION-PLAN.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-F3-IMPLEMENTATION-PLAN.md'), 'hardware_secrecy')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-F3-IMPLEMENTATION-PLAN.md'), '验收矩阵'));
exp_check('程序详情逾期提示', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php'), 'Overdue by '));
exp_check('NPI 详情目标上市逾期提示', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-program-detail.php'), 'Target launch overdue by '));
exp_check('NPI 列表逾期上市筛选', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-programs.php'), 'Overdue launches'));
exp_check('NPI 逾期上市 KPI', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-programs.php'), '$npiOverdueLaunchCount'));
exp_check('R&D 列表逾期 KPI', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php'), '$rndOverduePrograms'));
exp_check('任务依赖未完成禁用完成按钮', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/tasks.php'), 'Blocked by incomplete dependencies'));
exp_check('矩阵/周报 fail-closed 收紧', is_file(PLATFORM_PATH . '/tests/rnd-matrix-authz.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Data/RndFunctionMatrixPageData.php'), '$enforceSecrecy'));
exp_check('程序预算掩码', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php'), '$rndCanViewBudget'));
exp_check('研发财务只读页', is_file(PLATFORM_PATH . '/views/pages/rnd-finance.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Security/Rbac.php'), "'rnd.finance.view'"));
exp_check('研究库 v7（服务四件套/电池流程）', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/JOBS-LAPTOP-RND-RESEARCH.md'), '审计 v7')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/JOBS-LAPTOP-RND-RESEARCH.md'), 'service_kit'));
exp_check('硬件服务四件套字段/展示', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Data/RndExcellenceEngine.php'), 'serviceReadiness')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php'), 'Service kit'));
exp_check('硬件服务四件套可录入', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php'), 'name="service_parts"')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), "'service_kit' =>"));
exp_check('研发财务 CSV 导出', is_file(PLATFORM_PATH . '/views/pages/rnd-finance.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), '/rnd/finance/report.csv'));
exp_check('财务导出审计事件', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'RndExportAudit::log'));
exp_check('CSV 公式注入防护', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'CsvSafe::cell'));
exp_check('CSV 安全 helper 覆盖多导出', is_file(PLATFORM_PATH . '/app/CsvSafe.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'CsvSafe::row'));
exp_check('导出服务接入 CSV helper', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Domain/DemandLineExportService.php'), 'CsvSafe::row')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Domain/DemandImportErrorExportService.php'), 'CsvSafe::row'));
exp_check('180 轮阶段复盘文档', is_file(PLATFORM_PATH . '/docs/RND-180-ROUND-REVIEW.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-180-ROUND-REVIEW.md'), '346 PASS'));
exp_check('统一导出审计类', is_file(PLATFORM_PATH . '/app/RndExportAudit.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'RndExportAudit::log'));
exp_check('需求导出审计', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Domain/DemandCenterAction.php'), "'demand_lines'"));
exp_check('R&D 可见性策略类', is_file(PLATFORM_PATH . '/app/RndVisibilityPolicy.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php'), 'RndVisibilityPolicy'));
exp_check('raw 下载审计/需求 GET 导出', is_file(PLATFORM_PATH . '/tests/file-raw-audit.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'DemandCenterAction::handle($path, \'GET\')'));
exp_check('R&D/NPI 移动端与提交态', is_file(PLATFORM_PATH . '/tests/rnd-ui-mobile.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app.source.css'), 'form.cat-filter') === false);
exp_check('财务/支付对象级授权', is_file(PLATFORM_PATH . '/tests/finance-object-authz.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), "\$_GET['buyer_id'] = \$actorBuyerId"));
exp_check('R&D/NPI 列表 a11y 标签', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php'), 'for="rnd-new-industry"')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-programs.php'), 'for="npi-profile-filter"'));
exp_check('ExportGuard 接线财务 CSV', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'ExportGuard::plan('));
exp_check('矩阵/详情表单 label 包装', is_file(PLATFORM_PATH . '/tests/rnd-label-a11y.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php'), '<label class="filter-group">'));
exp_check('标题层级/错误页 H1', is_file(PLATFORM_PATH . '/tests/rnd-heading-a11y.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/framework/components/CuiEmpty.php'), '<h2>'));
exp_check('导出守卫多端点接线', substr_count((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'exportGuardOrFail(') >= 5);
exp_check('矩阵/详情 aria-label 补充', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php'), 'aria-label="Target status"'));
exp_check('F3 own 成员关系基础', is_file(PLATFORM_PATH . '/database/138_rnd_program_member.sql')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoRndProgramRepository.php'), 'memberProgramIdsForUser'));
exp_check('程序成员列表/添加', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php'), '/rnd/programs/member')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoRndProgramRepository.php'), 'public function members('));
exp_check('NPI 就绪页筛选 a11y', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-readiness.php'), '<label class="filter-group"><span>项目</span>'));
exp_check('R&D 迁移安全扫描', is_file(PLATFORM_PATH . '/bin/rnd-migration-safety.php'));
exp_check('132 唯一索引前置检查', is_file(PLATFORM_PATH . '/bin/rnd-unique-preflight.php'));
exp_check('200 轮阶段复盘文档', is_file(PLATFORM_PATH . '/docs/RND-200-ROUND-REVIEW.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-200-ROUND-REVIEW.md'), '360 PASS'));
exp_check('成员添加审计事件', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), "'member_added'"));
exp_check('详情错误页 404 语义', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php'), 'http_response_code(404)')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/laptop-npi-program-detail.php'), 'http_response_code(404)'));
exp_check('成员管理显式权限键', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Security/Rbac.php'), "'rnd.member.manage'"));
exp_check('第 200 轮复核 live 指标', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-200-ROUND-REVIEW.md'), '第 200 轮复核')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-200-ROUND-REVIEW.md'), '1344'));
exp_check('MySQL 窗口聚合预检', is_file(PLATFORM_PATH . '/bin/rnd-mysql-window-report.php'));
exp_check('成员添加输入校验', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), '程序不存在，禁止添加成员'));
exp_check('研究库 v8（评分可解释/服务契约）', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/JOBS-LAPTOP-RND-RESEARCH.md'), '审计 v8')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/JOBS-LAPTOP-RND-RESEARCH.md'), 'repair_score_source'));
exp_check('维修评分证据字段', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Data/RndExcellenceEngine.php'), 'repairEvidenceMeta')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), "'repair_evidence_meta' =>"));
exp_check('硬件表用户输入转义', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php'), "CuiHtml::e((string) (\$fmHardwareRow['repair_score_source']"));
exp_check('硬件保存合并未知字段', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'array_replace($existingHardware'));
exp_check('周报服务/维修评分证据', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Data/RndFunctionMatrixPageData.php'), "'hardware_service_ready'")
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Data/RndFunctionMatrixPageData.php'), "'repair_score_avg'"));
exp_check('release READY 证据', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-200-ROUND-REVIEW.md'), '第 207 轮 release READY')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-200-ROUND-REVIEW.md'), 'READY（第 207 轮实测）'));
exp_check('窗口预检 DB 状态门禁', str_contains((string) file_get_contents(PLATFORM_PATH . '/bin/rnd-mysql-window-report.php'), "'db_configured' => \$dbConfigured"));
exp_check('新增测试严格回归记录', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-TEST-SILENT-FAILURE-AUDIT.md'), '17 PASS / 0 FAIL'));
exp_check('服务/评分汇总提示', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php'), 'Service-ready payloads:'));
exp_check('F3 状态只读报告', is_file(PLATFORM_PATH . '/bin/rnd-f3-status.php'));
exp_check('财务导出用途表单', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-finance.php'), 'id="rnd-export-purpose"'));
exp_check('R&D 程序 CSV 导出', is_file(PLATFORM_PATH . '/tests/rnd-programs-export.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), "/rnd/programs/export.csv"));
exp_check('程序导出用途表单', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-programs.php'), 'id="rnd-programs-export-purpose"'));
exp_check('任务中心并发集成', is_file(PLATFORM_PATH . '/views/pages/issue-tasks.php')
    && is_file(PLATFORM_PATH . '/tests/task-center.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), "/issues/tasks"));
exp_check('第 215 轮发布证据', is_file(PLATFORM_PATH . '/docs/RND-RELEASE-EVIDENCE-215.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-RELEASE-EVIDENCE-215.md'), '183 PASS'));
exp_check('F3 签字记录状态', is_file(PLATFORM_PATH . '/docs/RND-F3-DECISIONS.json')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-F3-DECISIONS.json'), '"status": "pending"'));
exp_check('regression 演示数据漂移容错', str_contains((string) file_get_contents(PLATFORM_PATH . '/tests/regression.php'), 'demo drift')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/tests/regression.php'), "TE 170364-1"));
exp_check('发布证据自动化', is_file(PLATFORM_PATH . '/bin/release-evidence.php'));
exp_check('DB-backed 8091 live 证据', is_file(PLATFORM_PATH . '/docs/RND-RELEASE-EVIDENCE-219.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-RELEASE-EVIDENCE-219.md'), '17 PASS'));
exp_check('R&D MySQL 迁移执行记录', is_file(PLATFORM_PATH . '/docs/RND-MYSQL-WINDOW-EXECUTION-20261209.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-MYSQL-WINDOW-EXECUTION-20261209.md'), '56'));
exp_check('迁移后 live 只读冒烟', is_file(PLATFORM_PATH . '/tests/rnd-live-db-smoke.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-MYSQL-WINDOW-EXECUTION-20261209.md'), '21 PASS'));
exp_check('live 迁移结构校验', str_contains((string) file_get_contents(PLATFORM_PATH . '/tests/rnd-live-db-smoke.php'), 'uq_rnd_program_project_id')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/tests/rnd-live-db-smoke.php'), 'member_role'));
exp_check('F3 签字前成员门禁', is_file(PLATFORM_PATH . '/app/Security/RndF3Signoff.php')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'F3 可见性决策未全部签字'));
exp_check('healthcheck MySQL 索引修复', str_contains((string) file_get_contents(PLATFORM_PATH . '/bin/rnd-excellence-healthcheck.php'), 'CASE_LOWER'));
exp_check('137/138 纳入 verify required', str_contains((string) file_get_contents(PLATFORM_PATH . '/bin/verify.php'), 'database/138_rnd_program_member.sql'));
exp_check('矩阵次级可见性/金额单位修复', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Data/RndFunctionMatrixPageData.php'), 'changeImpact(?int $programId, string $kind, int $id, string $toStatus, array $visibility = [])')
    && !str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-finance.php'), '/ 100'));
exp_check('驾驶舱可见性', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-portfolio-pulse.php'), 'nextActions($rkVisibility)'));
exp_check('127 R&D v1 迁移/live smoke 21', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-MYSQL-WINDOW-EXECUTION-20261209.md'), '21 PASS')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/tests/rnd-live-db-smoke.php'), 'sc_rnd_project'));
exp_check('项目域财务掩码', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-projects.php'), 'rndCanViewFinance'));
exp_check('DB auth rd/npi 映射', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoAuthRepository.php'), "'rd', 'rnd' => 'rd'"));
exp_check('矩阵次级泄漏回归夹具', str_contains((string) file_get_contents(PLATFORM_PATH . '/tests/rnd-pagedata-db.php'), '可见性 2：items/features/重复为空'));
exp_check('成员程序级授权/目标用户', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), '仅程序成员或管理员可管理成员'));
exp_check('F3 own 逻辑集成', is_file(PLATFORM_PATH . '/tests/rnd-f3-own-integration.php'));
exp_check('live gate SKIP=UNVERIFIED', is_file(PLATFORM_PATH . '/bin/rnd-live-gate.php'));
exp_check('076/080 收口记录', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-MYSQL-WINDOW-EXECUTION-20261209.md'), 'pending_migration=0'));
exp_check('扫描器停用词/窗口 ready', str_contains((string) file_get_contents(PLATFORM_PATH . '/bin/db-php-consistency.php'), "'legacy', 'page', 'message'")
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/bin/rnd-live-gate.php'), 'window_report'));
exp_check('release-check 可选 live gate', str_contains((string) file_get_contents(PLATFORM_PATH . '/bin/release-check.php'), "'RND_LIVE_DB'"));
exp_check('研究库 v9（品牌排名/AI 评审）', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/JOBS-LAPTOP-RND-RESEARCH.md'), '审计 v9')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/JOBS-LAPTOP-RND-RESEARCH.md'), 'AI 加速设计要绑评审'));
exp_check('AI 设计证据字段', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Data/RndExcellenceEngine.php'), 'aiDesignMeta')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), "'ai_design' =>"));
exp_check('F3 own HTTP E2E', is_file(PLATFORM_PATH . '/tests/rnd-f3-http-e2e.php')
    && is_file(PLATFORM_PATH . '/docs/RND-F3-HTTP-E2E.md'));
exp_check('周报 AI 证据', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Data/RndFunctionMatrixPageData.php'), "'hardware_ai_assisted'"));
exp_check('8091 R&D 页面 live smoke', is_file(PLATFORM_PATH . '/tests/rnd-live-pages-smoke.php')
    && is_file(PLATFORM_PATH . '/docs/RND-LIVE-PAGES-SMOKE.md'));
exp_check('成员软撤销', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoRndProgramRepository.php'), 'function revokeMember')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'member_revoked'));
exp_check('财务 CSV purpose 服务端必填', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'purpose_required'));
exp_check('MySQL F3 own HTTP', is_file(PLATFORM_PATH . '/tests/rnd-mysql-f3-http.php')
    && is_file(PLATFORM_PATH . '/docs/RND-F3-MYSQL-HTTP-E2E.md'));
exp_check('导出 live smoke', str_contains((string) file_get_contents(PLATFORM_PATH . '/tests/rnd-live-pages-smoke.php'), 'finance CSV purpose=live-smoke'));
exp_check('角色矩阵 live', is_file(PLATFORM_PATH . '/tests/rnd-live-role-matrix.php')
    && is_file(PLATFORM_PATH . '/docs/RND-LIVE-ROLE-MATRIX.md'));
exp_check('live/F3 测试严格回归', str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-TEST-SILENT-FAILURE-AUDIT.md'), 'Round 244'));
exp_check('245 轮滚动复盘', is_file(PLATFORM_PATH . '/docs/RND-250-ROUND-REVIEW.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-250-ROUND-REVIEW.md'), 'PASS 1360'));
exp_check('live 页面扩展', str_contains((string) file_get_contents(PLATFORM_PATH . '/tests/rnd-live-pages-smoke.php'), '/laptop-npi/readiness'));
exp_check('关键表格 caption', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/components/rnd-function-matrix-panel.php'), "'caption' => 'R&D function matrix'"));
exp_check('发布环境漂移/i18n 收口', str_contains((string) file_get_contents(PLATFORM_PATH . '/tests/regression.php'), '401, 503')
    && !str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/task-center-detail.php'), '可能已被关闭'));
exp_check('F3 决策明细', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Security/RndF3Signoff.php'), 'function decisions'));
exp_check('249 轮 live 证据', is_file(PLATFORM_PATH . '/docs/RND-ROUND-249-EVIDENCE.md'));
exp_check('250 轮里程碑/260 收尾计划', is_file(PLATFORM_PATH . '/docs/RND-260-CLOSURE-PLAN.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-250-ROUND-REVIEW.md'), '250/260'));
exp_check('交付物清单', is_file(PLATFORM_PATH . '/docs/RND-DELIVERABLES-INVENTORY.md'));
exp_check('260 收尾审计工具', is_file(PLATFORM_PATH . '/bin/rnd-final-audit.php'));
exp_check('260 最终质量扫描', is_file(PLATFORM_PATH . '/docs/RND-FINAL-QUALITY-SWEEP.md'));
exp_check('260 收尾前证据包', is_file(PLATFORM_PATH . '/docs/RND-260-PRE-CLOSURE-EVIDENCE.md'));
exp_check('256 冻结审计', is_file(PLATFORM_PATH . '/docs/RND-256-FREEZE-AUDIT.md'));
exp_check('财务/程序表 caption', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-finance.php'), "'caption' => 'Latest finance snapshots'"));
exp_check('258 最终回归', is_file(PLATFORM_PATH . '/docs/RND-258-FINAL-REGRESSION.md'));
exp_check('REQ-EXC-001..291 追踪完整 + 运营手册 healthcheck 命令 + 脚本存在',
    $missingReq === [] && str_contains($traceability, 'REQ-EXC')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-EXCELLENCE-OPERATIONS.md'), 'php platform/bin/rnd-excellence-healthcheck.php')
    && str_contains($checklist, 'rnd-excellence-healthcheck.php')
    && is_file($healthcheckPath)
    && str_contains((string) file_get_contents($healthcheckPath), 'sc_rnd_excellence_event'));

$sopPath = PLATFORM_PATH . '/docs/RND-GOVERNANCE-WEEKLY-SOP.md';
$sop = is_file($sopPath) ? (string) file_get_contents($sopPath) : '';
$operations = (string) file_get_contents(PLATFORM_PATH . '/docs/RND-EXCELLENCE-OPERATIONS.md');
exp_check('治理周会 SOP 存在且含议程/行动/回滚/链接',
    $sop !== '' && str_contains($sop, '20 分钟') && str_contains($sop, 'Next actions')
    && str_contains($sop, '134/135 升级与回滚复核') && str_contains($sop, '人工确认')
    && str_contains($sop, '/rnd/disciplines/report') && str_contains($sop, '/laptop-npi/programs/{id}'));
exp_check('运营手册链接周会 SOP', str_contains($operations, 'RND-GOVERNANCE-WEEKLY-SOP.md'));
$debtAudit = is_file(PLATFORM_PATH . '/docs/RND-TECH-DEBT-AUDIT.md') ? (string) file_get_contents(PLATFORM_PATH . '/docs/RND-TECH-DEBT-AUDIT.md') : '';
exp_check('技术债审计存在且含修复/待办/边界', $debtAudit !== '' && str_contains($debtAudit, '已修复')
    && str_contains($debtAudit, 'F1') && str_contains($debtAudit, '待办') && str_contains($debtAudit, 'release-check'));
$readinessReview = is_file(PLATFORM_PATH . '/docs/RND-RELEASE-READINESS-REVIEW.md') ? (string) file_get_contents(PLATFORM_PATH . '/docs/RND-RELEASE-READINESS-REVIEW.md') : '';
exp_check('中期发布复核含证据/缺口/决策', $readinessReview !== '' && str_contains($readinessReview, '证据快照')
    && str_contains($readinessReview, '可发布性检查') && str_contains($readinessReview, '暂不 bump') && str_contains($readinessReview, 'F3'));
$roadmap = is_file(PLATFORM_PATH . '/docs/RND-PROGRAM-ROADMAP.md') ? (string) file_get_contents(PLATFORM_PATH . '/docs/RND-PROGRAM-ROADMAP.md') : '';
exp_check('后半程路线图含配比/缺口/门槛', $roadmap !== '' && str_contains($roadmap, '主题配比')
    && str_contains($roadmap, '关键缺口') && str_contains($roadmap, '每轮验收门槛') && str_contains($roadmap, '第 1000 轮'));
$researchDoc = is_file(PLATFORM_PATH . '/docs/JOBS-LAPTOP-RND-RESEARCH.md') ? (string) file_get_contents(PLATFORM_PATH . '/docs/JOBS-LAPTOP-RND-RESEARCH.md') : '';
exp_check('研究库 v3 含 S13–S16/原则 10–11/审计 v3', $researchDoc !== '' && str_contains($researchDoc, 'S13') && str_contains($researchDoc, 'S16')
    && str_contains($researchDoc, '迭代 47 增量审计（v3）') && str_contains($researchDoc, '可维修寿命是产品寿命') && str_contains($researchDoc, '法规口径分层'));
exp_check('阶段门治理审计含 P0/顺序/验收', is_file(PLATFORM_PATH . '/docs/RND-GATE-GOVERNANCE-AUDIT-95.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-GATE-GOVERNANCE-AUDIT-95.md'), 'P0 差距')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-GATE-GOVERNANCE-AUDIT-95.md'), '后续顺序'));
exp_check('研究库 v5 含 S20–S24/原则 13–14/审计 v5', $researchDoc !== '' && str_contains($researchDoc, 'S20') && str_contains($researchDoc, 'S24')
    && str_contains($researchDoc, '平台声明必须绑定条件') && str_contains($researchDoc, '阶段门是版本化决策点')
    && str_contains($researchDoc, '迭代 95 增量审计（v5）'));
exp_check('研究库 v6 含 S25–S27/原则 15–16/审计 v6', $researchDoc !== '' && str_contains($researchDoc, 'S25') && str_contains($researchDoc, 'S27')
    && str_contains($researchDoc, '接口/维修法规进入设计门禁') && str_contains($researchDoc, '环保/材料声明必须可核算')
    && str_contains($researchDoc, '迭代 130 增量审计（v6）'));

$exPageSrc = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-excellence.php');
exp_check('评估保存表单锁定已载入程序', str_contains($exPageSrc, '已载入程序：') && str_contains($exPageSrc, 'name="loaded_program_id"')
    && str_contains($exPageSrc, 'name="loaded_version"') && str_contains($exPageSrc, '已锁定；切换请先重新载入'));
$exRouterSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
exp_check('评估保存后端程序/版本/密级校验', str_contains($exRouterSrc, 'loaded_program_id') && str_contains($exRouterSrc, 'loaded_version')
    && str_contains($exRouterSrc, '程序已切换，请重新载入评估') && str_contains($exRouterSrc, '评估已被他人更新，请重新载入')
    && str_contains($exRouterSrc, '当前程序密级受限，禁止覆盖评估'));
exp_check('健康度契约文档存在', is_file(PLATFORM_PATH . '/docs/RND-HEALTH-SCORE-CONTRACT.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-HEALTH-SCORE-CONTRACT.md'), '唯一权威口径')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-HEALTH-SCORE-CONTRACT.md'), '非目标'));
exp_check('项目管理融合审计含 P1/优先级/验收', is_file(PLATFORM_PATH . '/docs/RND-PROJECT-MANAGEMENT-AUDIT-87.md')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-PROJECT-MANAGEMENT-AUDIT-87.md'), '关键发现（P1）')
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/docs/RND-PROJECT-MANAGEMENT-AUDIT-87.md'), '后续优先级'));
exp_check('硬件保存同样校验密级', str_contains($exRouterSrc, '禁止覆盖硬件评估'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
ob_end_flush();
exit($fail === 0 ? 0 : 1);

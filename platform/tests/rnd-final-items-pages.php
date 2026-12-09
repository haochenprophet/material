<?php
declare(strict_types=1);

/**
 * 研发管理系统 v2.1 · ODM Final Design Item 页面/路由 独立验收测试（QA 编写，不复用交付方测试断言）。
 *
 * 覆盖：
 * - `/rnd/final-items` 全局看板：KPI（总数/已认证/完成率/当前阶段阻断/未闭环/逾期）、四维筛选、清单表、门禁风险、演示横幅；
 * - `/rnd/programs/{id}` ODM Final Design Item 区：DVT/PVT/MP 分组、清单列、状态/证据更新表单（详情页共 5 个写表单 + CSRF）、
 *   Final Item 清单门禁（阻断项/评分/签核区联动）、信号阻断展示；
 * - 未知程序空态、非法筛选安全回退、子导航 Final Items aria-current、16 职能标签、权限与演示模式写保护、无 PHP 致命错误。
 *
 * 用法：php material/platform/tests/rnd-final-items-pages.php
 * 退出码：0 = 全部通过；1 = 有失败。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

ob_start();

$pass = 0;
$fail = 0;
function v21p_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

/** @return array{html:string,code:int,fatal:string} */
function v21p_render(string $path, string $method = 'GET', array $post = []): array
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

function v21p_section(string $html, string $start, string $end): string
{
    $pos = strpos($html, $start);
    if ($pos === false) { return ''; }
    $stop = $end === '' ? false : strpos($html, $end, $pos + strlen($start));
    return $stop === false ? substr($html, $pos) : substr($html, $pos, $stop - $pos);
}

/** 取 KPI 值（<div class="kpi"><b>值</b><span>标签</span>）。 */
function v21p_kpi(string $html, string $label): string
{
    if (preg_match('~<b>([^<]*)</b><span>' . preg_quote($label, '~') . '</span>~', $html, $m) === 1) {
        return $m[1];
    }
    return '';
}

/** 表格数据行数（总 <tr> − 表头行数）。 */
function v21p_table_rows(string $html, int $headers = 1): int
{
    return max(0, substr_count($html, '<tr>') - $headers);
}

/** @return list<array{0:string,1:int}> 每个表格的 {第一列表头, 数据行数} */
function v21p_tables(string $html): array
{
    preg_match_all('~<table[^>]*>.*?</table>~s', $html, $m);
    $out = [];
    foreach ($m[0] as $table) {
        $first = '';
        if (preg_match('~<th scope="col">(.*?)</th>~s', $table, $th)) { $first = strip_tags($th[1]); }
        $out[] = [$first, substr_count($table, '<tr>') - 1];
    }
    return $out;
}

echo '研发管理系统 v2.1 · ODM Final Item 页面测试 · v' . APP_VERSION . PHP_EOL . PHP_EOL;
putenv('AUTH_SOURCE=demo');
v21p_check('admin@demo 登录成功', Auth::attempt('admin@demo', 'demo123'));

// ---------------------------------------------------------------- 演示数据期望
$loaded = RndProgramPageData::engine();
$snapshot = RndProgramPageData::demoSnapshot();
$allItems = (array) ($loaded['final_items'] ?? []);
$statusCount = static function (iterable $items, string $status): int {
    $n = 0;
    foreach ($items as $item) { if (($item['status'] ?? '') === $status) { $n++; } }
    return $n;
};
$programsById = [];
$programs = (array) $loaded['engine']->programs();
foreach ($programs as $program) { $programsById[(string) $program['id']] = $program; }
$currentStageBlocking = 0;
foreach ($allItems as $item) {
    $program = $programsById[(string) $item['program_id']] ?? [];
    $stage = (string) ($item['stage'] ?? '');
    if ($stage === '' || $stage !== (string) ($program['current_phase'] ?? '')) { continue; }
    if ((int) ($item['is_block_gate'] ?? 0) === 1 && !in_array((string) ($item['status'] ?? ''), ['verified', 'waived'], true)) {
        $currentStageBlocking++;
    }
}
$expectedTotal = count($allItems);
$expectedVerified = $statusCount($allItems, 'verified');
$expectedWaived = $statusCount($allItems, 'waived');
$expectedOpen = $expectedTotal - $expectedVerified - $expectedWaived;
$expectedCompletion = $expectedTotal > 0 ? (int) round($expectedVerified / $expectedTotal * 100) : 0;

// ---------------------------------------------------------------- 全局看板
$board = v21p_render('/rnd/final-items');
v21p_check('/rnd/final-items 渲染 200 完整 HTML 且无致命错误',
    $board['code'] === 200 && str_contains($board['html'], '<html') && $board['fatal'] === '',
    'len=' . strlen($board['html']));
v21p_check('看板 KPI 总数/已认证/完成率与演示数据一致',
    v21p_kpi($board['html'], '清单总数') === (string) $expectedTotal
    && v21p_kpi($board['html'], '已认证') === (string) $expectedVerified
    && v21p_kpi($board['html'], '完成率') === $expectedCompletion . '%',
    v21p_kpi($board['html'], '清单总数') . '/' . v21p_kpi($board['html'], '已认证') . '/' . v21p_kpi($board['html'], '完成率'));
v21p_check('看板 KPI 当前阶段阻断/未闭环/逾期与口径一致',
    v21p_kpi($board['html'], '当前阶段阻断') === (string) $currentStageBlocking
    && v21p_kpi($board['html'], '未闭环') === (string) $expectedOpen
    && v21p_kpi($board['html'], '逾期') === '0',
    $currentStageBlocking . '/' . $expectedOpen);
v21p_check('看板含演示横幅与程序子导航（Final Items 当前页）', (static function (string $html): bool {
    if (!str_contains($html, '演示数据')) { return false; }
    if (preg_match('~<nav class="issue-tabs rnd-program-tabs".*?</nav>~s', $html, $m) !== 1) { return false; }
    return substr_count($m[0], 'class="issue-tab active"') === 1
        && substr_count($m[0], 'aria-current="page"') === 1
        && str_contains($m[0], 'href="/rnd/final-items"');
})($board['html']));
v21p_check('看板筛选含 program_id/stage/status/discipline 四参数',
    str_contains($board['html'], 'name="program_id"') && str_contains($board['html'], 'name="stage"')
    && str_contains($board['html'], 'name="status"') && str_contains($board['html'], 'name="discipline"'));
$disciplineMissing = [];
foreach (RndIndustryTemplates::DISCIPLINE_LABELS as $label) {
    if (!str_contains($board['html'], $label)) { $disciplineMissing[] = $label; }
}
v21p_check('看板含全部 16 职能筛选项', $disciplineMissing === [], implode(',', $disciplineMissing));

$listSection = v21p_section($board['html'], '全程序 Final Item 清单', '</section>');
v21p_check('默认清单表行数 = 演示清单总数', v21p_table_rows($listSection) === $expectedTotal,
    'rows=' . v21p_table_rows($listSection) . ' expect=' . $expectedTotal);
v21p_check('看板清单表头含 程序/阶段/NO./条目/类型/归口职能/状态/负责人/证据/截止',
    (static function (string $html): bool {
        foreach (['程序', '阶段', 'NO.', '条目', '类型', '归口职能', '状态', '负责人', '证据', '截止'] as $h) {
            if (!str_contains($html, '<th scope="col">' . $h . '</th>')) { return false; }
        }
        return true;
    })($listSection));

$filterCases = [
    'program_id=1' => 0,
    'stage=dvt' => 0,
    'status=verified' => 0,
    'discipline=ca' => 0,
];
foreach ($filterCases as $query => $_) {
    $expected = 0;
    foreach ($allItems as $item) {
        if ($query === 'program_id=1' && (string) $item['program_id'] === '1') { $expected++; }
        if ($query === 'stage=dvt' && (string) $item['stage'] === 'dvt') { $expected++; }
        if ($query === 'status=verified' && (string) $item['status'] === 'verified') { $expected++; }
        if ($query === 'discipline=ca' && (string) $item['owner_discipline'] === 'ca') { $expected++; }
    }
    $r = v21p_render('/rnd/final-items?' . $query);
    $sec = v21p_section($r['html'], '全程序 Final Item 清单', '</section>');
    v21p_check('筛选 ' . $query . ' 行数正确且无致命错误',
        $r['code'] === 200 && $r['fatal'] === '' && v21p_table_rows($sec) === $expected
        && str_contains($sec, '条 · 按程序'),
        'rows=' . v21p_table_rows($sec) . ' expect=' . $expected);
}
$selected = v21p_render('/rnd/final-items?program_id=1');
v21p_check('筛选 program_id=1 下拉保持选中', str_contains($selected['html'], 'value="1" selected'));
$compat = v21p_render('/rnd/final-items?program=1');
$compatSec = v21p_section($compat['html'], '全程序 Final Item 清单', '</section>');
v21p_check('兼容参数 program=1 与 program_id=1 等价（18 行）', v21p_table_rows($compatSec) === 18,
    'rows=' . v21p_table_rows($compatSec));

// 驾驶舱「设计清单」深链端到端：点击链接应正确按程序筛选
$dashBoard = v21p_render('/rnd');
$dashLink = '';
if (preg_match('~href="(/rnd/final-items\?program=[^"]+)"~', $dashBoard['html'], $dl) === 1) {
    $dashLink = $dl[1];
}
$linked = $dashLink !== '' ? v21p_render($dashLink) : ['html' => '', 'code' => 0, 'fatal' => ''];
$linkedSec = v21p_section($linked['html'], '全程序 Final Item 清单', '</section>');
v21p_check('看板/驾驶舱「设计清单」深链可正确筛选（program 链路）',
    $dashLink !== '' && str_contains($dashLink, 'program=1')
    && v21p_table_rows($linkedSec) === 18, 'link=' . $dashLink . ' rows=' . v21p_table_rows($linkedSec));

$invalid = v21p_render('/rnd/final-items?program_id=999&stage=evt&status=xxx&discipline=yyy');
$invalidSec = v21p_section($invalid['html'], '全程序 Final Item 清单', '</section>');
v21p_check('非法筛选参数安全回退（回到全量且无致命错误）',
    $invalid['code'] === 200 && $invalid['fatal'] === '' && v21p_table_rows($invalidSec) === $expectedTotal
    && !str_contains($invalid['html'], 'value="evt" selected'));

$riskSection = v21p_section($board['html'], '当前阶段门禁风险', '</section>');
$expectedRiskPrograms = 0;
foreach ($programs as $program) {
    $stage = (string) ($program['current_phase'] ?? '');
    if (!in_array($stage, RndIndustryTemplates::FINAL_ITEM_STAGES, true)) { continue; }
    $hasBlocking = false;
    foreach ($allItems as $item) {
        if ((string) $item['program_id'] === (string) $program['id'] && (string) $item['stage'] === $stage
            && (int) ($item['is_block_gate'] ?? 0) === 1
            && !in_array((string) $item['status'], ['verified', 'waived'], true)) {
            $hasBlocking = true;
            break;
        }
    }
    if ($hasBlocking) { $expectedRiskPrograms++; }
}
v21p_check('门禁风险区行数 = 当前阶段存在 Final Item 阻断的程序数',
    str_contains($board['html'], '当前阶段门禁风险') && v21p_table_rows($riskSection) === $expectedRiskPrograms,
    'rows=' . v21p_table_rows($riskSection) . ' expect=' . $expectedRiskPrograms);

// ---------------------------------------------------------------- 程序详情 1（laptop DVT）
$detail = v21p_render('/rnd/programs/1');
v21p_check('/rnd/programs/1 渲染 200 完整 HTML 且无致命错误',
    $detail['code'] === 200 && str_contains($detail['html'], '<html') && $detail['fatal'] === '',
    'len=' . strlen($detail['html']));
$finalSection = v21p_section($detail['html'], '<h3>ODM Final Design Item</h3>', '<h3>系统融合</h3>');
v21p_check('程序详情含 ODM Final Design Item 区', $finalSection !== '' && str_contains($detail['html'], 'ODM Final Design Item'));
$stageHeadings = ['DVT 设计冻结清单', 'PVT 量产前收口清单', 'MP 量产放行清单'];
$missingHeading = array_values(array_filter($stageHeadings, static fn (string $h): bool => !str_contains($finalSection, $h)));
v21p_check('清单区含 DVT/PVT/MP 三个分组标题', $missingHeading === [], implode(',', $missingHeading));
$expectedStageRows = [];
foreach (RndIndustryTemplates::FINAL_ITEM_STAGES as $stage) {
    $n = 0;
    foreach (RndIndustryTemplates::finalItemsFor('laptop') as $item) {
        if (($item['stage'] ?? '') === $stage) { $n++; }
    }
    $expectedStageRows[$stage] = $n;
}
$finalTables = v21p_tables($finalSection);
v21p_check('清单区按阶段渲染 3 张表，行数 4/8/6 与模板一致',
    count($finalTables) === 3
    && $finalTables[0][1] === $expectedStageRows['dvt']
    && $finalTables[1][1] === $expectedStageRows['pvt']
    && $finalTables[2][1] === $expectedStageRows['mp'],
    json_encode($finalTables));
v21p_check('清单表列含 NO./条目/类型/归口职能/artifacts/验收目标/状态/负责人/证据',
    (static function (string $html): bool {
        foreach (['NO.', '条目', '类型', '归口职能', 'artifacts（图档/文件/BOM）', '验收目标', '状态', '负责人', '证据'] as $h) {
            if (!str_contains($html, '<th scope="col">' . $h . '</th>')) { return false; }
        }
        return true;
    })($finalSection));
v21p_check('清单区展示已认证/进行中状态与证据列样例',
    str_contains($finalSection, '已认证') && str_contains($finalSection, '进行中')
    && str_contains($finalSection, 'ME design') && str_contains($finalSection, 'final v1.0'));
v21p_check('Final Item 清单门禁面板：3/4 已认证 + 清单阻断 + Layout design 阻断项',
    str_contains($detail['html'], 'Final Item 清单门禁') && str_contains($detail['html'], '3/4 项已认证')
    && str_contains($detail['html'], '清单阻断') && str_contains($detail['html'], 'Layout design'));
$gateSection = v21p_section($detail['html'], '当前阶段门禁', '16×9 研发职能矩阵');
v21p_check('门禁阻断列表含 Final Item 项（评分扣减生效）',
    str_contains($gateSection, 'Final Item') && str_contains($gateSection, 'Layout design'));

// 5 个写表单 + CSRF
preg_match_all('~action="(/rnd/programs/[^"]+)"~', $detail['html'], $actions);
$actionList = $actions[1] ?? [];
$expectedActions = ['/rnd/programs/submit', '/rnd/programs/decide', '/rnd/programs/discipline', '/rnd/programs/deliverable', '/rnd/programs/final-item', '/rnd/programs/member'];
if (!RndF3Signoff::signed()) {
    $expectedActions = array_values(array_filter($expectedActions, static fn (string $action): bool => $action !== '/rnd/programs/member'));
}
sort($actionList);
sort($expectedActions);
v21p_check('程序详情写表单完整（F3 pending 时锁 member）',
    $actionList === $expectedActions, implode(',', $actionList));
$expectedCsrf = RndF3Signoff::signed() ? 6 : 5;
v21p_check('程序详情写表单均带 CSRF', substr_count($detail['html'], 'name="_csrf"') === $expectedCsrf,
    'csrf=' . substr_count($detail['html'], 'name="_csrf"'));
$finalForm = '';
if (preg_match('~<form[^>]*action="/rnd/programs/final-item".*?</form>~s', $detail['html'], $fm) === 1) {
    $finalForm = $fm[0];
}
$formFields = ['program_id', 'item_id', 'status', 'owner', 'evidence', 'note'];
$missingField = array_values(array_filter($formFields, static fn (string $f): bool => !str_contains($finalForm, 'name="' . $f . '"')));
v21p_check('Final Item 更新表单字段齐全（program_id/item_id/status/owner/evidence/note）', $finalForm !== '' && $missingField === [],
    implode(',', $missingField));
v21p_check('Final Item 表单含 CSRF 且按阶段分组下拉（DVT/PVT/MP）',
    str_contains($finalForm, 'name="_csrf"') && substr_count($finalForm, '<optgroup') === 3);

// ---------------------------------------------------------------- 程序详情 3（automotive PVT：waived + signals）
$detail3 = v21p_render('/rnd/programs/3');
$final3 = v21p_section($detail3['html'], '<h3>ODM Final Design Item</h3>', '<h3>系统融合</h3>');
v21p_check('程序 3 清单区展示已豁免 + 豁免说明',
    str_contains($final3, '已豁免') && str_contains($detail3['html'], 'Thermal policy'));
v21p_check('程序 3 门禁展示外部 signals 未关闭阻断问题（2 个）',
    str_contains($detail3['html'], '存在 2 个未关闭阻断问题'));
$tables3 = v21p_tables($final3);
v21p_check('程序 3 清单区 DVT/PVT/MP 行数 5/7/6 与模板一致',
    count($tables3) === 3 && $tables3[0][1] === 5 && $tables3[1][1] === 7 && $tables3[2][1] === 6,
    json_encode($tables3));

// ---------------------------------------------------------------- 程序 2（phone EVT：非 ODM 阶段）
$detail2 = v21p_render('/rnd/programs/2');
v21p_check('非 DVT/PVT/MP 当前阶段仍展示清单区但不展示清单门禁',
    $detail2['code'] === 200 && str_contains($detail2['html'], 'ODM Final Design Item')
    && !str_contains($detail2['html'], 'Final Item 清单门禁'));

// ---------------------------------------------------------------- 未知程序空态
$unknown = v21p_render('/rnd/programs/9999');
v21p_check('未知程序渲染 404 空态且不渲染 ODM 清单区',
    $unknown['code'] === 404 && str_contains($unknown['html'], '程序不存在')
    && $unknown['fatal'] === '' && !str_contains($unknown['html'], '<h3>ODM Final Design Item</h3>'));

// ---------------------------------------------------------------- 驾驶舱 / 集成页
$engine = new RndProgramEngine($snapshot, date('Y-m-d H:i:s'));
$engineMetrics = $engine->metrics();
$dash = v21p_render('/rnd');
v21p_check('驾驶舱含 Final Item KPI 且数值与引擎 metrics 一致',
    $dash['code'] === 200
    && v21p_kpi($dash['html'], 'Final Item 总数') === (string) (int) $engineMetrics['final_items_total']
    && v21p_kpi($dash['html'], '已 verified') === (string) (int) $engineMetrics['final_items_verified']
    && v21p_kpi($dash['html'], '完成率') === (int) round($engineMetrics['final_items_verified'] / max(1, (int) $engineMetrics['final_items_total']) * 100) . '%',
    v21p_kpi($dash['html'], 'Final Item 总数') . ' / ' . v21p_kpi($dash['html'], '完成率'));
v21p_check('驾驶舱含 ODM 清单风险区块', str_contains($dash['html'], 'ODM 清单风险'));
v21p_check('驾驶舱「当前阶段阻断」KPI 使用 blocking_current 口径（全阶段口径作为提示）',
    v21p_kpi($dash['html'], '当前阶段阻断') === (string) (int) $engineMetrics['final_items_blocking_current']
    && str_contains($dash['html'], '全阶段未闭环 ' . (int) $engineMetrics['final_items_blocking']),
    v21p_kpi($dash['html'], '当前阶段阻断') . ' / ' . (int) $engineMetrics['final_items_blocking_current']);

$integration = v21p_render('/rnd/integration');
$mappingSection = v21p_section($integration['html'], '<h2>ODM Final Design Item', '</section>');
v21p_check('集成页含 ODM ↔ 平台系统映射表（5 类映射）',
    $integration['code'] === 200 && $mappingSection !== ''
    && str_contains($mappingSection, '平台系统') && v21p_table_rows($mappingSection) === 5,
    'rows=' . v21p_table_rows($mappingSection));
v21p_check('映射说明覆盖 BOM/FT/CA/sc_file/signals 与深链',
    (static function (string $html): bool {
        foreach (['sc_bom', 'Factory Test', 'FT 产线测试工具', 'Certification', 'CA 认证交付物',
                     'sc_file', 'signals', '/bom', '/files', '/issues',
                     '/rnd/final-items?discipline=ft', '/rnd/final-items?discipline=ca'] as $needle) {
            if (!str_contains($html, $needle)) { return false; }
        }
        return true;
    })($integration['html']));

// ---------------------------------------------------------------- 权限与写保护
Auth::logout();
Auth::attempt('rd@demo', 'demo123');
$rd = v21p_render('/rnd/final-items');
v21p_check('rd 角色（rnd.view）可访问 Final Items 看板', $rd['code'] === 200 && str_contains($rd['html'], 'ODM Final Design Item'));
Auth::logout();
Auth::attempt('buyer@demo', 'demo123');
$buyer = v21p_render('/rnd/final-items');
v21p_check('buyer 无 rnd.view 访问 Final Items 看板返回 403', $buyer['code'] === 403);
Auth::logout();
$guest = v21p_render('/rnd/final-items');
v21p_check('未登录访问 Final Items 看板被拦截（302/空响应）', $guest['code'] === 302 && $guest['html'] === '');

Auth::logout();
Auth::attempt('admin@demo', 'demo123');
$noCsrf = v21p_render('/rnd/programs/final-item', 'POST', [
    'program_id' => '1', 'item_id' => 'FI1-dvt-4', 'status' => 'ready',
]);
v21p_check('Final Item POST 缺 CSRF 返回 403', $noCsrf['code'] === 403);
$csrfPost = v21p_render('/rnd/programs/final-item', 'POST', [
    '_csrf' => Cui::csrf(), 'return' => '/rnd/programs/1',
    'program_id' => '1', 'item_id' => 'FI1-dvt-4', 'status' => 'ready', 'owner' => 'QA',
]);
$csrfFlash = (string) Cui::flash('rnd_error');
v21p_check('带 CSRF 更新 Final Item 在演示模式被数据库保护', $csrfFlash !== '' && str_contains($csrfFlash, '数据库'), $csrfFlash);
Auth::logout();
Auth::attempt('buyer@demo', 'demo123');
v21p_render('/rnd/programs/final-item', 'POST', [
    '_csrf' => Cui::csrf(), 'program_id' => '1', 'item_id' => 'FI1-dvt-4', 'status' => 'ready',
]);
v21p_check('buyer 带 CSRF 更新 Final Item 被权限拒绝',
    (string) Cui::flash('rnd_error') === '当前账号没有研发管理写入权限');

// ---------------------------------------------------------------- 静态约束 + 无致命错误
$pages = ['/rnd/final-items', '/rnd/programs/1', '/rnd/programs/2', '/rnd/programs/3', '/rnd/programs/4', '/rnd/programs/9999', '/rnd', '/rnd/integration'];
$fatalPages = [];
foreach ($pages as $path) {
    $r = v21p_render($path);
    if ($r['fatal'] !== '' || str_contains($r['html'], 'Fatal error')) { $fatalPages[] = $path; }
}
v21p_check('8 个页面均无 PHP 致命错误', $fatalPages === [], implode(',', $fatalPages));

$source = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-final-items.php');
$detailSource = (string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php');
v21p_check('静态：看板只经 RndProgramPageData + 程序子导航 + 演示横幅 + CuiHtml::e',
    str_contains($source, 'RndProgramPageData::engine()')
    && str_contains($source, 'rnd-program-tabs.php')
    && str_contains($source, 'rnd-demo-banner.php')
    && str_contains($source, 'CuiHtml::e(')
    && !str_contains($source, 'new PdoRndProgramRepository')
    && preg_match('/<\?=\s*\$/', $source) !== 1);
v21p_check('静态：程序详情含 ODM Final Item 区与 final-item 表单源码',
    str_contains($detailSource, 'ODM Final Design Item')
    && str_contains($detailSource, "Cui::url('/rnd/programs/final-item')")
    && str_contains($detailSource, 'name="evidence"')
    && str_contains($detailSource, 'name="item_id"')
    && str_contains($detailSource, 'Final Item 清单门禁'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
ob_end_flush();
exit($fail === 0 ? 0 : 1);

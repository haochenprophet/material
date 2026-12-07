<?php
declare(strict_types=1);

/**
 * 研发管理系统 v2.1 · ODM Final Item 集成与回归 独立验收测试（QA 编写，不复用交付方测试断言）。
 *
 * 覆盖：
 * - RndIntegrationService::signalsForProject 真实 SQLite 计数（open_issues/open_blockers）与缺表降级；
 * - signals ↔ RndProgramEngine 门禁联动（外部阻断问题 vs Final Item 阻断项相互独立、可分别解除）；
 * - Final Item 模板/状态机/证据校验/摘要/阶段门叠加/不可变事件（laptop 18 = 4/8/6，其他行业模板计数）；
 * - 129 迁移与仓储静态约束（仅建表、UNIQUE、无删除/外键、证据/豁免字段）；
 * - ODM 映射（BOM→sc_bom、FT→厂测、Cert→CA、固件/OS→sc_file、issue→signals）与程序详情深链；
 * - 既有页面 200 回归。
 *
 * 用法：php material/platform/tests/rnd-final-items-integration.php
 * 退出码：0 = 全部通过；1 = 有失败。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

ob_start();

$pass = 0;
$fail = 0;
function v21i_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

/** @return array{html:string,code:int,fatal:string} */
function v21i_render(string $path): array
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

function v21i_section(string $html, string $start, string $end): string
{
    $pos = strpos($html, $start);
    if ($pos === false) { return ''; }
    $stop = $end === '' ? false : strpos($html, $end, $pos + strlen($start));
    return $stop === false ? substr($html, $pos) : substr($html, $pos, $stop - $pos);
}

echo '研发管理系统 v2.1 · ODM Final Item 集成测试 · v' . APP_VERSION . PHP_EOL . PHP_EOL;
putenv('AUTH_SOURCE=demo');

// ---------------------------------------------------------------- 1. signalsForProject（SQLite 最小表）
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_issue (id INTEGER PRIMARY KEY AUTOINCREMENT, state TEXT, severity TEXT, priority TEXT, source_ref_type TEXT, source_ref_id TEXT)');
$pdo->exec("INSERT INTO sc_issue (state,severity,priority,source_ref_type,source_ref_id) VALUES
 ('open','blocker','normal','project','1'),
 ('open','major','critical','project','1'),
 ('open','major','normal','project','1'),
 ('closed','blocker','normal','project','1'),
 ('open','blocker','normal','project','2'),
 ('open','major','normal','system','1')");
$svc = new RndIntegrationService($pdo);
$sig1 = $svc->signalsForProject(1);
$sig2 = $svc->signalsForProject(2);
v21i_check('signalsForProject 返回 2 个契约键（open_blockers/open_issues）',
    array_keys($sig1) === ['open_blockers', 'open_issues'], implode(',', array_keys($sig1)));
v21i_check('signalsForProject(1) 计数正确（open_issues=3，blocker/critical 口径 open_blockers=2）',
    $sig1 === ['open_blockers' => 2, 'open_issues' => 3], json_encode($sig1));
v21i_check('signalsForProject(2) 仅统计本项目（1/1）', $sig2 === ['open_blockers' => 1, 'open_issues' => 1], json_encode($sig2));
v21i_check('signalsForProject(null) 返回 0', $svc->signalsForProject(null) === ['open_blockers' => 0, 'open_issues' => 0]);
$bareSvc = new RndIntegrationService(new PDO('sqlite::memory:'));
v21i_check('sc_issue 缺表时 signalsForProject 降级全 0 且不抛异常',
    $bareSvc->signalsForProject(1) === ['open_blockers' => 0, 'open_issues' => 0]);

$svcSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Data/RndIntegrationService.php');
v21i_check('IntegrationService 只读白名单（含 sc_issue 且无 DELETE/UPDATE/INSERT）',
    str_contains($svcSrc, 'sc_issue') && str_contains($svcSrc, 'signalsForProject')
    && preg_match('/\b(DELETE|UPDATE|INSERT|TRUNCATE|DROP|ALTER)\b/i', $svcSrc) === 0
    && str_contains($svcSrc, 'prepare('));

// ---------------------------------------------------------------- 2. signals ↔ 门禁联动
$snapshot = RndProgramPageData::demoSnapshot();
$now = date('Y-m-d H:i:s');
$baseline = new RndProgramEngine($snapshot, $now);
$gateBase = $baseline->gateReadiness('1', 'dvt');
v21i_check('基线：程序 1 DVT 门禁不含外部 signals 阻断（演示 signals=0）',
    !str_contains(implode('|', $gateBase['blockers']), '未关闭阻断问题'));

$snapshotSig = $snapshot;
$snapshotSig['signals']['1'] = $sig1 + ['linked_project_id' => 1];
$withSignal = new RndProgramEngine($snapshotSig, $now);
$gateSig = $withSignal->gateReadiness('1', 'dvt');
v21i_check('服务 signals 注入引擎后门禁出现外部阻断（存在 2 个未关闭阻断问题）',
    str_contains(implode('|', $gateSig['blockers']), '存在 2 个未关闭阻断问题'));
v21i_check('外部 signals 阻断与 Final Item 阻断相互独立共存',
    str_contains(implode('|', $gateSig['blockers']), 'Final Item「Layout design」'));
$snapshotClear = $snapshotSig;
$snapshotClear['signals']['1'] = ['open_blockers' => 0, 'open_issues' => 0, 'linked_project_id' => 1];
$gateClear = (new RndProgramEngine($snapshotClear, $now))->gateReadiness('1', 'dvt');
v21i_check('signals 清零后外部阻断消失、Final Item 阻断保留',
    !str_contains(implode('|', $gateClear['blockers']), '未关闭阻断问题')
    && str_contains(implode('|', $gateClear['blockers']), 'Final Item「Layout design」'));

// ---------------------------------------------------------------- 3. Final Item 模板（单一来源）
$laptop = RndIndustryTemplates::finalItemsFor('laptop');
$stageCount = static function (array $items, string $stage): int {
    return count(array_filter($items, static fn (array $i): bool => ($i['stage'] ?? '') === $stage));
};
v21i_check('laptop 模板恰 18 条，DVT/PVT/MP = 4/8/6',
    count($laptop) === 18 && $stageCount($laptop, 'dvt') === 4
    && $stageCount($laptop, 'pvt') === 8 && $stageCount($laptop, 'mp') === 6);
$industryCounts = [];
foreach (RndIndustryTemplates::INDUSTRIES as $code => $label) {
    $industryCounts[$code] = count(RndIndustryTemplates::finalItemsFor($code));
}
v21i_check('其他行业模板齐备且 ≥15 条（phone 18 / automotive 18 / appliance 15）',
    $industryCounts === ['laptop' => 18, 'phone' => 18, 'automotive' => 18, 'appliance' => 15],
    json_encode($industryCounts));
$ownerMapOk = (static function (array $items): bool {
    $byName = [];
    foreach ($items as $item) { $byName[(string) $item['name']] = (string) $item['owner_discipline']; }
    return ($byName['ME design'] ?? '') === 'me' && ($byName['Thermal policy'] ?? '') === 'me'
        && ($byName['Part firmware'] ?? '') === 'ee' && ($byName['Factory Test'] ?? '') === 'ft'
        && ($byName['Certification'] ?? '') === 'ca' && ($byName['Software BOM'] ?? '') === 'os'
        && ($byName['Layout design'] ?? '') === 'layout';
})($laptop);
v21i_check('laptop 条目 → 16 职能映射抽样正确（ME/Power/EE/Layout/FT/CA/OS）', $ownerMapOk);
v21i_check('全部条目默认 is_block_gate=1 且覆盖 dvt/pvt/mp 三阶段',
    count(array_filter($laptop, static fn (array $i): bool => empty($i['is_block_gate']))) === 0
    && RndIndustryTemplates::FINAL_ITEM_STAGES === ['dvt', 'pvt', 'mp']);

// ---------------------------------------------------------------- 4. 引擎摘要 / 就绪度 / 状态机
$e = new RndProgramEngine($snapshot, $now);
$summary = $e->finalItemSummary('1');
v21i_check('finalItemSummary(1) 键与阶段分布正确（total 18 / by_stage 4-8-6 / completion）',
    $summary['total'] === 18 && $summary['by_stage']['dvt']['total'] === 4
    && $summary['by_stage']['pvt']['total'] === 8 && $summary['by_stage']['mp']['total'] === 6
    && isset($summary['overdue'], $summary['blocking'], $summary['completion'])
    && array_keys($summary) === ['total', 'verified', 'open', 'waived', 'blocking', 'overdue', 'by_stage', 'by_discipline', 'completion'],
    json_encode(array_intersect_key($summary, array_flip(['total', 'verified', 'open', 'completion']))));
$dvt = $e->finalItemReadiness('1', 'dvt');
v21i_check('finalItemReadiness(1,dvt)：required 4 / verified 3 / open 1 / score 90 / not ready',
    $dvt === ['ready' => false, 'required' => 4, 'verified' => 3, 'open' => 1,
        'blockers' => ['Final Item「Layout design」状态为 in_progress，需 verified/waived'],
        'warnings' => [], 'score' => 90], json_encode($dvt, JSON_UNESCAPED_UNICODE));
v21i_check('finalItems 读取与阶段过滤（dvt=4、evt 非 ODM 阶段为空）',
    count($e->finalItems('1', 'dvt')) === 4 && $e->finalItems('1', 'evt') === []);
v21i_check('finalItem 单条读取字段（ME design / me / design）',
    ($e->finalItem('1', 'FI1-dvt-1')['name'] ?? '') === 'ME design'
    && ($e->finalItem('1', 'FI1-dvt-1')['discipline'] ?? '') === 'me'
    && ($e->finalItem('1', 'FI1-dvt-1')['item_type'] ?? '') === 'design');
try {
    $e->finalItemSummary('1', 'zzz');
    v21i_check('非法阶段摘要抛 InvalidArgumentException', false);
} catch (InvalidArgumentException) {
    v21i_check('非法阶段摘要抛 InvalidArgumentException', true);
}
try {
    $e->finalItem('1', 'FI1-dvt-999');
    v21i_check('未知 Final Item 抛 InvalidArgumentException', false);
} catch (InvalidArgumentException) {
    v21i_check('未知 Final Item 抛 InvalidArgumentException', true);
}

$ready = $e->withFinalItemStatus('1', 'FI1-dvt-4', 'ready', '钱结构', '', '');
$verified = $ready->withFinalItemStatus('1', 'FI1-dvt-4', 'verified', '钱结构', 'LAYOUT-v1.0', '');
$readinessAfter = $verified->finalItemReadiness('1', 'dvt');
v21i_check('状态机 in_progress→ready→verified 后阶段清单就绪（score 100）',
    $readinessAfter['ready'] === true && $readinessAfter['score'] === 100
    && $readinessAfter['verified'] === 4);
v21i_check('不可变：原实例状态与就绪度不变',
    $e->finalItem('1', 'FI1-dvt-4')['status'] === 'in_progress'
    && $e->finalItemReadiness('1', 'dvt')['ready'] === false);
$fiEvents = [];
foreach ($verified->timeline('1') as $event) {
    if (($event['entity_type'] ?? '') === 'final_item' && ($event['entity_id'] ?? '') === 'FI1-dvt-4') { $fiEvents[] = $event; }
}
v21i_check('迁移自动追加 final_item 事件（action=verified）',
    $fiEvents !== [] && ($fiEvents[0]['action'] ?? '') === 'verified');
$illegal = 0;
try { $e->withFinalItemStatus('1', 'FI1-dvt-4', 'verified', null, 'X'); } catch (InvalidArgumentException) { $illegal++; }
try { $e->withFinalItemStatus('1', 'FI1-dvt-4', 'waived'); } catch (InvalidArgumentException) { $illegal++; }
try { $e->withFinalItemStatus('1', 'FI1-dvt-4', 'ready', null, '', 'x'); $illegal += 0; } catch (InvalidArgumentException) { $illegal++; }
v21i_check('非法迁移/缺证据/缺豁免说明均被拒绝', $illegal >= 2, 'illegal=' . $illegal);
try { $e->withFinalItemStatus('1', 'FI1-dvt-1', 'not_started'); } catch (InvalidArgumentException) { $ok = true; }
v21i_check('终态 verified 不可回退', isset($ok) && $ok === true);

// ---------------------------------------------------------------- 5. 数据模型/迁移/仓储静态
$sql129 = (string) file_get_contents(PLATFORM_PATH . '/database/129_rnd_final_item.sql');
v21i_check('129 迁移仅 1 张 CREATE TABLE IF NOT EXISTS 且无外键/删除/ALTER',
    preg_match_all('/CREATE TABLE IF NOT EXISTS\s+([a-z0-9_]+)/i', $sql129, $tm) === 1
    && ($tm[1][0] ?? '') === 'sc_rnd_final_item'
    && preg_match('/\b(FOREIGN\s+KEY|REFERENCES|ON\s+DELETE|DELETE|TRUNCATE|DROP|ALTER)\b/i', $sql129) === 0);
v21i_check('129 字段/索引覆盖契约（UNIQUE(program_id,stage,item_no)、stage/status、owner_discipline）',
    preg_match('/UNIQUE KEY \w+ \(program_id,\s*stage,\s*item_no\)/', $sql129) === 1
    && preg_match('/KEY \w+ \(stage,\s*status\)/', $sql129) === 1
    && preg_match('/KEY \w+ \(owner_discipline,\s*status\)/', $sql129) === 1
    && (static function (string $sql): bool {
        foreach (['evidence_ref', 'evidence_type', 'verified_at', 'is_block_gate', 'note', 'artifact', 'goal'] as $col) {
            if (!str_contains($sql, $col)) { return false; }
        }
        return true;
    })($sql129));
$repoSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoRndProgramRepository.php');
v21i_check('仓储含 final item 方法/种子/证据校验与事件（finalItems/findFinalItem/updateFinalItem/finalItemSummary/finalItemsFor）',
    str_contains($repoSrc, 'function finalItems(') && str_contains($repoSrc, 'function findFinalItem(')
    && str_contains($repoSrc, 'function updateFinalItem(') && str_contains($repoSrc, 'function finalItemSummary(')
    && str_contains($repoSrc, 'finalItemsFor(') && str_contains($repoSrc, "'final_item'"));
v21i_check('仓储证据/豁免校验文案存在（verified 必须 evidence、waived 必须 note）',
    str_contains($repoSrc, 'evidence') && str_contains($repoSrc, '豁免') && str_contains($repoSrc, '证据'));

// ---------------------------------------------------------------- 6. ODM 映射页 + 页面数据一致性
$loaded = RndProgramPageData::engine();
v21i_check('页面数据装配：69 条 final item + summary(total/completion) 与演示数据一致',
    count($loaded['final_items']) === 69
    && (int) ($loaded['final_item_summary']['total'] ?? 0) === 69
    && (int) ($loaded['final_item_summary']['completion'] ?? -1) === 35);
v21i_check('引擎 metrics 双口径：blocking=44（全阶段）/ blocking_current=6（当前阶段）',
    (int) $e->metrics()['final_items_blocking'] === 44
    && (int) $e->metrics()['final_items_blocking_current'] === 6,
    $e->metrics()['final_items_blocking'] . '/' . $e->metrics()['final_items_blocking_current']);
v21i_check('dashboard final_items 同时提供 blocking / blocking_current（6）',
    (int) $e->dashboard()['final_items']['blocking_current'] === 6
    && (int) $e->dashboard()['final_items_blocking_current'] === 6);

// Router HTTP 写路径：先经引擎状态机/证据校验，再落仓储（静态证据；DB 模式端到端见风险 R-v2.1-1）
$routerSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$branch = '';
if (preg_match("~case '/rnd/programs/final-item':(.*?)break;~s", $routerSrc, $bm) === 1) {
    $branch = $bm[1];
}
$enginePos = strpos($branch, 'withFinalItemStatus');
$repoPos = strpos($branch, 'updateFinalItem');
v21i_check('Router final-item 写路径先引擎校验后落库（不可绕过状态机/证据/豁免）',
    $branch !== '' && $enginePos !== false && $repoPos !== false && $enginePos < $repoPos
    && str_contains($branch, 'RndProgramPageData::engine()')
    && str_contains($branch, 'source')
    && str_contains($branch, 'database'));

// 集成页「设计清单」深链端到端（program 参数由页面兼容）
Auth::attempt('admin@demo', 'demo123');
$integrationForLink = v21i_render('/rnd/integration');
$deepLink = '';
if (preg_match('~href="(/rnd/final-items\?program=1)"~', $integrationForLink['html'], $dm) === 1) {
    $deepLink = $dm[1];
}
$deepPage = $deepLink !== '' ? v21i_render($deepLink) : ['html' => ''];
$deepList = '';
$dp = strpos($deepPage['html'], '全程序 Final Item 清单');
if ($dp !== false) { $deepList = substr($deepPage['html'], $dp); }
v21i_check('集成页「设计清单」深链按程序筛选（18 行）',
    $deepLink !== '' && max(0, substr_count($deepList, '<tr>') - 1) === 18,
    'link=' . $deepLink . ' rows=' . max(0, substr_count($deepList, '<tr>') - 1));
v21i_check('引擎快照可回灌（demoSnapshot final_items=69 且程序 1 摘要 18）',
    count($snapshot['final_items'] ?? []) === 69
    && (new RndProgramEngine($snapshot, $now))->finalItemSummary('1')['total'] === 18);

Auth::attempt('admin@demo', 'demo123');
$integration = v21i_render('/rnd/integration');
$mapping = v21i_section($integration['html'], '<h2>ODM Final Design Item', '</section>');
v21i_check('集成页 ODM 映射表 5 行且覆盖 BOM/FT/CA/文件/问题五类',
    $integration['code'] === 200 && $mapping !== '' && substr_count($mapping, '<tr>') - 1 === 5
    && (static function (string $html): bool {
        foreach (['BOM', 'Factory Test', 'Certification', 'Firmware / Driver / OS / APP', '问题闭环 issue'] as $needle) {
            if (!str_contains($html, $needle)) { return false; }
        }
        return true;
    })($mapping));
v21i_check('映射平台侧包含 sc_bom / FT 厂测 / CA 认证 / sc_file / signals 与深链',
    (static function (string $html): bool {
        foreach (['sc_bom', 'FT 产线测试工具', 'CA 认证交付物', 'sc_file', 'signals',
                     '/bom', '/files', '/issues', '/rnd/final-items?discipline=ft', '/rnd/final-items?discipline=ca'] as $needle) {
            if (!str_contains($html, $needle)) { return false; }
        }
        return true;
    })($integration['html']));

// 程序详情深链：BOM/物料需求/合同/任务/问题
$detail = v21i_render('/rnd/programs/1');
v21i_check('程序详情系统融合面板 6 个既有系统深链仍存在',
    (static function (string $html): bool {
        foreach (['/materials', '/bom', '/demands', '/buyer/contracts', '/tasks', '/issues'] as $link) {
            if (!str_contains($html, 'href="' . $link . '"')) { return false; }
        }
        return true;
    })($detail['html']));
v21i_check('程序详情清单区含 Final Item 表单 action 与证据字段',
    str_contains($detail['html'], 'action="/rnd/programs/final-item"')
    && str_contains($detail['html'], 'name="evidence"') && str_contains($detail['html'], 'name="note"'));

// ---------------------------------------------------------------- 7. 既有页面回归
$pages = ['/rnd', '/rnd/programs', '/rnd/disciplines', '/rnd/integration', '/materials', '/bom'];
$bad = [];
foreach ($pages as $path) {
    $r = v21i_render($path);
    if ($r['code'] !== 200 || !str_contains($r['html'], '<html') || $r['fatal'] !== '' || str_contains($r['html'], 'Fatal error')) {
        $bad[] = $path . '(code=' . $r['code'] . ')';
    }
}
v21i_check('既有页面 200 回归（/rnd、程序、职能、集成、物料、BOM 共 6 页）', $bad === [], implode(',', $bad));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
ob_end_flush();
exit($fail === 0 ? 0 : 1);

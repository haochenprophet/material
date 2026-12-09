<?php
declare(strict_types=1);

/**
 * 产品卓越工作台（Jobs 卓越迭代3+6）· 集成/持久化/门禁 独立验收测试（QA 编写，不复用交付方测试断言）。
 *
 * 覆盖：
 * - PageData::programScore/reviewFormPrograms/assessmentFor/driCoverage/driScopeDefinitions；
 * - PdoRndExcellenceRepository 评审契约（addReview/updateReviewStatus/summary/非法输入）；
 * - 131 迁移静态安全；Router 卓越守卫（rnd.manage/CSRF/R&D decide/NPI decide）；
 * - SQLite DB 模式 E2E：R&D 持久化 blockers 阻断、DRI 深度持久化/重载、评审 status late；
 * - NPI 卓越守卫：NPI 程序 project_id 映射 R&D + 持久化 blockers → NPI decide 被拒；无映射/无评估放行；demo 写保护。
 *
 * 用法：php material/platform/tests/rnd-excellence-integration.php
 * 退出码：0 = 全部通过；1 = 有失败。
 */
putenv('DB_DSN');
putenv('DB_USER');
putenv('DB_PASS');
putenv('AUTH_SOURCE=demo');
putenv('RND_GATE_STRICT=0');

require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/support/router_slice.php';
ob_start();

$pass = 0;
$fail = 0;
function exi_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
function exi_render(string $path, string $method = 'GET', array $post = []): string
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $path;
    $_GET = [];
    $_POST = $post;
    http_response_code(200);
    ob_start();
    try { CuiRouter::dispatch(); } catch (Throwable $t) { echo 'DISPATCH_THROW:' . $t->getMessage(); }
    return (string) ob_get_clean();
}
function exi_throws(callable $fn): bool
{
    try { $fn(); return false; } catch (Throwable) { return true; }
}

echo 'Jobs 卓越工作台 · 集成/持久化/门禁测试 · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 1. demo 模式 PageData 契约
$loaded = RndExcellencePageData::engine();
exi_check('demo 模式 PageData 键/persisted=false/persisted_assessments 空',
    array_keys($loaded) === ['engine', 'demo', 'source', 'persisted', 'persisted_assessments', 'principles', 'focus', 'summary', 'events']
    && $loaded['source'] === 'demo_not_configured' && $loaded['persisted'] === false
    && $loaded['persisted_assessments'] === []);
$score1 = RndExcellencePageData::programScore('1');
$engineScore1 = $loaded['engine']->score('1');
exi_check('programScore(1) 与引擎 score() 完全对账（100 / excellent / 五透镜）',
    $score1 === $engineScore1 && $score1['score'] === 100 && $score1['level'] === 'excellent'
    && array_keys($score1['lenses']) === ['focus', 'craft', 'ownership', 'accountability', 'ship']);
$score4 = RndExcellencePageData::programScore('4');
exi_check('programScore(4)=20/risk 且阻断 8 项（Craft/DRI/Vision/Demo/Claim）',
    $score4['score'] === 20 && $score4['level'] === 'risk' && count($score4['blockers']) === 8
    && (bool) array_filter($score4['blockers'], static fn (string $m): bool => str_contains($m, 'Craft')));
exi_check('programScore(未评估/未知) 返回空数组；assessmentFor 返回空评估结构',
    RndExcellencePageData::programScore('99') === [] && RndExcellencePageData::programScore('') === []
    && (RndExcellencePageData::assessmentFor('99')['vision']['dri'] ?? 'x') === '');
$rfp = RndExcellencePageData::reviewFormPrograms();
exi_check('reviewFormPrograms 4 程序且字段齐全（id/program_no/name/industry_label/current_phase_label）',
    count($rfp) === 4 && ($rfp[0]['id'] ?? '') === '1'
    && array_keys($rfp[0]) === ['id', 'program_no', 'name', 'industry', 'industry_label', 'status', 'current_phase', 'current_phase_label']);
exi_check('assessmentFor(1) 回填当前评估（DRI 陈工）', (RndExcellencePageData::assessmentFor('1')['vision']['dri'] ?? '') === '陈工');

// ---------------------------------------------------------------- 1b. 迭代9：密级契约/脱敏/演示降级
exi_check('密级映射/标签/未知兜底契约',
    RndExcellencePageData::secrecyClearance() === ['public' => 'rnd.view', 'internal' => 'rnd.view',
        'confidential' => 'rnd.manage', 'secret' => 'rnd.excellence.secret']
    && RndExcellencePageData::secrecyLabel('public') === '公开' && RndExcellencePageData::secrecyLabel('internal') === '内部'
    && RndExcellencePageData::secrecyLabel('confidential') === '机密' && RndExcellencePageData::secrecyLabel('secret') === '绝密'
    && RndExcellencePageData::secrecyLabel('unknown') === 'unknown');
Auth::logout();
Auth::attempt('npi@demo', 'demo123');
$npiMatrix = [
    RndExcellencePageData::canViewSecrecy('public'), RndExcellencePageData::canViewSecrecy('internal'),
    RndExcellencePageData::canViewSecrecy('confidential'), RndExcellencePageData::canViewSecrecy('secret'),
];
$npiRedact = RndExcellencePageData::redactAssessment(RndExcellencePageData::engine()['engine']->assessment('1'), 'confidential');
Auth::logout();
Auth::attempt('rd@demo', 'demo123');
$rdConfidential = RndExcellencePageData::redactAssessment(RndExcellencePageData::engine()['engine']->assessment('1'), 'confidential');
$rdSecret = RndExcellencePageData::redactAssessment(RndExcellencePageData::engine()['engine']->assessment('1'), 'secret');
Auth::logout();
Auth::attempt('admin@demo', 'demo123');
$adminSecret = RndExcellencePageData::redactAssessment(RndExcellencePageData::engine()['engine']->assessment('1'), 'secret');
exi_check('canViewSecrecy 角色矩阵 + redactAssessment（npi 机密受限/rd 机密透传·绝密受限/admin 透传）',
    $npiMatrix === [true, true, false, false]
    && ($npiRedact['restricted'] ?? false) === true && $npiRedact['vision'] === [] && $npiRedact['claims'] === []
    && ($rdConfidential['restricted'] ?? false) === false && ($rdConfidential['vision']['dri'] ?? '') === '陈工'
    && ($rdSecret['restricted'] ?? false) === true && $rdSecret['claims'] === []
    && ($adminSecret['restricted'] ?? false) === false && count($adminSecret['claims']) >= 1);
Auth::logout();
Auth::attempt('npi@demo', 'demo123');
$demoNpiPage = exi_render('/rnd/excellence');
exi_check('演示模式（无库）密级降级：npi 页面受限提示且机密/绝密文本不泄漏',
    $demoNpiPage !== '' && str_contains($demoNpiPage, '当前账号（npi）可见密级：公开 / 内部')
    && str_contains($demoNpiPage, '密级受限（机密）') && str_contains($demoNpiPage, '密级受限（绝密）')
    && !str_contains($demoNpiPage, '整机续航 18 小时') && !str_contains($demoNpiPage, '李工')
    && !str_contains($demoNpiPage, '首年返修率'));
Auth::logout();
Auth::attempt('admin@demo', 'demo123');

// ---------------------------------------------------------------- 2. 仓储评审契约（独立 SQLite 内存库）
$pdoMem = new PDO('sqlite::memory:');
$pdoMem->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdoMem->exec('CREATE TABLE sc_rnd_excellence_assessment (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL UNIQUE, vision_json TEXT, team_json TEXT, craft_json TEXT, demo_json TEXT, ship_json TEXT, review_json TEXT, secrecy TEXT, redlines_json TEXT, claims_json TEXT, dri_json TEXT, hardware_json TEXT, updated_by TEXT, created_at TEXT, updated_at TEXT)');
$pdoMem->exec('CREATE TABLE sc_rnd_excellence_focus (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER, action TEXT, title TEXT, reason TEXT, revisit_condition TEXT, status TEXT, created_by TEXT, created_at TEXT, updated_at TEXT)');
$pdoMem->exec('CREATE TABLE sc_rnd_excellence_review (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER, stage_code TEXT, review_type TEXT, status TEXT, scheduled_at TEXT, attendees_json TEXT, note TEXT, created_at TEXT, updated_at TEXT)');
$repo = new PdoRndExcellenceRepository($pdoMem);
$reviewId = $repo->addReview([
    'program_id' => 7, 'stage_code' => 'dvt', 'review_type' => 'deep_dive',
    'scheduled_at' => '2026-12-20 10:00:00', 'attendees' => ['CTO', 'PM'], 'note' => 'QA 深潜',
]);
$rows = $repo->reviews(7);
exi_check('addReview 返回自增 ID 且 reviews() 读回（类型/状态/参与者/备注）',
    $reviewId > 0 && count($rows) === 1 && (string) $rows[0]['id'] === (string) $reviewId
    && $rows[0]['review_type'] === 'deep_dive' && $rows[0]['status'] === 'planned'
    && $rows[0]['attendees'] === ['CTO', 'PM'] && $rows[0]['note'] === 'QA 深潜');
$repo->updateReviewStatus($reviewId, 'done', 'QA');
$after = $repo->reviews(7);
exi_check('updateReviewStatus planned→done 生效', count($after) === 1 && $after[0]['status'] === 'done');
$summary = $repo->summary();
exi_check('summary 评审计数（reviews 1 / done 1 / planned 0）',
    (int) $summary['reviews'] === 1 && (int) $summary['reviews_done'] === 1 && (int) $summary['reviews_planned'] === 0,
    json_encode(array_intersect_key($summary, array_flip(['reviews', 'reviews_done', 'reviews_planned']))));
exi_check('addReview 非法输入：program_id<1 / 类型非法 / 状态非法 / scheduled_at 缺失均拒绝',
    exi_throws(static fn () => $repo->addReview(['program_id' => 0, 'scheduled_at' => '2026-12-20 10:00:00']))
    && exi_throws(static fn () => $repo->addReview(['program_id' => 1, 'review_type' => 'bogus', 'scheduled_at' => '2026-12-20 10:00:00']))
    && exi_throws(static fn () => $repo->addReview(['program_id' => 1, 'status' => 'bogus', 'scheduled_at' => '2026-12-20 10:00:00']))
    && exi_throws(static fn () => $repo->addReview(['program_id' => 1])));
exi_check('updateReviewStatus 非法状态/未知评审拒绝',
    exi_throws(static fn () => $repo->updateReviewStatus($reviewId, 'bogus'))
    && exi_throws(static fn () => $repo->updateReviewStatus(9999, 'done')));

// ---------------------------------------------------------------- 3. 迁移/仓储静态安全 + Router 守卫
$ddl131 = (string) file_get_contents(PLATFORM_PATH . '/database/131_rnd_excellence.sql');
preg_match_all('/CREATE TABLE IF NOT EXISTS\s+([a-z0-9_]+)/i', $ddl131, $tbl);
exi_check('131 迁移 4 张表仅 CREATE TABLE IF NOT EXISTS（无外键/删除/ALTER）',
    ($tbl[1] ?? []) === ['sc_rnd_excellence_assessment', 'sc_rnd_excellence_focus', 'sc_rnd_excellence_review', 'sc_rnd_excellence_event']
    && preg_match('/\b(FOREIGN\s+KEY|REFERENCES|ON\s+DELETE|DELETE|TRUNCATE|DROP|ALTER)\b/i', $ddl131) === 0);
exi_check('131 关键约束（assessment program_id 唯一、review 计划/状态索引、dri_json）',
    preg_match('/UNIQUE KEY \w+ \(program_id\)/', $ddl131) === 1
    && preg_match('/KEY \w+ \(program_id,\s*scheduled_at,\s*id\)/', $ddl131) === 1
    && preg_match('/KEY \w+ \(status,\s*scheduled_at\)/', $ddl131) === 1
    && str_contains($ddl131, 'dri_json TEXT NOT NULL'));
$repoSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoRndExcellenceRepository.php');
exi_check('仓储方法齐全且无 DELETE/DROP/TRUNCATE、全预处理',
    (static function (string $src): bool {
        foreach (['assessments', 'assessment', 'saveAssessment', 'focusItems', 'addFocusItem', 'archiveFocusItem',
                     'reviews', 'addReview', 'updateReviewStatus', 'summary'] as $m) {
            if (!str_contains($src, 'function ' . $m . '(')) { return false; }
        }
        return preg_match('/\b(DELETE|DROP|TRUNCATE)\b/i', $src) === 0 && str_contains($src, 'prepare(');
    })($repoSrc));

$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$rndGuardPos = strpos($router, "str_starts_with(\$path, '/rnd/') && \$method === 'POST'");
$rndGuard = $rndGuardPos !== false ? router_slice($router, "str_starts_with(\$path, '/rnd/') && \$method === 'POST'", ["case '/rnd/excellence/assessment':"]) : '';
exi_check('Router 卓越 POST 守卫（登录+CSRF+rnd.manage）且含 assessment/focus/review/review-status 四入口',
    $rndGuard !== '' && str_contains($rndGuard, 'Auth::check()')
    && str_contains($rndGuard, 'hash_equals(Cui::csrf(), $token)')
    && str_contains($rndGuard, "Auth::can('rnd.manage')")
    && str_contains($router, "case '/rnd/excellence/assessment':")
    && str_contains($router, "case '/rnd/excellence/focus':")
    && str_contains($router, "case '/rnd/excellence/review':")
    && str_contains($router, "case '/rnd/excellence/review-status':"));
$gateCheckPos = strpos($router, '$gateCheck = $gateContext[\'engine\']->gateReadiness(');
$exGuardPos = strpos($router, '$excellenceRepo = new PdoRndExcellenceRepository(Database::pdo());', $gateCheckPos ?: 0);
$decidePos = strpos($router, '->decideGate(', $exGuardPos ?: 0);
exi_check('Router R&D decide：卓越门禁校验位于阶段门校验之后、decideGate 落库之前，且有阻断异常',
    $gateCheckPos !== false && $exGuardPos !== false && $decidePos !== false
    && $gateCheckPos < $exGuardPos && $exGuardPos < $decidePos
    && str_contains($router, '产品卓越门禁未通过，禁止批准：')
    && str_contains($router, "gateBlockers((string) \$programId)"));
$npiGuardPos = strpos($router, "case '/laptop-npi/stage/decide':");
$npiGuardBlock = $npiGuardPos !== false ? router_slice($router, "case '/laptop-npi/stage/decide':", ["case '/laptop-npi/check':"]) : '';
exi_check('NPI decide 空决策在入口拒绝', str_contains($router, "请选择门禁决策"));
exi_check('决策审计含账号与依据快照', str_contains($router, 'reviewer_user_id') && str_contains($router, 'reviewer_account')
    && str_contains($router, "'basis' =>") && str_contains($router, "'gate' =>")
    && str_contains($router, "'rnd_gate_decision'") && str_contains($router, "'signoffs' =>"));
exi_check('独立签核端点与策略先于决策', str_contains($router, "'/rnd/programs/signoff'")
    && str_contains($router, 'RndSignoffPolicy::evaluate') && str_contains($router, 'signoffAccounts('));
exi_check('审计写入失败可见告警', str_contains($router, "Cui::flash('npi_warning'")
    && str_contains($router, '门禁拦截已生效，但阻断审计写入失败')
    && str_contains($router, '门禁决策已记录，但审计事件写入失败')
    && str_contains($router, "Cui::flash('rnd_warning'")
    && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/rnd-program-detail.php'), "Cui::flash('rnd_warning')"));
exi_check('NPI 决策与哈希审计同事务回调', str_contains($router, 'function (int $decisionId)')
    && str_contains($router, '&$auditOk')
    && str_contains($router, "'decision_id' => \$decisionId")
    && str_contains($router, 'RndGateGuard::strictEnabled()'));
exi_check('R&D 决策与哈希审计同事务回调', str_contains($router, 'function (int $reviewId)')
    && str_contains($router, "'review_id' => \$reviewId")
    && str_contains($router, 'RndGateGuard::strictEnabled()'));
exi_check('Router NPI decide：映射 + 归一化 go 守卫先于 decideStage',
    $npiGuardBlock !== ''
    && str_contains($npiGuardBlock, 'DECISION_ALIASES')
    && str_contains($npiGuardBlock, "\$decisionCode === 'go'")
    && str_contains($npiGuardBlock, 'SELECT id FROM sc_rnd_program WHERE project_id=?')
    && str_contains($npiGuardBlock, 'PdoRndExcellenceRepository')
    && str_contains($npiGuardBlock, 'gateBlockers')
    && router_has_ordered($npiGuardBlock, ['产品卓越门禁未通过', 'decideStage']));

// ---------------------------------------------------------------- 4. demo 写保护（评审/评估）
Auth::attempt('admin@demo', 'demo123');
exi_render('/rnd/excellence/review', 'POST', ['program_id' => '1', 'review_type' => 'product_review', 'scheduled_at' => '2026-12-20 10:00:00']);
exi_check('demo 模式评审 POST 缺 CSRF → 403', http_response_code() === 403);
$htmlDemo = exi_render('/rnd/excellence/review', 'POST', [
    '_csrf' => Cui::csrf(), 'return' => '/rnd/excellence', 'program_id' => '1',
    'stage_code' => 'dvt', 'review_type' => 'product_review', 'scheduled_at' => '2026-12-20 10:00:00',
    'attendees' => 'CTO, PM', 'note' => 'QA',
]);
$demoFlash = (string) Cui::flash('rnd_error');
exi_check('demo 模式带 CSRF 评审 POST 被数据库保护（不落库）',
    $demoFlash !== '' && str_contains($demoFlash, '数据库') && $htmlDemo === '');
exi_check('demo 模式页面显示写保护提示与维护表单（仅 rnd.manage）',
    (static function (): bool {
        $html = exi_render('/rnd/excellence');
        return str_contains($html, '演示模式写保护') && str_contains($html, 'action="/rnd/excellence/review"')
            && str_contains($html, 'action="/rnd/excellence/review-status"')
            && substr_count($html, 'name="_csrf"') >= 3;
    })());

// ---------------------------------------------------------------- 5. SQLite DB 模式 E2E（R&D 门禁）
$dbFile = __DIR__ . '/../storage/tmp-rnd-excellence-it-' . getmypid() . '-' . bin2hex(random_bytes(4)) . '.sqlite';
@unlink($dbFile);
putenv('DB_DSN=sqlite:' . $dbFile);
putenv('DB_USER=test');
putenv('DB_PASS=');
$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
// Router/PageData/仓储统一复用本测试的 SQLite 连接（Database::pdo 为静态懒连接，避免另开连接造成锁/隔离问题）。
$dbPdoProperty = new ReflectionProperty(Database::class, 'pdo');
$dbPdoProperty->setAccessible(true);
$dbPdoProperty->setValue(null, $pdo);
$rndTestSrc = (string) file_get_contents(PLATFORM_PATH . '/tests/rnd-program-repository.php');
preg_match_all('/\$pdo->exec\("(CREATE TABLE.*?)"\);/s', $rndTestSrc, $m);
foreach ($m[1] as $ddl) {
    if (!str_starts_with($ddl, 'CREATE TABLE sc_rnd_')) { continue; }
    $pdo->exec(preg_replace('/\{\$\w+\}/', '', $ddl));
}
foreach (['sc_material', 'sc_bom', 'sc_bom_line', 'sc_demand', 'sc_contract', 'sc_project', 'sc_task', 'sc_issue'] as $t) {
    $pdo->exec("CREATE TABLE {$t} (id INTEGER PRIMARY KEY AUTOINCREMENT)");
}
$pdo->exec('ALTER TABLE sc_bom ADD COLUMN project_id INTEGER');
$pdo->exec('ALTER TABLE sc_bom_line ADD COLUMN bom_id INTEGER');
$pdo->exec('ALTER TABLE sc_demand ADD COLUMN project_id INTEGER');
$pdo->exec('ALTER TABLE sc_contract ADD COLUMN project_id INTEGER');
$pdo->exec('ALTER TABLE sc_project ADD COLUMN name TEXT');
$pdo->exec('ALTER TABLE sc_task ADD COLUMN project_id INTEGER');
$pdo->exec('ALTER TABLE sc_task ADD COLUMN status TEXT');
$pdo->exec('ALTER TABLE sc_issue ADD COLUMN state TEXT');
$pdo->exec('ALTER TABLE sc_issue ADD COLUMN source_ref_type TEXT');
$pdo->exec('ALTER TABLE sc_issue ADD COLUMN source_ref_id TEXT');
$pdo->exec("INSERT INTO sc_project (name) VALUES ('E2E 项目')");
$pdo->exec("INSERT INTO sc_issue (state,source_ref_type,source_ref_id) VALUES ('open','project','1')");
$pdo->exec('CREATE TABLE sc_rnd_excellence_assessment (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL UNIQUE, vision_json TEXT, team_json TEXT, craft_json TEXT, demo_json TEXT, ship_json TEXT, review_json TEXT, secrecy TEXT, redlines_json TEXT, claims_json TEXT, dri_json TEXT, hardware_json TEXT, updated_by TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_rnd_excellence_focus (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER, action TEXT, title TEXT, reason TEXT, revisit_condition TEXT, status TEXT, created_by TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_rnd_excellence_review (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER, stage_code TEXT, review_type TEXT, status TEXT, scheduled_at TEXT, attendees_json TEXT, note TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_rnd_excellence_event (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL DEFAULT 0, entity_type TEXT NOT NULL DEFAULT \'\', entity_id INTEGER NOT NULL DEFAULT 0, action TEXT NOT NULL DEFAULT \'\', actor TEXT NOT NULL DEFAULT \'\', payload_json TEXT NOT NULL, created_at TEXT NOT NULL, prev_hash TEXT NOT NULL DEFAULT \'\', row_hash TEXT NOT NULL DEFAULT \'\')');
$rndRepo = new PdoRndProgramRepository($pdo);
$programId = $rndRepo->createProgram([
    'name' => '卓越门禁 E2E', 'industry' => 'laptop', 'product_type' => 'notebook',
    'customer' => 'E2E', 'pm_owner' => '陈工', 'status' => 'active', 'current_phase' => 'rfi',
    'start_date' => '2026-12-01', 'target_date' => '2027-06-30', 'budget_cents' => 1000000,
    'spent_cents' => 0, 'project_id' => null, 'description' => 'E2E',
]);
$pdo->prepare("UPDATE sc_rnd_deliverable SET status='approved' WHERE program_id=? AND phase='rfi'")->execute([$programId]);
$pdo->prepare("UPDATE sc_rnd_program_discipline SET status='approved' WHERE program_id=? AND phase='rfi'")->execute([$programId]);
$rndLoaded = RndProgramPageData::engine();
exi_check('DB 模式：R&D PageData source=database 且 RFI 阶段门已就绪（供卓越守卫前置条件）',
    $rndLoaded['source'] === 'database' && count($rndLoaded['engine']->programs()) === 1
    && $rndLoaded['engine']->gateReadiness((string) $programId, 'rfi')['ready'] === true);
$exRepoDb = new PdoRndExcellenceRepository($pdo);
$blockersAssessment = [
    'vision' => ['user' => '设计师', 'pain' => '重', 'north_star' => '轻', 'not_doing' => '不做低端', 'mission' => '改变', 'success_metric' => 'NPS', 'dri' => '陈工'],
    'team' => ['size' => 8, 'a_players' => 6, 'key_roles' => ['ME', 'EE'], 'committee_risk' => false],
    'craft' => ['simplicity' => 2, 'design' => 2, 'integration' => 2, 'quality' => 2, 'experience' => 2],
    'demo' => ['evidence_type' => 'prototype', 'evidence_ref' => 'demo-v1'],
    'ship' => ['milestone_committed' => '2027-06-01', 'milestone_actual' => '', 'delay_reason' => '', 'tradeoffs' => ['不做触控']],
    'review' => ['cadence' => 'weekly', 'last_review' => '2026-12-06', 'next_review' => '2026-12-13'],
    'secrecy' => 'confidential',
    'redlines' => [],
    'claims' => [['claim' => '业界最轻', 'evidence' => '实测 0.9kg', 'verified' => true]],
    'dri_scopes' => ['stage' => '陈工', 'checks' => '', 'tasks' => '', 'risks' => '', 'decisions' => ''],
];
$exRepoDb->saveAssessment($programId, $blockersAssessment, 'QA-E2E');
$exLoadedDb = RndExcellencePageData::engine();
exi_check('DB 模式：PageData persisted=true、persisted_assessments 含程序，programScore 出现 Craft 阻断',
    $exLoadedDb['source'] === 'database' && $exLoadedDb['persisted'] === true
    && in_array((string) $programId, array_map('strval', $exLoadedDb['persisted_assessments']), true)
    && count(RndExcellencePageData::programScore((string) $programId)['blockers']) >= 2
    && str_contains(implode('|', RndExcellencePageData::programScore((string) $programId)['blockers']), 'Craft'));
exi_check('DB 模式：未持久化评估的程序 programScore 返回空（不把“待完善”当评分）',
    $pdo->exec("INSERT INTO sc_rnd_program (program_no,name,industry,product_type,status,current_phase,created_at,updated_at) VALUES ('RDP-E2E-2','无评估程序','laptop','notebook','active','rfi','2026-12-01 00:00:00','2026-12-01 00:00:00')") === 1
    && RndExcellencePageData::programScore('2') === []);
$dbReviewId = $exRepoDb->addReview([
    'program_id' => $programId, 'stage_code' => 'rfi', 'review_type' => 'product_review',
    'scheduled_at' => '2026-12-20 10:00:00', 'attendees' => ['CTO'], 'note' => 'E2E 评审',
]);
$exLoadedDb2 = RndExcellencePageData::engine();
$reviewCalendar = $exLoadedDb2['engine']->reviewCalendar();
exi_check('DB 模式：addReview 后 PageData 重载评审日历包含持久化评审（source=review）',
    $dbReviewId > 0 && (bool) array_filter($reviewCalendar, static fn (array $r): bool => ($r['source'] ?? '') === 'review'
        && (string) ($r['date'] ?? '') === '2026-12-20'));
exi_check('DB 模式：评审页渲染「持久化评审」来源徽标',
    (static function (): bool {
        $html = exi_render('/rnd/excellence');
        return str_contains($html, '持久化评审') && str_contains($html, 'action="/rnd/excellence/review"');
    })());
exi_render('/rnd/programs/decide', 'POST', [
    'program_id' => (string) $programId, 'phase' => 'rfi', 'decision' => 'approved',
]);
exi_check('DB 模式：R&D decide 缺 CSRF → 403（未被卓越守卫绕过）', http_response_code() === 403);
$decideHtml = exi_render('/rnd/programs/decide', 'POST', [
    '_csrf' => Cui::csrf(), 'return' => '/rnd/programs/' . $programId, 'program_id' => (string) $programId,
    'phase' => 'rfi', 'decision' => 'approved', 'reviewer' => 'QA', 'note' => 'E2E',
]);
$exFlash = (string) Cui::flash('rnd_error');
$reviewRow = $pdo->prepare("SELECT status FROM sc_rnd_program_review WHERE program_id=? AND phase='rfi'");
$reviewRow->execute([$programId]);
$reviewStatus = (string) ($reviewRow->fetchColumn() ?: '');
$phaseRow = $pdo->prepare("SELECT status FROM sc_rnd_program_phase WHERE program_id=? AND phase='rfi'");
$phaseRow->execute([$programId]);
$phaseStatus = (string) ($phaseRow->fetchColumn() ?: '');
exi_check('DB 模式：持久化评估 blockers 使 Router 批准被拒（产品卓越门禁未通过 + Craft）',
    $exFlash !== '' && str_contains($exFlash, '产品卓越门禁未通过') && str_contains($exFlash, 'Craft')
    && $decideHtml === '');
exi_check('DB 模式：被拒后阶段门/程序阶段状态不变（未 approve）',
    $reviewStatus === 'pending' && $phaseStatus !== 'approved');
$cleanAssessment = [
    'vision' => ['user' => 'u', 'pain' => 'p', 'north_star' => 'n', 'not_doing' => 'x', 'mission' => 'm', 'success_metric' => 's', 'dri' => '陈工'],
    'team' => ['size' => 8, 'a_players' => 6, 'key_roles' => ['ME'], 'committee_risk' => false],
    'craft' => ['simplicity' => 5, 'design' => 5, 'integration' => 5, 'quality' => 5, 'experience' => 5],
    'demo' => ['evidence_type' => 'prototype', 'evidence_ref' => 'demo-v2'],
    'ship' => ['milestone_committed' => '2027-06-01', 'milestone_actual' => '', 'delay_reason' => '', 'tradeoffs' => ['x']],
    'review' => ['cadence' => 'weekly', 'last_review' => '2026-12-06', 'next_review' => '2026-12-13'],
    'secrecy' => 'internal', 'redlines' => [],
    'claims' => [['claim' => 'c', 'evidence' => 'e', 'verified' => true]],
    'dri_scopes' => ['stage' => '陈工', 'checks' => '陈工', 'tasks' => '陈工', 'risks' => '陈工', 'decisions' => '陈工'],
];
$exRepoDb->saveAssessment($programId, $cleanAssessment, 'QA-E2E');
exi_check('DB 模式：合法评估（无阻断）可放行卓越门禁（清除 blockers 后 score 阻断为 0）',
    RndExcellencePageData::programScore((string) $programId)['blockers'] === []);

// ---------------------------------------------------------------- 6. 迭代5/6：DRI 深度持久化 + 评审 status + NPI 卓越守卫
$npiTestSrc = (string) file_get_contents(PLATFORM_PATH . '/tests/laptop-npi-repository.php');
preg_match_all('/\$pdo->exec\("(CREATE TABLE.*?)"\);/s', $npiTestSrc, $npiDdl);
foreach ($npiDdl[1] as $ddl) {
    if (!str_contains($ddl, 'CREATE TABLE sc_laptop_npi_')) { continue; }
    $pdo->exec(preg_replace('/\{\$\w+\}/', '', $ddl));
}
$noAssessProgramId = $rndRepo->createProgram([
    'name' => '无评估映射程序', 'industry' => 'laptop', 'product_type' => 'notebook',
    'customer' => 'E2E', 'pm_owner' => '陈工', 'status' => 'active', 'current_phase' => 'rfi',
    'start_date' => '2026-12-01', 'target_date' => '2027-06-30', 'budget_cents' => 1000000,
    'spent_cents' => 0, 'project_id' => 2, 'description' => 'E2E',
]);
$exRepoDb->saveAssessment($noAssessProgramId, array_merge($cleanAssessment, ['dri_scopes' => ['stage' => '陈工', 'checks' => '陈工', 'tasks' => '', 'risks' => '', 'decisions' => '']]), 'QA-E2E');
$driCoveragePartial = RndExcellencePageData::driCoverage(RndExcellencePageData::engine()['engine']->assessment((string) $noAssessProgramId));
$driBlockers = RndExcellencePageData::programScore((string) $noAssessProgramId)['blockers'];
exi_check('DRI 深度持久化/重载：部分 2/5、blocker 含「DRI 覆盖不完整」、gateBlockers 同步',
    $driCoveragePartial['covered'] === 2 && $driCoveragePartial['total'] === 5
    && (bool) array_filter($driBlockers, static fn (string $m): bool => str_contains($m, 'DRI 覆盖不完整'))
    && (bool) array_filter(RndExcellencePageData::engine()['engine']->gateBlockers((string) $noAssessProgramId),
        static fn (string $m): bool => str_contains($m, 'DRI 覆盖不完整')));
$exRepoDb->saveAssessment($noAssessProgramId, $cleanAssessment, 'QA-E2E');
$driFull = RndExcellencePageData::driCoverage(RndExcellencePageData::engine()['engine']->assessment((string) $noAssessProgramId));
exi_check('DRI 深度补全 5/5 后 score 阻断清零、gateBlockers 无 DRI 阻断',
    $driFull['covered'] === 5 && $driFull['percent'] === 100
    && RndExcellencePageData::programScore((string) $noAssessProgramId)['blockers'] === []
    && (static function () use ($noAssessProgramId): bool {
        foreach (RndExcellencePageData::engine()['engine']->gateBlockers((string) $noAssessProgramId) as $msg) {
            if (str_contains($msg, 'DRI')) { return false; }
        }
        return true;
    })());
$lateReviewId = $exRepoDb->addReview([
    'program_id' => $noAssessProgramId, 'stage_code' => 'rfi', 'review_type' => 'deep_dive',
    'scheduled_at' => '2026-11-01 10:00:00', 'attendees' => ['CTO'], 'note' => '逾期评审',
]);
$exRepoDb->updateReviewStatus($lateReviewId, 'late', 'QA');
$lateSummary = $exRepoDb->summary();
$lateCalendar = array_values(array_filter(RndExcellencePageData::engine()['engine']->reviewCalendar(),
    static fn (array $r): bool => (string) $r['id'] === (string) $lateReviewId));
exi_check('评审 status 持久化：updateReviewStatus(late) → PageData reviewCalendar late=true + summary reviews_late=1',
    count($lateCalendar) === 1 && ($lateCalendar[0]['status'] ?? '') === 'late'
    && ($lateCalendar[0]['late'] ?? false) === true
    && (int) ($lateSummary['reviews_late'] ?? 0) === 1 && (int) ($lateSummary['reviews'] ?? 0) === 2);
$dbPage = exi_render('/rnd/excellence');
exi_check('评审 status KPI 页面：状态维护选中 late / 已逾期徽标可见',
    str_contains($dbPage, '<option value="late" selected>') && str_contains($dbPage, '已逾期'));

// NPI 卓越守卫（project_id 映射 R&D + 持久化 blockers → NPI decide 被拒；无映射/无评估放行）
$mappedRndId = $rndRepo->createProgram([
    'name' => '映射阻塞 R&D 程序', 'industry' => 'laptop', 'product_type' => 'notebook',
    'customer' => 'E2E', 'pm_owner' => '陈工', 'status' => 'active', 'current_phase' => 'rfi',
    'start_date' => '2026-12-01', 'target_date' => '2027-06-30', 'budget_cents' => 1000000,
    'spent_cents' => 0, 'project_id' => 1, 'description' => 'E2E',
]);
$exRepoDb->saveAssessment($mappedRndId, $blockersAssessment, 'QA-E2E');
$noAssessMappedId = $rndRepo->createProgram([
    'name' => 'NPI 无评估映射 R&D', 'industry' => 'laptop', 'product_type' => 'notebook',
    'customer' => 'E2E', 'pm_owner' => '陈工', 'status' => 'active', 'current_phase' => 'rfi',
    'start_date' => '2026-12-01', 'target_date' => '2027-06-30', 'budget_cents' => 1000000,
    'spent_cents' => 0, 'project_id' => 3, 'description' => 'E2E',
]);
$npiRepo = new PdoLaptopNpiRepository($pdo);
$makeNpi = static fn (string $name, int $projectId): int => $npiRepo->createProgram([
    'base_profile' => 'generic-global', 'template_code' => 'generic-global', 'lifecycle_model' => 'global_npi',
    'name' => $name, 'product_line' => 'X', 'product_type' => 'notebook', 'customer' => 'E2E',
    'markets' => 'US', 'pm_owner' => '陈工', 'start_date' => '2026-12-01', 'target_launch' => '2027-06-30',
    'budget_cents' => 100000, 'currency' => 'CNY', 'demand_qty' => 1000, 'project_id' => $projectId,
]);
$npiMapped = $makeNpi('NPI 映射阻断', 1);
$npiNoMap = $makeNpi('NPI 无映射放行', 0);
$npiNoAssess = $makeNpi('NPI 无评估放行', 3);
$npiLoaded = LaptopNpiPageData::engine();
exi_check('NPI DB 模式 PageData source=database 且 3 个程序可见', ($npiLoaded['source'] ?? '') === 'database'
    && count($npiLoaded['engine']->programs()) === 3);
$prepareNpi = static function (int $id) use ($npiRepo): string {
    $stage = (string) ($npiRepo->stages($id)[0]['stage_code'] ?? '');
    $npiRepo->submitStage($id, $stage, 'QA');
    foreach ($npiRepo->checks($id, $stage) as $check) {
        $npiRepo->updateCheck($id, (int) $check['id'], 'verified', 'QA', 'E2E evidence', 'E2E');
    }
    return $stage;
};
$npiStage = $prepareNpi($npiMapped);
$npiStageNoMap = $prepareNpi($npiNoMap);
$npiStageNoAssess = $prepareNpi($npiNoAssess);
exi_check('NPI 三程序均已提交门禁（stage 行 gate_review）',
    ($npiRepo->stages($npiMapped)[0]['status'] ?? '') === 'gate_review'
    && ($npiRepo->stages($npiNoMap)[0]['status'] ?? '') === 'gate_review'
    && ($npiRepo->stages($npiNoAssess)[0]['status'] ?? '') === 'gate_review');
$npiPost = static function (int $id, string $stage, bool $csrf = true): string {
    return exi_render('/laptop-npi/stage/decide', 'POST', array_merge(
        $csrf ? ['_csrf' => Cui::csrf()] : [],
        ['program_id' => (string) $id, 'stage' => $stage, 'decision' => 'approved',
            'reviewer' => 'QA', 'note' => 'E2E', 'evidence' => 'demo']
    ));
};
$npiPost($npiMapped, $npiStage);
$blockedFlash = (string) Cui::flash('npi_error');
$mappedStage = $npiRepo->stages($npiMapped)[0] ?? [];
$decisionCount = (int) $pdo->query('SELECT COUNT(*) FROM sc_laptop_npi_decision WHERE program_id=' . $npiMapped)->fetchColumn();
exi_check('NPI 卓越守卫：project_id 映射 R&D + 持久化 blockers → approved 被拒（产品卓越门禁未通过）',
    str_contains($blockedFlash, '产品卓越门禁未通过')
    && (str_contains($blockedFlash, 'DRI 覆盖不完整') || str_contains($blockedFlash, 'Craft'))
    && ($mappedStage['status'] ?? '') === 'gate_review'
    && (string) ($npiRepo->findProgram($npiMapped)['current_stage'] ?? '') === $npiStage);
exi_check('NPI 被拒后未写入门禁决策（decision 行 0 / 阶段未 approved）', $decisionCount === 0
    && (string) ($mappedStage['gate_decision'] ?? '') === '');
$npiPost($npiNoMap, $npiStageNoMap, false);
exi_check('NPI decide 缺 CSRF → 403（守卫前置）', http_response_code() === 403);
$npiPost($npiNoMap, $npiStageNoMap);
$noMapNotice = (string) Cui::flash('npi_notice');
$noMapStage = $npiRepo->stages($npiNoMap)[0] ?? [];
exi_check('NPI 无 project_id 映射 → 放行（决策记录/阶段 approved/go）',
    $noMapNotice !== '' && ($noMapStage['status'] ?? '') === 'approved'
    && (string) ($noMapStage['gate_decision'] ?? '') === 'go');
$npiPost($npiNoAssess, $npiStageNoAssess);
$noAssessNotice = (string) Cui::flash('npi_notice');
$noAssessStage = $npiRepo->stages($npiNoAssess)[0] ?? [];
exi_check('NPI 映射到无评估 R&D 程序 → 放行', $noAssessNotice !== ''
    && ($noAssessStage['status'] ?? '') === 'approved'
    && (string) ($noAssessStage['gate_decision'] ?? '') === 'go');

// ---------------------------------------------------------------- 6a. 迭代11：重复 project_id 映射 fail-closed
$duplicateRndId = $rndRepo->createProgram([
    'name' => '重复映射 R&D 程序', 'industry' => 'laptop', 'product_type' => 'notebook',
    'customer' => 'E2E', 'pm_owner' => '陈工', 'status' => 'active', 'current_phase' => 'rfi',
    'start_date' => '2026-12-01', 'target_date' => '2027-06-30', 'budget_cents' => 1000000,
    'spent_cents' => 0, 'project_id' => 1, 'description' => 'E2E duplicate mapping',
]);
$dupCount = (int) $pdo->query('SELECT COUNT(*) FROM sc_rnd_program WHERE project_id=1')->fetchColumn();
exi_check('SQLite 构造两个 R&D 程序共享 project_id=1（映射歧义前置）', $duplicateRndId > 0 && $dupCount >= 2,
    'count=' . $dupCount);
$decisionBeforeDup = (int) $pdo->query('SELECT COUNT(*) FROM sc_laptop_npi_decision WHERE program_id=' . $npiMapped)->fetchColumn();
$npiPost($npiMapped, $npiStage);
$dupFlash = (string) Cui::flash('npi_error');
$dupStage = $npiRepo->stages($npiMapped)[0] ?? [];
$decisionAfterDup = (int) $pdo->query('SELECT COUNT(*) FROM sc_laptop_npi_decision WHERE program_id=' . $npiMapped)->fetchColumn();
exi_check('NPI decide approved 遇重复 project_id 映射 fail-closed（flash 含多个 R&D 程序/治理，decision 0、阶段不变）',
    $dupFlash !== '' && str_contains($dupFlash, '多个 R&D 程序')
    && (str_contains($dupFlash, 'project_id') || str_contains($dupFlash, '治理'))
    && ($dupStage['status'] ?? '') === 'gate_review'
    && (string) ($dupStage['gate_decision'] ?? '') === ''
    && $decisionBeforeDup === 0 && $decisionAfterDup === 0);
// 唯一映射路径不受重复数据影响（project_id=3 仍唯一且 R&D 程序无评估）
$npiUniqueAfter = $makeNpi('NPI 唯一映射回归', 3);
$uniqueStage = $prepareNpi($npiUniqueAfter);
$uniquePage = $npiPost($npiUniqueAfter, $uniqueStage);
$uniqueNotice = (string) Cui::flash('npi_notice');
$uniqueAfter = $npiRepo->stages($npiUniqueAfter)[0] ?? [];
exi_check('唯一 project_id 映射仍按原逻辑放行（approved/go）',
    $uniqueNotice !== '' && ($uniqueAfter['status'] ?? '') === 'approved'
    && (string) ($uniqueAfter['gate_decision'] ?? '') === 'go');
putenv('RND_GATE_STRICT=1');
$strictProgram = $makeNpi('严格模式无映射', 0);
$strictStage = $prepareNpi($strictProgram);
$npiPost($strictProgram, $strictStage);
$strictFlash = (string) Cui::flash('npi_error');
$strictDecisionCount = (int) $pdo->query('SELECT COUNT(*) FROM sc_laptop_npi_decision WHERE program_id=' . $strictProgram)->fetchColumn();
$strictAfter = $npiRepo->stages($strictProgram)[0] ?? [];
exi_check('strict=1 无映射 GO 被阻断且不落决策', str_contains($strictFlash, 'rnd_mapping_missing')
    && $strictDecisionCount === 0 && ($strictAfter['status'] ?? '') === 'gate_review');

$strictRndNoAssess = $rndRepo->createProgram([
    'name' => '严格无评估 R&D', 'industry' => 'laptop', 'product_type' => 'notebook',
    'pm_owner' => '陈工', 'project_id' => 11,
]);
$strictNpiNoAssess = $makeNpi('严格模式无评估', 11);
$strictStageNoAssess = $prepareNpi($strictNpiNoAssess);
$npiPost($strictNpiNoAssess, $strictStageNoAssess);
$strictNoAssessFlash = (string) Cui::flash('npi_error');
$strictNoAssessCount = (int) $pdo->query('SELECT COUNT(*) FROM sc_laptop_npi_decision WHERE program_id=' . $strictNpiNoAssess)->fetchColumn();
exi_check('strict=1 映射但无评估 GO 被阻断', str_contains($strictNoAssessFlash, 'excellence_assessment_missing') && $strictNoAssessCount === 0);

$strictRndEmptyHw = $rndRepo->createProgram([
    'name' => '严格空硬件 R&D', 'industry' => 'laptop', 'product_type' => 'notebook',
    'pm_owner' => '陈工', 'project_id' => 12,
]);
$exRepoDb->saveAssessment($strictRndEmptyHw, $cleanAssessment, 'QA-E2E');
$strictNpiEmptyHw = $makeNpi('严格模式空硬件', 12);
$strictStageEmptyHw = $prepareNpi($strictNpiEmptyHw);
$npiPost($strictNpiEmptyHw, $strictStageEmptyHw);
$strictEmptyHwFlash = (string) Cui::flash('npi_error');
$strictEmptyHwCount = (int) $pdo->query('SELECT COUNT(*) FROM sc_laptop_npi_decision WHERE program_id=' . $strictNpiEmptyHw)->fetchColumn();
exi_check('strict=1 空硬件 payload GO 被阻断', str_contains($strictEmptyHwFlash, 'hardware_payload_missing') && $strictEmptyHwCount === 0);
putenv('RND_GATE_STRICT=0');
$routerGuardSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
exi_check('Router 重复映射 fail-closed 静态：ORDER BY id DESC LIMIT 2 > 1 分支在 decideStage 前',
    (static function (string $src): bool {
        $linkPos = strpos($src, "SELECT id FROM sc_rnd_program WHERE project_id=? ORDER BY id DESC LIMIT 2");
        $guardPos = strpos($src, 'count($linkedRndIds) > 1');
        $msgPos = strpos($src, '多个 R&D 程序');
        $decidePos = strpos($src, '->decideStage(', $guardPos ?: 0);
        return $linkPos !== false && $guardPos !== false && $msgPos !== false
            && $decidePos !== false && $linkPos < $guardPos && $guardPos < $decidePos;
    })($routerGuardSrc));

// ---------------------------------------------------------------- 6b. 迭代9：Router 绝密写入守卫（rd 拒绝 / admin 允许）
$secretFields = [
    '_csrf' => Cui::csrf(), 'return' => '/rnd/excellence', 'program_id' => (string) $programId,
    'vision_user' => '绝密用户QA', 'vision_pain' => 'p', 'vision_north_star' => 'n', 'vision_not_doing' => 'x',
    'vision_mission' => 'm', 'vision_success_metric' => 's', 'vision_dri' => '绝密责任人QA',
    'team_size' => '8', 'team_a_players' => '6', 'team_key_roles' => 'ME,EE', 'team_committee_risk' => '1',
    'craft_simplicity' => '5', 'craft_design' => '5', 'craft_integration' => '5', 'craft_quality' => '5', 'craft_experience' => '5',
    'demo_evidence_type' => 'prototype', 'demo_evidence_ref' => 'demo-secret',
    'ship_committed' => '2027-06-01', 'ship_actual' => '', 'ship_delay_reason' => '', 'ship_tradeoffs' => 'x',
    'review_cadence' => 'weekly', 'review_last' => '2026-12-06', 'review_next' => '2026-12-13',
    'secrecy' => 'secret', 'redlines' => '', 'claims' => 'c|e|1',
    'dri_stage' => '陈工', 'dri_checks' => '陈工', 'dri_tasks' => '陈工', 'dri_risks' => '陈工', 'dri_decisions' => '陈工',
];
Auth::logout();
Auth::attempt('rd@demo', 'demo123');
$secretBefore = (string) ($exRepoDb->assessment($programId)['secrecy'] ?? '');
exi_render('/rnd/excellence/assessment', 'POST', $secretFields);
$rdSecretFlash = (string) Cui::flash('rnd_error');
$secretAfterRd = (string) ($exRepoDb->assessment($programId)['secrecy'] ?? '');
exi_check('Router 绝密写入守卫：rd POST secret 被拒且原评估未改动（仅 admin 可提交）',
    $rdSecretFlash !== '' && (str_contains($rdSecretFlash, '绝密') || str_contains($rdSecretFlash, '管理员'))
    && $secretAfterRd === $secretBefore && $secretAfterRd !== 'secret');
Auth::logout();
Auth::attempt('admin@demo', 'demo123');
$secretFields['_csrf'] = Cui::csrf();
exi_render('/rnd/excellence/assessment', 'POST', $secretFields);
$adminSecretFlash = (string) Cui::flash('rnd_notice');
$secretAfterAdmin = (string) ($exRepoDb->assessment($programId)['secrecy'] ?? '');
Auth::logout();
Auth::attempt('rd@demo', 'demo123');
$rdSecretPage = exi_render('/rnd/excellence');
exi_check('admin 提交 secret 成功；rd 视角页面受限且绝密详情/责任人/claim 不泄漏',
    $secretAfterAdmin === 'secret' && $adminSecretFlash !== ''
    && str_contains($rdSecretPage, '密级受限（绝密）')
    && !str_contains($rdSecretPage, '绝密用户QA') && !str_contains($rdSecretPage, '绝密责任人QA'));
Auth::logout();
Auth::attempt('admin@demo', 'demo123');

// ---------------------------------------------------------------- 6c. 迭代14：/rnd/programs 创建 project_id 防重
$programCountBefore = (int) $pdo->query('SELECT COUNT(*) FROM sc_rnd_program')->fetchColumn();
Auth::logout();
Auth::attempt('admin@demo', 'demo123');
exi_render('/rnd/programs', 'POST', [
    '_csrf' => Cui::csrf(), 'return' => '/rnd/programs',
    'name' => '重复 project_id 程序', 'industry' => 'laptop', 'product_type' => 'notebook',
    'customer' => 'E2E', 'pm_owner' => '陈工', 'project_id' => '1',
]);
$dupProjectFlash = (string) Cui::flash('rnd_error');
$programCountAfterOccupied = (int) $pdo->query('SELECT COUNT(*) FROM sc_rnd_program')->fetchColumn();
exi_check('POST /rnd/programs 已占用 project_id 被拒（禁止重复创建）且行数不变',
    $dupProjectFlash !== '' && str_contains($dupProjectFlash, '禁止重复创建')
    && str_contains($dupProjectFlash, 'project_id')
    && $programCountAfterOccupied === $programCountBefore);
Auth::logout();
Auth::attempt('rd@demo', 'demo123');
exi_render('/rnd/programs', 'POST', [
    '_csrf' => Cui::csrf(), 'return' => '/rnd/programs',
    'name' => '新 project 程序', 'industry' => 'laptop', 'product_type' => 'notebook',
    'customer' => 'E2E', 'pm_owner' => '陈工', 'project_id' => '99',
]);
$newProjectNotice = (string) Cui::flash('rnd_notice');
$programCountAfterNew = (int) $pdo->query('SELECT COUNT(*) FROM sc_rnd_program')->fetchColumn();
$newProjectStmt = $pdo->prepare('SELECT project_id FROM sc_rnd_program WHERE name=?');
$newProjectStmt->execute(['新 project 程序']);
$newProjectStored = $newProjectStmt->fetchColumn();
exi_check('新 project_id 创建成功（行数+1、project_id=99 落库、rd 角色可创建）',
    $newProjectNotice !== '' && $programCountAfterNew === $programCountBefore + 1
    && (string) ($newProjectStored === false ? '' : $newProjectStored) === '99');
Auth::logout();
Auth::attempt('admin@demo', 'demo123');
exi_render('/rnd/programs', 'POST', [
    '_csrf' => Cui::csrf(), 'return' => '/rnd/programs',
    'name' => '无关联项目程序', 'industry' => 'laptop', 'product_type' => 'notebook',
    'customer' => 'E2E', 'pm_owner' => '陈工', 'project_id' => '',
]);
$emptyProjectNotice = (string) Cui::flash('rnd_notice');
$programCountAfterEmpty = (int) $pdo->query('SELECT COUNT(*) FROM sc_rnd_program')->fetchColumn();
$emptyProjectStmt = $pdo->prepare('SELECT project_id FROM sc_rnd_program WHERE name=?');
$emptyProjectStmt->execute(['无关联项目程序']);
$emptyProjectStored = $emptyProjectStmt->fetchColumn();
exi_check('project_id=0/空 不触发重复校验并创建成功（project_id NULL）',
    $emptyProjectNotice !== '' && $programCountAfterEmpty === $programCountBefore + 2
    && $emptyProjectStored === null);
$programCreateSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
exi_check('Router 创建防重静态：COUNT(project_id)>0 抛「禁止重复创建」且位于 createProgram 之前',
    (static function (string $src): bool {
        $guardPos = strpos($src, 'if ($linkedProjectId > 0)');
        $dupPos = strpos($src, "SELECT COUNT(*) FROM sc_rnd_program WHERE project_id=?");
        $throwPos = strpos($src, '禁止重复创建');
        $createPos = $throwPos === false ? false : strpos($src, '$programRepo->createProgram(', $throwPos);
        return $guardPos !== false && $dupPos !== false && $throwPos !== false && $createPos !== false
            && $guardPos < $dupPos && $dupPos < $throwPos && $throwPos < $createPos;
    })($programCreateSrc));

// ---------------------------------------------------------------- 7. 迭代7：审计事件（PageData events / SQLite 真实写入 / 缺表降级）
exi_check('demo 模式 PageData 含 events 键且为空（审计表未接入时降级）',
    array_key_exists('events', $loaded) && $loaded['events'] === []);
$focusReview = $exRepoDb->addFocusItem([
    'program_id' => $programId, 'action' => 'defer',
    'title' => str_repeat('长标题', 40), 'reason' => 'E2E 审计', 'revisit_condition' => '条件确认后重提',
], 'QA-E2E');
$exRepoDb->archiveFocusItem($focusReview, 'QA-E2E');
$allEvents = $exRepoDb->events($programId, 100);
$globalEvents = $exRepoDb->events(null, 200);
$eventActions = array_values(array_unique(array_map(static fn (array $e): string => (string) $e['action'], $globalEvents)));
$eventKeyBad = [];
foreach ($allEvents as $event) {
    if (array_keys($event) !== ['id', 'program_id', 'entity_type', 'entity_id', 'action', 'actor', 'payload', 'payload_json', 'prev_hash', 'row_hash', 'created_at']) {
        $eventKeyBad[] = (string) $event['id'];
    }
}
exi_check('SQLite 写入评估/专注/评审后 events() 含五类动作且契约键/ payload 解码齐全',
    array_values(array_diff(['assessment_saved', 'focus_added', 'focus_archived', 'review_created', 'review_status_updated'], $eventActions)) === []
    && $eventKeyBad === [] && is_array($allEvents[0]['payload'] ?? null),
    implode(',', $eventActions));
$limited = $exRepoDb->events($programId, 1);
$otherProgramEvents = $exRepoDb->events($noAssessProgramId, 100);
exi_check('events() 按 program 过滤、limit 生效、id 倒序',
    count($limited) === 1 && (int) $limited[0]['id'] === (int) $allEvents[0]['id']
    && $allEvents[0]['id'] > $allEvents[count($allEvents) - 1]['id']
    && (bool) array_filter($otherProgramEvents, static fn (array $e): bool => (int) $e['program_id'] === $noAssessProgramId));
$dbEvents = RndExcellencePageData::engine()['events'];
exi_check('DB 模式 PageData events 非空且含程序 1 审计动作',
    $dbEvents !== [] && (bool) array_filter($dbEvents, static fn (array $e): bool => (int) $e['program_id'] === $programId));
$auditPage = exi_render('/rnd/excellence');
$auditSection = '';
$auditPos = strpos($auditPage, '<h3>操作审计</h3>');
if ($auditPos !== false) {
    $auditEnd = strpos($auditPage, '</section>', $auditPos);
    $auditSection = $auditEnd === false ? substr($auditPage, $auditPos) : substr($auditPage, $auditPos, $auditEnd - $auditPos);
}
exi_check('页面操作审计注入渲染：五类动作中文映射 + 摘要截断（…）/只读无表单',
    $auditSection !== '' && str_contains($auditSection, '评估保存') && str_contains($auditSection, '组合专注新增')
    && str_contains($auditSection, '专注归档') && str_contains($auditSection, '评审创建')
    && str_contains($auditSection, '评审状态更新') && str_contains($auditSection, '…')
    && !str_contains($auditSection, '<form'));

// ---------------------------------------------------------------- 7b. 迭代20：审计事件哈希链独立验证
$chainRows = $pdo->query('SELECT id,prev_hash,row_hash,payload_json FROM sc_rnd_excellence_event ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
$chain = $exRepoDb->verifyEventChain();
$genesisHash = str_repeat('0', 64);
$firstPrevOk = $chainRows !== [] && (string) $chainRows[0]['prev_hash'] === $genesisHash;
$linkOk = true;
$hashFormatOk = true;
foreach ($chainRows as $index => $row) {
    $prev = (string) $row['prev_hash'];
    $hash = (string) $row['row_hash'];
    if (preg_match('/^[0-9a-f]{64}$/', $hash) !== 1) { $hashFormatOk = false; }
    if ($index > 0 && $prev !== (string) $chainRows[$index - 1]['row_hash']) { $linkOk = false; }
}
exi_check('verifyEventChain 全链 valid=true/checked≥5/legacy_skipped=0；首条 prev=64×0、链式 prev=上条 row_hash',
    $chain === ['valid' => true, 'checked' => count($chainRows), 'broken_id' => null, 'legacy_skipped' => 0]
    && count($chainRows) >= 5 && $firstPrevOk && $linkOk && $hashFormatOk,
    json_encode(['checked' => $chain['checked'], 'rows' => count($chainRows)]));
$tamperIndex = intdiv(count($chainRows), 2);
$tamperRow = $chainRows[$tamperIndex];
$tamperId = (int) $tamperRow['id'];
$tamperOriginal = (string) $tamperRow['payload_json'];
$pdo->prepare('UPDATE sc_rnd_excellence_event SET payload_json=? WHERE id=?')
    ->execute([$tamperOriginal . '{"tamper":1}', $tamperId]);
$brokenChain = $exRepoDb->verifyEventChain();
$pdo->prepare('UPDATE sc_rnd_excellence_event SET payload_json=? WHERE id=?')
    ->execute([$tamperOriginal, $tamperId]);
$restoredChain = $exRepoDb->verifyEventChain();
exi_check('篡改中间事件 payload → valid=false/broken_id=该行；恢复原 payload → valid=true',
    $brokenChain['valid'] === false && (int) $brokenChain['broken_id'] === $tamperId
    && $restoredChain['valid'] === true && $restoredChain['broken_id'] === null);

// 缺 event 表降级：主操作照常提交、events()/verifyEventChain() 降级
$dbFileNoEvent = __DIR__ . '/../storage/tmp-rnd-excellence-it-noevent-' . getmypid() . '-' . bin2hex(random_bytes(4)) . '.sqlite';
@unlink($dbFileNoEvent);
$pdoNoEvent = new PDO('sqlite:' . $dbFileNoEvent);
$pdoNoEvent->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdoNoEvent->exec('CREATE TABLE sc_rnd_excellence_assessment (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL UNIQUE, vision_json TEXT, team_json TEXT, craft_json TEXT, demo_json TEXT, ship_json TEXT, review_json TEXT, secrecy TEXT, redactions TEXT, redlines_json TEXT, claims_json TEXT, dri_json TEXT, hardware_json TEXT, updated_by TEXT, created_at TEXT, updated_at TEXT)');
$pdoNoEvent->exec('CREATE TABLE sc_rnd_excellence_focus (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER, action TEXT, title TEXT, reason TEXT, revisit_condition TEXT, status TEXT, created_by TEXT, created_at TEXT, updated_at TEXT)');
$pdoNoEvent->exec('CREATE TABLE sc_rnd_excellence_review (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER, stage_code TEXT, review_type TEXT, status TEXT, scheduled_at TEXT, attendees_json TEXT, note TEXT, created_at TEXT, updated_at TEXT)');
$dbPdoProperty->setValue(null, $pdoNoEvent);
$repoNoEvent = new PdoRndExcellenceRepository($pdoNoEvent);
$repoNoEvent->saveAssessment($programId, $cleanAssessment, 'QA-E2E');
exi_check('缺 sc_rnd_excellence_event 表：评估写入成功且 events() 降级为空（无 500）',
    $repoNoEvent->assessment($programId) !== null && $repoNoEvent->events() === []);
$noTableChain = $repoNoEvent->verifyEventChain();
exi_check('缺 event 表 verifyEventChain 不抛异常（valid=true/checked=0/legacy_skipped=0）',
    $noTableChain === ['valid' => true, 'checked' => 0, 'broken_id' => null, 'legacy_skipped' => 0]);
unset($repoNoEvent, $pdoNoEvent);
$dbPdoProperty->setValue(null, null);

// 释放共享连接与仓储/闭包引用后清理唯一临时库
unset($npiRepo, $rndRepo, $exRepoDb, $repo, $pdoMem, $makeNpi, $prepareNpi, $npiPost,
    $npiLoaded, $rndLoaded, $exLoaded, $exLoadedDb, $exLoadedDb2, $driLoaded, $npiProgram);
$dbPdoProperty->setValue(null, null);
$pdo = null;
gc_collect_cycles();
@unlink($dbFile);
@unlink($dbFileNoEvent);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
ob_end_flush();
exit($fail === 0 ? 0 : 1);

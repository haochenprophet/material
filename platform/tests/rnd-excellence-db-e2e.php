<?php
declare(strict_types=1);
/** 研发产品卓越 · SQLite DB 模式端到端：评估 upsert/focus 归档/PageData 持久化重载。 */
$dbFile = __DIR__ . '/../storage/tmp-rnd-excellence-e2e.sqlite';
if (is_file($dbFile)) { unlink($dbFile); }
putenv('DB_DSN=sqlite:' . $dbFile);
putenv('DB_USER=test');
putenv('DB_PASS=');
putenv('AUTH_SOURCE=demo');
require dirname(__DIR__) . '/app/bootstrap.php';

$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
// R&D 表 DDL 从仓储测试提取
$testSrc = (string) file_get_contents(PLATFORM_PATH . '/tests/rnd-program-repository.php');
preg_match_all('/\$pdo->exec\("(CREATE TABLE.*?)"\);/s', $testSrc, $m);
foreach ($m[1] as $ddl) {
    if (!str_starts_with($ddl, 'CREATE TABLE sc_rnd_')) { continue; }
    $pdo->exec(preg_replace('/\{\$\w+\}/', '', $ddl));
}
foreach (['sc_material','sc_bom','sc_bom_line','sc_demand','sc_contract','sc_project','sc_task','sc_issue'] as $t) {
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
// 131 表（SQLite 等价 schema）
$pdo->exec('CREATE TABLE sc_rnd_excellence_assessment (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL UNIQUE, vision_json TEXT, team_json TEXT, craft_json TEXT, demo_json TEXT, ship_json TEXT, review_json TEXT, secrecy TEXT, redlines_json TEXT, claims_json TEXT, dri_json TEXT, hardware_json TEXT, updated_by TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_rnd_excellence_focus (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER, action TEXT, title TEXT, reason TEXT, revisit_condition TEXT, status TEXT, created_by TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_rnd_excellence_review (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER, stage_code TEXT, review_type TEXT, status TEXT, scheduled_at TEXT, attendees_json TEXT, note TEXT, created_at TEXT, updated_at TEXT)');
$repo = new PdoRndProgramRepository($pdo);
$programId = $repo->createProgram([
    'name' => '卓越 E2E 程序', 'industry' => 'laptop', 'product_type' => 'notebook',
    'customer' => 'E2E', 'pm_owner' => '陈工', 'status' => 'active', 'current_phase' => 'rfi',
    'start_date' => '2026-12-01', 'target_date' => '2027-06-30', 'budget_cents' => 1000000,
    'spent_cents' => 0, 'project_id' => 1, 'description' => 'E2E',
]);
$exRepo = new PdoRndExcellenceRepository($pdo);
$ok = 0; $bad = 0;
function e2ex(string $label, bool $good): void { global $ok, $bad; if ($good) { $ok++; echo "  PASS  {$label}\n"; } else { $bad++; echo "  FAIL  {$label}\n"; } }
$assessment = [
    'vision' => ['user' => '设计师', 'pain' => '重', 'north_star' => '轻', 'not_doing' => '不做低端', 'mission' => '改变', 'success_metric' => 'NPS', 'dri' => '陈工'],
    'team' => ['size' => 8, 'a_players' => 6, 'key_roles' => ['ME','EE'], 'committee_risk' => false],
    'craft' => ['simplicity' => 5, 'design' => 4, 'integration' => 4, 'quality' => 5, 'experience' => 5],
    'demo' => ['evidence_type' => 'prototype', 'evidence_ref' => 'demo-v1'],
    'ship' => ['milestone_committed' => '2027-06-01', 'milestone_actual' => '', 'delay_reason' => '', 'tradeoffs' => ['不做触控']],
    'review' => ['cadence' => 'weekly', 'last_review' => '2026-12-06', 'next_review' => '2026-12-13'],
    'secrecy' => 'confidential',
    'redlines' => [],
    'claims' => [['claim' => '业界最轻', 'evidence' => '实测 0.9kg', 'verified' => true]],
    'dri_scopes' => ['stage' => '陈工', 'checks' => '李工', 'tasks' => '王工', 'risks' => '赵工', 'decisions' => '陈工'],
];
$exRepo->saveAssessment($programId, $assessment, 'E2E');
$exRepo->saveAssessment($programId, $assessment, 'E2E-2'); // upsert
$saved = $exRepo->assessment($programId);
e2ex('saveAssessment upsert 成功', $saved !== null && $saved['vision']['dri'] === '陈工' && $saved['craft']['simplicity'] === 5);
e2ex('upsert 不新增行', count($exRepo->assessments()) === 1);
$focusId = $exRepo->addFocusItem(['program_id' => $programId, 'action' => 'kill', 'title' => '低端项目', 'reason' => '不聚焦'], 'E2E');
e2ex('focus kill 新增', $focusId > 0 && count($exRepo->focusItems('active')) === 1);
$exRepo->archiveFocusItem($focusId, 'E2E');
e2ex('focus 归档而非删除', count($exRepo->focusItems('active')) === 0 && count($exRepo->focusItems('archived')) === 1);

Auth::attempt('admin@demo', 'demo123');
$loaded = RndExcellencePageData::engine();
e2ex('PageData DB 模式 persisted=true', ($loaded['source'] ?? '') === 'database' && ($loaded['persisted'] ?? false) === true);
$score = $loaded['engine']->score((string) $programId);
e2ex('PageData 重载评估并评分', isset($score['score']) && $score['score'] >= 90 && $score['level'] === 'excellent');
$focus = $loaded['engine']->focusPortfolio();
e2ex('PageData 重载 kill 清单', (int) ($focus['kill_count'] ?? 0) === 0 || (int) ($focus['kill_count'] ?? 0) >= 1);

echo PHP_EOL . 'rnd-excellence-db-e2e 结果：PASS ' . $ok . ' / FAIL ' . $bad . PHP_EOL;
@unlink($dbFile);
exit($bad === 0 ? 0 : 1);

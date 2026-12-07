<?php
declare(strict_types=1);
/** 研发管理 v2.1 · ODM Final Item SQLite DB 模式端到端（种入/页面/POST/状态机/证据/深链/回填）。 */
$dbFile = __DIR__ . '/../storage/tmp-rnd-v21-e2e.sqlite';
if (is_file($dbFile)) { unlink($dbFile); }
putenv('DB_DSN=sqlite:' . $dbFile);
putenv('DB_USER=test');
putenv('DB_PASS=');
putenv('AUTH_SOURCE=demo');
require dirname(__DIR__) . '/app/bootstrap.php';

$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$testSrc = (string) file_get_contents(PLATFORM_PATH . '/tests/rnd-program-repository.php');
preg_match_all('/\$pdo->exec\("(CREATE TABLE.*?)"\);/s', $testSrc, $m);
foreach ($m[1] as $ddl) {
    if (!str_starts_with($ddl, 'CREATE TABLE sc_rnd_')) { continue; }
    $pdo->exec(preg_replace('/\{\$\w+\}/', '', $ddl));
}
foreach ([
    'sc_material', 'sc_bom', 'sc_bom_line', 'sc_demand', 'sc_contract', 'sc_project', 'sc_task', 'sc_issue',
] as $t) { $pdo->exec("CREATE TABLE {$t} (id INTEGER PRIMARY KEY AUTOINCREMENT)"); }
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
$pdo->exec("INSERT INTO sc_project (name) VALUES ('ODM E2E 项目')");
$pdo->exec("INSERT INTO sc_issue (state,source_ref_type,source_ref_id) VALUES ('open','project','1')");

$repo = new PdoRndProgramRepository($pdo);
$pid = $repo->createProgram([
    'name' => 'ODM E2E 笔记本', 'industry' => 'laptop', 'product_type' => 'notebook',
    'customer' => 'E2E 客户', 'pm_owner' => '陈工', 'status' => 'active', 'current_phase' => 'dvt',
    'start_date' => '2026-12-01', 'target_date' => '2027-06-30', 'budget_cents' => 1000000,
    'spent_cents' => 0, 'project_id' => 1, 'description' => 'E2E ODM',
]);
$ok = 0; $bad = 0;
function t21(string $label, bool $good): void { global $ok, $bad; if ($good) { $ok++; echo "  PASS  {$label}\n"; } else { $bad++; echo "  FAIL  {$label}\n"; } }
function render21(string $path, string $method = 'GET', array $post = []): string {
    $_SERVER['REQUEST_METHOD'] = $method; $_SERVER['REQUEST_URI'] = $path; $_GET = []; $_POST = $post;
    http_response_code(200); ob_start(); CuiRouter::dispatch(); return (string) ob_get_clean();
}
Auth::attempt('admin@demo', 'demo123');

$items = $repo->finalItems($pid);
t21('createProgram 种入 18 条 Final Item', count($items) === 18);
$byStage = ['dvt' => 0, 'pvt' => 0, 'mp' => 0];
foreach ($items as $it) { $byStage[(string) $it['stage']]++; }
t21('阶段分布 4/8/6', $byStage === ['dvt' => 4, 'pvt' => 8, 'mp' => 6]);
$summary = $repo->finalItemSummary($pid);
t21('summary total=18/open=18', $summary['total'] === 18 && $summary['open'] === 18);

$board = render21('/rnd/final-items');
t21('/rnd/final-items DB 渲染', str_contains($board, 'ODM E2E 笔记本') && str_contains($board, 'ME design'));
$detail = render21('/rnd/programs/' . $pid);
t21('程序详情 DB 渲染含清单区', str_contains($detail, 'ODM Final Design Item') && str_contains($detail, 'Layout design'));
t21('DB 模式不显示演示横幅', !str_contains($board, '演示数据 · 数据库未配置'));

// 缺证据 verified 被拒绝（先尝试非法跃迁：not_started→verified 应被状态机拒绝）
$first = $items[0];
render21('/rnd/programs/final-item', 'POST', [
    '_csrf' => Cui::csrf(), 'program_id' => (string) $pid, 'item_id' => (string) $first['id'],
    'status' => 'verified', 'owner' => 'E2E', 'evidence' => 'ME ABCD v1.0', 'note' => '',
]);
$after = $repo->findFinalItem($pid, (int) $first['id']);
t21('非法跃迁 not_started→verified 被拒绝', (string) $after['status'] === 'not_started');

// 合法链 in_progress → ready → verified（verified 缺证据被拒）
render21('/rnd/programs/final-item', 'POST', [
    '_csrf' => Cui::csrf(), 'program_id' => (string) $pid, 'item_id' => (string) $first['id'],
    'status' => 'in_progress', 'owner' => 'E2E', 'evidence' => '', 'note' => '',
]);
render21('/rnd/programs/final-item', 'POST', [
    '_csrf' => Cui::csrf(), 'program_id' => (string) $pid, 'item_id' => (string) $first['id'],
    'status' => 'ready', 'owner' => 'E2E', 'evidence' => '', 'note' => '',
]);
render21('/rnd/programs/final-item', 'POST', [
    '_csrf' => Cui::csrf(), 'program_id' => (string) $pid, 'item_id' => (string) $first['id'],
    'status' => 'verified', 'owner' => 'E2E', 'evidence' => '', 'note' => '',
]);
$after = $repo->findFinalItem($pid, (int) $first['id']);
t21('缺证据 verified 被拒绝', (string) $after['status'] === 'ready');

// 带证据 verified 成功
render21('/rnd/programs/final-item', 'POST', [
    '_csrf' => Cui::csrf(), 'program_id' => (string) $pid, 'item_id' => (string) $first['id'],
    'status' => 'verified', 'owner' => 'E2E', 'evidence' => 'ME ABCD v1.0 / BOM V2', 'note' => 'E2E',
]);
$after = $repo->findFinalItem($pid, (int) $first['id']);
t21('带证据 verified 成功', (string) $after['status'] === 'verified'
    && str_contains((string) $after['evidence_ref'], 'ME ABCD'));

// 终态回退被拒绝（verified→in_progress）
render21('/rnd/programs/final-item', 'POST', [
    '_csrf' => Cui::csrf(), 'program_id' => (string) $pid, 'item_id' => (string) $first['id'],
    'status' => 'in_progress', 'owner' => 'E2E', 'evidence' => 'ME ABCD v1.0', 'note' => '回退',
]);
$after = $repo->findFinalItem($pid, (int) $first['id']);
t21('终态回退 verified→in_progress 被拒绝', (string) $after['status'] === 'verified');

// 深链 program= 与 program_id= 等价筛选
$filtered = render21('/rnd/final-items?program=1');
t21('看板 program= 深链筛选生效', substr_count($filtered, 'ODM E2E 笔记本') > 0
    && str_contains($filtered, '18 / 18'));

// 回填脚本幂等：已有清单的程序应跳过
$backfill = $repo->backfillFinalItems();
t21('backfillFinalItems 幂等跳过已有程序', (int) $backfill['items'] === 0 && (int) $backfill['skipped'] >= 1);

// 侧栏/子导航
t21('侧栏含设计清单', str_contains($detail, '/rnd/final-items'));
t21('子导航含 Final Items', str_contains($detail, 'Final Items'));

echo PHP_EOL . 'rnd-final-items-db-e2e 结果：PASS ' . $ok . ' / FAIL ' . $bad . PHP_EOL;
@unlink($dbFile);
exit($bad === 0 ? 0 : 1);

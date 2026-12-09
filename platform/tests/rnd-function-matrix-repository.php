<?php
declare(strict_types=1);
/**
 * RD 职能矩阵/概念/财务仓储测试（SQLite 内联 schema，仅测试库）。
 */
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function fmr_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  PASS  {$label}\n";
    } else {
        $fail++;
        echo "  FAIL  {$label}" . ($detail !== '' ? ' — ' . $detail : '') . "\n";
    }
}
function fmr_throws(callable $fn): bool
{
    try {
        $fn();
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_rnd_function_item (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL, function_key TEXT NOT NULL, title TEXT NOT NULL, status TEXT NOT NULL DEFAULT \'planned\', critical INTEGER NOT NULL DEFAULT 0, deliverable TEXT NOT NULL DEFAULT \'\', owner TEXT NOT NULL DEFAULT \'\', evidence TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sc_rnd_concept_feature (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL, name TEXT NOT NULL, function_key TEXT NOT NULL, status TEXT NOT NULL DEFAULT \'defined\', critical INTEGER NOT NULL DEFAULT 0, evidence TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sc_rnd_finance_snapshot (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL, budget REAL NOT NULL DEFAULT 0, committed REAL NOT NULL DEFAULT 0, spent REAL NOT NULL DEFAULT 0, forecast REAL NOT NULL DEFAULT 0, unit_cost REAL NOT NULL DEFAULT 0, price REAL NOT NULL DEFAULT 0, volume INTEGER NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT \'\', captured_by TEXT NOT NULL DEFAULT \'\', created_at TEXT NOT NULL)');
$repo = new PdoRndFunctionMatrixRepository($pdo);

$migration = (string) file_get_contents(dirname(__DIR__) . '/database/134_rnd_function_matrix.sql');
fmr_check('迁移含 3 张 CREATE 表', substr_count($migration, 'CREATE TABLE IF NOT EXISTS') === 3);
fmr_check('迁移无删除类语句', preg_match('/\b(DELETE|TRUNCATE|DROP|ALTER\s+TABLE\s+.*DROP)\b/i', preg_replace('/^--.*$/m', '', $migration)) === 0);

$item = $repo->addItem(1, ['function' => 'thermal', 'title' => '热设计评审', 'status' => 'done', 'critical' => true, 'deliverable' => '热仿真', 'owner' => '张工', 'evidence' => 'RPT-1']);
fmr_check('新增事项返回 id/字段', $item['id'] > 0 && $item['function'] === 'thermal' && $item['critical'] === true);
fmr_check('事项落库可读', count($repo->items(1)) === 1 && $repo->items(1)[0]['title'] === '热设计评审');
fmr_check('非法职能抛出', fmr_throws(static fn () => $repo->addItem(1, ['function' => 'unknown', 'title' => 'x'])));
fmr_check('非法状态抛出', fmr_throws(static fn () => $repo->addItem(1, ['function' => 'thermal', 'title' => 'x', 'status' => 'bad'])));
fmr_check('空标题抛出', fmr_throws(static fn () => $repo->addItem(1, ['function' => 'thermal', 'title' => ''])));
fmr_check('空 program_id 抛出', fmr_throws(static fn () => $repo->addItem(0, ['function' => 'thermal', 'title' => 'x'])));
$second = $repo->addItem(2, ['function' => 'battery', 'title' => '续航测试', 'status' => 'in_progress']);
fmr_check('program 过滤生效', count($repo->items(1)) === 1 && count($repo->items(2)) === 1);
fmr_check('列表 id 倒序', $repo->items(1, 1)[0]['id'] === $item['id']);
fmr_check('limit 生效', count($repo->items(null, 1)) === 1);
fmr_check('更新状态成功', $repo->updateItemStatus($second['id'], 'done') === true && $repo->items(2)[0]['status'] === 'done');
fmr_check('更新非法状态抛出', fmr_throws(static fn () => $repo->updateItemStatus($second['id'], 'bad')));
fmr_check('更新不存在返回 false', $repo->updateItemStatus(9999, 'done') === false);
fmr_check('findItem 可读', ($repo->findItem((int) $second['id'])['status'] ?? '') === 'done');
fmr_check('终态不可回退', fmr_throws(static fn () => $repo->updateItemStatus($second['id'], 'in_progress')));
fmr_check('同状态更新返回 false', $repo->updateItemStatus($second['id'], 'done') === false);

$feature = $repo->addFeature(1, ['name' => '18h 续航', 'function' => 'battery', 'status' => 'validated', 'critical' => true, 'evidence' => 'lab']);
fmr_check('新增概念特性', $feature['id'] > 0 && $feature['name'] === '18h 续航');
fmr_check('特性可读/过滤', count($repo->features(1)) === 1 && $repo->features(2) === []);
fmr_check('非法特性状态抛出', fmr_throws(static fn () => $repo->addFeature(1, ['name' => 'x', 'function' => 'battery', 'status' => 'bad'])));
fmr_check('特性空名称抛出', fmr_throws(static fn () => $repo->addFeature(1, ['name' => '', 'function' => 'battery'])));
$featureFlow = $repo->addFeature(1, ['name' => '状态流转特性', 'function' => 'battery']);
fmr_check('特性 findFeature 可读', ($repo->findFeature((int) $featureFlow['id'])['status'] ?? '') === 'defined');
fmr_check('特性 defined→validated', $repo->updateFeatureStatus((int) $featureFlow['id'], 'validated') === true && ($repo->findFeature((int) $featureFlow['id'])['status'] ?? '') === 'validated');
fmr_check('特性终态不可回退', fmr_throws(static fn () => $repo->updateFeatureStatus((int) $featureFlow['id'], 'defined')));
fmr_check('特性同状态 false', $repo->updateFeatureStatus((int) $featureFlow['id'], 'validated') === false);

$fin = $repo->addFinanceSnapshot(1, ['budget' => 1000, 'committed' => 800, 'spent' => 500, 'forecast' => 900, 'unit_cost' => 600, 'price' => 1000, 'volume' => 1000, 'note' => 'Q4']);
fmr_check('财务快照新增', $fin['id'] > 0 && $fin['budget'] === 1000.0);
fmr_check('latestFinance 读取', $repo->latestFinance(1)['forecast'] === 900.0 && $repo->latestFinance(1)['unit_cost'] === 600.0);
fmr_check('无快照返回 null', $repo->latestFinance(9) === null);
fmr_check('负数财务抛出', fmr_throws(static fn () => $repo->addFinanceSnapshot(1, ['budget' => -1])));
$repo->addFinanceSnapshot(1, ['budget' => 1200, 'forecast' => 1100]);
$repo->addFinanceSnapshot(2, ['budget' => 300, 'spent' => 100]);
fmr_check('财务快照 append-only 取最新', $repo->latestFinance(1)['budget'] === 1200.0 && count($repo->latestFinance(1)) > 0);
fmr_check('latestFinanceAll 每程序最新 2 条', count($repo->latestFinanceAll()) === 2 && $repo->latestFinanceAll()[0]['budget'] === 1200.0 && $repo->latestFinanceAll()[1]['budget'] === 300.0);
$finHistory = $repo->financeHistory(1, 12);
fmr_check('financeHistory 最新在前', count($finHistory) === 2 && $finHistory[0]['budget'] === 1200.0 && $finHistory[1]['budget'] === 1000.0);
fmr_check('financeHistory 限制生效', count($repo->financeHistory(1, 1)) === 1);

$input = $repo->engineInput(1);
fmr_check('engineInput 三键', isset($input['items'], $input['features'], $input['finance']));
fmr_check('engineInput 事项/特性非空', $input['items'] !== [] && $input['features'] !== []);
$dash = (new RndFunctionMatrixEngine($input))->dashboard();
fmr_check('引擎可消费仓储输出', $dash['finance']['budget'] === 1200.0 && $dash['concept']['feature_summary']['validated'] === 1);
fmr_check('引擎不 ready（缺职能）', $dash['concept']['ready'] === false);
$repo->addItem(1, ['function' => 'thermal', 'title' => '热设计评审']);
$repo->addFeature(1, ['name' => '18h 续航', 'function' => 'battery']);
fmr_check('重复事项分组提示', count($repo->duplicateItemGroups()) === 1 && $repo->duplicateItemGroups()[0]['duplicate_count'] === 2);
fmr_check('重复特性分组提示', count($repo->duplicateFeatureGroups()) === 1 && $repo->duplicateFeatureGroups()[0]['duplicate_count'] === 2);
fmr_check('重复提示不改历史行数', count($repo->items(1)) === 2 && count($repo->features(1)) === 3);

echo PHP_EOL . 'rnd-function-matrix-repository 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

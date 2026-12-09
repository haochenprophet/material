<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
/**
 * 哈希链链头行锁：head 推进、strict 缺链头失败、文件 SQLite 双连接串行。
 */
$pass = 0;
$fail = 0;
function rch_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
function rch_schema(PDO $pdo, bool $withHead = true): void
{
    $pdo->exec('CREATE TABLE sc_rnd_excellence_event (
        id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL DEFAULT 0,
        entity_type TEXT NOT NULL DEFAULT "", entity_id INTEGER NOT NULL DEFAULT 0,
        action TEXT NOT NULL DEFAULT "", actor TEXT NOT NULL DEFAULT "",
        payload_json TEXT NOT NULL DEFAULT "{}", prev_hash TEXT NOT NULL DEFAULT "",
        row_hash TEXT NOT NULL DEFAULT "", created_at TEXT NOT NULL
    )');
    if ($withHead) {
        $pdo->exec('CREATE TABLE sc_rnd_excellence_event_head (
            chain_name TEXT PRIMARY KEY, last_hash TEXT NOT NULL DEFAULT "", updated_at TEXT NOT NULL
        )');
    }
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
rch_schema($pdo);
$repo = new PdoRndExcellenceRepository($pdo);
$repo->appendEvent(0, 'program', 1, 'rnd_gate_decision', 'QA', ['n' => 1], true);
$repo->appendEvent(0, 'program', 2, 'rnd_gate_decision', 'QA', ['n' => 2], true);
$rows = $pdo->query('SELECT prev_hash,row_hash FROM sc_rnd_excellence_event ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$head = (string) $pdo->query("SELECT last_hash FROM sc_rnd_excellence_event_head WHERE chain_name='rnd_excellence'")->fetchColumn();
rch_check('链头推进到最新 row_hash', count($rows) === 2 && $head === (string) $rows[1]['row_hash']);
rch_check('第二条 prev 等于第一条 row_hash', (string) $rows[1]['prev_hash'] === (string) $rows[0]['row_hash']);
$chain = $repo->verifyEventChain();
rch_check('链验证通过', $chain['valid'] === true && $chain['checked'] === 2);
$headCheck = $repo->verifyChainHead();
rch_check('链头行与末条 row_hash 一致', $headCheck['available'] === true && $headCheck['valid'] === true);
$pdo->exec("UPDATE sc_rnd_excellence_event_head SET last_hash='" . str_repeat('f', 64) . "' WHERE chain_name='rnd_excellence'");
rch_check('链头被篡改可检出', $repo->verifyChainHead()['valid'] === false);
$legacyPdo = new PDO('sqlite::memory:');
$legacyPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$legacyPdo->exec('CREATE TABLE sc_rnd_excellence_event (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER, entity_type TEXT, entity_id INTEGER, action TEXT, actor TEXT, payload_json TEXT, created_at TEXT)');
$legacyPdo->exec('CREATE TABLE sc_rnd_excellence_event_head (chain_name TEXT PRIMARY KEY, last_hash TEXT, updated_at TEXT)');
$legacyPdo->prepare("INSERT INTO sc_rnd_excellence_event_head(chain_name,last_hash,updated_at) VALUES('rnd_excellence',?,?)")->execute([str_repeat('0', 64), date('Y-m-d H:i:s')]);
$legacyHead = (new PdoRndExcellenceRepository($legacyPdo))->verifyChainHead();
rch_check('旧库缺 row_hash 列不得假通过', ($legacyHead['available'] ?? false) === true && ($legacyHead['valid'] ?? true) === false);

$noHeadPdo = new PDO('sqlite::memory:');
$noHeadPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
rch_schema($noHeadPdo, false);
$noHeadRepo = new PdoRndExcellenceRepository($noHeadPdo);
$noHeadThrew = false;
try {
    $noHeadRepo->appendEvent(0, 'program', 1, 'rnd_gate_decision', 'QA', ['n' => 1], true);
} catch (RuntimeException) {
    $noHeadThrew = true;
}
$noHeadCount = (int) $noHeadPdo->query('SELECT COUNT(*) FROM sc_rnd_excellence_event')->fetchColumn();
rch_check('strict 缺链头表必须失败且不写事件', $noHeadThrew && $noHeadCount === 0);

$file = sys_get_temp_dir() . '/rnd-chain-head-' . getmypid() . '-' . bin2hex(random_bytes(4)) . '.sqlite';
try {
    $setup = new PDO('sqlite:' . $file);
    $setup->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    rch_schema($setup);
    $connA = new PDO('sqlite:' . $file);
    $connB = new PDO('sqlite:' . $file);
    $connA->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $connB->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $connB->exec('PRAGMA busy_timeout=150');
    $repoA = new PdoRndExcellenceRepository($connA);
    $repoB = new PdoRndExcellenceRepository($connB);
    $connA->beginTransaction();
    $repoA->appendEvent(0, 'program', 10, 'rnd_gate_decision', 'QA', ['n' => 1], true);
    $bFailed = false;
    try {
        $repoB->appendEvent(0, 'program', 11, 'rnd_gate_decision', 'QA', ['n' => 2], true);
    } catch (RuntimeException) {
        $bFailed = true;
    }
    $connA->commit();
    $repoB->appendEvent(0, 'program', 11, 'rnd_gate_decision', 'QA', ['n' => 2], true);
    $chain2 = $repoB->verifyEventChain();
    $head2 = (string) $connB->query("SELECT last_hash FROM sc_rnd_excellence_event_head WHERE chain_name='rnd_excellence'")->fetchColumn();
    $last2 = (string) $connB->query('SELECT row_hash FROM sc_rnd_excellence_event ORDER BY id DESC LIMIT 1')->fetchColumn();
    rch_check('双连接竞争：后写者等待/失败，链不分叉', $bFailed && $chain2['valid'] === true && $chain2['checked'] === 2 && $head2 === $last2);
} finally {
    @unlink($file);
}

echo PHP_EOL . 'rnd-event-chain-head 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

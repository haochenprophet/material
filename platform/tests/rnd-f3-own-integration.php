<?php
declare(strict_types=1);
/** F3 own 逻辑集成（SQLite 夹具；不连 MySQL、不写业务库）。 */
$dbPath = dirname(__DIR__) . '/storage/tmp-f3-own-' . getmypid() . '.sqlite';
@unlink($dbPath);
putenv('DB_DSN=sqlite:' . $dbPath);
putenv('DB_USER=test');
putenv('DB_PASS=');
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function f3o_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$pdo = new PDO('sqlite:' . $dbPath);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_rnd_function_item (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL, function_key TEXT NOT NULL, title TEXT NOT NULL, status TEXT NOT NULL, critical INTEGER NOT NULL, deliverable TEXT NOT NULL, owner TEXT NOT NULL, evidence TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sc_rnd_concept_feature (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL, name TEXT NOT NULL, function_key TEXT NOT NULL, status TEXT NOT NULL, critical INTEGER NOT NULL, evidence TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sc_rnd_finance_snapshot (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL, budget REAL NOT NULL, committed REAL NOT NULL, spent REAL NOT NULL, forecast REAL NOT NULL, unit_cost REAL NOT NULL, price REAL NOT NULL, volume INTEGER NOT NULL, note TEXT NOT NULL, captured_by TEXT NOT NULL, created_at TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sc_rnd_program_member (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER NOT NULL, user_id INTEGER NOT NULL, member_role TEXT NOT NULL, created_at TEXT NOT NULL, UNIQUE(program_id,user_id))');
$now = '2026-12-09 12:00:00';
$pdo->exec("INSERT INTO sc_rnd_function_item (program_id,function_key,title,status,critical,deliverable,owner,evidence,created_at,updated_at) VALUES (1,'thermal','Program1 item','done',1,'d1','Owner1','RPT','$now','$now')");
$pdo->exec("INSERT INTO sc_rnd_function_item (program_id,function_key,title,status,critical,deliverable,owner,evidence,created_at,updated_at) VALUES (2,'thermal','Program2 item','done',1,'d2','Owner2','RPT','$now','$now')");
$pdo->exec("INSERT INTO sc_rnd_concept_feature (program_id,name,function_key,status,critical,evidence,created_at,updated_at) VALUES (1,'Program1 feature','battery','defined',0,'','$now','$now')");
$pdo->exec("INSERT INTO sc_rnd_concept_feature (program_id,name,function_key,status,critical,evidence,created_at,updated_at) VALUES (2,'Program2 feature','battery','defined',0,'','$now','$now')");
$pdo->exec("INSERT INTO sc_rnd_finance_snapshot (program_id,budget,committed,spent,forecast,unit_cost,price,volume,note,captured_by,created_at) VALUES (1,1000,0,10,1000,1,2,10,'p1','BP','$now')");
$pdo->exec("INSERT INTO sc_rnd_finance_snapshot (program_id,budget,committed,spent,forecast,unit_cost,price,volume,note,captured_by,created_at) VALUES (2,2000,0,20,2000,1,2,10,'p2','BP','$now')");

$repo = new PdoRndProgramRepository($pdo);
f3o_check('rd 有成员=own 策略', RndVisibilityPolicy::financeScope('rd', true) === RndVisibilityPolicy::SCOPE_OWN
    && RndVisibilityPolicy::canViewFinance('rd', true) === true);
f3o_check('rd 无成员=none', RndVisibilityPolicy::financeScope('rd', false) === RndVisibilityPolicy::SCOPE_NONE);
f3o_check('addMember 成功且幂等拒绝', $repo->addMember(2, 7, 'member') === true && $repo->addMember(2, 7, 'member') === false);
f3o_check('memberProgramIdsForUser 仅 program 2', $repo->memberProgramIdsForUser(7) === [2]);
$visible = $repo->memberProgramIdsForUser(7);
$data = RndFunctionMatrixPageData::data(null, ['finance' => true, 'enforce_secrecy' => true, 'audit' => false, 'program_ids' => $visible]);
f3o_check('own 数据仅 program 2', count($data['items']) === 1 && (int) $data['items'][0]['program_id'] === 2
    && count($data['features']) === 1 && (int) $data['features'][0]['program_id'] === 2);
f3o_check('own 财务仅 program 2', count($data['finance_rows']) === 1 && (int) $data['finance_rows'][0]['program_id'] === 2);
f3o_check('无成员 fail-closed 空', RndFunctionMatrixPageData::data(null, ['finance' => false, 'enforce_secrecy' => true, 'audit' => false, 'program_ids' => []])['items'] === []);

@unlink($dbPath);
echo PHP_EOL . 'rnd-f3-own-integration 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

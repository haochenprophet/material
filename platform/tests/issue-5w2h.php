<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0;
$fail = 0;
function w5_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
echo 'Issue 5W2H tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_issue (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_no TEXT UNIQUE,issue_type TEXT,scope_type TEXT,owner_party_id INT,title TEXT,description TEXT,source_channel TEXT,source_ref_type TEXT,source_ref_id TEXT,reporter_user_id INT,reporter_role TEXT,reporter_contact TEXT,assignee_user_id INT,queue_code TEXT,priority TEXT,severity TEXT,status_code TEXT,state TEXT,labels_json TEXT,sla_due_at TEXT,first_response_at TEXT,resolved_at TEXT,closed_at TEXT,reopen_count INT DEFAULT 0,duplicate_of_id INT,idempotency_key TEXT UNIQUE,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_note (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,user_id INT,note_type TEXT,body TEXT,meta_json TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_event (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,actor_user_id INT,event_type TEXT,from_json TEXT,to_json TEXT,note TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_link (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,linked_issue_id INT,relation TEXT,created_by INT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_watcher (issue_id INT,user_id INT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(issue_id,user_id))");
$pdo->exec("CREATE TABLE sc_todo (id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INT,issue_id INT,action TEXT,state TEXT,dedupe_key TEXT UNIQUE,created_at TEXT DEFAULT CURRENT_TIMESTAMP,done_at TEXT)");
$pdo->exec("CREATE TABLE sc_issue_5w2h (issue_id INTEGER PRIMARY KEY,what_issue TEXT,why_reason TEXT,who_reporter TEXT,who_impact TEXT,who_owner TEXT,when_occurred TEXT,when_detected TEXT,when_expect TEXT,where_scene TEXT,where_object_type TEXT,where_object_id TEXT,how_repro TEXT,how_action TEXT,how_verify TEXT,how_much_scope TEXT,how_much_qty REAL,how_much_amount REAL,how_much_hours REAL,root_cause TEXT,corrective_action TEXT,preventive_action TEXT,verify_result TEXT,verify_note TEXT,closure_note TEXT,closed_by INT,closed_at TEXT,gate_stage TEXT,completeness INT,closure_quality INT,analysis_json TEXT,created_by INT,updated_by INT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$repo = new PdoIssueRepository($pdo);
w5_check('5W2H 表识别', $repo->hasW5H2());
$id = $repo->create(['title' => '5W2H 测试问题', 'description' => '交付异常', 'issue_type' => 'order', 'reporter_user_id' => 7, 'priority' => 'high', 'severity' => 'S2'], 7);
$repo->assign($id, 2, 1);
$repo->transition($id, 'in_progress', 2);
$w = [
    'what_issue' => '订单交付延迟 3 天', 'why_reason' => '物流商爆仓',
    'who_reporter' => '买家 #7', 'who_impact' => '2 个客户', 'who_owner' => '运营 #1',
    'when_occurred' => '2026-11-27 09:00', 'when_detected' => '2026-11-27 10:00', 'when_expect' => '2026-11-28 18:00',
    'where_scene' => '发货环节', 'where_object_type' => 'order', 'where_object_id' => 'SO-1',
    'how_repro' => '查询物流轨迹', 'how_action' => '改走空运', 'how_verify' => '客户签收',
    'how_much_scope' => '2 个客户', 'how_much_qty' => 2, 'how_much_amount' => 1200, 'how_much_hours' => 4,
    'root_cause' => '物流商爆仓', 'corrective_action' => '改走空运', 'preventive_action' => '增加备选物流商', 'verify_result' => 'passed',
];
$saved = $repo->save5W2H($id, $w, 1);
w5_check('5W2H 保存完整', (int) $saved['completeness'] === 100 && (int) $saved['closure_quality'] === 100);
$issue = $repo->find($id);
$stage = Issue5W2H::stage($issue, $saved);
w5_check('闭环门禁通过', $stage['gate_ok'] === true);
$track = Issue5W2H::tracking($issue, $saved);
w5_check('追踪风险投影', isset($track['risk']) && isset($track['next_action']) && (int) $track['completeness'] === 100);
$repo->close5W2H($id, ['closure_note' => '已验证签收'], 1);
$closed = $repo->find($id);
w5_check('闭环关闭', $closed['state'] === 'closed' && !empty($closed['closed_at']));
$id2 = $repo->create(['title' => '未完整问题', 'description' => '待补资料', 'reporter_user_id' => 7], 7);
$repo->assign($id2, 2, 1);
$repo->transition($id2, 'in_progress', 2);
$bad = false;
try { $repo->close5W2H($id2, [], 1); } catch (Throwable) { $bad = true; }
w5_check('闭环门禁拒绝不完整', $bad);
$repo->close5W2H($id2, ['closure_note' => '管理员强制关闭'], 1, true);
w5_check('管理员强制关闭留痕', $repo->find($id2)['state'] === 'closed');
$incomplete = Issue5W2H::empty();
w5_check('空画像完整度 0', Issue5W2H::completeness($incomplete)['score'] === 0);
$emptyGate = Issue5W2H::closureGate($incomplete);
w5_check('空画像门禁拒绝', $emptyGate['ok'] === false && $emptyGate['missing'] !== []);
$badResult = false;
try { $repo->setVerify($id2, 'pending'); } catch (Throwable) { $badResult = true; }
w5_check('非法验证结果拒绝', $badResult);
$withImage = $repo->create(['title' => 'COMPLETENESS 已有画像', 'description' => '有 5W2H', 'issue_type' => 'order', 'reporter_user_id' => 7, 'priority' => 'high', 'severity' => 'S2'], 7);
$withoutImage = $repo->create(['title' => 'COMPLETENESS 缺失画像', 'description' => '无 5W2H', 'issue_type' => 'order', 'reporter_user_id' => 7, 'priority' => 'normal', 'severity' => 'S3'], 7);
$repo->save5W2H($withImage, $w, 1);
$pdo->exec("UPDATE sc_issue SET sla_due_at=" . $pdo->quote(date('Y-m-d H:i:s', time() + 86400)) . " WHERE id=" . (int) $withoutImage);
$missing = $repo->listForUser(7, 'admin', ['q' => 'COMPLETENESS', 'completeness' => 'missing'], 1);
w5_check('完整性过滤在 LIMIT 前生效', count($missing) === 1 && (int) $missing[0]['id'] === (int) $withoutImage);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

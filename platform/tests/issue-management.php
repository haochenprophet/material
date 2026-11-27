<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0;
$fail = 0;
function iss_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
echo 'Issue management tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_issue (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_no TEXT UNIQUE,issue_type TEXT,scope_type TEXT,owner_party_id INT,title TEXT,description TEXT,source_channel TEXT,source_ref_type TEXT,source_ref_id TEXT,reporter_user_id INT,reporter_role TEXT,reporter_contact TEXT,assignee_user_id INT,queue_code TEXT,priority TEXT,severity TEXT,status_code TEXT,state TEXT,labels_json TEXT,sla_due_at TEXT,first_response_at TEXT,resolved_at TEXT,closed_at TEXT,reopen_count INT DEFAULT 0,duplicate_of_id INT,idempotency_key TEXT UNIQUE,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_note (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,user_id INT,note_type TEXT,body TEXT,meta_json TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_event (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,actor_user_id INT,event_type TEXT,from_json TEXT,to_json TEXT,note TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_link (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,linked_issue_id INT,relation TEXT,created_by INT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,UNIQUE(issue_id,linked_issue_id,relation))");
$pdo->exec("CREATE TABLE sc_issue_watcher (issue_id INT,user_id INT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(issue_id,user_id))");
$pdo->exec("CREATE TABLE sc_todo (id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INT,issue_id INT,action TEXT,state TEXT,dedupe_key TEXT UNIQUE,created_at TEXT DEFAULT CURRENT_TIMESTAMP,done_at TEXT)");
$repo = new PdoIssueRepository($pdo);
$id = $repo->create(['issue_type' => 'order', 'scope_type' => 'buyer', 'title' => '订单交付延迟', 'description' => '订单 SO-1 延迟 3 天', 'source_channel' => 'support', 'reporter_user_id' => 7, 'priority' => 'high', 'severity' => 'S2', 'labels' => '交付,物流', 'idempotency_key' => 'issue-test-001'], 7);
iss_check('创建问题', $id > 0);
$issue = $repo->find($id);
iss_check('问题号/SLA/状态', (string) $issue['issue_no'] !== '' && strlen((string) $issue['sla_due_at']) > 0 && $issue['status_code'] === 'triage');
iss_check('标签解析', $issue['labels'] === ['交付', '物流']);
$same = $repo->create(['title' => 'x', 'description' => 'x', 'idempotency_key' => 'issue-test-001']);
iss_check('幂等建单', $same === $id);
$repo->assign($id, 2, 1);
$issue = $repo->find($id);
iss_check('分派并进入待处理', (int) $issue['assignee_user_id'] === 2 && $issue['status_code'] === 'todo');
iss_check('分派生成待办', count($repo->todos(2)) === 1);
$repo->addNote($id, 2, '已联系物流', 'public');
iss_check('公开回复', count($repo->notes($id, false)) === 1);
$repo->addNote($id, 1, '内部跟进：供应商回复慢', 'internal');
iss_check('内部备注', count($repo->notes($id, true)) === 2 && count($repo->notes($id, false)) === 1);
iss_check('首次响应时间', !empty($repo->find($id)['first_response_at']));
$repo->transition($id, 'in_progress', 2, '开始处理');
iss_check('状态流转', $repo->find($id)['status_code'] === 'in_progress');
$repo->transition($id, 'done', 2, '已解决');
$closed = $repo->find($id);
iss_check('解决关闭', $closed['state'] === 'closed' && !empty($closed['closed_at']));
$bad = false;
try { $repo->transition($id, 'triage', 2); } catch (Throwable) { $bad = true; }
iss_check('关闭后非法流转拒绝', $bad);
$id2 = $repo->create(['title' => '重复问题', 'description' => '同一订单延迟', 'issue_type' => 'order', 'reporter_user_id' => 7], 7);
$repo->addLink($id, $id2, 'related', 2);
iss_check('关联问题', count($repo->links($id)) === 1);
$id3 = $repo->create(['title' => '重复单', 'description' => '同一订单问题', 'issue_type' => 'order', 'reporter_user_id' => 7], 7);
$repo->markDuplicate($id3, $id2, 2);
$dup = $repo->find($id3);
iss_check('关闭为重复不删除', $dup['state'] === 'closed' && (int) $dup['duplicate_of_id'] === $id2 && count($repo->links($id3)) === 1 && count($repo->links($id2)) === 1);
iss_check('管理员汇总', $repo->summary(1, 'admin')['total'] === 3);
$ticketIssue = $repo->createFromTicket(['id' => 99, 'account_type' => 'enterprise', 'category' => '交付问题', 'subject' => '企业订单异常', 'description' => '交付异常', 'user_id' => 7, 'priority' => 'urgent'], 1);
iss_check('工单自动进问题中心', $ticketIssue > 0 && $repo->find($ticketIssue)['source_ref_type'] === 'ticket');
iss_check('按来源反查', (int) $repo->findBySource('ticket', '99')['id'] === $ticketIssue);
$migration = (string) file_get_contents(PLATFORM_PATH . '/database/086_issue_management.sql');
iss_check('086 additive DDL', str_contains($migration, 'CREATE TABLE IF NOT EXISTS sc_issue') && preg_match('/\b(DROP|DELETE|TRUNCATE)\b/i', (string) preg_replace('/^\s*--.*$/m', '', $migration)) !== 1);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

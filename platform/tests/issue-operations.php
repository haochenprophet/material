<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0;
$fail = 0;
function io_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
echo 'Issue operations tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_issue (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_no TEXT UNIQUE,issue_type TEXT,scope_type TEXT,owner_party_id INT,title TEXT,description TEXT,source_channel TEXT,source_ref_type TEXT,source_ref_id TEXT,reporter_user_id INT,reporter_role TEXT,reporter_contact TEXT,assignee_user_id INT,queue_code TEXT,priority TEXT,severity TEXT,status_code TEXT,state TEXT,labels_json TEXT,sla_due_at TEXT,first_response_at TEXT,resolved_at TEXT,closed_at TEXT,reopen_count INT DEFAULT 0,duplicate_of_id INT,idempotency_key TEXT UNIQUE,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_note (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,user_id INT,note_type TEXT,body TEXT,meta_json TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_event (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,actor_user_id INT,event_type TEXT,from_json TEXT,to_json TEXT,note TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_link (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,linked_issue_id INT,relation TEXT,created_by INT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_watcher (issue_id INT,user_id INT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(issue_id,user_id))");
$pdo->exec("CREATE TABLE sc_todo (id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INT,issue_id INT,action TEXT,state TEXT,dedupe_key TEXT UNIQUE,created_at TEXT DEFAULT CURRENT_TIMESTAMP,done_at TEXT)");
$pdo->exec("CREATE TABLE sc_issue_sla (issue_id INTEGER PRIMARY KEY,policy_code TEXT,first_response_due_at TEXT,resolution_due_at TEXT,first_response_at TEXT,resolved_at TEXT,paused_at TEXT,paused_seconds INT DEFAULT 0,pause_reason TEXT,escalation_level INT DEFAULT 0,last_escalated_at TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_csat (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,token TEXT UNIQUE,score INT,comment TEXT,invited_at TEXT,submitted_at TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_saved_view (id INTEGER PRIMARY KEY AUTOINCREMENT,owner_user_id INT,name TEXT,scope_type TEXT,filters_json TEXT,columns_json TEXT,sort_code TEXT,view_mode TEXT,visibility TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_participant (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,user_id INT,participant_role TEXT,active INT DEFAULT 1,added_by INT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP,UNIQUE(issue_id,user_id))");
$pdo->exec("CREATE TABLE sc_issue_attachment (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,note_id INT,uploader_user_id INT,kind TEXT,url TEXT,original_name TEXT,mime TEXT,size_bytes INT,sha256 TEXT,visibility TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_metric_daily (metric_day TEXT,scope_key TEXT,issue_type TEXT,queue_code TEXT,opened_count INT DEFAULT 0,closed_count INT DEFAULT 0,total_count INT DEFAULT 0,overdue_count INT DEFAULT 0,avg_first_response_hours REAL,avg_resolution_hours REAL,csat_avg REAL,trace_total INT DEFAULT 0,trace_done INT DEFAULT 0,updated_at TEXT DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(metric_day,scope_key,issue_type,queue_code))");
$pdo->exec("CREATE TABLE sc_notification_outbox (id INTEGER PRIMARY KEY AUTOINCREMENT,channel TEXT,template TEXT,recipient TEXT,subject TEXT,body TEXT,payload_json TEXT,dedupe_key TEXT UNIQUE,status TEXT DEFAULT 'pending',attempts INT DEFAULT 0,last_error TEXT,next_attempt_at TEXT,sent_at TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$repo = new PdoIssueRepository($pdo);
$id = $repo->create(['title' => '订单异常', 'description' => '交付延迟', 'issue_type' => 'order', 'priority' => 'normal', 'severity' => 'S3', 'reporter_user_id' => 7], 7);
$issue = $repo->find($id);
io_check('默认路由 order_ops', $issue['queue_code'] === 'order_ops');
io_check('SLA 快照创建', $repo->slaInfo($id) !== null);
io_check('SLA 暂停', $repo->pauseSla($id, 1, '等物流') && $repo->slaInfo($id)['paused_at'] !== null);
$before = $repo->find($id)['sla_due_at'];
io_check('SLA 恢复', $repo->resumeSla($id, 1, '物流恢复'));
io_check('SLA 恢复延长截止', strtotime((string) $repo->find($id)['sla_due_at']) >= strtotime((string) $before));
io_check('SLA 重复恢复不重复结算', !$repo->resumeSla($id, 1, '重复恢复'));
$id2 = $repo->create(['title' => '质检异常', 'description' => '批次划伤', 'issue_type' => 'quality', 'priority' => 'urgent', 'severity' => 'S1', 'reporter_user_id' => 7], 7);
io_check('紧急问题升级队列', $repo->find($id2)['queue_code'] === 'escalation');
$token = $repo->inviteCsat($id);
io_check('CSAT 邀请', is_string($token) && strlen($token) === 48);
io_check('CSAT 提交', $repo->submitCsat((string) $token, 5, '处理及时'));
io_check('CSAT 不可重复提交', !$repo->submitCsat((string) $token, 4, 'x'));
$bad = false;
try { $repo->submitCsat('invalid-token', 9); } catch (Throwable) { $bad = true; }
io_check('CSAT 分数校验', $bad);
io_check('CSAT 关联读取', ($repo->csatByToken((string) $token)["issue_no"] ?? '') !== '' && ($repo->csatForIssue($id)["score"] ?? 0) === 5);
$pdo->exec("UPDATE sc_issue_sla SET resolution_due_at='2000-01-01 00:00:00' WHERE issue_id=" . (int) $id);
$candidates = $repo->sweepSla(false);
io_check('SLA 升级候选', $candidates !== [] && (int) $candidates[0]['level'] === 3);
$repo->sweepSla(true);
io_check('SLA 升级落库', (int) ($repo->slaInfo($id)['escalation_level'] ?? 0) === 3);
$closedId = $repo->create(['title' => '已关闭问题', 'description' => '不应再升级', 'issue_type' => 'quality', 'reporter_user_id' => 7], 7);
$pdo->exec("UPDATE sc_issue SET state='closed' WHERE id=" . (int) $closedId);
$pdo->exec("UPDATE sc_issue_sla SET resolution_due_at='2000-01-01 00:00:00' WHERE issue_id=" . (int) $closedId);
$overdueId = $repo->create(['title' => '已逾期问题', 'description' => '排在前面', 'issue_type' => 'order', 'reporter_user_id' => 7], 7);
$riskId = $repo->create(['title' => '临期问题', 'description' => '应被 at_risk 命中', 'issue_type' => 'order', 'reporter_user_id' => 7], 7);
$pdo->exec("UPDATE sc_issue SET sla_due_at=" . $pdo->quote(date('Y-m-d H:i:s', time() - 3600)) . " WHERE id=" . (int) $overdueId);
$pdo->exec("UPDATE sc_issue SET sla_due_at=" . $pdo->quote(date('Y-m-d H:i:s', time() + 3600)) . " WHERE id=" . (int) $riskId);
$pdo->exec("UPDATE sc_issue SET sla_due_at=" . $pdo->quote(date('Y-m-d H:i:s', time() + 259200)) . " WHERE id NOT IN (" . (int) $overdueId . "," . (int) $riskId . ")");
$atRisk = $repo->listForUser(7, 'admin', ['sla' => 'at_risk'], 1);
io_check('临期过滤在 LIMIT 前生效', count($atRisk) === 1 && (int) $atRisk[0]['id'] === (int) $riskId);
$closedCandidates = $repo->sweepSla(false);
io_check('已关闭问题不再升级', !array_filter($closedCandidates, static fn (array $r): bool => (int) $r['issue_id'] === (int) $closedId));
$repo->sweepSla(true);
io_check('已关闭问题不落升级', (int) ($repo->slaInfo($closedId)['escalation_level'] ?? 0) === 0);
io_check('路由规则稳定', PdoIssueRepository::routeQueue('dispute', 'seller', 'normal', 'S3') === 'risk_control');
$vid = $repo->saveView(7, '我的高优', ['status' => 'open', 'priority' => 'high']);
io_check('保存视图', $vid > 0 && count($repo->savedViews(7)) === 1);
$repo->saveView(7, '我的高优', ['status' => 'triage']);
io_check('同名视图幂等更新', count($repo->savedViews(7)) === 1 && ($repo->savedViews(7)[0]['filters']['status'] ?? '') === 'triage');
$repo->setParticipant($id, 3, 'approver', 1);
io_check('新增参与方', count($repo->participants($id)) === 1 && $repo->participants($id)[0]['participant_role'] === 'approver');
$repo->setParticipant($id, 3, 'approver', 1, false);
io_check('参与方软移除', $repo->participants($id) === []);
$aid = $repo->addAttachment($id, 1, ['type' => 'image', 'url' => '/uploads/issues/test.png', 'name' => 'test.png', 'mime' => 'image/png', 'size' => 10, 'sha256' => str_repeat('a', 64)]);
io_check('新增附件', $aid > 0 && count($repo->attachments($id)) === 1);
$repo->assign($id, 2, 1);
io_check('分派写入通知队列', (int) $pdo->query("SELECT COUNT(*) FROM sc_notification_outbox")->fetchColumn() > 0);
io_check('重建日指标', $repo->rebuildDailyMetrics(30) > 0);
io_check('日指标跨驱动可读', $repo->dailyMetrics(30) !== []);
try { $repo->addAttachment($id, 1, ['url' => 'javascript:alert(1)']); } catch (Throwable) { $badAttachment = true; }
io_check('附件地址校验', $badAttachment);
$idem = 'IDEM-' . bin2hex(random_bytes(4));
$idemA = $repo->create(['title' => '幂等问题', 'description' => '重复提交', 'issue_type' => 'order', 'reporter_user_id' => 7, 'idempotency_key' => $idem], 7);
$idemB = $repo->create(['title' => '幂等问题', 'description' => '重复提交', 'issue_type' => 'order', 'reporter_user_id' => 7, 'idempotency_key' => $idem], 7);
io_check('幂等键返回既有问题', $idemA === $idemB);
io_check('问题搜索通配符不放大', $repo->listForUser(7, 'admin', ['q' => '%'], 10) === []);
$migration = (string) file_get_contents(PLATFORM_PATH . '/database/091_issue_operations.sql');
io_check('091 additive DDL', str_contains($migration, 'CREATE TABLE IF NOT EXISTS sc_issue_sla') && preg_match('/\b(DROP|DELETE|TRUNCATE)\b/i', (string) preg_replace('/^\s*--.*$/m', '', $migration)) !== 1);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

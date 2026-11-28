<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0;
$fail = 0;
function tr_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
echo 'Issue trace tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_issue (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_no TEXT UNIQUE,issue_type TEXT,scope_type TEXT,owner_party_id INT,title TEXT,description TEXT,source_channel TEXT,source_ref_type TEXT,source_ref_id TEXT,reporter_user_id INT,reporter_role TEXT,reporter_contact TEXT,assignee_user_id INT,queue_code TEXT,priority TEXT,severity TEXT,status_code TEXT,state TEXT,labels_json TEXT,sla_due_at TEXT,first_response_at TEXT,resolved_at TEXT,closed_at TEXT,reopen_count INT DEFAULT 0,duplicate_of_id INT,idempotency_key TEXT UNIQUE,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_note (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,user_id INT,note_type TEXT,body TEXT,meta_json TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_event (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,actor_user_id INT,event_type TEXT,from_json TEXT,to_json TEXT,note TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_issue_link (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,linked_issue_id INT,relation TEXT,created_by INT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,UNIQUE(issue_id,linked_issue_id,relation))");
$pdo->exec("CREATE TABLE sc_issue_watcher (issue_id INT,user_id INT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(issue_id,user_id))");
$pdo->exec("CREATE TABLE sc_todo (id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INT,issue_id INT,action TEXT,state TEXT,dedupe_key TEXT UNIQUE,created_at TEXT DEFAULT CURRENT_TIMESTAMP,done_at TEXT)");
$pdo->exec("CREATE TABLE sc_issue_trace (id INTEGER PRIMARY KEY AUTOINCREMENT,issue_id INT,seq_no INT,timeline_at TEXT,what_item TEXT,item_type TEXT,trace_ref TEXT,status TEXT,who_leading TEXT,when_target TEXT,stage TEXT,trace_level TEXT,is_key INT,why_do TEXT,how_do TEXT,remark TEXT,voided_at TEXT,created_by INT,updated_by INT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$repo = new PdoIssueRepository($pdo);
tr_check('检测到 Trace 表', $repo->hasTrace());
$issueId = $repo->create(['issue_type' => 'order', 'title' => '订单交付延迟', 'description' => 'SO-1 延迟', 'reporter_user_id' => 7], 7, false);
$result = $repo->saveTraces($issueId, [
    ['what_item' => '联系仓库确认出库时间', 'item_type' => 'action', 'status' => 'doing', 'who_leading' => '张三', 'when_target' => '2026-11-28 18:00:00', 'stage' => 'handle', 'trace_level' => 'P0', 'is_key' => 1, 'why_do' => '客户催单', 'how_do' => '电话+工单', 'remark' => ''],
    ['what_item' => '给客户发送延迟说明', 'item_type' => 'task', 'status' => 'todo', 'who_leading' => '李四', 'stage' => 'handle'],
    ['what_item' => ''],
], 2);
tr_check('新增 2 行并跳过空行', $result['inserted'] === 2 && $result['total'] === 2);
$rows = $repo->traces($issueId);
tr_check('默认倒序：最新记录在上', count($rows) === 2 && (int) $rows[0]['seq_no'] === 2 && (int) $rows[1]['seq_no'] === 1 && $rows[0]['what_item'] === '给客户发送延迟说明' && (int) $rows[1]['is_key'] === 1);
$summary = $repo->traceSummary($issueId);
tr_check('汇总：未完成/关键', $summary['open'] === 2 && $summary['key'] === 1);

$firstId = (int) $rows[0]['id'];
$secondId = (int) $rows[1]['id'];
$result2 = $repo->saveTraces($issueId, [
    ['id' => $firstId, 'what_item' => '联系仓库确认出库时间', 'status' => 'done', 'trace_ref' => 'WO-1001'],
    ['id' => $secondId, 'what_item' => '给客户发送延迟说明', 'status' => 'void'],
    ['what_item' => '复盘并更新交付 SOP', 'status' => 'todo', 'stage' => 'close', 'trace_level' => 'P1'],
], 2);
tr_check('更新 2 行 + 新增 1 行', $result2['updated'] === 2 && $result2['inserted'] === 1 && $result2['voided'] === 1);
$summary2 = $repo->traceSummary($issueId);
tr_check('汇总：完成/作废', $summary2['done'] === 2 - 1 && $summary2['voided'] === 1 && $summary2['total'] === 3);
$active = $repo->traces($issueId, false);
tr_check('作废行不进入有效列表', count($active) === 2);

$voided = $repo->traces($issueId);
$voidRow = null;
foreach ($voided as $row) { if ((int) $row['id'] === $secondId) { $voidRow = $row; } }
tr_check('作废为软删除（保留行）', $voidRow !== null && !empty($voidRow['voided_at']) && $voidRow['status'] === 'void');
$restore = $repo->saveTraces($issueId, [
    ['id' => $secondId, 'what_item' => '给客户发送延迟说明', 'status' => 'todo'],
], 2);
$restored = $repo->traces($issueId);
$restoredRow = null;
foreach ($restored as $row) { if ((int) $row['id'] === $secondId) { $restoredRow = $row; } }
tr_check('可恢复作废行', $restoredRow !== null && empty($restoredRow['voided_at']) && $restoredRow['status'] === 'todo');

$doneRows = $repo->filterTraces($repo->traces($issueId), 'done');
$openRows = $repo->filterTraces($repo->traces($issueId), 'open');
tr_check('Trace 列表筛选 done/open', count($doneRows) === 1 && count($openRows) === 2 && (string) $doneRows[0]['status'] === 'done');
$ascRows = $repo->traces($issueId, true, 'asc');
tr_check('正序切换：小号在上', count($ascRows) === 3 && (int) $ascRows[0]['seq_no'] === 1 && (int) $ascRows[count($ascRows) - 1]['seq_no'] === 3);
$invalid = false;
try { $repo->saveTraces($issueId, [['id' => $firstId, 'what_item' => '']], 2); } catch (Throwable) { $invalid = true; }
tr_check('What Item 必填校验', $invalid);
$events = $repo->events($issueId);
$hasTraceEvent = false;
foreach ($events as $event) { if ((string) $event['event_type'] === 'trace_saved') { $hasTraceEvent = true; } }
tr_check('写入 trace_saved 事件', $hasTraceEvent);
$stats = $repo->traceStatsMap([$issueId]);
tr_check('Trace 统计映射（列表/报告复用）', ($stats[$issueId]['total'] ?? 0) === 3 && ($stats[$issueId]['done'] ?? 0) === 1);
$workspace = $repo->tracking($issueId);
tr_check('工作台聚合含 Trace', isset($workspace['traces'], $workspace['trace_summary']) && (int) $workspace['trace_summary']['total'] === 3);
$report = $repo->reportForUser(1, 'admin', 30);
tr_check('报告含 Trace 指标', (int) $report['trace_total'] === 3 && isset($report['trace_done_rate']));
$export = $repo->exportRows(1, 'admin');
$exportTrace = $export[0]['trace'] ?? [];
tr_check('导出含 Trace 统计列', count(Issue5W2H::exportRow($export[0]['issue'], $export[0]['w5h2'], $exportTrace)) === count(Issue5W2H::exportHeader()));

$seedIssueId = $repo->create(['issue_type' => 'order', 'title' => '提报自动追踪', 'description' => '提报即生成 Trace', 'reporter_user_id' => 7, 'priority' => 'high'], 7);
$seedIssue = $repo->find($seedIssueId);
$seedRows = $repo->traces($seedIssueId);
tr_check('提报自动生成首条 Trace', count($seedRows) === 1 && (string) $seedRows[0]['status'] === 'todo' && (int) $seedRows[0]['is_key'] === 1 && (string) $seedRows[0]['trace_ref'] === (string) $seedIssue['issue_no'] && str_contains((string) $seedRows[0]['remark'], '自动生成'));
tr_check('Trace seed 幂等', $repo->ensureTraceSeed($seedIssueId, 2) === false && count($repo->traces($seedIssueId)) === 1);
tr_check('Trace 最近更新时间', (string) $repo->traceSummary($seedIssueId)['last_updated_at'] !== '');
$migration = (string) file_get_contents(PLATFORM_PATH . '/database/090_issue_trace.sql');
tr_check('090 additive DDL', str_contains($migration, 'CREATE TABLE IF NOT EXISTS sc_issue_trace') && preg_match('/\b(DROP|DELETE|TRUNCATE)\b/i', (string) preg_replace('/^\s*--.*$/m', '', $migration)) !== 1);
$pdo->exec("INSERT INTO sc_issue (issue_no,title,description,state,priority,created_at) VALUES ('ISS-BULK','bulk seed','desc','open','normal','2026-11-01 00:00:00')");
$bulkId = (int) $pdo->lastInsertId();
$bulkCreated = $repo->ensureTraceSeeds([$bulkId, 99999], 2);
tr_check('批量补建 Trace', $bulkCreated === 1 && count($repo->traces($bulkId)) === 1);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

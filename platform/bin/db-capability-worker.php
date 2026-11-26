<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$limit = (int) (getopt('', ['limit::','reset'])['limit'] ?? 1000);
$limit = max(1, min(50000, $limit));
$pdo = Database::pdo();
if (isset(getopt('', ['reset'])['reset'])) { $pdo->exec("UPDATE sc_db_optimization_task SET status='pending',finding_json=NULL"); }
$engine = new DatabaseCapabilityEngine();
$runNo = 'DBR-' . date('Ymd-His') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
$pdo->prepare('INSERT INTO sc_db_optimization_run (run_no,total) VALUES (?,?)')->execute([$runNo, $limit]);
$runId = (int) $pdo->lastInsertId();
$meta = [];
$tableList = $pdo->query("SELECT table_name AS name,engine AS engine,table_collation AS collation,table_comment AS comment,table_rows AS table_rows FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE'")->fetchAll(PDO::FETCH_ASSOC) ?: [];
foreach ($tableList as $tRow) {
    $t = (string) $tRow['name'];
    $ti = $tRow;
    $cols = $pdo->prepare("SELECT column_name AS name,column_type AS type,is_nullable AS nullable,extra AS extra,column_default AS default_value FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? ORDER BY ordinal_position");
    $cols->execute([$t]);
    $idx = $pdo->prepare("SELECT index_name AS name,non_unique AS non_unique,seq_in_index AS seq_index,column_name AS column_name FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? ORDER BY index_name,seq_in_index");
    $idx->execute([$t]);
    $idxRows = [];
    foreach ($idx->fetchAll(PDO::FETCH_ASSOC) ?: [] as $i) {
        $name = (string) $i['name'];
        if (!isset($idxRows[$name])) { $idxRows[$name] = ['name' => $name, 'non_unique' => (int) $i['non_unique'], 'columns' => []]; }
        $idxRows[$name]['columns'][] = $i['column_name'];
    }
    $fks = $pdo->prepare(
        "SELECT rc.constraint_name AS name, rc.delete_rule AS delete_rule, kcu.column_name AS column_name, kcu.referenced_table_name AS referenced_table
         FROM information_schema.referential_constraints rc
         JOIN information_schema.key_column_usage kcu
           ON kcu.constraint_schema=rc.constraint_schema AND kcu.constraint_name=rc.constraint_name AND kcu.table_name=rc.table_name
         WHERE rc.constraint_schema=DATABASE() AND rc.table_name=?
         ORDER BY rc.constraint_name, kcu.ordinal_position"
    );
    $fks->execute([$t]);
    $fkRows = [];
    foreach ($fks->fetchAll(PDO::FETCH_ASSOC) ?: [] as $f) {
        $fn = (string) $f['name'];
        if (!isset($fkRows[$fn])) {
            $fkRows[$fn] = ['name' => $fn, 'delete_rule' => (string) $f['delete_rule'], 'columns' => [], 'referenced_table' => (string) ($f['referenced_table'] ?? '')];
        }
        $fkRows[$fn]['columns'][] = (string) $f['column_name'];
    }
    $checks = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name=" . $pdo->quote($t) . " AND constraint_type='CHECK'")->fetchColumn();
    $meta[$t] = ['name' => $t, 'engine' => (string) ($ti['engine'] ?? ''), 'collation' => (string) ($ti['collation'] ?? ''), 'rows' => (int) ($ti['table_rows'] ?? 0), 'comment' => (string) ($ti['comment'] ?? ''), 'columns' => $cols->fetchAll(PDO::FETCH_ASSOC) ?: [], 'indexes' => array_values($idxRows), 'foreign_keys' => array_values($fkRows), 'checks' => $checks, 'definer' => ''];
}
$rows = $pdo->prepare("SELECT id,task_no,database_name,table_name,capability,surface,priority FROM sc_db_optimization_task WHERE status='pending' ORDER BY id LIMIT {$limit}");
$rows->execute();
$check = 0; $issues = 0; $skipped = 0; $batch = [];
$flush = static function (array $batch) use ($pdo): void {
    if ($batch === []) { return; }
    $place = implode(',', array_fill(0, count($batch), '(?,?,?,?,?,?,?,?,?)'));
    $sql = 'INSERT INTO sc_db_optimization_task (id,task_no,database_name,table_name,capability,surface,priority,status,finding_json) VALUES ' . $place . ' ON DUPLICATE KEY UPDATE status=VALUES(status),finding_json=VALUES(finding_json)';
    $params = [];
    foreach ($batch as $r) { array_push($params, $r['id'], $r['task_no'], $r['database_name'], $r['table_name'], $r['capability'], $r['surface'], $r['priority'], $r['status'], $r['finding_json']); }
    $pdo->beginTransaction();
    try { $pdo->prepare($sql)->execute($params); $pdo->commit(); } catch (Throwable $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $e; }
};
foreach ($rows->fetchAll(PDO::FETCH_ASSOC) ?: [] as $task) {
    $m = $meta[$task['table_name']] ?? ['name' => $task['table_name']];
    $r = $engine->check((string) $task['capability'], $m);
    $finding = json_encode(['capability' => $task['capability'], 'surface' => $task['surface'], 'status' => $r['status'], 'finding' => $r['finding']], JSON_UNESCAPED_UNICODE);
    $batch[] = ['id' => (int) $task['id'], 'task_no' => $task['task_no'], 'database_name' => $task['database_name'], 'table_name' => $task['table_name'], 'capability' => $task['capability'], 'surface' => $task['surface'], 'priority' => $task['priority'], 'status' => $r['status'], 'finding_json' => $finding];
    $check++;
    if ($r['status'] === 'issue') { $issues++; }
    if ($r['status'] === 'skipped') { $skipped++; }
    if (count($batch) >= 250) { $flush($batch); $batch = []; }
}
$flush($batch);
$pdo->prepare('UPDATE sc_db_optimization_run SET checked=?,issues=?,skipped=?,finished_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$check, $issues, $skipped, $runId]);
echo json_encode(['run_no' => $runNo, 'checked' => $check, 'issues' => $issues, 'skipped' => $skipped, 'remaining' => (int) $pdo->query("SELECT COUNT(*) FROM sc_db_optimization_task WHERE status='pending'")->fetchColumn()], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;

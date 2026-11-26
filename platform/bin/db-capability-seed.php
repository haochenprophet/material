<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$count = (int) (getopt('', ['count::'])['count'] ?? 50000);
$count = max(1, min(50000, $count));
$pdo = Database::pdo();
$tables = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN) ?: [];
if ($tables === []) { fwrite(STDERR, "no tables\n"); exit(1); }
$caps = DatabaseCapabilityEngine::CAPABILITIES;
$surfaces = ['create','read','update','delete','list','search','export','import','report','async','batch','security','tenant','audit','backup','recovery','aggregate'];
$rows = []; $n = 0;
$insert = $pdo->prepare('INSERT IGNORE INTO sc_db_optimization_task (task_no,database_name,table_name,capability,surface,priority,status) VALUES (?,?,?,?,?,?,\'pending\')');
$pdo->beginTransaction();
foreach ($tables as $table) {
    foreach ($caps as $cap) {
        foreach ($surfaces as $surface) {
            $n++;
            if ($n > $count) { break 3; }
            $priority = $n <= 500 ? 'P0' : ($n <= 5000 ? 'P1' : 'P2');
            $insert->execute([sprintf('DBG-%06d', $n), (string) $pdo->query('SELECT DATABASE()')->fetchColumn(), (string) $table, $cap, $surface, $priority]);
        }
    }
}
$pdo->commit();
$total = (int) $pdo->query('SELECT COUNT(*) FROM sc_db_optimization_task')->fetchColumn();
echo json_encode(['requested' => $count, 'generated' => $n, 'total_in_table' => $total, 'tables' => count($tables), 'capabilities' => count($caps), 'surfaces' => count($surfaces)], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;

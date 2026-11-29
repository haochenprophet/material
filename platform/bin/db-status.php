<?php
declare(strict_types=1);
/**
 * 只读数据库状态：表数量、迁移账本、关键业务表行数、库大小。
 *   php platform/bin/db-status.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
if (!Database::configured()) { fwrite(STDERR, "数据库未配置\n"); exit(2); }
$pdo = Database::pdo();
$out = ['database' => '', 'tables' => 0, 'migrations' => 0, 'latest_migrations' => [], 'key_counts' => [], 'size_mb' => null, 'generated_at' => date('c')];
try { $out['database'] = (string) $pdo->query('SELECT DATABASE()')->fetchColumn(); } catch (Throwable) {}
try {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=?');
    $stmt->execute([$out['database']]);
    $out['tables'] = (int) $stmt->fetchColumn();
} catch (Throwable) {}
try {
    $out['migrations'] = (int) $pdo->query('SELECT COUNT(*) FROM sc_migration_ledger')->fetchColumn();
    $out['latest_migrations'] = $pdo->query('SELECT file,applied_at FROM sc_migration_ledger ORDER BY id DESC LIMIT 8')->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable) {}
foreach (['sc_demand_profile', 'sc_demand_billing', 'sc_demand_settlement', 'sc_payment_gateway_order', 'sc_demand_automation_run', 'sc_legacy_part_lifecycle'] as $table) {
    try { $out['key_counts'][$table] = (int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn(); } catch (Throwable) { $out['key_counts'][$table] = null; }
}
try {
    $stmt = $pdo->prepare('SELECT ROUND(SUM(data_length+index_length)/1024/1024,2) FROM information_schema.TABLES WHERE TABLE_SCHEMA=?');
    $stmt->execute([$out['database']]);
    $out['size_mb'] = (float) $stmt->fetchColumn();
} catch (Throwable) {}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit(0);

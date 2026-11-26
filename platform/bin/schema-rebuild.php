<?php
declare(strict_types=1);

/**
 * 用基础 001–006 + 平台增量 007–013 重建一个全新验证库。
 * 只创建新库；不覆盖已有表；不删除任何库。
 * 用法：DB_USER=... DB_PASS=... php platform/bin/schema-rebuild.php mats_platform_rebuild_20261125 --execute
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

$target = $argv[1] ?? '';
if (!preg_match('/^mats_platform_rebuild_[a-z0-9_]{2,40}$/', $target)) {
    fwrite(STDERR, "目标必须是 mats_platform_rebuild_*，拒绝: {$target}\n");
    exit(1);
}
$execute = in_array('--execute', $argv, true);
$baseDir = PLATFORM_PATH . '/database/generated/mats_platform_next2';
$baseFiles = ['001_master.sql', '002_inventory.sql', '003_listing.sql', '004_bom_trade.sql', '005_migration_legacy.sql', '005b_migration_templates.sql', '006_seed.sql'];
$addFiles = ['007_commerce.sql', '008_reputation.sql', '009_merchant_kyc.sql', '010_material_image.sql', '011_sandbox_payment.sql', '012_commission_version.sql', '013_api_auth.sql', '014_category_catalog.sql', '015_legacy_parts.sql', '016_supply_chain_core.sql', '017_supply_quote.sql', '018_material_alternative.sql', '019_shortage.sql', '020_forecast.sql', '021_allocation.sql', '022_contract.sql', '023_bom_version.sql', '024_buyer_crm.sql', '025_supplier_master.sql', '026_material_master.sql', '027_db_optimization_indexes.sql', '028_db_summary_views.sql', '031_second_index_batch.sql', '032_commercial_enterprise.sql', '033_commercial_fallback.sql', '034_finance_scope.sql', '035_distributed_outbox.sql', '036_idempotent_inbox.sql', '037_durable_saga.sql', '038_query_indexes.sql', '039_lead_model.sql', '040_enterprise_material_flow.sql', '041_messaging.sql', '042_message_management.sql', '043_supply_followup.sql', '044_inventory_planning.sql', '045_service_tickets.sql', '046_realtime_presence.sql', '047_universal_comments.sql', '048_file_management.sql', '049_task_planning.sql', '050_audit_chain.sql', '051_search_index.sql', '052_recommendation_events.sql', '053_payment_refund_semantics.sql', '054_payment_hardening.sql', '055_db_capability.sql', '056_db_capability_indexes.sql', '057_entity_interactions.sql', '058_schema_audit_registries.sql', '059_schema_constraint_hardening.sql', '060_comment_idempotency.sql', '061_party_scale.sql', '062_material_scale.sql'];
$files = [];
foreach ($baseFiles as $f) {
    $p = $baseDir . '/' . $f;
    if (!is_file($p)) { fwrite(STDERR, "缺少基础文件: {$f}\n"); exit(1); }
    $files[] = $p;
}
foreach ($addFiles as $f) {
    $p = PLATFORM_PATH . '/database/' . $f;
    if (!is_file($p)) { fwrite(STDERR, "缺少增量文件: {$f}\n"); exit(1); }
    $files[] = $p;
}
echo 'target: ' . $target . PHP_EOL;
echo 'files:  ' . count($files) . ' (7 base + 7 additive)' . PHP_EOL;
echo 'mode:   ' . ($execute ? 'EXECUTE' : 'DRY-RUN') . PHP_EOL;
if (!$execute) {
    echo "OK: dry-run; add --execute\n";
    exit(0);
}
$user = (string) getenv('DB_USER');
$pass = (string) getenv('DB_PASS');
if ($user === '') { fwrite(STDERR, "DB_USER 未设置\n"); exit(2); }
$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = (int) (getenv('DB_PORT') ?: 3306);
try {
    $server = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
    ]);
    $exists = (int) $server->query("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name=" . $server->quote($target))->fetchColumn();
    if ($exists > 0) {
        $tables = (int) $server->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=" . $server->quote($target))->fetchColumn();
        if ($tables > 0) {
            fwrite(STDERR, "目标库已有 {$tables} 张表，拒绝覆盖；请换新名称\n");
            exit(1);
        }
    }
    $runner = new MigrationRunner();
    foreach ($files as $file) {
        $sql = (string) file_get_contents($file);
        if (str_starts_with(basename($file), '00') && str_ends_with(basename($file), '.sql')) {
            // 基础文件需要把 CREATE DATABASE/USE 重写到目标库。
            if (file_exists($baseDir . '/' . basename($file))) {
                $sql = $runner->rewrite($sql, $target);
            }
        }
        $server->exec($sql);
        echo 'applied: ' . basename($file) . PHP_EOL;
    }
    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$target};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $tables = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=" . $pdo->quote($target))->fetchColumn();
    echo 'objects: ' . $tables . ' (expected 167)' . PHP_EOL;
    $required = ['material', 'listing', 'material_provenance', 'material_comment', 'merchant_kyc', 'material_review', 'sandbox_payment', 'api_token'];
    $found = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema=" . $pdo->quote($target))->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $missing = array_values(array_diff($required, $found));
    if ($missing !== []) {
        fwrite(STDERR, '缺失关键表: ' . implode(', ', $missing) . PHP_EOL);
        exit(1);
    }
    echo 'required tables: OK' . PHP_EOL;
    exit($tables === 167 ? 0 : 1);
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

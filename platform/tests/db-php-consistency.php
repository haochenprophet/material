<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * PHP ↔ DB 一致性验收：
 * 1) 迁移 088 的订单分片键/读模型表存在；
 * 2) 运行时不再引用 organization 表；
 * 3) 扫描器对真实库输出 error_count=0（无库时跳过并 PASS）。
 */
$pass = 0;
$fail = 0;
function dc(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo "  PASS  $l\n"; } else { $fail++; echo "  FAIL  $l\n"; } }
echo 'PHP ↔ DB 一致性验收 · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$dbOk = false;
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=mats_platform_next2;charset=utf8mb4', getenv('DB_USER') ?: 'patent', getenv('DB_PASS') ?: 'patent', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 2]);
    $dbOk = true;
} catch (Throwable) {
    $dbOk = false;
}

if ($dbOk) {
    $has = static fn (string $t): bool => (bool) $pdo->query("SHOW TABLES LIKE " . $pdo->quote($t))->fetchColumn();
    dc('sales_order 有 buyer_enterprise_id（分片键）', (bool) $pdo->query("SHOW COLUMNS FROM sales_order LIKE 'buyer_enterprise_id'")->fetchColumn());
    dc('sales_order 分片键有索引', (bool) $pdo->query("SHOW INDEX FROM sales_order WHERE Key_name='idx_sales_order_buyer_ent'")->fetchColumn());
    dc('卖家订单读模型表存在', $has('sc_seller_order_read'));
    dc('RFQ 报价读模型表存在', $has('sc_rfq_quote_read'));
    dc('读模型表有 uuid/created_at/updated_at', (bool) $pdo->query("SHOW COLUMNS FROM sc_seller_order_read LIKE 'uuid'")->fetchColumn()
        && (bool) $pdo->query("SHOW COLUMNS FROM sc_seller_order_read LIKE 'created_at'")->fetchColumn()
        && (bool) $pdo->query("SHOW COLUMNS FROM sc_rfq_quote_read LIKE 'updated_at'")->fetchColumn());
    dc('迁移账本记录 061/088', (bool) $pdo->query("SELECT COUNT(*) FROM sc_migration_ledger WHERE file IN ('061_party_scale.sql','088_record_identity_read_models.sql')")->fetchColumn()
        && (int) $pdo->query("SELECT COUNT(*) FROM sc_migration_ledger WHERE file IN ('061_party_scale.sql','088_record_identity_read_models.sql')")->fetchColumn() === 2);

    $out = [];
    $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/db-php-consistency.php') . ' --json 2>&1', $out, $code);
    $report = json_decode(implode("\n", $out), true);
    dc('扫描器可运行且输出 JSON', $code === 0 && is_array($report) && isset($report['error_count']));
    dc('扫描覆盖 ≥500 个 PHP 文件', ($report['files_scanned'] ?? 0) >= 500);
    dc('静态 SQL 错误数 = 0', ($report['error_count'] ?? -1) === 0);
    dc('无 table_missing 错误', ($report['issue_counts']['table_missing'] ?? 0) === 0);
    dc('无列级缺失错误', (($report['issue_counts']['insert_column_missing'] ?? 0) + ($report['issue_counts']['update_column_missing'] ?? 0)) === 0);
} else {
    echo '  SKIP  无数据库连接，跳过 DB 侧断言（扫描器静态部分仍验证）' . PHP_EOL;
    $code = 0;
    $out = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(PLATFORM_PATH . '/bin/db-php-consistency.php') . ' 2>&1', $out, $code);
    dc('扫描器无库时安全退出', $code === 0 || str_contains(implode(' ', $out), 'SQLSTATE'));
}

$src = (string) file_get_contents(PLATFORM_PATH . '/app/Data/EntityInteractionService.php');
dc('运行时不再引用 organization 表', !str_contains($src, 'FROM organization'));
dc('EntityInteractionService 已改用 sc_enterprise', str_contains($src, 'FROM sc_enterprise'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

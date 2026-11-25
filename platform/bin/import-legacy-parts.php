<?php
declare(strict_types=1);

/**
 * 将 hardware.sql 的 25,270 条 Greatwall CIS 导入 legacy_part（幂等）。
 * 运行：DB_USER=... DB_PASS=... HARDWARE_DB=hardware_learning php platform/bin/import-legacy-parts.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$sourceDb = getenv('HARDWARE_DB') ?: 'hardware_learning';
if (!preg_match('/^hardware(_[a-z0-9_]+)?$/', $sourceDb)) { fwrite(STDERR, "HARDWARE_DB 不合法\n"); exit(1); }
$user = (string) getenv('DB_USER');
$pass = (string) getenv('DB_PASS');
if ($user === '') { fwrite(STDERR, "DB_USER 未设置\n"); exit(2); }
$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = (int) (getenv('DB_PORT') ?: 3306);
$target = Database::pdo();
$src = new PDO("mysql:host={$host};port={$port};dbname={$sourceDb};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rows = $src->query("SELECT `Part Type`,`Part Number`,`Greatwall Number`,`Component_Name`,`Description`,`Value`,`Package_Type` FROM `Greatwall CIS`")->fetchAll(PDO::FETCH_ASSOC);
$ins = $target->prepare("INSERT INTO legacy_part (source_key,source_table,part_type,category_key,subcategory_key,part_number,greatwall_number,component_name,description,value,package_type) VALUES (?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE category_key=VALUES(category_key),subcategory_key=VALUES(subcategory_key),component_name=VALUES(component_name),description=VALUES(description),value=VALUES(value),package_type=VALUES(package_type)");
$inserted = 0;
$target->beginTransaction();
try {
    foreach ($rows as $r) {
        $type = (string) $r['Part Type'];
        $pn = trim((string) $r['Part Number']);
        $cn = trim((string) $r['Component_Name']);
        if ($pn === '' || $cn === '') { continue; }
        $cat = LegacyPartClassifier::category($type);
        $sub = LegacyPartClassifier::subcategory($cat, $cn . ' ' . (string) $r['Description'] . ' ' . (string) $r['Value']);
        $key = hash('sha256', $type . '|' . $pn . '|' . $cn);
        $ins->execute([$key, 'Greatwall CIS', $type, $cat, $sub, mb_substr($pn, 0, 190), mb_substr((string) $r['Greatwall Number'], 0, 190), mb_substr($cn, 0, 255), mb_substr((string) $r['Description'], 0, 500), mb_substr((string) $r['Value'], 0, 128), mb_substr((string) $r['Package_Type'], 0, 64)]);
        $inserted++;
    }
    $target->commit();
} catch (Throwable $e) {
    if ($target->inTransaction()) { $target->rollBack(); }
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
$total = (int) $target->query('SELECT COUNT(*) FROM legacy_part')->fetchColumn();
$by = $target->query('SELECT category_key,COUNT(*) c FROM legacy_part GROUP BY category_key ORDER BY c DESC')->fetchAll(PDO::FETCH_ASSOC);
echo 'source rows: ' . count($rows) . PHP_EOL;
echo 'upserted:    ' . $inserted . PHP_EOL;
echo 'legacy_part: ' . $total . PHP_EOL;
foreach ($by as $r) { echo str_pad($r['category_key'], 14) . $r['c'] . PHP_EOL; }
exit($total >= 25260 ? 0 : 1);

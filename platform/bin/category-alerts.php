<?php
declare(strict_types=1);

/**
 * 品类库存/价格/交期告警规则（只读）。
 * 用法：DB_USER=... DB_PASS=... php platform/bin/category-alerts.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
if (!Database::configured()) { fwrite(STDERR, "DB 未配置\n"); exit(2); }
$pdo = Database::pdo();
$rows = $pdo->query("SELECT m.category_key, COUNT(*) total,
    SUM(CASE WHEN l.quantity < 50 THEN 1 ELSE 0 END) low_stock,
    SUM(CASE WHEN l.price IS NULL OR l.price <= 0 THEN 1 ELSE 0 END) bad_price,
    SUM(CASE WHEN l.lead_time_days > 21 THEN 1 ELSE 0 END) long_lead,
    SUM(CASE WHEN s.status <> 'active' THEN 1 ELSE 0 END) inactive_store
    FROM listing l JOIN material m ON m.id=l.material_id JOIN store s ON s.id=l.store_id
    WHERE m.category_key IS NOT NULL AND l.deleted_at IS NULL
    GROUP BY m.category_key ORDER BY m.category_key")->fetchAll(PDO::FETCH_ASSOC) ?: [];
$alerts = 0;
echo "category,low_stock,bad_price,long_lead,inactive_store\n";
foreach ($rows as $r) {
    $n = (int) $r['low_stock'] + (int) $r['bad_price'] + (int) $r['long_lead'] + (int) $r['inactive_store'];
    $alerts += $n;
    echo $r['category_key'] . ',' . $r['low_stock'] . ',' . $r['bad_price'] . ',' . $r['long_lead'] . ',' . $r['inactive_store'] . PHP_EOL;
}
echo 'alerts=' . $alerts . PHP_EOL;
echo 'rules: qty<50, price<=0, lead>21, store!=active' . PHP_EOL;
exit($alerts > 0 ? 1 : 0);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$engine = new DataWarehouseEtlEngine();
$orders = [];
if (Database::configured()) {
    try {
        $orders = Database::pdo()->query('SELECT id,total,paid_amount,created_at FROM sales_order ORDER BY id ASC LIMIT 50000')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        AppLog::warning(__FILE__, $e);
    }
}
$facts = $engine->transformDaily($orders);
$lastId = (int) ($orders === [] ? 0 : max(array_map(static fn(array $o): int => (int) $o['id'], $orders)));
$path = PLATFORM_PATH . '/storage/dw/daily.json';
$payload = $engine->load($path, $facts, $lastId);
file_put_contents(PLATFORM_PATH . '/storage/dw/checkpoint.json', json_encode(['last_id' => $lastId, 'at' => date('c')], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
echo json_encode(['ok' => true, 'orders' => count($orders), 'days' => count($facts), 'last_id' => $lastId, 'snapshot' => $path], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;

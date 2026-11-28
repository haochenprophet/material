<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function of_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Order fulfillment tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY, order_no TEXT, status TEXT)');
$pdo->exec('CREATE TABLE shipment (id INTEGER PRIMARY KEY AUTOINCREMENT, shipment_no TEXT UNIQUE, order_id INTEGER, type TEXT, carrier TEXT, tracking_no TEXT, status TEXT, shipped_at TEXT, delivered_at TEXT, uuid TEXT)');
$pdo->exec("INSERT INTO sales_order (id,order_no,status) VALUES (1,'SO-1','paid')");
$svc = new OrderFulfillmentService($pdo);
$ship = $svc->ship('SO-1', 'SF', 'SF123');
of_check('订单发货', $ship['duplicate'] === false && $ship['shipment_no'] !== '' && (string) $pdo->query('SELECT status FROM sales_order WHERE id=1')->fetchColumn() === 'shipped');
$again = $svc->ship('SO-1', 'SF', 'SF123');
of_check('发货幂等', $again['duplicate'] === true && $again['shipment_no'] === $ship['shipment_no']);
$svc->receive('SO-1');
of_check('确认收货', (string) $pdo->query('SELECT status FROM sales_order WHERE id=1')->fetchColumn() === 'received' && (string) $pdo->query('SELECT status FROM shipment WHERE order_id=1')->fetchColumn() === 'delivered');
$bad = false; try { $svc->receive('SO-1'); } catch (Throwable) { $bad = true; }
of_check('重复收货拒绝', $bad);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

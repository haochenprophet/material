<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function of_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Order fulfillment tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY, order_no TEXT, status TEXT, seller_org_id INTEGER, total REAL, completed_at TEXT)');
$pdo->exec('CREATE TABLE shipment (id INTEGER PRIMARY KEY AUTOINCREMENT, shipment_no TEXT UNIQUE, order_id INTEGER, type TEXT, carrier TEXT, tracking_no TEXT, status TEXT, shipped_at TEXT, delivered_at TEXT, uuid TEXT)');
$pdo->exec('CREATE TABLE settlement (id INTEGER PRIMARY KEY AUTOINCREMENT, settlement_no TEXT, seller_org_id INTEGER, period_start TEXT, period_end TEXT, status TEXT, gross_amount REAL, commission REAL, service_fee REAL, refund_amount REAL, net_amount REAL)');
$pdo->exec('CREATE TABLE settlement_line (id INTEGER PRIMARY KEY AUTOINCREMENT, settlement_id INTEGER, order_id INTEGER, gross_amount REAL, commission REAL, service_fee REAL, refund_amount REAL, net_amount REAL)');
$pdo->exec('CREATE TABLE commission_rule (id INTEGER PRIMARY KEY AUTOINCREMENT, rule_key TEXT, version INTEGER, category_id INTEGER, seller_type TEXT, rate REAL, min_fee REAL, max_fee REAL, effective_from TEXT, effective_to TEXT, status TEXT)');
$pdo->exec("INSERT INTO sales_order (id,order_no,status,seller_org_id,total) VALUES (1,'SO-1','paid',9,100)");
$pdo->exec("INSERT INTO commission_rule (rule_key,version,category_id,seller_type,rate,min_fee,max_fee,effective_from,effective_to,status) VALUES ('default',1,NULL,'any',0.02,1,2000,'2026-01-01',NULL,'active')");
$svc = new OrderFulfillmentService($pdo);
$ship = $svc->ship('SO-1', 'SF', 'SF123');
of_check('订单发货', $ship['duplicate'] === false && $ship['shipment_no'] !== '' && (string) $pdo->query('SELECT status FROM sales_order WHERE id=1')->fetchColumn() === 'shipped');
$again = $svc->ship('SO-1', 'SF', 'SF123');
of_check('发货幂等', $again['duplicate'] === true && $again['shipment_no'] === $ship['shipment_no']);
$svc->receive('SO-1');
of_check('确认收货', (string) $pdo->query('SELECT status FROM sales_order WHERE id=1')->fetchColumn() === 'received' && (string) $pdo->query('SELECT status FROM shipment WHERE order_id=1')->fetchColumn() === 'delivered');
$bad = false; try { $svc->receive('SO-1'); } catch (Throwable) { $bad = true; }
of_check('重复收货拒绝', $bad);
$settled = (new CommissionSettlementService($pdo))->settle('SO-1', '2026-11-01', '2026-11-30');
of_check('发货后仍可结算', ($settled['settlement_no'] ?? '') !== '' && (string) $pdo->query('SELECT status FROM sales_order WHERE id=1')->fetchColumn() === 'completed');
$settledAgain = (new CommissionSettlementService($pdo))->settle('SO-1', '2026-11-01', '2026-11-30');
of_check('结算幂等返回既有佣金', $settledAgain['duplicate'] === true && abs($settledAgain['commission'] - $settled['commission']) < 0.001 && abs($settledAgain['service_fee'] - $settled['service_fee']) < 0.001);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

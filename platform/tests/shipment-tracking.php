<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function st_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Shipment tracking tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY, order_no TEXT, status TEXT)');
$pdo->exec('CREATE TABLE shipment (id INTEGER PRIMARY KEY AUTOINCREMENT, shipment_no TEXT, order_id INTEGER, status TEXT, delivered_at TEXT)');
$pdo->exec('CREATE TABLE shipment_event (id INTEGER PRIMARY KEY AUTOINCREMENT, shipment_id INTEGER, status TEXT, source TEXT, note TEXT, occurred_at TEXT, payload_json TEXT, uuid TEXT)');
$pdo->exec("INSERT INTO sales_order (id,order_no,status) VALUES (1,'SO-1','shipped')");
$pdo->exec("INSERT INTO shipment (shipment_no,order_id,status) VALUES ('SHP-1',1,'shipped')");
$svc = new ShipmentTrackingService($pdo);
$r = $svc->append('SO-1', 'in_transit', '已中转');
st_check('追加轨迹', $r['event_id'] > 0 && count($svc->events('SO-1')) === 1);
$svc->append('SO-1', 'delivered', '已签收');
st_check('签收推进订单', (string) $pdo->query('SELECT status FROM sales_order WHERE id=1')->fetchColumn() === 'received' && (string) $pdo->query('SELECT status FROM shipment WHERE id=1')->fetchColumn() === 'delivered');
$bad = false; try { $svc->append('SO-1', 'delivered'); } catch (Throwable) { $bad = true; }
st_check('终态后拒绝追加', $bad);
$payload = '{"order_no":"SO-1","status":"in_transit"}';
$sig = LogisticsWebhookVerifier::sign($payload, 'secret');
st_check('webhook 签名通过', LogisticsWebhookVerifier::verify($payload, $sig, 'secret'));
st_check('webhook 篡改拒绝', !LogisticsWebhookVerifier::verify($payload . 'x', $sig, 'secret') && !LogisticsWebhookVerifier::verify($payload, $sig, ''));
st_check('webhook 时间窗', LogisticsWebhookVerifier::timestampValid(time(), time(), 300) && !LogisticsWebhookVerifier::timestampValid(time() - 301, time(), 300));
$sigV2 = LogisticsWebhookVerifier::signV2($payload, time(), 'n-v2', 'secret');
st_check('webhook v2 覆盖时间/nonce', LogisticsWebhookVerifier::verifyV2($payload, time(), 'n-v2', $sigV2, 'secret') && !LogisticsWebhookVerifier::verifyV2($payload, time(), 'other', $sigV2, 'secret'));
$pdo->exec('CREATE TABLE webhook_nonce (id INTEGER PRIMARY KEY AUTOINCREMENT, provider TEXT, nonce TEXT, expires_at TEXT, UNIQUE(provider,nonce))');
$guard = new PdoWebhookReplayGuard($pdo);
st_check('nonce 首次接受', $guard->claim('logistics', 'n1'));
st_check('nonce 重放拒绝', !$guard->claim('logistics', 'n1') && $guard->claim('logistics', 'n2'));
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

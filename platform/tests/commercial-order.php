<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function co_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Commercial order tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE org_member (id INTEGER PRIMARY KEY, org_id INTEGER, user_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY, org_id INTEGER)');
$pdo->exec('CREATE TABLE sc_enterprise_member (id INTEGER PRIMARY KEY, enterprise_id INTEGER, user_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE store (id INTEGER PRIMARY KEY, org_id INTEGER)');
$pdo->exec('CREATE TABLE material (id INTEGER PRIMARY KEY, deleted_at TEXT)');
$pdo->exec('CREATE TABLE listing (id INTEGER PRIMARY KEY, material_id INTEGER, store_id INTEGER, warehouse_id INTEGER, title TEXT, price REAL, quantity REAL, status TEXT, deleted_at TEXT)');
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT, order_no TEXT UNIQUE, buyer_org_id INTEGER, buyer_user_id INTEGER, seller_org_id INTEGER, status TEXT, currency TEXT, subtotal REAL, tax REAL, shipping REAL, discount REAL, total REAL, paid_amount REAL DEFAULT 0, refund_amount REAL DEFAULT 0, remark TEXT, created_at TEXT, paid_at TEXT, completed_at TEXT)');
$pdo->exec('CREATE TABLE sales_order_line (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, line_no INTEGER, material_id INTEGER, listing_id INTEGER, qty REAL, unit_price REAL, tax_rate REAL, amount REAL, status TEXT)');
$pdo->exec('CREATE TABLE payment (id INTEGER PRIMARY KEY AUTOINCREMENT, payment_no TEXT UNIQUE, order_id INTEGER, channel TEXT, amount REAL, currency TEXT, status TEXT, idempotency_key TEXT UNIQUE, external_id TEXT, paid_at TEXT)');
$pdo->exec('CREATE TABLE settlement (id INTEGER PRIMARY KEY AUTOINCREMENT, settlement_no TEXT UNIQUE, seller_org_id INTEGER, period_start TEXT, period_end TEXT, status TEXT, gross_amount REAL, commission REAL, service_fee REAL, refund_amount REAL, net_amount REAL, created_at TEXT)');
$pdo->exec('CREATE TABLE settlement_line (id INTEGER PRIMARY KEY AUTOINCREMENT, settlement_id INTEGER, order_id INTEGER, gross_amount REAL, commission REAL, service_fee REAL, refund_amount REAL, net_amount REAL)');
$pdo->exec('CREATE TABLE commission_rule (id INTEGER PRIMARY KEY AUTOINCREMENT, rule_key TEXT, version INTEGER, category_id INTEGER, seller_type TEXT, rate REAL, min_fee REAL, max_fee REAL, effective_from TEXT, effective_to TEXT, status TEXT)');
$pdo->exec('CREATE TABLE stock_reservation (id INTEGER PRIMARY KEY AUTOINCREMENT, material_id INTEGER, warehouse_id INTEGER, lot_id INTEGER, qty REAL, ref_type TEXT, ref_id TEXT, line_no INTEGER, status TEXT, expires_at TEXT)');
$pdo->exec('CREATE TABLE stock_balance (id INTEGER PRIMARY KEY AUTOINCREMENT, material_id INTEGER, warehouse_id INTEGER, lot_id INTEGER, on_hand REAL, reserved REAL)');
$pdo->exec("INSERT INTO commission_rule (rule_key,version,category_id,seller_type,rate,min_fee,max_fee,effective_from,effective_to,status) VALUES ('default',1,NULL,'any',0.02,1,2000,'2026-01-01',NULL,'active')");
$pdo->exec("INSERT INTO org_member (org_id,user_id,status) VALUES (4,2,'active')");
$pdo->exec("INSERT INTO store (id,org_id) VALUES (6,9)");
$pdo->exec("INSERT INTO material (id,deleted_at) VALUES (1,NULL)");
$pdo->exec("INSERT INTO listing (id,material_id,store_id,warehouse_id,title,price,quantity,status,deleted_at) VALUES (1,1,6,1,'测试物料',100,10,'listed',NULL)");
$pdo->exec("INSERT INTO stock_balance (material_id,warehouse_id,lot_id,on_hand,reserved) VALUES (1,1,0,10,0)");
$svc = new CommercialOrderService($pdo);
$out = $svc->placeFromListing(1, 2, 2, 'sandbox', 'test:order:1');
co_check('创建订单', $out['duplicate'] === false && $out['order_id'] > 0 && $out['order_no'] !== '');
co_check('创建支付单', $out['payment_no'] !== '' && $out['total'] === 226.0);
co_check('订单金额含税', (float) $pdo->query('SELECT total FROM sales_order WHERE id=' . (int) $out['order_id'])->fetchColumn() === 226.0);
$again = $svc->placeFromListing(1, 2, 2, 'sandbox', 'test:order:1');
co_check('幂等不重复下单', $again['duplicate'] === true && $again['order_id'] === $out['order_id']);
$bad = false; try { $svc->placeFromListing(1, 1, 99, 'sandbox', 'test:order:2'); } catch (Throwable) { $bad = true; }
co_check('无采购组织拒绝', $bad);
$bad = false; try { $svc->placeFromListing(1, 20, 2, 'sandbox', 'test:order:3'); } catch (Throwable) { $bad = true; }
co_check('库存不足拒绝', $bad);
$paySvc = new OrderSettlementActionService($pdo);
$paid = $paySvc->payOrder($out['order_no']);
co_check('沙箱支付成功', ($paid['status'] ?? '') === 'succeeded');
co_check('支付消耗库存', (float) $pdo->query('SELECT on_hand FROM stock_balance WHERE material_id=1 AND warehouse_id=1')->fetchColumn() === 8.0 && (float) $pdo->query('SELECT reserved FROM stock_balance WHERE material_id=1 AND warehouse_id=1')->fetchColumn() === 0.0);
co_check('订单变已支付', (string) $pdo->query('SELECT status FROM sales_order WHERE id=' . (int) $out['order_id'])->fetchColumn() === 'paid');
$settled = $paySvc->settleOrder($out['order_no']);
co_check('结算生成', ($settled['settlement_no'] ?? '') !== '' && (float) $settled['net'] === 219.22);
co_check('订单变完成', (string) $pdo->query('SELECT status FROM sales_order WHERE id=' . (int) $out['order_id'])->fetchColumn() === 'completed');
$cancelOut = $svc->placeFromListing(1, 2, 2, 'sandbox', 'test:order:cancel');
$paySvc->cancelOrder($cancelOut['order_no']);
co_check('订单可取消', (string) $pdo->query('SELECT status FROM sales_order WHERE id=' . (int) $cancelOut['order_id'])->fetchColumn() === 'cancelled');
co_check('取消后支付失败', (string) $pdo->query("SELECT status FROM payment WHERE order_id=" . (int) $cancelOut['order_id'])->fetchColumn() === 'failed');
$buyerList = (new PdoSalesOrderRepository($pdo))->listForBuyer(2, 4, 20);
co_check('买家订单列表', count($buyerList) >= 2 && $buyerList[0]['order_no'] !== '');
co_check('卖家订单列表', count((new PdoSalesOrderRepository($pdo))->listForSeller(9, 20)) >= 2);
co_check('listing 库存预占', (float) $pdo->query('SELECT quantity FROM listing WHERE id=1')->fetchColumn() === 8.0);
co_check('stock_reservation 落库', (int) $pdo->query("SELECT COUNT(*) FROM stock_reservation WHERE ref_type='order'")->fetchColumn() >= 2);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function ro_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'RFQ order tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE org_member (id INTEGER PRIMARY KEY, org_id INTEGER, user_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY, org_id INTEGER)');
$pdo->exec('CREATE TABLE sc_enterprise_member (id INTEGER PRIMARY KEY, enterprise_id INTEGER, user_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE sc_rfq_line (id INTEGER PRIMARY KEY, rfq_no TEXT, line_no INTEGER, material_part TEXT, material_name TEXT, quantity REAL, unit TEXT)');
$pdo->exec('CREATE TABLE sc_rfq_quote (id INTEGER PRIMARY KEY, quote_no TEXT, rfq_no TEXT, supplier_code TEXT, status TEXT, tax_rate REAL, currency TEXT)');
$pdo->exec('CREATE TABLE store (id INTEGER PRIMARY KEY, org_id INTEGER)');
$pdo->exec('CREATE TABLE material (id INTEGER PRIMARY KEY, part_number TEXT, deleted_at TEXT)');
$pdo->exec('CREATE TABLE sc_supplier (id INTEGER PRIMARY KEY, code TEXT, org_id INTEGER)');
$pdo->exec('CREATE TABLE listing (id INTEGER PRIMARY KEY, material_id INTEGER, store_id INTEGER, warehouse_id INTEGER, price REAL, quantity REAL, status TEXT, deleted_at TEXT)');
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT, order_no TEXT UNIQUE, buyer_org_id INTEGER, buyer_user_id INTEGER, seller_org_id INTEGER, status TEXT, currency TEXT, subtotal REAL, tax REAL, shipping REAL, discount REAL, total REAL, paid_amount REAL DEFAULT 0, refund_amount REAL DEFAULT 0, remark TEXT, created_at TEXT, paid_at TEXT, completed_at TEXT)');
$pdo->exec('CREATE TABLE sales_order_line (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, line_no INTEGER, material_id INTEGER, listing_id INTEGER, qty REAL, unit_price REAL, tax_rate REAL, amount REAL, status TEXT)');
$pdo->exec('CREATE TABLE payment (id INTEGER PRIMARY KEY AUTOINCREMENT, payment_no TEXT UNIQUE, order_id INTEGER, channel TEXT, amount REAL, currency TEXT, status TEXT, idempotency_key TEXT UNIQUE, external_id TEXT, paid_at TEXT)');
$pdo->exec('CREATE TABLE stock_reservation (id INTEGER PRIMARY KEY AUTOINCREMENT, material_id INTEGER, warehouse_id INTEGER, lot_id INTEGER, qty REAL, ref_type TEXT, ref_id TEXT, line_no INTEGER, status TEXT, expires_at TEXT)');
$pdo->exec('CREATE TABLE stock_balance (material_id INTEGER, warehouse_id INTEGER, lot_id INTEGER, on_hand REAL, reserved REAL)');
$pdo->exec("INSERT INTO org_member (org_id,user_id,status) VALUES (4,2,'active')");
$pdo->exec("INSERT INTO store (id,org_id) VALUES (6,9)");
$pdo->exec("INSERT INTO sc_supplier (code,org_id) VALUES ('S1',9)");
$pdo->exec("INSERT INTO material (id,part_number,deleted_at) VALUES (1,'MPN-1',NULL)");
$pdo->exec("INSERT INTO listing (id,material_id,store_id,warehouse_id,price,quantity,status,deleted_at) VALUES (1,1,6,1,10,10,'listed',NULL)");
$pdo->exec("INSERT INTO sc_rfq_line (rfq_no,line_no,material_part,material_name,quantity,unit) VALUES ('RFQ-1',1,'MPN-1','测试料',2,'个')");
$pdo->exec("INSERT INTO sc_rfq_quote (quote_no,rfq_no,supplier_code,status,tax_rate,currency) VALUES ('Q-1','RFQ-1','S1','accepted',13,'CNY')");
$award = ['awarded' => true, 'line_awards' => [['line_no' => 1, 'supplier_code' => 'S1', 'unit_price' => 10]]];
$svc = new RfqOrderService($pdo);
$orders = $svc->convert('RFQ-1', $award, 2);
ro_check('授标生成订单', count($orders) === 1 && $orders[0]['duplicate'] === false && $orders[0]['total'] === 22.6);
ro_check('订单归属供应商组织', $orders[0]['seller_org_id'] === 9);
ro_check('订单落库', (int) $pdo->query('SELECT COUNT(*) FROM sales_order')->fetchColumn() === 1);
ro_check('listing 预占', (float) $pdo->query('SELECT quantity FROM listing WHERE id=1')->fetchColumn() === 8.0);
ro_check('stock_balance 自动建账', (float) $pdo->query('SELECT reserved FROM stock_balance WHERE material_id=1 AND warehouse_id=1')->fetchColumn() === 2.0);
$again = $svc->convert('RFQ-1', $award, 2);
ro_check('重复授标不重复下单', count($again) === 1 && $again[0]['duplicate'] === true && (int) $pdo->query('SELECT COUNT(*) FROM sales_order')->fetchColumn() === 1);
$bad = false; try { $svc->convert('RFQ-1', ['awarded' => false], 2); } catch (Throwable) { $bad = true; }
ro_check('未授标不转换', !$bad);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

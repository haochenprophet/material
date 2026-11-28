<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function ft_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Finance trace tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY, order_no TEXT, status TEXT, total REAL, paid_amount REAL, refund_amount REAL, created_at TEXT)');
$pdo->exec('CREATE TABLE sales_order_line (id INTEGER PRIMARY KEY, order_id INTEGER, line_no INTEGER, material_id INTEGER, listing_id INTEGER, qty REAL, unit_price REAL, tax_rate REAL, amount REAL, status TEXT)');
$pdo->exec('CREATE TABLE material (id INTEGER PRIMARY KEY, part_number TEXT, name TEXT)');
$pdo->exec('CREATE TABLE payment (id INTEGER PRIMARY KEY, payment_no TEXT, order_id INTEGER, channel TEXT, amount REAL, refunded_amount REAL, currency TEXT, status TEXT, external_id TEXT, idempotency_key TEXT, paid_at TEXT, created_at TEXT)');
$pdo->exec('CREATE TABLE refund (id INTEGER PRIMARY KEY, refund_no TEXT, payment_id INTEGER, order_id INTEGER, amount REAL, status TEXT, created_at TEXT)');
$pdo->exec('CREATE TABLE settlement (id INTEGER PRIMARY KEY, settlement_no TEXT, status TEXT, seller_org_id INTEGER)');
$pdo->exec('CREATE TABLE settlement_line (id INTEGER PRIMARY KEY, settlement_id INTEGER, order_id INTEGER, gross_amount REAL, commission REAL, service_fee REAL, refund_amount REAL, net_amount REAL)');
$pdo->exec('CREATE TABLE invoice (id INTEGER PRIMARY KEY, invoice_no TEXT, order_id INTEGER, type TEXT, title TEXT, amount REAL, tax_rate REAL, tax_amount REAL, status TEXT, issued_at TEXT, file_url TEXT)');
$pdo->exec("INSERT INTO material (id,part_number,name) VALUES (7,'MPN-T1','测试物料')");
$pdo->exec("INSERT INTO sales_order (id,order_no,status,total,paid_amount,refund_amount,created_at) VALUES (1,'SO-T1','paid',100,100,0,'2026-01-01 10:00:00')");
$pdo->exec("INSERT INTO sales_order_line (order_id,line_no,material_id,listing_id,qty,unit_price,tax_rate,amount,status) VALUES (1,1,7,3,2,50,0.13,100,'ok')");
$pdo->exec("INSERT INTO payment (payment_no,order_id,amount,status,external_id,idempotency_key) VALUES ('P-T1',1,100,'succeeded','E1','I1')");
$pdo->exec("INSERT INTO settlement (id,settlement_no,status) VALUES (1,'S-T1','released')");
$pdo->exec("INSERT INTO settlement_line (settlement_id,order_id,gross_amount,commission,service_fee,refund_amount,net_amount) VALUES (1,1,100,2,1,0,97)");
$pdo->exec("INSERT INTO invoice (invoice_no,order_id,type,title,amount,tax_rate,tax_amount,status,issued_at) VALUES ('INV-T1',1,'output','测试',100,0.13,13,'issued','2026-01-02')");
$data = new FinanceTracePageData($pdo);
$trace = $data->orderTrace('SO-T1');
ft_check('订单链路命中', is_array($trace) && $trace['order_no'] === 'SO-T1');
ft_check('支付汇总', $trace !== null && $trace['totals']['paid'] === 100.0 && count($trace['payments']) === 1);
ft_check('结算汇总', $trace !== null && $trace['totals']['settled'] === 97.0 && count($trace['settlements']) === 1);
ft_check('订单行', $trace !== null && count($trace['lines']) === 1);
$recon = $data->reconciliation();
ft_check('对账结果', is_array($recon) && $recon['summary']['ok'] === true && $recon['counts']['orders'] === 1);
$pdo->exec("INSERT INTO payment (payment_no,order_id,amount,status,external_id,idempotency_key) VALUES ('P-T2',1,100,'succeeded','E2','I2')");
$recon2 = $data->reconciliation();
ft_check('重复支付被识别', $recon2['summary']['critical'] >= 1);
$inv = $data->invoices();
ft_check('发票汇总', $inv['summary']['count'] === 1 && $inv['summary']['tax'] === 13.0 && $inv['summary']['issued'] === 1);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);

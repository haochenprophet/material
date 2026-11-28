<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ol_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '订单生命周期 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sales_order (id INTEGER PRIMARY KEY AUTOINCREMENT,uuid TEXT,order_no TEXT UNIQUE,buyer_org_id INTEGER,buyer_user_id INTEGER,seller_org_id INTEGER,status TEXT,currency TEXT,subtotal REAL,tax REAL,shipping REAL,discount REAL,total REAL,paid_amount REAL DEFAULT 0,paid_at TEXT,completed_at TEXT)");
$pdo->exec("CREATE TABLE sales_order_line (id INTEGER PRIMARY KEY AUTOINCREMENT,order_id INTEGER,line_no INTEGER,material_id INTEGER,qty REAL,unit_price REAL,tax_rate REAL,amount REAL,status TEXT)");
$pdo->exec("CREATE TABLE stock_balance (material_id INTEGER,warehouse_id INTEGER,lot_id INTEGER DEFAULT 0,on_hand REAL,reserved REAL DEFAULT 0,PRIMARY KEY(material_id,warehouse_id,lot_id))");
$pdo->exec("CREATE TABLE stock_reservation (id INTEGER PRIMARY KEY AUTOINCREMENT,material_id INTEGER,warehouse_id INTEGER,lot_id INTEGER,qty REAL,ref_type TEXT,ref_id TEXT,line_no INTEGER,status TEXT,expires_at TEXT)");
$pdo->exec("CREATE TABLE payment (id INTEGER PRIMARY KEY AUTOINCREMENT,payment_no TEXT UNIQUE,order_id INTEGER,channel TEXT,amount REAL,currency TEXT,status TEXT,external_id TEXT,idempotency_key TEXT UNIQUE,paid_at TEXT)");
$pdo->exec("CREATE TABLE settlement (id INTEGER PRIMARY KEY AUTOINCREMENT,settlement_no TEXT UNIQUE,seller_org_id INTEGER,period_start TEXT,period_end TEXT,status TEXT,gross_amount REAL,commission REAL,service_fee REAL,refund_amount REAL,net_amount REAL)");
$pdo->exec("CREATE TABLE settlement_line (id INTEGER PRIMARY KEY AUTOINCREMENT,settlement_id INTEGER,order_id INTEGER,gross_amount REAL,commission REAL,service_fee REAL,refund_amount REAL,net_amount REAL)");
$pdo->exec("INSERT INTO stock_balance VALUES (1,1,0,100,0)");
$svc=new OrderLifecycleService($pdo);
$o=$svc->placeOrder(1,2,3,1,[['material_id'=>1,'qty'=>10,'unit_price'=>100]],'wechat','idem-e2e-1');
ol_check('下单',$o['order_no']!==''&&$o['total']===1130.0);
ol_check('库存预占',$pdo->query('SELECT reserved FROM stock_balance')->fetchColumn()==10.0);
ol_check('支付单',$o['payment_no']!==''&&$o['reservations']!==[]);
$p=$svc->pay($o['payment_no'],'wx-1');
ol_check('支付成功',$p['status']==='succeeded');
ol_check('订单已支付',$pdo->query('SELECT status FROM sales_order')->fetchColumn()==='paid');
$s=$svc->settle($o['order_no'],'2026-11-01','2026-11-30');
ol_check('结算',$s['gross']===1130.0&&$s['commission']===56.5);
ol_check('净额',$s['net']===1062.2);
ol_check('订单完成',$pdo->query('SELECT status FROM sales_order')->fetchColumn()==='completed');
$s2=$svc->settle($o['order_no'],'2026-11-01','2026-11-30');
ol_check('结算幂等返回既有值',$s2['duplicate']===true&&$s2['settlement_no']===$s['settlement_no']&&abs($s2['commission']-$s['commission'])<0.001);
$dup=$svc->placeOrder(1,2,3,1,[['material_id'=>1,'qty'=>1,'unit_price'=>1]],'wechat','idem-e2e-1');
ol_check('幂等下单',$dup['duplicate']===true);
$bad=false;try{$svc->placeOrder(1,2,3,1,[['material_id'=>1,'qty'=>999,'unit_price'=>1]],'wechat','idem-bad');}catch(RuntimeException){$bad=true;}ol_check('库存不足拒绝',$bad);
$pdo2=new PDO('sqlite::memory:');$pdo2->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
foreach(['CREATE TABLE sales_order (id INTEGER PRIMARY KEY AUTOINCREMENT,uuid TEXT,order_no TEXT UNIQUE,buyer_org_id INTEGER,buyer_user_id INTEGER,seller_org_id INTEGER,status TEXT,currency TEXT,subtotal REAL,tax REAL,shipping REAL,discount REAL,total REAL,paid_amount REAL DEFAULT 0,paid_at TEXT,completed_at TEXT)','CREATE TABLE sales_order_line (id INTEGER PRIMARY KEY AUTOINCREMENT,order_id INTEGER,line_no INTEGER,material_id INTEGER,qty REAL,unit_price REAL,tax_rate REAL,amount REAL,status TEXT)','CREATE TABLE stock_balance (material_id INTEGER,warehouse_id INTEGER,lot_id INTEGER DEFAULT 0,on_hand REAL,reserved REAL DEFAULT 0,PRIMARY KEY(material_id,warehouse_id,lot_id))','CREATE TABLE stock_reservation (id INTEGER PRIMARY KEY AUTOINCREMENT,material_id INTEGER,warehouse_id INTEGER,lot_id INTEGER,qty REAL,ref_type TEXT,ref_id TEXT,line_no INTEGER,status TEXT,expires_at TEXT)','CREATE TABLE payment (id INTEGER PRIMARY KEY AUTOINCREMENT,payment_no TEXT UNIQUE,order_id INTEGER,channel TEXT,amount REAL,currency TEXT,status TEXT,external_id TEXT,idempotency_key TEXT UNIQUE,paid_at TEXT)','CREATE TABLE settlement (id INTEGER PRIMARY KEY AUTOINCREMENT,settlement_no TEXT UNIQUE,seller_org_id INTEGER,period_start TEXT,period_end TEXT,status TEXT,gross_amount REAL,commission REAL,service_fee REAL,refund_amount REAL,net_amount REAL)','CREATE TABLE settlement_line (id INTEGER PRIMARY KEY AUTOINCREMENT,settlement_id INTEGER,order_id INTEGER,gross_amount REAL,commission REAL,service_fee REAL,refund_amount REAL,net_amount REAL)'] as $sql){$pdo2->exec($sql);}
$pdo2->exec("INSERT INTO stock_balance VALUES (1,1,0,100,0)");
$svc2=new OrderLifecycleService($pdo2);
$o2=$svc2->placeOrder(1,2,3,1,[['material_id'=>1,'qty'=>5,'unit_price'=>10]],'wechat','idem-cancel');
$svc2->cancel($o2['order_no']);
ol_check('取消订单',$pdo2->query('SELECT status FROM sales_order')->fetchColumn()==='cancelled');
ol_check('释放预占',$pdo2->query('SELECT reserved FROM stock_balance')->fetchColumn()==0.0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

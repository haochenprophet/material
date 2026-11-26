<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ps_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '支付结算持久化 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE payment (id INTEGER PRIMARY KEY AUTOINCREMENT,payment_no TEXT UNIQUE,order_id INTEGER,channel TEXT,amount REAL,refunded_amount REAL DEFAULT 0,currency TEXT,status TEXT,version INTEGER DEFAULT 0,external_id TEXT,idempotency_key TEXT UNIQUE,paid_at TEXT)");
$pdo->exec("CREATE TABLE settlement (id INTEGER PRIMARY KEY AUTOINCREMENT,settlement_no TEXT UNIQUE,seller_org_id INTEGER,period_start TEXT,period_end TEXT,status TEXT,gross_amount REAL,commission REAL,service_fee REAL,refund_amount REAL,net_amount REAL)");
$pdo->exec("CREATE TABLE settlement_line (id INTEGER PRIMARY KEY AUTOINCREMENT,settlement_id INTEGER,order_id INTEGER,gross_amount REAL,commission REAL,service_fee REAL,refund_amount REAL,net_amount REAL)");
$r=new PdoPaymentSettlementRepository($pdo);
$p=$r->createPayment(1,'wechat',100,'idem-1');
ps_check('创建支付',$p['status']==='created'&&$p['amount']===100.0);
$dup=$r->createPayment(1,'wechat',100,'idem-1');
ps_check('幂等支付',$dup['duplicate']===true&&$dup['payment_no']===$p['payment_no']);
$r->markSucceeded($p['payment_no'],'WX123');
ps_check('支付成功',$pdo->query("SELECT status FROM payment WHERE payment_no='{$p['payment_no']}'")->fetchColumn()==='succeeded');
$ref=$r->refundPayment($p['payment_no'],30);
ps_check('部分退款',$ref['status']==='partial_refunded'&&$ref['remaining']===70.0);
ps_check('原支付金额不变',$pdo->query('SELECT amount FROM payment WHERE id=1')->fetchColumn()===100.0);
$ref2=$r->refundPayment($p['payment_no'],20);
ps_check('二次退款累计',$ref2['remaining']===50.0&&$ref2['status']==='partial_refunded');
$bad=false;try{$r->refundPayment($p['payment_no'],100);}catch(RuntimeException){$bad=true;}ps_check('超额退款拒绝',$bad);
$s=$r->createSettlement(9,'2026-11-01','2026-11-30',[['order_id'=>1,'gross_amount'=>1000,'commission'=>50,'service_fee'=>10,'refund_amount'=>20],['order_id'=>2,'gross_amount'=>500,'commission'=>25]]);
ps_check('创建结算',$s['gross']===1500.0&&$s['net']===1395.0);
ps_check('结算行',(int)$pdo->query('SELECT COUNT(*) FROM settlement_line')->fetchColumn()===2);
$r->updateSettlementStatus($s['settlement_no'],'approved');
$r->updateSettlementStatus($s['settlement_no'],'paid');
ps_check('结算状态',$pdo->query("SELECT status FROM settlement WHERE settlement_no='{$s['settlement_no']}'")->fetchColumn()==='paid');
$bad2=false;try{$r->createPayment(0,'wechat',1,'x');}catch(InvalidArgumentException){$bad2=true;}ps_check('非法订单拒绝',$bad2);
$bad3=false;try{$r->createPayment(1,'paypal',1,'x');}catch(InvalidArgumentException){$bad3=true;}ps_check('非法渠道拒绝',$bad3);
$bad4=false;try{$r->createSettlement(9,'a','b',[]);}catch(InvalidArgumentException){$bad4=true;}ps_check('空结算拒绝',$bad4);
$bad5=false;try{$r->updateSettlementStatus('NO','paid');}catch(RuntimeException){$bad5=true;}ps_check('结算不存在拒绝',$bad5);
$bad6=false;try{$r->updateSettlementStatus($s['settlement_no'],'bad');}catch(InvalidArgumentException){$bad6=true;}ps_check('非法状态拒绝',$bad6);
$bad7=false;try{$r->markSucceeded('NO','x');}catch(RuntimeException){$bad7=true;}ps_check('支付不存在拒绝',$bad7);
ps_check('支付号唯一',str_starts_with($p['payment_no'],'PAY-'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function pc_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '支付回调 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE payment_callback (id INTEGER PRIMARY KEY AUTOINCREMENT,provider TEXT,event_id TEXT,event_type TEXT,payment_no TEXT,external_id TEXT,amount REAL,currency TEXT,raw_body TEXT,headers_json TEXT,verify_status TEXT,process_status TEXT,received_at TEXT,processed_at TEXT,UNIQUE(provider,event_id))");
$pdo->exec("CREATE TABLE payment (id INTEGER PRIMARY KEY AUTOINCREMENT,payment_no TEXT UNIQUE,order_id INTEGER,channel TEXT,amount REAL,refunded_amount REAL DEFAULT 0,currency TEXT,status TEXT,version INTEGER DEFAULT 0,external_id TEXT,idempotency_key TEXT UNIQUE,paid_at TEXT)");
$pdo->exec("CREATE TABLE sales_order (id INTEGER PRIMARY KEY AUTOINCREMENT,order_no TEXT,status TEXT,total REAL DEFAULT 100,currency TEXT DEFAULT 'CNY',paid_amount REAL,paid_at TEXT)");
$pdo->exec("INSERT INTO sales_order (id,order_no,status,total,currency,paid_amount) VALUES (1,'SO-1','pending_payment',100,'CNY',0)");
$pdo->exec("INSERT INTO payment (payment_no,order_id,channel,amount,currency,status,idempotency_key) VALUES ('PAY-1',1,'wechat',100,'CNY','created','idem-1')");
$svc=new PaymentWebhookService($pdo,'0123456789abcdef');
$payload=['provider'=>'wechat','event_id'=>'evt-1','payment_no'=>'PAY-1','external_id'=>'wx-1','amount'=>100,'status'=>'succeeded','timestamp'=>time()];
$sig=$svc->sign($payload);
$r=$svc->handle($payload,$sig);
pc_check('验签成功',$r['ok']===true&&$r['status']==='succeeded');
pc_check('订单已支付',$pdo->query('SELECT status FROM sales_order WHERE id=1')->fetchColumn()==='paid');
$r2=$svc->handle($payload,$sig);
pc_check('重复回调幂等',$r2['duplicate']===true);
$bad=false;try{$svc->handle($payload,'bad');}catch(RuntimeException){$bad=true;}pc_check('错误签名拒绝',$bad);
$bad2=false;try{$svc->handle(array_merge($payload,['timestamp'=>time()-1000]),$svc->sign(array_merge($payload,['timestamp'=>time()-1000])));}catch(RuntimeException){$bad2=true;}pc_check('过期时间戳拒绝',$bad2);
$bad3=false;try{$p3=array_merge($payload,['event_id'=>'evt-bad']);$p3['amount']=99;$svc->handle($p3,$svc->sign($p3));}catch(RuntimeException){$bad3=true;}pc_check('金额不一致拒绝',$bad3);
$bad4=false;try{new PaymentWebhookService($pdo,'short');}catch(InvalidArgumentException){$bad4=true;}pc_check('短密钥拒绝',$bad4);
$bad5=false;try{$svc->handle(['payment_no'=>'PAY-1'],'');}catch(InvalidArgumentException){$bad5=true;}pc_check('缺字段拒绝',$bad5);
pc_check('规范串长度',strlen($svc->canonical($payload))>10);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

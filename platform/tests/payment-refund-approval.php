<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function rf2_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '退款审批 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE payment (id INTEGER PRIMARY KEY AUTOINCREMENT,payment_no TEXT UNIQUE,order_id INTEGER,amount REAL,refunded_amount REAL DEFAULT 0,status TEXT,version INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE refund (id INTEGER PRIMARY KEY AUTOINCREMENT,refund_no TEXT UNIQUE,payment_id INTEGER,order_id INTEGER,amount REAL,reason TEXT,status TEXT,idempotency_key TEXT,operator_id INTEGER,approver_id INTEGER,approved_at TEXT,refunded_at TEXT,refund_type TEXT,UNIQUE(payment_id,idempotency_key))");
$pdo->exec("CREATE TABLE sales_order (id INTEGER PRIMARY KEY,refund_amount REAL DEFAULT 0)");
$pdo->exec("CREATE TABLE payment_split (id INTEGER PRIMARY KEY AUTOINCREMENT,payment_id INTEGER,account_type TEXT,amount REAL,status TEXT,reversed_amount REAL DEFAULT 0)");
$pdo->exec("CREATE TABLE ledger_voucher (id INTEGER PRIMARY KEY AUTOINCREMENT,entry_no TEXT UNIQUE,event_key TEXT UNIQUE,biz_type TEXT,biz_id TEXT,currency TEXT,status TEXT,posted_at TEXT,reversed_by TEXT)");
$pdo->exec("CREATE TABLE ledger_entry (id INTEGER PRIMARY KEY AUTOINCREMENT,entry_no TEXT,line_no INTEGER,account_id INTEGER,debit REAL,credit REAL,currency TEXT,biz_type TEXT,biz_id TEXT)");
$pdo->exec("CREATE TABLE sc_ledger_period (period TEXT PRIMARY KEY,status TEXT NOT NULL DEFAULT 'open')");
$pdo->exec("INSERT INTO payment (id,payment_no,order_id,amount,status) VALUES (1,'PAY-1',1,100,'succeeded')");
$pdo->exec("INSERT INTO sales_order (id) VALUES (1)");
$pdo->exec("INSERT INTO payment_split (payment_id,account_type,amount,status) VALUES (1,'seller',90,'succeeded')");
$s=new PaymentRefundService($pdo);
$req=$s->request('PAY-1',30,'质量问题','idem-1',1);
rf2_check('申请退款',$req['status']==='pending_approval');
$dup=$s->request('PAY-1',30,'质量问题','idem-1',1);
rf2_check('幂等',$dup['duplicate']===true);
$self=false;try{$s->approve($req['refund_no'],1);}catch(RuntimeException){$self=true;}rf2_check('自审拒绝',$self);
$ap=$s->approve($req['refund_no'],2);
rf2_check('审批',$ap['status']==='approved');
$ex=$s->execute($req['refund_no'],1,2);
rf2_check('执行退款',$ex['status']==='partial_refunded'&&$ex['remaining']===70.0);
rf2_check('原额不变',$pdo->query('SELECT amount FROM payment')->fetchColumn()===100.0);
rf2_check('累计退款',$pdo->query('SELECT refunded_amount FROM payment')->fetchColumn()===30.0);
rf2_check('订单退款',$pdo->query('SELECT refund_amount FROM sales_order')->fetchColumn()===30.0);
rf2_check('分账冲正',$pdo->query('SELECT reversed_amount FROM payment_split')->fetchColumn()===30.0);
rf2_check('总账',$pdo->query('SELECT COUNT(*) FROM ledger_entry')->fetchColumn()==2);
$bad=false;try{$s->request('PAY-1',80,'超退','idem-2',1);}catch(RuntimeException){$bad=true;}rf2_check('超退拒绝',$bad);
$bad2=false;try{$s->request('PAY-1',10,'','idem-3',1);}catch(InvalidArgumentException){$bad2=true;}rf2_check('空原因拒绝',$bad2);
rf2_check('余额',$pdo->query('SELECT 100-refunded_amount FROM payment')->fetchColumn()==70);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

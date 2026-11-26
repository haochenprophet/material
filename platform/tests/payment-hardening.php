<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ph_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '支付审批/对账 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE settlement (id INTEGER PRIMARY KEY AUTOINCREMENT,settlement_no TEXT UNIQUE,net_amount REAL,status TEXT)");
$pdo->exec("CREATE TABLE payout (id INTEGER PRIMARY KEY AUTOINCREMENT,payout_no TEXT,settlement_id INTEGER,amount REAL,channel TEXT,status TEXT,idempotency_key TEXT UNIQUE,operator_id INTEGER,approved_by INTEGER,approved_at TEXT,external_id TEXT,paid_at TEXT)");
$pdo->exec("CREATE TABLE reconciliation_item (id INTEGER PRIMARY KEY AUTOINCREMENT,batch_no TEXT,channel TEXT,biz_date TEXT,external_id TEXT,payment_no TEXT,diff_type TEXT,expected_amount REAL,actual_amount REAL,diff REAL,status TEXT,ticket_no TEXT,resolved_at TEXT)");
$pdo->exec("INSERT INTO settlement (id,settlement_no,net_amount,status) VALUES (1,'ST-1',1000,'approved')");
$p=new PayoutService($pdo);
$po=$p->request('ST-1',500,'payout-idem-1',1);
ph_check('放款申请',$po['status']==='pending');
$dup=$p->request('ST-1',500,'payout-idem-1',1);ph_check('放款幂等',$dup['duplicate']===true);
$self=false;try{$p->approve($po['payout_no'],1);}catch(RuntimeException){$self=true;}ph_check('放款自审拒绝',$self);
$p->approve($po['payout_no'],2);
ph_check('放款审批',$pdo->query('SELECT status FROM payout')->fetchColumn()==='approved');
$p->markPaid($po['payout_no'],'BANK-1');
ph_check('放款完成',$pdo->query('SELECT status FROM payout')->fetchColumn()==='paid');
$bad=false;try{$p->request('ST-1',2000,'payout-idem-2',1);}catch(RuntimeException){$bad=true;}ph_check('超净额拒绝',$bad);
$r=new PdoReconciliationRepository($pdo);
$id=$r->add('B1','wechat','2026-11-25','short',100,90,'TX-1');
ph_check('差异落库',$id>0);
ph_check('差异金额',$pdo->query('SELECT diff FROM reconciliation_item')->fetchColumn()===-10.0);
ph_check('开立列表',count($r->open())===1);
$r->resolve($id,'resolved','T-1');
ph_check('差异关闭',count($r->open())===0);
$bad2=false;try{$r->add('','x','2026-11-25','long',1,2);}catch(InvalidArgumentException){$bad2=true;}ph_check('空批次拒绝',$bad2);
$bad3=false;try{$r->resolve(999);}catch(RuntimeException){$bad3=true;}ph_check('不存在差异拒绝',$bad3);
ph_check('对账类型校验',(function()use($r){try{$r->add('B2','x','2026-11-25','bad',1,2);return false;}catch(InvalidArgumentException){return true;}})());
ph_check('放款金额',$pdo->query('SELECT amount FROM payout')->fetchColumn()===500.0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

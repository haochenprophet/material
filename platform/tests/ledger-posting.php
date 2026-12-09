<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function lg_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '总账落库 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE ledger_voucher (id INTEGER PRIMARY KEY AUTOINCREMENT,entry_no TEXT UNIQUE,event_key TEXT UNIQUE,biz_type TEXT,biz_id TEXT,currency TEXT,status TEXT,posted_at TEXT,reversed_by TEXT)");
$pdo->exec("CREATE TABLE ledger_entry (id INTEGER PRIMARY KEY AUTOINCREMENT,entry_no TEXT,line_no INTEGER,account_id INTEGER,debit REAL,credit REAL,currency TEXT,biz_type TEXT,biz_id TEXT)");
$pdo->exec("CREATE TABLE sc_ledger_period (period TEXT PRIMARY KEY,status TEXT NOT NULL DEFAULT 'open')");
$r=new PdoLedgerRepository($pdo);
$x=$r->post('pay:1','payment','1',[['account_id'=>1,'debit'=>100],['account_id'=>2,'credit'=>100]]);
lg_check('记账',isset($x['entry_no'])&&$x['duplicate']===false);
lg_check('分录数',$pdo->query('SELECT COUNT(*) FROM ledger_entry')->fetchColumn()==2);
$dup=$r->post('pay:1','payment','1',[['account_id'=>1,'debit'=>100],['account_id'=>2,'credit'=>100]]);
lg_check('事件幂等',$dup['duplicate']===true);
$bad=false;try{$r->post('bad:1','x','1',[['account_id'=>1,'debit'=>100],['account_id'=>2,'credit'=>99]]);}catch(RuntimeException){$bad=true;}lg_check('不平衡拒绝',$bad);
$rev=$r->reverse($x['entry_no'],'退款');
lg_check('冲正',$rev['entry_no']!==$x['entry_no']);
lg_check('原凭证已冲正',$pdo->query('SELECT status FROM ledger_voucher WHERE entry_no="'.$x['entry_no'].'"')->fetchColumn()==='reversed');
lg_check('冲正平衡',$rev['debit']===$rev['credit']);
$bad2=false;try{$r->post('bad:2','x','1',[]);}catch(InvalidArgumentException){$bad2=true;}lg_check('空分录拒绝',$bad2);
$bad3=false;try{$r->reverse('NO');}catch(RuntimeException){$bad3=true;}lg_check('不存在冲正拒绝',$bad3);
lg_check('凭证唯一',$pdo->query('SELECT COUNT(*) FROM ledger_voucher')->fetchColumn()==2);
lg_check('借贷合计',$pdo->query('SELECT SUM(debit)-SUM(credit) FROM ledger_entry')->fetchColumn()==0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

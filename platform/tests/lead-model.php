<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function lead_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '广告/线索模型 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_customer (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE NOT NULL, name TEXT NOT NULL)");
$pdo->exec("CREATE TABLE sc_opportunity (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER, project_id INTEGER, title TEXT NOT NULL, stage TEXT DEFAULT 'lead', amount REAL DEFAULT 0, status TEXT DEFAULT 'open', expected_date TEXT, note TEXT, source TEXT, campaign TEXT, score INTEGER DEFAULT 0, contact_name TEXT, contact_phone TEXT, owner TEXT, created_at TEXT, updated_at TEXT)");
$repo=new PdoLeadRepository($pdo);
$id=$repo->createLead(null,'Q4 连接器采购','ad','Q4-connector',50000,'张工','13800000000','sales01',80);
$id2=$repo->createLead(null,'自然询盘','organic','',10000,'李工','','sales02',40);
lead_check('创建线索',$id>0&&$id2>0&&count($repo->leads())===2);
$s=$repo->summary();
lead_check('线索汇总',$s['total']===2&&$s['open']===2&&abs($s['pipeline']-60000.0)<0.001);
$repo->updateStage($id,'negotiation','open');
lead_check('阶段更新',$repo->leads()[0]['stage']==='negotiation');
$repo->updateStage($id2,'won','won');
$s2=$repo->summary();
lead_check('赢单转化',$s2['won']===1&&abs($s2['conversion']-0.5)<0.001);
lead_check('评分排序',$repo->leads()[0]['score']===80);
$bad=false;try{$repo->createLead(null,'   ');}catch(InvalidArgumentException){$bad=true;}
lead_check('空标题拒绝',$bad);
$badStatus=false;try{$repo->updateStage($id,'x','bad');}catch(InvalidArgumentException){$badStatus=true;}
lead_check('非法状态拒绝',$badStatus);
$missing=false;try{$repo->updateStage(99999,'won','won');}catch(RuntimeException){$missing=true;}
lead_check('不存在线索拒绝',$missing);
$orphanLead=false;try{$repo->createLead(99999,'孤儿线索');}catch(RuntimeException){$orphanLead=true;}
lead_check('客户不存在拒绝线索',$orphanLead);
lead_check('最多200条限制',count($repo->leads('open'))<=200);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

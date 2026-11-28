<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function st_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '服务工单 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_service_ticket (id INTEGER PRIMARY KEY AUTOINCREMENT,ticket_no TEXT UNIQUE,account_type TEXT,user_id INTEGER,enterprise_id INTEGER,category TEXT,subject TEXT,description TEXT,priority TEXT DEFAULT 'normal',status TEXT DEFAULT 'open',assignee_user_id INTEGER,sla_due_at TEXT,created_at TEXT,updated_at TEXT)");
$pdo->exec("CREATE TABLE sc_service_reply (id INTEGER PRIMARY KEY AUTOINCREMENT,ticket_id INTEGER,user_id INTEGER,author_role TEXT,body TEXT,created_at TEXT)");
$repo=new PdoServiceTicketRepository($pdo);
$id=$repo->create('buyer',1,null,'交付','交期延迟','订单交付延迟 3 天','high');
st_check('创建工单',$id>0);
$t=$repo->find($id);st_check('工单字段',$t['account_type']==='buyer'&&$t['priority']==='high'&&$t['status']==='open');
st_check('SLA 截止',strlen((string)$t['sla_due_at'])>0);
st_check('用户工单',count($repo->ticketsForUser(1))===1);
$repo->reply($id,1,'请尽快处理');
st_check('用户回复',count($repo->replies($id))===1);
$repo->reply($id,null,'已安排','staff');
st_check('客服回复',count($repo->replies($id))===2);
st_check('回复后状态',$repo->find($id)['status']==='in_progress');
$repo->setStatus($id,'resolved',9);st_check('解决工单',$repo->find($id)['status']==='resolved');
st_check('汇总',$repo->summary()['resolved']===1);
$bad=false;try{$repo->create('guest',1,null,'x','x','x');}catch(InvalidArgumentException){$bad=true;}st_check('非法类型拒绝',$bad);
$bad2=false;try{$repo->reply($id,1,'   ');}catch(InvalidArgumentException){$bad2=true;}st_check('空回复拒绝',$bad2);
$bad3=false;try{$repo->setStatus($id,'bad');}catch(InvalidArgumentException){$bad3=true;}st_check('非法状态拒绝',$bad3);
$bad4=false;try{$repo->reply(999,1,'x');}catch(RuntimeException){$bad4=true;}st_check('不存在工单拒绝',$bad4);
$bad5=false;try{$repo->setStatus(999,'resolved');}catch(RuntimeException){$bad5=true;}st_check('不存在工单状态拒绝',$bad5);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

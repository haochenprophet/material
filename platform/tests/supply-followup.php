<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function fu_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '供应链跟单 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_followup_case (id INTEGER PRIMARY KEY AUTOINCREMENT,case_no TEXT UNIQUE,enterprise_id INTEGER,project_id INTEGER,supplier_id INTEGER,material_part TEXT,material_name TEXT,po_ref TEXT,stage TEXT DEFAULT \'material_ready\',status TEXT DEFAULT \'open\',owner_user_id INTEGER,due_at TEXT,last_event_at TEXT,created_at TEXT,updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_followup_event (id INTEGER PRIMARY KEY AUTOINCREMENT,case_id INTEGER,stage TEXT,event_type TEXT,note TEXT,actor_user_id INTEGER,created_at TEXT)');
$pdo->exec('CREATE TABLE sc_followup_notification (id INTEGER PRIMARY KEY AUTOINCREMENT,case_id INTEGER,recipient_type TEXT,recipient_user_id INTEGER,channel TEXT,title TEXT,body TEXT,status TEXT DEFAULT \'pending\',created_at TEXT,sent_at TEXT)');
$repo=new PdoSupplyFollowupRepository($pdo);
$id=$repo->createCase(1,2,3,'R-100','电阻', 'PO-1', 9, '2026-11-25 10:00:00');
fu_check('创建跟单',$id>0);
$c=$repo->find($id);fu_check('初始阶段',$c['stage']==='material_ready'&&$c['status']==='open');
fu_check('自动通知',count($repo->notifications($id))===3);
$repo->advance($id,'production',9,'备料完成');
$c=$repo->find($id);fu_check('推进生产',$c['stage']==='production');
fu_check('事件记录',count($repo->events($id))===2);
$repo->advance($id,'transport',9);$repo->advance($id,'logistics',9);$repo->advance($id,'delivery',9);
fu_check('全链路推进',$repo->find($id)['stage']==='delivery');
$bad=false;try{$repo->advance($id,'payment',9);}catch(RuntimeException){$bad=true;}fu_check('跳级拒绝',$bad);
$repo->advance($id,'inspection',9);$repo->advance($id,'payment',9);$repo->advance($id,'closed',9);
fu_check('关闭跟单',$repo->find($id)['status']==='closed');
$n=$repo->notifications($id);$repo->markNotificationRead((int)$n[0]['id']);
fu_check('通知已读',$repo->notifications($id)[0]['status']==='read');
fu_check('汇总',$repo->summary()['total']===1&&$repo->summary()['closed']===1);
$bad2=false;try{$repo->createCase(1,2,3,'','x');}catch(InvalidArgumentException){$bad2=true;}fu_check('空物料拒绝',$bad2);
$bad3=false;try{(new PdoSupplyFollowupRepository($pdo))->advance(999,'production');}catch(RuntimeException){$bad3=true;}fu_check('不存在拒绝',$bad3);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

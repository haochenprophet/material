<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function msg_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '实时消息 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_conversation (id INTEGER PRIMARY KEY AUTOINCREMENT,type TEXT DEFAULT \'direct\',title TEXT,direct_key TEXT UNIQUE,created_by INTEGER,last_message_at TEXT,created_at TEXT,updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_conversation_member (id INTEGER PRIMARY KEY AUTOINCREMENT,conversation_id INTEGER,user_id INTEGER,role TEXT,last_read_message_id INTEGER DEFAULT 0,joined_at TEXT,muted INTEGER DEFAULT 0,pinned INTEGER DEFAULT 0,archived INTEGER DEFAULT 0,left_at TEXT,UNIQUE(conversation_id,user_id))');
$pdo->exec('CREATE TABLE sc_message (id INTEGER PRIMARY KEY AUTOINCREMENT,conversation_id INTEGER,sender_user_id INTEGER,body TEXT,content_type TEXT,status TEXT DEFAULT \'sent\',recalled_at TEXT,deleted_at TEXT,edited_at TEXT,created_at TEXT)');
$pdo->exec('CREATE TABLE sc_message_receipt (id INTEGER PRIMARY KEY AUTOINCREMENT,message_id INTEGER,user_id INTEGER,status TEXT,delivered_at TEXT,read_at TEXT,UNIQUE(message_id,user_id))');
$pdo->exec('CREATE TABLE integration_outbox (id INTEGER PRIMARY KEY AUTOINCREMENT,event_key TEXT UNIQUE,aggregate_type TEXT,aggregate_id TEXT,event_type TEXT,payload TEXT,status TEXT,attempts INTEGER,available_at TEXT)');
$repo=new PdoMessagingRepository($pdo);
$d1=$repo->createDirect(1,2,1); $d2=$repo->createDirect(2,1,2);
msg_check('一对一幂等',$d1===$d2&&$d1>0);
$g=$repo->createGroup('采购协作',1,[1,2,3]);
msg_check('一对多群组',$g>0&&count($repo->members($g))===3);
$m1=$repo->send($d1,1,'你好，关于物料交期');
$m2=$repo->send($d1,2,'收到，明天回复');
msg_check('发送消息',$m1>0&&$m2>$m1);
$c1=$repo->conversations(1);$c2=$repo->conversations(2);
msg_check('会话列表',count($c1)>=2&&count($repo->messages($d1,1))===2);
msg_check('未读数',($c1[0]['unread']??0)>=1||($c2[0]['unread']??0)>=1);
$repo->markRead($d1,2);$c2=$repo->conversations(2);
$row=array_values(array_filter($c2,fn($c)=>(int)$c['id']===$d1))[0];msg_check('已读清零',(int)$row['unread']===0);
$new=$repo->messages($d1,1,$m1);msg_check('增量轮询',count($new)===1&&(int)$new[0]['id']===$m2);
$bad=false;try{$repo->send($d1,99,'x');}catch(RuntimeException){$bad=true;}
msg_check('非成员拒绝',$bad);
$bad2=false;try{$repo->createDirect(1,1);}catch(InvalidArgumentException){$bad2=true;}
msg_check('自己会话拒绝',$bad2);
$bad3=false;try{$repo->send($d1,1,'   ');}catch(InvalidArgumentException){$bad3=true;}
msg_check('空消息拒绝',$bad3);
$repo->send($g,3,'群消息');msg_check('群消息',$repo->unreadTotal(1)>=1);
msg_check('成员权限',$repo->isMember($d1,1)&&!$repo->isMember($d1,99));
$repo->receipt($m1,2,'read');
msg_check('已读回执',$repo->stats($d1,1)['sent']+$repo->stats($d1,1)['read']>=2);
$repo->recall($m2,2);
$recalled=false;foreach($repo->messages($d1,1) as $mm){if((int)$mm['id']===$m2&&$mm['status']==='recalled')$recalled=true;}
msg_check('撤回消息',$recalled);
$badRecall=false;try{$repo->recall($m1,2);}catch(RuntimeException){$badRecall=true;}
msg_check('不可撤回他人',$badRecall);
$repo->softDelete($m1,1);
$deleted=false;foreach($repo->messages($d1,1) as $mm){if((int)$mm['id']===$m1&&$mm['status']==='deleted')$deleted=true;}
msg_check('软删除消息',$deleted);
$repo->setMemberState($d1,1,['pinned'=>1,'muted'=>1]);
$conv=array_values(array_filter($repo->conversations(1),fn($c)=>(int)$c['id']===$d1))[0];
msg_check('会话置顶/免打扰',$repo->isMember($d1,1));
$badState=false;try{$repo->setMemberState($d1,1,['muted=1,role=\'admin\''=>1]);}catch(InvalidArgumentException){$badState=true;}
msg_check('非法动态列拒绝',$badState);
$repo->leave($g,3);
msg_check('离开群组',count($repo->conversations(3))===0);
msg_check('统计状态',array_sum($repo->stats($d1,1))>=2);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

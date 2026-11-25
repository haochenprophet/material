<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function pr_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '在线状态 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_user_presence (id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER UNIQUE,role TEXT,status TEXT DEFAULT \'online\',last_seen_at TEXT,created_at TEXT)');
$r=new PdoPresenceRepository($pdo,90);
$r->heartbeat(1,'buyer');$r->heartbeat(2,'seller');$r->heartbeat(3,'enterprise');
pr_check('心跳在线',$r->isOnline(1)&&$r->isOnline(2));
$c=$r->onlineCounts();pr_check('角色统计',($c['buyer']??0)===1&&($c['seller']??0)===1);
pr_check('在线总数',$r->onlineTotal()===3);
pr_check('在线列表',count($r->onlineUsers())===3);
$r->heartbeat(1,'buyer','away');pr_check('away 仍在线',$r->isOnline(1));
$r->markOffline(2);pr_check('离线',$r->isOnline(2)===false);
$bad=false;try{$r->heartbeat(0);}catch(InvalidArgumentException){$bad=true;}pr_check('非法用户拒绝',$bad);
$bad2=false;try{$r->heartbeat(1,'buyer','bad');}catch(InvalidArgumentException){$bad2=true;}pr_check('非法状态拒绝',$bad2);
$bad3=false;try{new PdoPresenceRepository($pdo,1);}catch(InvalidArgumentException){$bad3=true;}pr_check('TTL 校验',$bad3);
$r->heartbeat(2,'seller');pr_check('恢复在线',$r->isOnline(2));
pr_check('角色过滤',count($r->onlineUsers('seller'))===1);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

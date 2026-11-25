<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function pc_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '在线状态缓存 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$c=new PresenceCache(90);
pc_check('初始离线',$c->isOnline('u1')===false);
$c->heartbeat('u1');$c->heartbeat('u2');
pc_check('在线',$c->isOnline('u1')===true&&$c->isOnline('u2')===true);
pc_check('在线数',$c->onlineCount()===2);
pc_check('在线列表',$c->onlineUsers()===['u1','u2']);
$c->offline('u1');
pc_check('离线',$c->isOnline('u1')===false&&$c->onlineCount()===1);
$bad=false;try{$c->heartbeat('');}catch(InvalidArgumentException){$bad=true;}pc_check('空用户拒绝',$bad);
$bad2=false;try{new PresenceCache(5);}catch(InvalidArgumentException){$bad2=true;}pc_check('TTL 过短拒绝',$bad2);
pc_check('驱动标识',$c->driver()==='redis-ready'||$c->driver()==='memory-fallback');
$c2=new PresenceCache(10);
$c2->heartbeat('x');
$ref=new ReflectionClass($c2);$prop=$ref->getProperty('seen');$prop->setAccessible(true);$seen=$prop->getValue($c2);$seen['x']=time()-100;$prop->setValue($c2,$seen);
pc_check('过期清理',$c2->isOnline('x')===false&&$c2->onlineCount()===0);
pc_check('离线幂等',(function()use($c){$c->offline('none');return true;})());
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function pw_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '密码轮换 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new PasswordRotationEngine(12,90,3);
pw_check('强密码通过',$e->validate('Str0ng!Passw0rd')['ok']===true);
pw_check('短密码拒绝',$e->validate('Ab1!')['ok']===false);
pw_check('弱口令拒绝',$e->validate('Password123!')['ok']===false);
$h=$e->hash('Str0ng!Passw0rd');
pw_check('哈希',$h!==''&&$h!=='Str0ng!Passw0rd');
pw_check('校验',$e->verify('Str0ng!Passw0rd',$h)===true&&$e->verify('wrong',$h)===false);
pw_check('无需 rehash',$e->needsRehash($h)===false);
$r=$e->rotate('u1','Str0ng!Passw0rd','N3w!Passw0rdX',$h);
pw_check('轮换',$r['user_id']==='u1'&&$e->verify('N3w!Passw0rdX',$r['hash'])===true);
$bad=false;try{$e->rotate('u1','wrong','N3w!Passw0rdY',$r['hash']);}catch(RuntimeException){$bad=true;}pw_check('旧密码错误',$bad);
$bad2=false;try{$e->rotate('u1','N3w!Passw0rdX','N3w!Passw0rdX',$r['hash']);}catch(RuntimeException){$bad2=true;}pw_check('新旧相同拒绝',$bad2);
$h2=$e->hash('N3w!Passw0rdX');
$bad3=false;try{$e->rotate('u1','N3w!Passw0rdX','N3w!Passw0rdX', $h2);}catch(RuntimeException){$bad3=true;}pw_check('复用拒绝',$bad3);
pw_check('过期',($e->expired(date('c',time()-91*86400)))===true);
pw_check('未过期',($e->expired(date('c')))===false);
$bad4=false;try{new PasswordRotationEngine(6,90);}catch(InvalidArgumentException){$bad4=true;}pw_check('策略非法拒绝',$bad4);
pw_check('过期空值',$e->expired(null)===true);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function kr_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '密钥轮换 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new KeyRotationEngine(['k1'=>'0123456789abcdef','k2'=>'fedcba9876543210'],'k1');
$c=$e->encrypt('secret');
kr_check('加密版本',$c!==''&&str_starts_with($c,'v1:k1:'));
kr_check('解密',$e->decrypt($c)==='secret');
$c2=$e->encrypt('x','k2');
kr_check('指定密钥',str_starts_with($c2,'v1:k2:')&&$e->decrypt($c2)==='x');
$r=$e->rotate('k3','abcdef0123456789',['a'=>$c]);
kr_check('轮换活动键',$r['new_active']==='k3'&&$e->active()==='k3');
kr_check('重加密',$e->decrypt($r['reencrypted']['a'])==='secret');
kr_check('旧密文可解',$e->decrypt($c)==='secret');
kr_check('迁移标记',$r['requires_db_migration']===true);
$bad=false;try{$e->decrypt('bad');}catch(InvalidArgumentException){$bad=true;}kr_check('坏密文拒绝',$bad);
$bad2=false;try{new KeyRotationEngine([]);}catch(InvalidArgumentException){$bad2=true;}kr_check('空密钥拒绝',$bad2);
$bad3=false;try{new KeyRotationEngine(['x'=>'short']);}catch(InvalidArgumentException){$bad3=true;}kr_check('短密钥拒绝',$bad3);
$bad4=false;try{$e->rotate('k3','abcdef0123456789');}catch(InvalidArgumentException){$bad4=true;}kr_check('重复密钥拒绝',$bad4);
kr_check('明文不落密文',!str_contains($c,'secret'));
$bad5=false;try{$pos=20;$replacement=$c[$pos]==='A'?'B':'A';$badCipher=substr_replace($c,$replacement,$pos,1);$e->decrypt($badCipher);}catch(Throwable){$bad5=true;}kr_check('篡改拒绝',$bad5);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

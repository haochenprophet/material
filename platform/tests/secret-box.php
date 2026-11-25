<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function sb_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '密钥/加密 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$key=SecretBox::generateKey();
$box=new SecretBox($key);
$c=$box->encrypt('13800000000 身份证');
sb_check('加解密往返',$box->decrypt($c)==='13800000000 身份证');
sb_check('密文不含明文',!str_contains($c,'13800000000'));
$c2=$box->encrypt('13800000000 身份证');
sb_check('随机 nonce',$c!==$c2);
$c3=$box->encrypt('hello','tenant:1');
sb_check('AAD 绑定',$box->decrypt($c3,'tenant:1')==='hello');
$bad=false;try{$box->decrypt($c3,'tenant:2');}catch(RuntimeException){$bad=true;}sb_check('AAD 不匹配拒绝',$bad);
$tampered=base64_decode($c,true);$tampered[30]=chr(ord($tampered[30])^1);$tamper=base64_encode($tampered);
$bad2=false;try{$box->decrypt($tamper);}catch(RuntimeException){$bad2=true;}sb_check('篡改拒绝',$bad2);
$other=new SecretBox(SecretBox::generateKey());$bad3=false;try{$other->decrypt($c);}catch(RuntimeException){$bad3=true;}sb_check('错误密钥拒绝',$bad3);
$bad4=false;try{new SecretBox('short');}catch(InvalidArgumentException){$bad4=true;}sb_check('非法密钥拒绝',$bad4);
$empty=$box->encrypt('');sb_check('空字符串',$box->decrypt($empty)==='');
$rot=SecretBox::rotate();sb_check('密钥轮换',strlen($rot['key'])>0&&strlen($rot['fingerprint'])===16);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

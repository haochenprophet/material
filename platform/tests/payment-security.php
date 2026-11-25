<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ps_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '支付安全 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new PaymentSecurityEngine();
ps_check('Luhn 通过',$e->luhn('4111111111111111')===true);
ps_check('Luhn 拒绝',$e->luhn('4111111111111112')===false);
ps_check('Visa',$e->brand('4111111111111111')==='visa');
ps_check('MasterCard',$e->brand('5555555555554444')==='mastercard');
ps_check('银联',$e->brand('6222021234567890')==='unionpay');
ps_check('掩码',$e->mask('4111111111111111')==='411111******1111');
$t=$e->tokenize('4111111111111111','123','s3cret-salt');
ps_check('令牌化',$t['token']!==''&&$t['last4']==='1111');
ps_check('不存 PAN',$t['pan_stored']===false&&$t['cvv_stored']===false);
$ok=$e->assess(['tls'=>true,'stores_pan'=>false,'stores_cvv'=>false,'three_ds'=>true,'tokenized'=>true,'amount'=>1000]);
ps_check('合规通过',$ok['allowed']===true&&$ok['scope']==='SAQ-A');
$bad=$e->assess(['tls'=>false,'stores_pan'=>true,'stores_cvv'=>true,'three_ds'=>false,'tokenized'=>false,'amount'=>6000]);
ps_check('风险拒绝',$bad['allowed']===false&&count($bad['reasons'])>=4);
ps_check('大额 3DS',$e->assess(['tls'=>true,'tokenized'=>true,'amount'=>6000,'three_ds'=>false])['allowed']===false);
$bad2=false;try{$e->mask('123');}catch(InvalidArgumentException){$bad2=true;}ps_check('短 PAN 拒绝',$bad2);
$bad3=false;try{$e->tokenize('4111111111111112','123','s3cret-salt');}catch(InvalidArgumentException){$bad3=true;}ps_check('无效卡拒绝',$bad3);
$bad4=false;try{$e->tokenize('4111111111111111','12','s3cret-salt');}catch(InvalidArgumentException){$bad4=true;}ps_check('CVV 拒绝',$bad4);
ps_check('盐过短',(function()use($e){try{$e->tokenize('4111111111111111','123','x');}catch(InvalidArgumentException){return true;}return false;})());
ps_check('未知卡品牌',$e->brand('9999999999999999')==='unknown');
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

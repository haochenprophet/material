<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function chk(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '支付渠道 SPI tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$g=new SandboxPaymentChannel('0123456789abcdef','MCH-1');
chk('渠道代码',$g->code()==='sandbox');
$o=$g->createOrder(['order_no'=>'SO-1','amount'=>100,'currency'=>'CNY']);
chk('创建渠道单',$o['channel_order_no']!==''&&$o['merchant_id']==='MCH-1');
$canonical=$o['channel_order_no'].'|'.'MCH-1'.'|'.'100.0000'.'|CNY';
chk('下单签名',hash_equals(hash_hmac('sha256',$canonical,'0123456789abcdef'),$o['signature']));
$cb=['channel_order_no'=>$o['channel_order_no'],'transaction_id'=>'TX-1','amount'=>100,'status'=>'succeeded','timestamp'=>time()];
$csig=hash_hmac('sha256',implode('|',[$o['channel_order_no'],'TX-1','100.0000','succeeded',(string)time()]),'0123456789abcdef');
chk('回调验签',$g->verifyCallback($cb,$csig)===true);
chk('错误签名',$g->verifyCallback($cb,'bad')===false);
$r=$g->refund(['amount'=>20]);
chk('退款',$r['status']==='processing'&&$r['refund_no']!=='');
$bad=false;try{$g->createOrder(['order_no'=>'S','currency'=>'CNY']);}catch(InvalidArgumentException){$bad=true;}chk('缺金额拒绝',$bad);
$bad2=false;try{new SandboxPaymentChannel('short','M');}catch(InvalidArgumentException){$bad2=true;}chk('短密钥拒绝',$bad2);
$bad3=false;try{$g->refund(['amount'=>0]);}catch(InvalidArgumentException){$bad3=true;}chk('零退款拒绝',$bad3);
// RSA foundation test with generated key
$key=openssl_pkey_new();
$okKey=$key!==false;
if($okKey){openssl_sign('hello',$sig,$key,OPENSSL_ALGO_SHA256);$details=openssl_pkey_get_details($key);$pub=$details['key']??'';chk('RSA 验签',$g->verifyRsa('hello',base64_encode($sig),$pub)===true);}else{chk('RSA 环境不可用（跳过）',true);}
chk('无公钥拒绝',$g->verifyRsa('x','x','')===false);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function audit_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '审计链/脱敏 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$a=new AuditTrail();
$e1=$a->append('u1','login','session',['email'=>'alice@example.com','phone'=>'13800000000']);
$e2=$a->append('u1','update','order',['order_id'=>1,'note'=>'ok']);
audit_check('追加审计',count($a->entries())===2&&$e1['seq']===1&&$e2['seq']===2);
audit_check('哈希链',strlen($e1['hash'])===64&&$e1['prev']==='GENESIS'&&$e2['prev']===$e1['hash']);
audit_check('链校验',$a->verify()['ok']===true);
audit_check('邮箱脱敏',$e1['payload']['email']==='a***@example.com');
audit_check('手机脱敏',$e1['payload']['phone']==='138****0000');
audit_check('明文未落库',!str_contains(json_encode($e1,JSON_UNESCAPED_UNICODE),'13800000000'));
$bad=false;try{$a->append('','x','y');}catch(InvalidArgumentException){$bad=true;}audit_check('空 actor 拒绝',$bad);
$ref=new ReflectionClass($a);$prop=$ref->getProperty('entries');$prop->setAccessible(true);$arr=$prop->getValue($a);$arr[0]['payload']['email']='hacked@example.com';$prop->setValue($a,$arr);
audit_check('篡改可检测',$a->verify()['ok']===false);
audit_check('破坏位置',$a->verify()['broken_at']===1);
audit_check('静态脱敏',AuditTrail::maskEmail('bob@x.com')==='b***@x.com'&&AuditTrail::maskPhone('13912345678')==='139****5678');
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ac_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '审计链 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new AuditChainEngine('0123456789abcdef');
$a=$e->append('u1','login',['ip'=>'127.0.0.1','password'=>'secret']);
ac_check('追加',$a['seq']===1&&$a['hash']!=='');
ac_check('脱敏',$a['payload']['password']==='***');
$b=$e->append('u1','order.create',['order'=>'O1']);
ac_check('链 prev',$b['prev']===$a['hash']);
$v=$e->verify();ac_check('链校验',$v['ok']===true&&$v['count']===2);
ac_check('按主体查询',count($e->query('u1'))===2);
ac_check('按动作查询',count($e->query('','login'))===1);
ac_check('条数',$e->count()===2);
$bad=false;try{new AuditChainEngine('short');}catch(InvalidArgumentException){$bad=true;}ac_check('短密钥拒绝',$bad);
$bad2=false;try{$e->append('','x');}catch(InvalidArgumentException){$bad2=true;}ac_check('空主体拒绝',$bad2);
$bad3=false;try{$e->append('u','');}catch(InvalidArgumentException){$bad3=true;}ac_check('空动作拒绝',$bad3);
$e2=new AuditChainEngine('fedcba9876543210');
$e2->append('u','a',['card'=>'4111','nested'=>['token'=>'x']]);
$q=$e2->query();ac_check('嵌套脱敏',$q[0]['payload']['nested']['token']==='***'&&$q[0]['payload']['card']==='***');
$empty=new AuditChainEngine('fedcba9876543210');ac_check('空链校验',$empty->verify()['ok']===true);
ac_check('摘要长度',strlen($a['hash'])===64);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

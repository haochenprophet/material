<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function rev_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '收入引擎 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new RevenueEngine();
rev_check('佣金',$e->commission(1000,0.05)===50.0);
rev_check('佣金下限',$e->commission(100,0.01,5)===5.0);
rev_check('佣金上限',$e->commission(10000,0.1,0,500)===500.0);
rev_check('服务费',$e->serviceFee(1000,0.02,10)===30.0);
rev_check('月订阅',$e->subscription('monthly',99,2)===198.0);
rev_check('年订阅折扣',$e->subscription('yearly',100,1)===960.0);
rev_check('线索费',$e->leadFee(10,5)===50.0);
$s=$e->statement([['type'=>'commission','amount'=>50],['type'=>'subscription','amount'=>198]]);
rev_check('账单汇总',$s['total']===248.0&&count($s['lines'])===2);
$bad=false;try{$e->commission(-1,0.1);}catch(InvalidArgumentException){$bad=true;}rev_check('负 GMV 拒绝',$bad);
$bad2=false;try{$e->commission(100,1.5);}catch(InvalidArgumentException){$bad2=true;}rev_check('非法费率拒绝',$bad2);
$bad3=false;try{$e->subscription('weekly',100);}catch(InvalidArgumentException){$bad3=true;}rev_check('非法周期拒绝',$bad3);
$bad4=false;try{$e->statement([['type'=>'','amount'=>1]]);}catch(InvalidArgumentException){$bad4=true;}rev_check('空账单行拒绝',$bad4);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

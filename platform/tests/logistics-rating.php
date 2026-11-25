<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function lg_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '物流计费 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new LogisticsRatingEngine([
 'sf'=>['zones'=>['east'=>6.0,'west'=>8.0],'min'=>12,'fuel_rate'=>0.1,'sla_days'=>2],
 'jd'=>['zones'=>['east'=>5.0,'west'=>7.0],'min'=>10,'fuel_rate'=>0.05,'sla_days'=>3],
 'sto'=>['zones'=>['east'=>4.0],'min'=>8,'fuel_rate'=>0.0,'sla_days'=>4],
]);
$q=$e->quote(10,40,30,30,'east');
lg_check('多承运商',count($q)===3);
lg_check('最便宜', $q[0]['carrier']==='sto');
lg_check('费用计算', $q[0]['fee']===48.0);
$vol=$e->quote(1,100,100,100,'east');
lg_check('体积重', $vol[0]['fee']>=600.0);
$f=$e->fastest(10,40,30,30,'east');
lg_check('最快', $f['carrier']==='sf'&&$f['sla_days']===2);
$bad=false;try{$e->quote(0,1,1,1,'east');}catch(InvalidArgumentException){$bad=true;}lg_check('零重量拒绝',$bad);
$bad2=false;try{$e->quote(1,1,1,1,'north');}catch(Throwable){$bad2=false;}lg_check('无区域空',$e->quote(1,1,1,1,'north')===[]);
$bad3=false;try{$e->fastest(1,1,1,1,'north');}catch(RuntimeException){$bad3=true;}lg_check('无承运商拒绝',$bad3);
$t=$e->trackStatus('created','picked_up');
lg_check('状态流转',$t['to']==='picked_up');
$bad4=false;try{$e->trackStatus('delivered','in_transit');}catch(RuntimeException){$bad4=true;}lg_check('非法流转拒绝',$bad4);
$bad5=false;try{$e->trackStatus('unknown','x');}catch(InvalidArgumentException){$bad5=true;}lg_check('未知状态拒绝',$bad5);
$bad6=false;try{new LogisticsRatingEngine([]);}catch(InvalidArgumentException){$bad6=true;}lg_check('空承运商拒绝',$bad6);
$bad7=false;try{new LogisticsRatingEngine(['x'=>['zones'=>['a'=>-1],'sla_days'=>1]]);$e2=new LogisticsRatingEngine(['x'=>['zones'=>['a'=>-1],'sla_days'=>1]]);$e2->quote(1,1,1,1,'a');}catch(InvalidArgumentException){$bad7=true;}lg_check('负费率拒绝',$bad7);
$ins=$e->quote(1,1,1,1,'east');
lg_check('最低收费', $ins[0]['fee']>=8.0);
$c=$e->trackStatus('picked_up','in_transit');lg_check('在途', $c['from']==='picked_up');
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

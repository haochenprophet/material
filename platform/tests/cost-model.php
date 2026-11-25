<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function cm_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '成本模型 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$c=new CostModel();
$r=$c->landedCost(10,100,['freight'=>50,'duty'=>20,'tax'=>30]);
cm_check('到岸成本',abs($r['total']-1100.0)<0.001&&abs($r['unit_landed']-11.0)<0.001);
cm_check('成本明细',isset($r['components']['freight']));
$fx=$c->landedCost(10,10,['freight'=>5],7.2);
cm_check('汇率折算',abs($fx['base']-720.0)<0.001&&abs($fx['unit_landed']-72.5)<0.001);
$m=$c->margin(1000,700);
cm_check('毛利',abs($m['profit']-300)<0.001&&abs($m['margin']-0.3)<0.001);
$t=$c->tco(['hosting'=>1000,'maintenance'=>2000],3);
cm_check('TCO',abs($t['annual']-3000)<0.001&&abs($t['total']-9000)<0.001);
$bad=false;try{$c->landedCost(-1,10);}catch(InvalidArgumentException){$bad=true;}cm_check('负单价拒绝',$bad);
$bad2=false;try{$c->landedCost(10,0);}catch(InvalidArgumentException){$bad2=true;}cm_check('零数量拒绝',$bad2);
$bad3=false;try{$c->landedCost(10,1,['unknown'=>1]);}catch(InvalidArgumentException){$bad3=true;}cm_check('未知成本项拒绝',$bad3);
$bad4=false;try{$c->landedCost(10,1,['freight'=>-5]);}catch(InvalidArgumentException){$bad4=true;}cm_check('负成本拒绝',$bad4);
$bad5=false;try{$c->tco([],0);}catch(InvalidArgumentException){$bad5=true;}cm_check('非法年限拒绝',$bad5);
$zero=$c->margin(0,100);cm_check('零收入边界',$zero['margin']===0.0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

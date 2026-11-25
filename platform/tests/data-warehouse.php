<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function dw_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '数据仓库 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$w=new DataWarehouseEngine();
$n=$w->loadFact('order',[['seller_id'=>'s1','amount'=>100],['seller_id'=>'s1','amount'=>50],['seller_id'=>'s2','amount'=>30]],['seller_id','amount']);
dw_check('事实载入',$n===3&&$w->facts('order')===3);
$w->dimension('seller','id',[['id'=>'s1','name'=>'甲'],['id'=>'s2','name'=>'乙']]);
dw_check('维度载入',$w->dimensionsCount()===1);
$sum=$w->aggregate('order','seller','seller_id','amount');
dw_check('SUM 聚合',$sum['s1']===150.0&&$sum['s2']===30.0);
$avg=$w->aggregate('order','seller','seller_id','amount','avg');
dw_check('AVG 聚合',$avg['s1']===75.0);
$count=$w->aggregate('order','seller','seller_id','amount','count');
dw_check('COUNT 聚合',($count['s1']??0)===2);
$bad=false;try{$w->loadFact('',[]);}catch(InvalidArgumentException){$bad=true;}dw_check('空事实名拒绝',$bad);
$bad2=false;try{$w->loadFact('x',[['a'=>1]],['b']);}catch(InvalidArgumentException){$bad2=true;}dw_check('缺键拒绝',$bad2);
$bad3=false;try{$w->loadFact('x',[1]);}catch(InvalidArgumentException){$bad3=true;}dw_check('非法行拒绝',$bad3);
$w->loadFact('order',[['seller_id'=>'s3','amount'=>10]],['amount']);
dw_check('增量追加',$w->facts('order')===4);
$all=$w->aggregate('order','seller','seller_id','amount');
dw_check('未知维度键',$all['s3']===10.0);
dw_check('维度覆盖',$w->dimensionsCount()===1);
$w->loadFact('empty',[]);dw_check('空批次',true);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

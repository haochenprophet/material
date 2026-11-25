<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function cg_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '承运商接口 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$g=new CarrierGateway();
$g->register('sf',fn($o)=>['waybill_no'=>'SF123'],fn($n)=>['cancelled'=>true],fn($n)=>['status'=>'in_transit','events'=>[['at'=>'now']]],true);
$g->register('jd',fn($o)=>['waybill_no'=>'JD456'],fn($n)=>['cancelled'=>false],fn($n)=>['status'=>'delivered'],true);
$w=$g->createWaybill('sf',['order_id'=>'O1']);
cg_check('创建面单',$w['waybill_no']==='SF123'&&$w['status']==='created');
$c=$g->cancel('sf','SF123');cg_check('取消面单',$c['cancelled']===true);
$t=$g->track('sf','SF123');cg_check('轨迹',$t['status']==='in_transit'&&count($t['events'])===1);
$bad=false;try{$g->createWaybill('unknown',['order_id'=>'O1']);}catch(InvalidArgumentException){$bad=true;}cg_check('未知承运商拒绝',$bad);
$bad2=false;try{$g->createWaybill('sf',[]);}catch(InvalidArgumentException){$bad2=true;}cg_check('空订单拒绝',$bad2);
$bad3=false;try{$g->track('sf','');}catch(InvalidArgumentException){$bad3=true;}cg_check('空运单拒绝',$bad3);
$g->register('bad',fn($o)=>[],fn($n)=>[],fn($n)=>[],true);
$bad4=false;try{$g->createWaybill('bad',['order_id'=>'O2']);}catch(RuntimeException){$bad4=true;}cg_check('面单失败拒绝',$bad4);
$g->register('down',fn($o)=>['waybill_no'=>'D1'],fn($n)=>[],fn($n)=>[],false);
$f=$g->failover('down',['order_id'=>'O3']);cg_check('故障切换',$f['carrier']!=='down'&&$f['fallback']===true);
$f2=$g->failover('sf',['order_id'=>'O4']);cg_check('正常主选',$f2['carrier']==='sf'&&$f2['fallback']===false);
$bad5=false;try{(new CarrierGateway())->createWaybill('x',['order_id'=>'1']);}catch(InvalidArgumentException){$bad5=true;}cg_check('空网关拒绝',$bad5);
$bad6=false;try{$g->register('',fn()=>[],fn()=>[],fn()=>[]);}catch(InvalidArgumentException){$bad6=true;}cg_check('空名称拒绝',$bad6);
cg_check('轨迹事件',$g->track('jd','JD456')['status']==='delivered');
cg_check('取消原因字段',isset($c['reason']));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

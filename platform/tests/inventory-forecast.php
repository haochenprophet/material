<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function inv_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '库存预测 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new InventoryForecastEngine();
$usage=[10,12,11,13,14,15,16,15,17,18];
$prices=[1.0,1.02,1.03,1.05,1.06,1.08,1.09,1.11,1.12,1.14];
$costs=[0.6,0.61,0.62,0.63,0.64,0.65,0.66,0.67,0.68,0.69];
$r=$e->forecast($usage,$prices,$costs,200,30,14);
inv_check('返回 horizons',count($r['horizons'])===5&&isset($r['avg_daily_demand']));
inv_check('需求均值',abs($r['avg_daily_demand']-14.1)<0.01);
inv_check('趋势斜率', $r['demand_slope']>0.3);
inv_check('价格上行', $r['horizons'][0]['price_forecast']>1.14);
inv_check('成本上行', $r['horizons'][0]['cost_forecast']>0.69);
inv_check('1年库存预测', $r['horizons'][4]['qty_forecast']<200);
inv_check('补货建议', in_array($r['horizons'][4]['recommendation'],['补货','维持'],true));
inv_check('置信度范围',$r['confidence']>=0&&$r['confidence']<=1);
$low=$e->forecast([5,5,5],[1,1,1],[0.5,0.5,0.5],10,30,14,[7,30]);
inv_check('低库存补货',$low['horizons'][0]['recommendation']==='补货');
$bad=false;try{$e->forecast([],[],[],-1);}catch(InvalidArgumentException){$bad=true;}inv_check('负库存拒绝',$bad);
$bad2=false;try{$e->forecast([1],[1],[1],1,30,14,[0]);}catch(InvalidArgumentException){$bad2=true;}inv_check('非法 horizon 拒绝',$bad2);
inv_check('空历史', $e->forecast([],[],[],0)['confidence']===0.0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

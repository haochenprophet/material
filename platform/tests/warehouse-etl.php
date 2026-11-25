<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function dew_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '数仓 ETL tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new DataWarehouseEtlEngine();
$orders=[['id'=>1,'total'=>100,'paid_amount'=>100,'created_at'=>'2026-11-01 10:00:00'],['id'=>2,'total'=>50,'paid_amount'=>0,'created_at'=>'2026-11-01 11:00:00'],['id'=>3,'total'=>200,'paid_amount'=>200,'created_at'=>'2026-11-02 09:00:00']];
$facts=$e->transformDaily($orders);
dew_check('日聚合',count($facts)===2&&$facts[0]['date']==='2026-11-01');
dew_check('GMV 汇总',$facts[0]['gmv']===150.0);
dew_check('回款汇总',$facts[0]['paid']===100.0);
dew_check('订单数',$facts[0]['orders']===2);
dew_check('增量',$e->incremental($orders,1)[0]['id']===2&&count($e->incremental($orders,2))===1);
$path=sys_get_temp_dir().'/dw_test_'.getmypid().'.json';
$loaded=$e->load($path,$facts,3);
dew_check('落快照',is_file($path)&&$loaded['last_id']===3);
$json=json_decode((string)file_get_contents($path),true);
dew_check('快照 JSON',is_array($json)&&count($json['facts'])===2);
$bad=false;try{$e->transformDaily([['total'=>1,'created_at'=>'bad']]);}catch(InvalidArgumentException){$bad=true;}dew_check('非法日期拒绝',$bad);
$bad2=false;try{$e->transformDaily([['total'=>-1,'created_at'=>'2026-11-01']]);}catch(InvalidArgumentException){$bad2=true;}dew_check('负金额拒绝',$bad2);
dew_check('空订单', $e->transformDaily([])===[]);
dew_check('增量零',count($e->incremental($orders,3))===0);
@unlink($path);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

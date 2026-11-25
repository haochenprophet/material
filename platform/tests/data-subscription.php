<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ds_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '数据订阅 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new DataSubscriptionEngine(['price_index'=>['name'=>'价格指数','monthly'=>1000,'included_calls'=>10000,'overage_per_1k'=>20],'supplier_360'=>['name'=>'供应商360','monthly'=>500,'included_calls'=>5000,'overage_per_1k'=>10]]);
$s=$e->subscribe('price_index');
ds_check('月订阅',$s['price']===1000.0&&$s['entitled']===true);
$y=$e->subscribe('price_index','yearly',1,1);
ds_check('年订阅折扣',$y['price']===9600.0);
ds_check('席位',$e->subscribe('price_index','monthly',2)['price']===2000.0);
ds_check('额度内',$e->entitle('price_index',10000)===true);
ds_check('超额',$e->entitle('price_index',10001)===false);
$u=$e->usageBill('price_index',15000);
ds_check('超额账单',$u['overage_calls']===5000&&$u['overage_fee']===100.0);
$u2=$e->usageBill('price_index',9999);
ds_check('未超额',$u2['billable']===false&&$u2['overage_fee']===0.0);
$q=$e->quote(['price_index','supplier_360']);
ds_check('多产品报价',$q['total']===1500.0&&count($q['lines'])===2);
$bad=false;try{$e->subscribe('missing');}catch(InvalidArgumentException){$bad=true;}ds_check('未知产品拒绝',$bad);
$bad2=false;try{$e->subscribe('price_index','weekly');}catch(InvalidArgumentException){$bad2=true;}ds_check('非法周期拒绝',$bad2);
$bad3=false;try{new DataSubscriptionEngine([]);}catch(InvalidArgumentException){$bad3=true;}ds_check('空目录拒绝',$bad3);
ds_check('超额按千次取整',$e->usageBill('price_index',10001)['overage_fee']===20.0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

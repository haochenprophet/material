<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function pg_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '支付网关路由 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$r=new PaymentGatewayRouter([
 'alipay'=>['methods'=>['alipay','qr'],'min'=>0.01,'max'=>100000,'fee_rate'=>0.006,'fixed_fee'=>0,'priority'=>10,'healthy'=>true],
 'wechat'=>['methods'=>['wechat','qr'],'min'=>0.01,'max'=>50000,'fee_rate'=>0.005,'fixed_fee'=>0,'priority'=>8,'healthy'=>true],
 'bank'=>['methods'=>['bank'],'min'=>100,'max'=>1000000,'fee_rate'=>0.002,'fixed_fee'=>2,'priority'=>5,'healthy'=>true],
]);
$routes=$r->route('qr',1000);
pg_check('二维码多网关',count($routes)===2);
pg_check('优先级', $routes[0]['gateway']==='alipay');
pg_check('手续费', $routes[0]['fee']===6.0);
pg_check('微信手续费', $routes[1]['fee']===5.0);
pg_check('银行路由', $r->route('bank',1000)[0]['gateway']==='bank');
$unhealthy=new PaymentGatewayRouter(['x'=>['methods'=>['qr'],'healthy'=>false]]);
$bad=false;try{$unhealthy->primary('qr',100);}catch(RuntimeException){$bad=true;}pg_check('健康检查',$bad);
$bad2=false;try{$r->route('qr',0);}catch(InvalidArgumentException){$bad2=true;}pg_check('金额拒绝',$bad2);
$bad3=false;try{$r->route('card',100);}catch(Throwable){$bad3=false;}pg_check('无路由空',$r->route('card',100)===[]);
pg_check('限额过滤',$r->route('wechat',60000)===[]);
pg_check('最低限额',$r->route('bank',50)===[]);
pg_check('主网关', $r->primary('wechat',100)['gateway']==='wechat');
$bad4=false;try{new PaymentGatewayRouter([]);}catch(InvalidArgumentException){$bad4=true;}pg_check('空网关拒绝',$bad4);
pg_check('费率非负',$r->primary('alipay',100)['fee']>=0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

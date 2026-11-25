<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ti_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '租户隔离 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new TenantIsolationEngine();
$s=$e->scope(['tenant_id'=>'t1','org_ids'=>[10],'enterprise_ids'=>[20],'store_ids'=>[30]]);
ti_check('租户解析',$s['tenant_id']==='t1'&&$s['org_ids']===[10]);
ti_check('同租户行',$e->canAccess($s,['tenant_id'=>'t1','org_id'=>10])===true);
ti_check('异租户拒绝',$e->canAccess($s,['tenant_id'=>'t2'])===false);
ti_check('异组织拒绝',$e->canAccess($s,['tenant_id'=>'t1','org_id'=>11])===false);
ti_check('异企业拒绝',$e->canAccess($s,['tenant_id'=>'t1','enterprise_id'=>21])===false);
ti_check('异门店拒绝',$e->canAccess($s,['tenant_id'=>'t1','store_id'=>31])===false);
$rows=[['tenant_id'=>'t1','org_id'=>10],['tenant_id'=>'t1','org_id'=>11],['tenant_id'=>'t2']];
ti_check('过滤',count($e->filter($s,$rows))===1);
$bad=false;try{$e->assert($s,['tenant_id'=>'t2']);}catch(RuntimeException){$bad=true;}ti_check('断言拒绝',$bad);
$e->assert($s,['tenant_id'=>'t1']);
$bad2=false;try{$e->scope([]);}catch(InvalidArgumentException){$bad2=true;}ti_check('缺租户拒绝',$bad2);
ti_check('空用户 ID 忽略',$e->scope(['tenant_id'=>'t1','org_ids'=>[0,-1]])['org_ids']===[]);
ti_check('未知字段行',$e->canAccess($s,['foo'=>1])===true);
ti_check('空列表', $e->filter($s,[])===[]);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

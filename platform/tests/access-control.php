<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ac_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'RBAC/ABAC tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$a=new AccessControl();
$a->grant('seller',['order.read','order.write']);
$a->grant('buyer',['order.read']);
ac_check('RBAC 权限',$a->can(['role'=>'seller'],'order.write')&&!$a->can(['role'=>'buyer'],'order.write'));
ac_check('未授权角色',!$a->can(['role'=>'guest'],'order.read'));
$a->addPolicy('same-enterprise','order.read','order',fn($s,$r)=>($s['enterprise_id']??0)===($r['enterprise_id']??-1));
ac_check('ABAC 同企业',!$a->can(['role'=>'buyer','enterprise_id'=>1],'order.read',['type'=>'order','enterprise_id'=>2]));
ac_check('ABAC 命中',$a->can(['role'=>'buyer','enterprise_id'=>1],'order.read',['type'=>'order','enterprise_id'=>1]));
$a->addPolicy('deny-frozen','order.write','order',fn($s,$r)=>($r['frozen']??false)===true,'deny');
ac_check('显式拒绝',!$a->can(['role'=>'seller'],'order.write',['type'=>'order','frozen'=>true]));
$a->addPolicy('owner-allow','order.write','order',fn($s,$r)=>($r['owner_id']??0)===($s['id']??-1));
ac_check('属性允许',$a->can(['role'=>'buyer','id'=>7],'order.write',['type'=>'order','owner_id'=>7]));
ac_check('权限列表',$a->permissions('seller')===['order.read','order.write']);
$bad=false;try{$a->grant('',['x']);}catch(InvalidArgumentException){$bad=true;}ac_check('空角色拒绝',$bad);
$bad2=false;try{$a->addPolicy('x','read','order',fn()=>true,'maybe');}catch(InvalidArgumentException){$bad2=true;}ac_check('非法 effect 拒绝',$bad2);
ac_check('通配策略',$a->can(['role'=>'buyer','enterprise_id'=>1],'order.read',['type'=>'order','enterprise_id'=>1]));
ac_check('拒绝优先',$a->can(['role'=>'seller'],'order.write',['type'=>'order','frozen'=>true])===false);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

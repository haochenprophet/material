<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function pm_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '权限矩阵 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new PermissionMatrixEngine([
 'buyer'=>['permissions'=>['order.view','order.create']],
 'seller'=>['permissions'=>['listing.create'],'inherits'=>['buyer']],
 'admin'=>['permissions'=>['admin.view'],'inherits'=>['seller'],'deny'=>['order.create']],
]);
pm_check('直接权限',$e->can('buyer','order.view')===true);
pm_check('无权限',$e->can('buyer','admin.view')===false);
pm_check('继承权限',$e->can('seller','order.view')===true);
pm_check('多级继承',$e->can('admin','listing.create')===true);
pm_check('deny 覆盖',$e->can('admin','order.create')===false);
pm_check('未知角色',$e->can('ghost','order.view')===false);
$m=$e->matrix(['order.view','order.create']);
pm_check('矩阵',$m['buyer']['order.view']===true&&$m['admin']['order.create']===false);
pm_check('覆盖检查',$e->uncovered(['order.view','finance.view'])===['finance.view']);
pm_check('有效权限',in_array('listing.create',$e->effective('seller')['allow'],true));
$bad=false;try{new PermissionMatrixEngine([]);}catch(InvalidArgumentException){$bad=true;}pm_check('空角色拒绝',$bad);
$cycle=new PermissionMatrixEngine(['a'=>['inherits'=>['b']],'b'=>['inherits'=>['a']]]);
$bad2=false;try{$cycle->can('a','x');}catch(RuntimeException){$bad2=true;}pm_check('继承循环拒绝',$bad2);
pm_check('deny 集合',in_array('order.create',$e->effective('admin')['deny'],true));
pm_check('矩阵角色数',count($m)===3);
pm_check('空权限覆盖',$e->uncovered([])===[]);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function saga_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '分布式 Saga tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE saga_instance (id INTEGER PRIMARY KEY AUTOINCREMENT, saga_key TEXT UNIQUE NOT NULL, saga_type TEXT NOT NULL, status TEXT DEFAULT 'running', payload TEXT, created_at TEXT, updated_at TEXT)");
$pdo->exec("CREATE TABLE saga_step (id INTEGER PRIMARY KEY AUTOINCREMENT, saga_id INTEGER NOT NULL, step_no INTEGER NOT NULL, step_name TEXT NOT NULL, status TEXT DEFAULT 'pending', error TEXT, executed_at TEXT, created_at TEXT, UNIQUE(saga_id,step_no))");
$saga=new SagaCoordinator($pdo);
$calls=[];$comp=[];
$r=$saga->run('order:1:fulfill','order.fulfill',[
 ['name'=>'reserve','action'=>function()use(&$calls){$calls[]='reserve';},'compensate'=>function()use(&$comp){$comp[]='unreserve';}],
 ['name'=>'pay','action'=>function()use(&$calls){$calls[]='pay';},'compensate'=>function()use(&$comp){$comp[]='refund';}],
]);
saga_check('saga 成功',$r['status']==='completed'&&$calls===['reserve','pay']);
saga_check('步骤均 done',count($saga->steps('order:1:fulfill'))===2&&$saga->steps('order:1:fulfill')[0]['status']==='done');
saga_check('成功无补偿',$comp===[]);
$r2=$saga->run('order:1:fulfill','order.fulfill',[['name'=>'noop','action'=>function(){}]]);
saga_check('完成幂等',$r2['status']==='completed'&&count($calls)===2);
$calls2=[];$comp2=[];
$failed=false;
try{
 $saga->run('order:2:fulfill','order.fulfill',[
  ['name'=>'reserve','action'=>function()use(&$calls2){$calls2[]='reserve';},'compensate'=>function()use(&$comp2){$comp2[]='unreserve';}],
  ['name'=>'pay','action'=>function(){throw new RuntimeException('pay failed');},'compensate'=>function()use(&$comp2){$comp2[]='refund';}],
 ]);
}catch(Throwable){$failed=true;}
saga_check('失败抛出',$failed);
saga_check('失败状态 compensated',$saga->status('order:2:fulfill')==='compensated');
saga_check('逆序补偿',$comp2===['unreserve']&&$calls2===['reserve']);
saga_check('失败步骤记录',$saga->steps('order:2:fulfill')[1]['status']==='failed');
saga_check('空 saga 拒绝',(function()use($saga){try{$saga->run('','x',[]);}catch(InvalidArgumentException){return true;}return false;})());
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

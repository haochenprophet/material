<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function cb_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '熔断/故障隔离 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$now=1000.0;
$cb=new CircuitBreaker('search',3,30,2,function()use(&$now){return $now;});
cb_check('初始 closed',$cb->state()==='closed'&&$cb->allow());
$ok=$cb->call(fn()=> 'ok');cb_check('正常调用',$ok==='ok'&&$cb->state()==='closed');
for($i=0;$i<3;$i++){try{$cb->call(function(){throw new RuntimeException('down');});}catch(Throwable){}}
cb_check('阈值后 open',$cb->state()==='open'&&!$cb->allow());
$fallback=$cb->call(fn()=> 'never',fn()=> 'fallback');cb_check('fallback',$fallback==='fallback');
$blocked=false;try{$cb->call(fn()=> 'never');}catch(CircuitOpenException){$blocked=true;}
cb_check('open 抛 CircuitOpenException',$blocked);
$now+=31;
cb_check('冷却后 half-open',$cb->state()==='half-open'&&$cb->allow());
$cb->recordSuccess();cb_check('half-open 一次成功仍 half-open',$cb->state()==='half-open');
$cb->recordSuccess();cb_check('half-open 两次恢复 closed',$cb->state()==='closed');
$bad=false;try{new CircuitBreaker('x',0,30);}catch(InvalidArgumentException){$bad=true;}
cb_check('非法阈值拒绝',$bad);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function dg_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '降级管理 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$d=new DegradationManager();
$d->register('search',fn()=> 'cached-results');
$d->register('payment');
dg_check('初始 normal',$d->mode()==='normal'&&$d->canWrite());
dg_check('正常调用',$d->call('search',fn()=> 'live')==='live');
dg_check('失败 fallback',$d->call('search',function(){throw new RuntimeException('down');})==='cached-results');
$s=$d->status();dg_check('健康状态',isset($s['search'])&&$s['search']['healthy']===false&&$s['search']['failures']===1);
$d->degrade('payment');dg_check('依赖降级',$d->status()['payment']['healthy']===false);
$d->setMode('read_only');dg_check('只读模式',!$d->canWrite()&&$d->mode()==='read_only');
$d->setMode('offline');$off=$d->call('search',fn()=> 'live');dg_check('offline 直接 fallback',$off==='cached-results');
$d->setMode('normal');$d->call('search',fn()=> 'live');dg_check('恢复 healthy',$d->status()['search']['healthy']===true);
$none=false;try{$d->call('payment',function(){throw new RuntimeException('down');});}catch(RuntimeException){$none=true;}dg_check('无 fallback 抛错',$none);
$bad=false;try{$d->setMode('broken');}catch(InvalidArgumentException){$bad=true;}dg_check('非法模式拒绝',$bad);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

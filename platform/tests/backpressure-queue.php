<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function bq_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '异步削峰队列 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$q=new BackpressureQueue(3,3);
$q->push('a');$q->push('b');$q->push('c');
bq_check('入队',count($q->drain(1))===1);
$q->push('d');
$full=false;try{$q->push('e');}catch(RuntimeException){$full=true;}bq_check('背压拒绝',$full);
$r0=$q->process(fn($x)=>true,10);bq_check('批量消费',$r0['ok']===3);
$q->push('a2');$q->push('b2');$q->push('c2');
$r=$q->process(fn($x)=>true,10);bq_check('队列清空消费',$r['ok']===3);
$q->push('x');$q->push('y');
$r2=$q->process(fn($x)=>false,1);bq_check('失败重试',$r2['retry']===1&&$q->stats()['pending']>=1);
$q->process(fn($x)=>false,10);$q->process(fn($x)=>false,10);
bq_check('死信',$q->stats()['dead']>=1);
$dead=$q->deadLetters();bq_check('死信详情',isset($dead[0]['error']));
bq_check('统计',isset($q->stats()['processed']));
$bad=false;try{new BackpressureQueue(0);}catch(InvalidArgumentException){$bad=true;}bq_check('非法容量拒绝',$bad);
$retry=$q->retryDead((int)$dead[0]['id']);bq_check('死信重投',$retry);
bq_check('容量上限',$q->stats()['capacity']===3);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

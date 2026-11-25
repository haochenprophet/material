<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ic_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '幂等消费者 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE integration_inbox (id INTEGER PRIMARY KEY AUTOINCREMENT, consumer_name TEXT NOT NULL, event_key TEXT NOT NULL, status TEXT DEFAULT 'processing', error TEXT, created_at TEXT, processed_at TEXT, UNIQUE(consumer_name,event_key))");
$consumer=new IdempotentConsumer($pdo);$calls=0;
$first=$consumer->consume('search-indexer','ord:1:paid',function()use(&$calls){$calls++;});
$second=$consumer->consume('search-indexer','ord:1:paid',function()use(&$calls){$calls++;});
ic_check('首次消费执行',$first===true&&$calls===1);
ic_check('重复消费跳过',$second===false&&$calls===1);
ic_check('状态 processed',$consumer->status('search-indexer','ord:1:paid')==='processed');
$failedOnce=false;
try{$consumer->consume('billing','ord:2:paid',function(){throw new RuntimeException('handler failed');});}catch(Throwable){$failedOnce=true;}
ic_check('失败状态 failed',$failedOnce&&$consumer->status('billing','ord:2:paid')==='failed');
$retry=$consumer->consume('billing','ord:2:paid',function()use(&$calls){$calls++;});
ic_check('失败可重试',$retry===true&&$calls===2);
ic_check('不同消费者隔离',$consumer->status('search-indexer','ord:2:paid')===null);
$bad=false;try{$consumer->consume('','x',function(){});}catch(InvalidArgumentException){$bad=true;}
ic_check('空 consumer 拒绝',$bad);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

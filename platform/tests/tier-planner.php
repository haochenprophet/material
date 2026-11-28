<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function tier_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '冷热分层 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY, created_at TEXT)');
$pdo->exec("INSERT INTO sales_order VALUES (1,'2026-11-20'),(2,'2026-06-01'),(3,'2024-01-01')");
$planner=new DataTierPlanner($pdo,30,365);
$r=$planner->classify('sales_order','2026-11-25 12:00:00');
tier_check('热数据',($r['hot_rows']??0)===1);
tier_check('温数据',($r['warm_rows']??0)===1);
tier_check('冷数据',($r['cold_rows']??0)===1);
tier_check('总数',($r['total_rows']??0)===3);
tier_check('不执行',($r['executed']??true)===false);
$all=$planner->classifyAll('2026-11-25 12:00:00');tier_check('批量分层',count($all)>=2);
$bad=false;try{$planner->classify('user','2026-11-25');}catch(InvalidArgumentException){$bad=true;}
tier_check('不允许表拒绝',$bad);
$badDays=false;try{new DataTierPlanner($pdo,30,30);}catch(InvalidArgumentException){$badDays=true;}
tier_check('天数校验',$badDays);
$badNow=false;try{$planner->classify('sales_order','not-a-date');}catch(InvalidArgumentException){$badNow=true;}
tier_check('now 格式校验',$badNow);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

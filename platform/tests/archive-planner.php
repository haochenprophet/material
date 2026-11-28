<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ap_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '分区/归档计划 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY, created_at TEXT)');
$pdo->exec("INSERT INTO sales_order VALUES (1,'2024-01-01'),(2,'2026-01-01'),(3,'2026-06-01')");
$pdo->exec('CREATE TABLE integration_outbox (id INTEGER PRIMARY KEY, created_at TEXT)');
$pdo->exec("INSERT INTO integration_outbox VALUES (1,'2024-01-01')");
$planner=new ArchivePlanner($pdo);
$p=$planner->plan('sales_order','2025-01-01');
ap_check('归档计划',($p['total_rows']??0)===3&&($p['eligible_rows']??0)===1);
ap_check('不执行删除',($p['executed']??true)===false&&($p['requires_human_confirmation']??false)===true);
ap_check('归档表 DDL',str_contains($p['archive_ddl'],'archive_sales_order'));
ap_check('移动 SQL',str_contains($p['move_sql'],'INSERT INTO archive_sales_order'));
ap_check('删除需确认',str_contains($p['delete_sql'],'DELETE FROM sales_order')&&($p['requires_human_confirmation']??false));
$all=$planner->planAll('2025-01-01');
ap_check('批量计划',count($all)>=2);
$bad=false;try{$planner->plan('user','2025-01-01');}catch(InvalidArgumentException){$bad=true;}
ap_check('不允许表拒绝',$bad);
$badDays=false;try{$planner->plan('sales_order','2025-01-01',0);}catch(InvalidArgumentException){$badDays=true;}
ap_check('非法保留天数拒绝',$badDays);
$badCutoff=false;try{$planner->plan('sales_order','not-a-date');}catch(InvalidArgumentException){$badCutoff=true;}
ap_check('非法截止时间拒绝',$badCutoff);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

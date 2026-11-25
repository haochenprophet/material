<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ml_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '迁移账本 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$l=new MigrationLedger($pdo);
$r=$l->run([['version'=>'001','sql'=>'CREATE TABLE t1 (id INTEGER)'],['version'=>'002','sql'=>'CREATE TABLE t2 (id INTEGER)']]);
ml_check('首次迁移',count($r['applied'])===2);
$r2=$l->run([['version'=>'001','sql'=>'CREATE TABLE t1 (id INTEGER)']]);
ml_check('幂等跳过',count($r2['applied'])===0&&$r2['skipped']===['001']);
$bad=false;try{$l->run([['version'=>'001','sql'=>'CREATE TABLE t1 (id INTEGER, x TEXT)']]);}catch(RuntimeException){$bad=true;}ml_check('校验和漂移拒绝',$bad);
ml_check('已应用记录',count($l->applied())===2);
$bad2=false;try{$l->run([['version'=>'','sql'=>'x']]);}catch(InvalidArgumentException){$bad2=true;}ml_check('空版本拒绝',$bad2);
$bad3=false;try{$l->run([['version'=>'003','sql'=>' ']]);}catch(InvalidArgumentException){$bad3=true;}ml_check('空 SQL 拒绝',$bad3);
$r3=$l->run([['version'=>'003','sql'=>'CREATE TABLE t3 (id INTEGER)']]);
ml_check('增量迁移',$r3['applied']===['003']);
ml_check('表已创建',$pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='t3'")->fetchColumn()==='t3');
ml_check('版本排序列',array_column($l->applied(),'version')===['001','002','003']);
$bad4=false;try{$l->run([['version'=>'004','sql'=>'INVALID SQL']]);}catch(Throwable){$bad4=true;}ml_check('失败回滚',$bad4);
$after=$l->applied();ml_check('失败不记账',count($after)===3);
$r4=$l->run([['version'=>'005','sql'=>'CREATE TABLE t5 (id INTEGER)']]);ml_check('失败后可继续',count($r4['applied'])===1);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

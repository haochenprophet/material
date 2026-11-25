<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function rw_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '读写分离 router tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$primary=new PDO('sqlite::memory:');$r1=new PDO('sqlite::memory:');$r2=new PDO('sqlite::memory:');
foreach([$primary,$r1,$r2] as $p){$p->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$p->exec('CREATE TABLE t (id INTEGER PRIMARY KEY, name TEXT)');}
$primary->exec("INSERT INTO t (id,name) VALUES (1,'primary')");
$r1->exec("INSERT INTO t (id,name) VALUES (1,'replica1')");
$r2->exec("INSERT INTO t (id,name) VALUES (1,'replica2')");
$router=new ReadWriteRouter($primary,[$r1,$r2]);
rw_check('SELECT 路由只读', $router->isRead('SELECT * FROM t')===true);
rw_check('INSERT 路由主库', $router->isRead('INSERT INTO t (id) VALUES (2)')===false);
$first=$router->fetchAll('SELECT name FROM t');
$second=$router->fetchAll('SELECT name FROM t');
rw_check('副本轮询', $first[0]['name']==='replica1' && $second[0]['name']==='replica2');
$router->execute('INSERT INTO t (id,name) VALUES (2,\'new\')');
rw_check('写走主库', (int)$primary->query('SELECT COUNT(*) FROM t')->fetchColumn()===2);
rw_check('副本不受写影响', (int)$r1->query('SELECT COUNT(*) FROM t')->fetchColumn()===1);
$onlyPrimary=new ReadWriteRouter($primary,[]);
rw_check('无副本回退主库', $onlyPrimary->read()===$primary);
$v=$router->transaction(fn(PDO $pdo)=> (int)$pdo->query('SELECT COUNT(*) FROM t')->fetchColumn());
rw_check('事务走主库', $v===2);
$bad=false;try{$router->execute('BAD SQL');}catch(Throwable){$bad=true;}
rw_check('SQL 错误抛出', $bad);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

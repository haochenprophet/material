<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function qa_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '查询计划审计 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, seller_org_id INTEGER, status TEXT)');
$auditor=new QueryPlanAuditor($pdo);
$r=$auditor->audit(['SELECT * FROM orders WHERE seller_org_id=1']);
qa_check('审计返回结果',count($r)===1&&isset($r[0]['sql']));
qa_check('无索引提示',($r[0]['key']??'')===''||($r[0]['suggestion']??'')!=='');
$pdo->exec('CREATE INDEX idx_orders_seller ON orders (seller_org_id,status)');
$r2=$auditor->audit(['SELECT * FROM orders WHERE seller_org_id=1']);
qa_check('建索引后可审计',count($r2)===1&&!isset($r2[0]['error']));
qa_check('SQL 原样保存',$r2[0]['sql']==='SELECT * FROM orders WHERE seller_org_id=1');
$bad=$auditor->audit(['SELECT * FROM missing_table']);
qa_check('错误不崩溃',count($bad)===1&&isset($bad[0]['error']));
qa_check('批量审计',count($auditor->audit(['SELECT 1','SELECT 2']))===2);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

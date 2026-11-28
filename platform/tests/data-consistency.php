<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function dc_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '数据一致性校验 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_inventory_lot (id INTEGER PRIMARY KEY,quantity REAL,reserved REAL)');
$pdo->exec('CREATE TABLE sc_inventory_txn (id INTEGER PRIMARY KEY,lot_id INTEGER)');
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY,subtotal REAL,tax REAL,shipping REAL,discount REAL,total REAL,paid_amount REAL,refund_amount REAL)');
$pdo->exec('CREATE TABLE payment (id INTEGER PRIMARY KEY,order_id INTEGER,amount REAL,status TEXT)');
$pdo->exec('CREATE TABLE settlement (id INTEGER PRIMARY KEY,gross_amount REAL,commission REAL,service_fee REAL,refund_amount REAL,net_amount REAL)');
$pdo->exec('CREATE TABLE integration_outbox (id INTEGER PRIMARY KEY,status TEXT,created_at TEXT)');
$pdo->exec('CREATE TABLE integration_inbox (id INTEGER PRIMARY KEY,status TEXT,created_at TEXT)');
$pdo->exec("INSERT INTO sc_inventory_lot VALUES (1,10,10)");
$pdo->exec("INSERT INTO sc_inventory_txn VALUES (1,1)");
$pdo->exec("INSERT INTO sales_order VALUES (1,100,13,0,0,113,113,0)");
$pdo->exec("INSERT INTO payment VALUES (1,1,113,'succeeded')");
$pdo->exec("INSERT INTO settlement VALUES (1,100,5,2,0,93)");
$pdo->exec("INSERT INTO integration_outbox VALUES (1,'published','2026-11-25 21:00:00')");
$pdo->exec("INSERT INTO integration_inbox VALUES (1,'processed','2026-11-25 21:00:00')");
$checker=new DataConsistencyChecker($pdo);
$r=$checker->run();
dc_check('干净数据 ok',$r['ok']===true&&$r['critical']===0);
$pdo->exec("INSERT INTO sc_inventory_lot VALUES (2,5,6)");
$pdo->exec("INSERT INTO sc_inventory_txn VALUES (2,999)");
$pdo->exec("INSERT INTO sales_order VALUES (2,100,13,0,0,999,0,0)");
$pdo->exec("INSERT INTO settlement VALUES (2,100,5,2,0,999)");
$r2=$checker->run();
dc_check('发现 critical',$r2['ok']===false&&$r2['critical']>=3);
$pdo->exec("INSERT INTO integration_outbox VALUES (2,'processing','2000-01-01 00:00:00')");
$r3=$checker->run();
$stuck = 0;
foreach ($r3['checks'] as $c) { if (str_contains((string) $c['name'], 'Outbox') && str_contains((string) $c['name'], 'processing')) { $stuck = (int) $c['count']; } }
dc_check('Outbox 卡死可检测', $stuck >= 1);
$broken = new DataConsistencyChecker(new PDO('sqlite::memory:'));
dc_check('关键检查无法执行时不报 ok', $broken->run()['ok'] === false);
$names=array_column($r2['checks'],'count','name');
dc_check('库存超预留',($names['库存超预留/负数']??0)>=1);
dc_check('流水孤儿',($names['库存流水孤儿']??0)>=1);
dc_check('订单金额不守恒',($names['订单金额不守恒']??0)>=1);
dc_check('结算净额不守恒',($names['结算净额不守恒']??0)>=1);
dc_check('检查项数量',count($r2['checks'])>=8);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

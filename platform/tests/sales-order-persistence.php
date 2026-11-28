<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function so_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '订单持久化 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sales_order (id INTEGER PRIMARY KEY AUTOINCREMENT,uuid TEXT,order_no TEXT UNIQUE,buyer_org_id INTEGER,buyer_user_id INTEGER,seller_org_id INTEGER,status TEXT,currency TEXT,subtotal REAL,tax REAL,shipping REAL,discount REAL,total REAL,remark TEXT)");
$pdo->exec("CREATE TABLE sales_order_line (id INTEGER PRIMARY KEY AUTOINCREMENT,order_id INTEGER,line_no INTEGER,material_id INTEGER,listing_id INTEGER,qty REAL,unit_price REAL,tax_rate REAL,amount REAL,status TEXT)");
$r=new PdoSalesOrderRepository($pdo);
$o=$r->create(1,2,3,[['material_id'=>10,'qty'=>2,'unit_price'=>100],['material_id'=>11,'qty'=>1,'unit_price'=>50,'tax_rate'=>0]],'CNY',10,5,'test');
so_check('创建订单',$o['order_no']!==''&&$o['total']===281.0);
$f=$r->find($o['order_no']);
so_check('查询订单',$f['total']==281.0&&count($f['lines'])===2);
so_check('订单状态',$f['status']==='pending_payment');
$r->updateStatus($o['order_no'],'paid');
so_check('状态更新',$r->find($o['order_no'])['status']==='paid');
$bad=false;try{$r->create(1,2,3,[]);}catch(InvalidArgumentException){$bad=true;}so_check('空订单拒绝',$bad);
$bad2=false;try{$r->create(0,2,3,[['material_id'=>1,'qty'=>1,'unit_price'=>1]]);}catch(InvalidArgumentException){$bad2=true;}so_check('非法组织拒绝',$bad2);
$bad3=false;try{$r->create(1,2,3,[['material_id'=>1,'qty'=>0,'unit_price'=>1]]);}catch(InvalidArgumentException){$bad3=true;}so_check('零数量拒绝',$bad3);
$bad4=false;try{$r->updateStatus($o['order_no'],'bad');}catch(InvalidArgumentException){$bad4=true;}so_check('非法状态拒绝',$bad4);
$bad5=false;try{$r->updateStatus('NOEXIST','paid');}catch(RuntimeException){$bad5=true;}so_check('不存在拒绝',$bad5);
$bad6=false;try{$r->create(1,2,3,[['material_id'=>1,'qty'=>1,'unit_price'=>1]],'CNY',-1);}catch(InvalidArgumentException){$bad6=true;}so_check('负运费拒绝',$bad6);
$zero=$r->create(1,null,3,[['material_id'=>2,'qty'=>3,'unit_price'=>0]],'CNY',0,0);
so_check('零元订单',$zero['total']===0.0);
so_check('税务计算',$r->find($o['order_no'])['tax']===26.0);
so_check('订单行金额',$r->find($o['order_no'])['lines'][0]['amount']===200.0);
$dupConflict=false;try{$r->create(1,2,3,[['material_id'=>10,'qty'=>1,'unit_price'=>1]],'CNY',0,0,null,$o['order_no']);}catch(PDOException){}catch(RuntimeException){$dupConflict=true;}
so_check('订单号冲突映射为业务异常',$dupConflict);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

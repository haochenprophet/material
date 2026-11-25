<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ir_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '库存预占 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE stock_balance (material_id INTEGER,warehouse_id INTEGER,lot_id INTEGER DEFAULT 0,on_hand REAL,reserved REAL DEFAULT 0,PRIMARY KEY(material_id,warehouse_id,lot_id))");
$pdo->exec("CREATE TABLE stock_reservation (id INTEGER PRIMARY KEY AUTOINCREMENT,material_id INTEGER,warehouse_id INTEGER,lot_id INTEGER,qty REAL,ref_type TEXT,ref_id TEXT,line_no INTEGER,status TEXT,expires_at TEXT)");
$pdo->exec("INSERT INTO stock_balance (material_id,warehouse_id,lot_id,on_hand,reserved) VALUES (1,1,0,100,0)");
$r=new PdoInventoryReservationRepository($pdo);
$id=$r->reserve(1,1,0,30,'order','O1');
ir_check('创建预占',$id>0);
$row=$pdo->query('SELECT reserved FROM stock_balance WHERE material_id=1')->fetch(PDO::FETCH_ASSOC);
ir_check('预留增加',$row['reserved']===30.0);
$bad=false;try{$r->reserve(1,1,0,80,'order','O2');}catch(RuntimeException){$bad=true;}ir_check('超可用拒绝',$bad);
$r->release($id);
$row=$pdo->query('SELECT reserved FROM stock_balance WHERE material_id=1')->fetch(PDO::FETCH_ASSOC);
ir_check('释放回滚',$row['reserved']===0.0);
$bad2=false;try{$r->release($id);}catch(RuntimeException){$bad2=true;}ir_check('重复释放拒绝',$bad2);
$id2=$r->reserve(1,1,0,20,'order','O3');
$r->consume($id2);
$row=$pdo->query('SELECT on_hand,reserved FROM stock_balance WHERE material_id=1')->fetch(PDO::FETCH_ASSOC);
ir_check('消耗扣减',$row['on_hand']===80.0&&$row['reserved']===0.0);
$bad3=false;try{$r->reserve(9,1,0,1,'x','y');}catch(RuntimeException){$bad3=true;}ir_check('无库存拒绝',$bad3);
$bad4=false;try{$r->reserve(1,1,0,0,'x','y');}catch(InvalidArgumentException){$bad4=true;}ir_check('零数量拒绝',$bad4);
$bad5=false;try{$r->reserve(1,1,0,1,'','y');}catch(InvalidArgumentException){$bad5=true;}ir_check('空引用拒绝',$bad5);
ir_check('状态 active',$pdo->query('SELECT status FROM stock_reservation WHERE id='.$id)->fetchColumn()==='released');
ir_check('消耗状态',$pdo->query('SELECT status FROM stock_reservation WHERE id='.$id2)->fetchColumn()==='consumed');
$id3=$r->reserve(1,1,0,80,'order','O4');
ir_check('边界预占',$id3>0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

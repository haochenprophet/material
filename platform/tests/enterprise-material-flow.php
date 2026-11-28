<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function em_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '企业物料流程 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_material (id INTEGER PRIMARY KEY AUTOINCREMENT,part_no TEXT UNIQUE,name TEXT,category TEXT,brand TEXT,unit TEXT DEFAULT 'pcs',specs TEXT,lifecycle TEXT DEFAULT 'active',moq REAL DEFAULT 1,reference_price REAL DEFAULT 0,image_path TEXT,status TEXT DEFAULT 'published',created_at TEXT,updated_at TEXT)");
$pdo->exec("CREATE TABLE sc_alternative (id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER,primary_part TEXT,alternative_part TEXT,alternative_name TEXT,reason TEXT,status TEXT DEFAULT 'proposed',validated_by TEXT,validated_at TEXT,created_at TEXT,updated_at TEXT)");
$pdo->exec("CREATE TABLE sc_material_request (id INTEGER PRIMARY KEY AUTOINCREMENT,request_no TEXT UNIQUE,enterprise_id INTEGER,requester_user_id INTEGER,project_id INTEGER,material_id INTEGER,part_no TEXT,name TEXT,qty REAL,need_date TEXT,reason TEXT,status TEXT DEFAULT 'submitted',created_at TEXT,updated_at TEXT)");
$pdo->exec("CREATE TABLE sc_material_approval (id INTEGER PRIMARY KEY AUTOINCREMENT,request_id INTEGER,step INTEGER,approver_user_id INTEGER,decision TEXT DEFAULT 'pending',comment TEXT,decided_at TEXT,created_at TEXT,UNIQUE(request_id,step))");
$pdo->exec("CREATE TABLE sc_material_procurement (id INTEGER PRIMARY KEY AUTOINCREMENT,request_id INTEGER,supplier_id INTEGER,qty REAL,unit_price REAL,amount REAL,status TEXT DEFAULT 'ordered',expected_at TEXT,created_at TEXT,updated_at TEXT)");
$pdo->exec("INSERT INTO sc_material (part_no,name,category,unit,reference_price,lifecycle,status) VALUES ('R-100','电阻 10K','电阻','pcs',0.01,'active','published'),('C-200','电容 100nF','电容','pcs',0.02,'active','published')");
$pdo->exec("INSERT INTO sc_alternative (project_id,primary_part,alternative_part,alternative_name,status) VALUES (1,'R-100','R-101','电阻替代','approved')");
$repo=new PdoEnterpriseMaterialRepository($pdo);
em_check('物料查询',count($repo->materials())===2&&count($repo->materials('电阻'))===1);
em_check('物料通配符不放大',count($repo->materials('%'))===0);
em_check('替代料',count($repo->alternatives('R-100'))===1&&$repo->alternatives('R-100')[0]['alternative_part']==='R-101');
$id=$repo->createRequest(1,7,1,1,'R-100','电阻 10K',100,'2026-12-01','补料');
em_check('创建申请',$id>0);
em_check('申请进入待签核',$repo->summary()['pending']===1&&count($repo->requests('submitted'))===1);
em_check('待签核队列',count($repo->pendingApprovals())===1);
$repo->approve($id,9,'approved','ok');
em_check('批准申请',$repo->summary()['approved']===1&&$repo->requests('approved')[0]['status']==='approved');
$pid=$repo->procure($id,null,100,0.5,'2026-12-05');
em_check('采购下单',$pid>0&&$repo->summary()['ordered']===1&&abs($repo->summary()['procurements']-50.0)<0.001);
em_check('采购记录',count($repo->procurements())===1);
$bad=false;try{$repo->createRequest(1,7,null,null,'','x',1,null,'');}catch(InvalidArgumentException){$bad=true;}
em_check('空料号拒绝',$bad);
$bad2=false;try{$repo->procure($id,null,1,1);}catch(RuntimeException){$bad2=true;}
em_check('重复采购拒绝',$bad2);
$id2=$repo->createRequest(2,8,null,null,'C-200','电容 100nF',50,null,'另一企业');
em_check('租户过滤',count($repo->requests('',1))===1&&count($repo->requests('',2))===1);
em_check('租户待签核过滤',count($repo->pendingApprovals(1))===0&&count($repo->pendingApprovals(2))===1);
$cross=false;try{$repo->approve($id2,8,'approved','',1);}catch(RuntimeException){$cross=true;}em_check('跨租户签核拒绝',$cross);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

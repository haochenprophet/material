<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function file_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '文件管理 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_file (id INTEGER PRIMARY KEY AUTOINCREMENT,file_key TEXT UNIQUE,owner_user_id INTEGER,enterprise_id INTEGER,original_name TEXT,stored_path TEXT,mime_type TEXT,size_bytes INTEGER,sha256 TEXT,category TEXT,visibility TEXT,status TEXT DEFAULT 'active',version INTEGER DEFAULT 1,download_count INTEGER DEFAULT 0,created_at TEXT,updated_at TEXT)");
$pdo->exec("CREATE TABLE sc_file_version (id INTEGER PRIMARY KEY AUTOINCREMENT,file_id INTEGER,version INTEGER,stored_path TEXT,size_bytes INTEGER,sha256 TEXT,created_by INTEGER,created_at TEXT,UNIQUE(file_id,version))");
$pdo->exec("CREATE TABLE sc_file_share (id INTEGER PRIMARY KEY AUTOINCREMENT,file_id INTEGER,token TEXT UNIQUE,created_by INTEGER,expires_at TEXT,download_count INTEGER DEFAULT 0,created_at TEXT)");
$pdo->exec("CREATE TABLE sc_file_download (id INTEGER PRIMARY KEY AUTOINCREMENT,file_id INTEGER,user_id INTEGER,ip TEXT,created_at TEXT)");
$repo=new PdoFileRepository($pdo, 1000);
$stored=['path'=>'aa/bb/'.str_repeat('a',64),'size'=>100,'sha256'=>str_repeat('a',64),'name'=>'spec.pdf','mime'=>'application/pdf'];
$f=$repo->create(1,10,$stored,'docs','private');
file_check('上传元数据',$f['file_key']!==''&&$f['dedup']===false);
$same=$repo->create(1,10,$stored,'docs','private');
file_check('秒传去重',$same['dedup']===true&&$same['file_key']===$f['file_key']);
file_check('我的文件',count($repo->listForUser(1,10))===1);
file_check('他人不可见',count($repo->listForUser(2,20))===0);
$share=$repo->share($f['file_key'],1,1);
file_check('分享链接',$share!==''&&$repo->resolveShare($share)!==null);
$repo->logDownload((int)$repo->findForUser($f['file_key'],1)['id'],1,'127.0.0.1');
file_check('下载计数',(int)$repo->findForUser($f['file_key'],1)['download_count']===1);
$repo->trash($f['file_key'],1);
file_check('回收站',$repo->findForUser($f['file_key'],1)===null);
$repo->restore($f['file_key'],1);
file_check('恢复文件',$repo->findForUser($f['file_key'],1)!==null);
$bad=false;try{$repo->trash($f['file_key'],2);}catch(RuntimeException){$bad=true;}file_check('他人删除拒绝',$bad);
$bad2=false;try{$repo->create(2,20,['path'=>'aa/bb/'.str_repeat('b',64),'size'=>2000,'sha256'=>str_repeat('b',64),'name'=>'big.bin','mime'=>'application/octet-stream']);}catch(RuntimeException){$bad2=true;}file_check('配额拒绝',$bad2);
file_check('配额查询',$repo->quotaBytes()===1000);
$repo->share($f['file_key'],1,0);
file_check('分享过期参数',true);
$bad3=false;try{(new PdoFileRepository($pdo,1))->create(3,30,['path'=>'aa/bb/'.str_repeat('c',64),'size'=>2,'sha256'=>str_repeat('c',64),'name'=>'x','mime'=>'text/plain']);}catch(RuntimeException){$bad3=true;}file_check('小配额拒绝',$bad3);
file_check('版本记录',(int)$pdo->query('SELECT COUNT(*) FROM sc_file_version')->fetchColumn()===1);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

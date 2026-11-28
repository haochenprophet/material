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
$pdo->exec("CREATE TABLE sc_file_object_link (id INTEGER PRIMARY KEY AUTOINCREMENT,file_id INTEGER,object_type TEXT,object_id TEXT,object_label TEXT,object_url TEXT,link_role TEXT,is_primary INTEGER DEFAULT 0,sort INTEGER DEFAULT 0,created_by INTEGER,created_at TEXT,updated_at TEXT,unlinked_at TEXT,UNIQUE(file_id,object_type,object_id,link_role))");
$pdo->exec("CREATE TABLE sc_enterprise_member (id INTEGER PRIMARY KEY AUTOINCREMENT,enterprise_id INTEGER,user_id INTEGER,member_role TEXT DEFAULT 'owner',status TEXT DEFAULT 'active')");
$pdo->exec("INSERT INTO sc_enterprise_member (enterprise_id,user_id,status) VALUES (10,1,'active')");
$repo=new PdoFileRepository($pdo, 1000);
/** 内容寻址不变量：path 必须由 sha256 推导。 */
$stored=function(string $seed,int $size=100,string $name='spec.pdf',string $mime='application/pdf'):array{
    $sha=str_repeat($seed,64);
    return ['path'=>substr($sha,0,2).'/'.substr($sha,2,2).'/'.$sha,'size'=>$size,'sha256'=>$sha,'name'=>$name,'mime'=>$mime];
};
$f=$repo->create(1,10,$stored('a'),'docs','private');
file_check('上传元数据',$f['file_key']!==''&&$f['dedup']===false&&(int)$f['id']>0);
$same=$repo->create(1,10,$stored('a'),'docs','private');
file_check('秒传去重',$same['dedup']===true&&$same['file_key']===$f['file_key']);
file_check('我的文件',count($repo->listForOwner(1))===1);
file_check('我的文件/可见文件口径一致',count($repo->listForUser(1,10))===1);
file_check('他人不可见',count($repo->listForUser(2,20))===0);
if ($repo->findOwned($f['file_key'],1)===null) { file_check('所有者可定位',false); } else { file_check('所有者可定位',true); }
$linkId=$repo->linkObject((int)$f['id'],'material','123','datasheet',true,0,1,'物料 A','/p/123');
file_check('文件关联对象',$linkId>0&&count($repo->filesForObject('material','123',1,10))===1&&$repo->filesForObject('material','123',1,10)[0]['link_role']==='datasheet');
$linkAgain=$repo->linkObject((int)$f['id'],'material','123','datasheet',true,0,1,'物料 A','/p/123');
file_check('重复关联返回既有 id',$linkAgain===$linkId);
$badLink=false;try{$repo->linkObject((int)$f['id'],'material','123','attachment',false,0,1,'x','javascript:alert(1)');}catch(InvalidArgumentException){$badLink=true;}
file_check('关联地址协议校验',$badLink);
$badId=false;try{$repo->linkObject((int)$f['id'],'material','123abc','attachment');}catch(InvalidArgumentException){$badId=true;}
file_check('物料关联 ID 数字校验',$badId);
file_check('关联对象不可跨权限暴露',count($repo->filesForObject('material','123',2,20))===0);
file_check('文件反查对象',count($repo->objectsForFile((int)$f['id']))===1&&$repo->objectsForFile((int)$f['id'])[0]['object_url']==='/p/123');
$repo->unlinkObject((int)$f['id'],'material','123');
file_check('关联软移除',count($repo->objectsForFile((int)$f['id']))===0);
file_check('文件关联类型与角色',FileLinkPolicy::objectType('material')==='material'&&FileLinkPolicy::role('datasheet')==='datasheet'&&FilePolicy::categoryLabel('material')==='物料文件');
$share=$repo->share($f['file_key'],1,1);
file_check('分享链接',$share!==''&&preg_match('/^[a-f0-9]{32}$/',$share)===1&&$repo->resolveShare($share)!==null);
$access=$repo->findShareAccess($share);
file_check('分享访问记录',is_array($access)&&isset($access['share_id'],$access['file'])&&(int)$access['share_id']>0);
$repo->logDownload((int)$repo->findForUser($f['file_key'],1)['id'],1,'127.0.0.1');
file_check('下载计数',(int)$repo->findForUser($f['file_key'],1)['download_count']===1);
$repo->logDownload((int)$repo->findForUser($f['file_key'],1)['id'],null,'127.0.0.1',(int)$access['share_id']);
file_check('分享下载计数',(int)$pdo->query('SELECT download_count FROM sc_file_share WHERE token='.$pdo->quote($share))->fetchColumn()===1);
file_check('分享下载审计含匿名行',(int)$pdo->query('SELECT COUNT(*) FROM sc_file_download WHERE user_id IS NULL')->fetchColumn()===1);
$repo->trash($f['file_key'],1);
file_check('回收站',$repo->findForUser($f['file_key'],1)===null);
file_check('回收站列表',count($repo->listTrashed(1))===1);
file_check('回收站文件仍占配额',$repo->usedBytes(1)===100);
file_check('active 口径排除回收站',$repo->usedBytes(1,false)===0);
$repo->trash($f['file_key'],1);
file_check('重复移入回收站幂等',true);
$repo->restore($f['file_key'],1);
file_check('恢复文件',$repo->findForUser($f['file_key'],1)!==null);
file_check('恢复后回到我的文件',count($repo->listForOwner(1))===1);
file_check('回收站已空',count($repo->listTrashed(1))===0);
$restoreMissing=false;try{$repo->restore('ffffffffffffffffffffffffffffffff',1);}catch(RuntimeException){$restoreMissing=true;}
file_check('恢复不存在文件拒绝',$restoreMissing);
$bad=false;try{$repo->trash($f['file_key'],2);}catch(RuntimeException){$bad=true;}file_check('他人删除拒绝',$bad);
$badShare=false;try{$repo->share($f['file_key'],2);}catch(RuntimeException){$badShare=true;}file_check('非所有者不可分享',$badShare);
$revoked=$repo->revokeSharesForFile($f['file_key'],1);
file_check('撤销分享',$revoked===1&&$repo->resolveShare($share)===null);
file_check('撤销后可再次分享',$repo->share($f['file_key'],1,1)!=='');
$bad2=false;try{$repo->create(2,20,$stored('b',2000));}catch(RuntimeException){$bad2=true;}file_check('配额拒绝',$bad2);
file_check('配额查询',$repo->quotaBytes()===1000);
$repo->share($f['file_key'],1,0);
file_check('分享过期参数',true);
$bad3=false;try{(new PdoFileRepository($pdo,1))->create(3,30,$stored('c',2));}catch(RuntimeException){$bad3=true;}file_check('小配额拒绝',$bad3);
file_check('版本记录',(int)$pdo->query('SELECT COUNT(*) FROM sc_file_version')->fetchColumn()===1);
/* 元数据不变量：路径必须由哈希推导，MIME 不得含头注入字符，大小必须有效。 */
$badPath=false;try{$repo->create(1,10,['path'=>'aa/bb/'.str_repeat('d',64),'size'=>10,'sha256'=>str_repeat('d',64),'name'=>'x.pdf','mime'=>'application/pdf']);}catch(InvalidArgumentException){$badPath=true;}
file_check('路径与哈希不一致拒绝',$badPath);
$badMime=false;try{$repo->create(1,10,['path'=>'ee/ee/'.str_repeat('e',64),'size'=>10,'sha256'=>str_repeat('e',64),'name'=>'x.pdf','mime'=>"application/pdf\r\nX-Injected: 1"]);}catch(InvalidArgumentException){$badMime=true;}
file_check('MIME 头注入拒绝',$badMime);
$badSize=false;try{$repo->create(1,10,$stored('f',0));}catch(InvalidArgumentException){$badSize=true;}
file_check('零字节拒绝',$badSize);
$badVisibility=false;try{$repo->create(1,10,$stored('0'),'general','world');}catch(InvalidArgumentException){$badVisibility=true;}
file_check('可见性白名单',$badVisibility);
$catFile=$repo->create(1,10,$stored('1'),'../../etc','private');
$cat=$pdo->query('SELECT category FROM sc_file WHERE file_key='.$pdo->quote($catFile['file_key']))->fetchColumn();
file_check('分类归一化',$cat==='general');
/* 租户可见性：同企业可见、跨企业不可见；列表不混入自己的文件。 */
$tenant=$repo->create(1,10,$stored('2',120),'docs','tenant');
file_check('同企业可见',count($repo->listSharedWithUser(2,10))>=1&&$repo->findForUser($tenant['file_key'],2,10)!==null);
file_check('跨企业不可见',$repo->findForUser($tenant['file_key'],3,30)===null&&!in_array($tenant['file_key'],array_column($repo->listSharedWithUser(3,30),'file_key'),true));
file_check('共享列表不含自己',!in_array($tenant['file_key'],array_column($repo->listSharedWithUser(1,10),'file_key'),true));
$public=$repo->create(1,10,$stored('3',130),'docs','public');
file_check('公开文件他人可见',$repo->findForUser($public['file_key'],4,40)!==null);
file_check('公开文件进共享列表',in_array($public['file_key'],array_column($repo->listSharedWithUser(4,40),'file_key'),true));
file_check('所有者列表不含他人公开文件',!in_array($public['file_key'],array_column($repo->listForOwner(4),'file_key'),true));
/* 回收站占配额：900 + 200 > 1000 必须拒绝。 */
$quotaRepo=new PdoFileRepository($pdo,1000);
$big=$quotaRepo->create(5,50,$stored('4',900));
$quotaRepo->trash($big['file_key'],5);
$quotaBlocked=false;try{$quotaRepo->create(5,50,$stored('5',200));}catch(RuntimeException){$quotaBlocked=true;}
file_check('回收站占用配额',$quotaBlocked===true);
$quotaRepo->restore($big['file_key'],5);
$dedupRepo=new PdoFileRepository($pdo,1000);
$dedupRepo->create(6,60,$stored('9',100));
$dedupRepo->create(6,60,$stored('9',100));
file_check('秒传不重复占配额',$dedupRepo->usedBytes(6)===100);
/* 概览与策略边界 */
$summary=$repo->summary(1);
file_check('概览统计',(int)$summary['active_files']===4&&(int)$summary['trashed_files']===0&&(int)$summary['active_bytes']>0);
file_check('概览计数与列表一致',(int)$summary['active_files']===count($repo->listForOwner(1)));
file_check('企业归属解析',$repo->enterpriseIdForUser(1)===10&&$repo->enterpriseIdForUser(99)===null);
file_check('分页上限',FilePolicy::clampLimit(99999)===FilePolicy::MAX_PAGE_LIMIT&&FilePolicy::clampLimit(0)===1);
file_check('分享时长限制',FilePolicy::clampShareTtl(0)===1&&FilePolicy::clampShareTtl(999)===FilePolicy::MAX_SHARE_TTL_HOURS);
file_check('策略与存储一致',FilePolicy::MAX_BYTES===52428800&&FilePolicy::DEFAULT_QUOTA_BYTES===1073741824);
file_check('上传 accept 白名单',str_contains(FilePolicy::acceptAttribute(),'.pdf')&&!str_contains(FilePolicy::acceptAttribute(),'.php'));
/* 预览类型与策略 */
file_check('预览类型识别',FilePolicy::previewKind('a.csv','text/csv')==='csv'&&FilePolicy::previewKind('a.png','image/png')==='image'&&FilePolicy::previewKind('a.pdf','application/pdf')==='pdf'&&FilePolicy::previewKind('a.zip','application/zip')==='other');
file_check('可编辑类型',FilePolicy::isEditable('a.csv','text/csv')&&FilePolicy::isEditable('a.txt','text/plain')&&!FilePolicy::isEditable('a.pdf','application/pdf')&&!FilePolicy::isEditable('a.csv','text/html'));
file_check('内联白名单',FilePolicy::isInlineMime('image/png')&&FilePolicy::isInlineMime('text/csv')&&!FilePolicy::isInlineMime('text/html')&&!FilePolicy::isInlineMime('application/zip'));
file_check('扩展名解析',FilePolicy::extensionOf('报价单.CSV')==='csv'&&FilePolicy::extensionOf('noext')==='');
/* 文本/CSV 预览解析 */
$tp=FilePreview::text("a,b\n1,2\n");
file_check('文本预览', $tp['ok']&&$tp['lines']===3&&$tp['text']==="a,b\n1,2\n");
$bom=FilePreview::text("\xEF\xBB\xBFhello");
file_check('BOM 去除',$bom['ok']&&$bom['text']==='hello');
$bin=FilePreview::text("abc\0def");
file_check('二进制拒绝',$bin['ok']===false&&$bin['reason']==='binary');
$cp=FilePreview::csv("mpn,qty\nA,1\nB,2\n");
file_check('CSV 解析',$cp['header']===['mpn','qty']&&count($cp['rows'])===2&&$cp['rows'][1]===['B','2']);
$many="h\n".str_repeat("x\n",205);
$cpt=FilePreview::csv($many);
file_check('CSV 行数截断',$cpt['truncated']===true&&count($cpt['rows'])===FilePreview::MAX_CSV_ROWS);
file_check('短哈希展示',mb_strlen(FilePreview::shortSha(str_repeat('a',64)))===13);
/* 在线编辑：版本追加、并发基线、权限与配额 */
$verRepo=new PdoFileRepository($pdo,1000);
$vfile=$verRepo->create(7,70,$stored('7',50),'docs','private');
$vres=$verRepo->addVersion($vfile['file_key'],7,$stored('8',60),str_repeat('7',64));
file_check('编辑保存追加版本',$vres['version']===2&&$vres['sha256']===str_repeat('8',64));
$vrow=$pdo->query('SELECT * FROM sc_file WHERE file_key='.$pdo->quote($vfile['file_key']))->fetch();
file_check('编辑更新哈希与大小',$vrow['sha256']===str_repeat('8',64)&&(int)$vrow['size_bytes']===60&&(int)$vrow['version']===2);
$vers=$verRepo->versionsForFile($vfile['file_key'],7);
file_check('版本历史倒序',count($vers)===2&&(int)$vers[0]['version']===2&&(int)$vers[1]['version']===1);
$staleVersion=false;try{$verRepo->addVersion($vfile['file_key'],7,$stored('9',10),str_repeat('7',64));}catch(RuntimeException){$staleVersion=true;}
file_check('并发基线拒绝',$staleVersion);
$sameContent=false;try{$verRepo->addVersion($vfile['file_key'],7,$stored('8',60),str_repeat('8',64));}catch(RuntimeException){$sameContent=true;}
file_check('无变更拒绝',$sameContent);
$noBaseline=false;try{$verRepo->addVersion($vfile['file_key'],7,$stored('9',10),'');}catch(InvalidArgumentException){$noBaseline=true;}
file_check('缺基线拒绝',$noBaseline);
$otherEdit=false;try{$verRepo->addVersion($vfile['file_key'],8,$stored('9',10),str_repeat('8',64));}catch(RuntimeException){$otherEdit=true;}
file_check('非所有者编辑拒绝',$otherEdit);
$verRepo->trash($vfile['file_key'],7);
$trashedEdit=false;try{$verRepo->addVersion($vfile['file_key'],7,$stored('9',10),str_repeat('8',64));}catch(RuntimeException){$trashedEdit=true;}
file_check('回收站不可编辑',$trashedEdit);
$verRepo->restore($vfile['file_key'],7);
$vfileId=(int)$pdo->query('SELECT id FROM sc_file WHERE file_key='.$pdo->quote($vfile['file_key']))->fetchColumn();
$pdo->exec('INSERT INTO sc_file_version (file_id,version,stored_path,size_bytes,sha256,created_by) VALUES ('.(int)$vfileId.',3,'.$pdo->quote(str_repeat('a',64)).',10,'.$pdo->quote(str_repeat('a',64)).',7)');
$versionConflict=false;try{$verRepo->addVersion($vfile['file_key'],7,$stored('b',20),str_repeat('8',64));}catch(PDOException){}catch(RuntimeException){$versionConflict=true;}
file_check('版本冲突映射为业务异常',$versionConflict);
$bigRow=$pdo->query('SELECT sha256 FROM sc_file WHERE file_key='.$pdo->quote($big['file_key']))->fetchColumn();
$quotaEdit=false;try{$quotaRepo->addVersion($big['file_key'],5,$stored('a',1050),(string)$bigRow);}catch(RuntimeException){$quotaEdit=true;}
file_check('编辑后配额校验',$quotaEdit);
/* 服务端内容写入（在线编辑存储层） */
$fsRoot=STORAGE_PATH.'/e2e/file-store-'.getmypid().'-'.bin2hex(random_bytes(3));
$fs=new LocalFileStorage($fsRoot);
$cs='a,b'.PHP_EOL.'1,2'.PHP_EOL;
$put=$fs->storeContents($cs,'csv');
file_check('内容寻址写入',$put['sha256']===hash('sha256',$cs)&&$put['path']===substr($put['sha256'],0,2).'/'.substr($put['sha256'],2,2).'/'.$put['sha256']);
file_check('内容回读一致',$fs->readContents($put['path'])===$cs);
$nulRejected=false;try{$fs->storeContents("a\0b",'csv');}catch(InvalidArgumentException){$nulRejected=true;}
file_check('NUL 内容拒绝',$nulRejected);
$extRejected=false;try{$fs->storeContents('<?php','php');}catch(InvalidArgumentException){$extRejected=true;}
file_check('非白名单内容类型拒绝',$extRejected);
$readLimit=false;try{$fs->readContents($put['path'],3);}catch(RuntimeException){$readLimit=true;}
file_check('读取上限',$readLimit);
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fsRoot,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $item){$item->isDir()?@rmdir($item->getPathname()):@unlink($item->getPathname());}
@rmdir($fsRoot);
$routerSrc=(string)file_get_contents(dirname(__DIR__).'/app/Router.php');
$viewSrc=(string)file_get_contents(dirname(__DIR__).'/views/pages/file-view.php');
file_check('文件关联撤销路由',str_contains($routerSrc,"'/files/unlink'")&&str_contains($routerSrc,'file.unlink'));
file_check('文件关联撤销入口',$viewSrc!==''&&str_contains($viewSrc,'/files/unlink')&&str_contains($viewSrc,'撤销关联'));
$unsafe=$repo->create(6,60,$stored('b',100,"evil\r\nInjected.pdf"),'docs','private');
$unsafeName=(string)$pdo->query('SELECT original_name FROM sc_file WHERE id='.(int)$unsafe['id'])->fetchColumn();
file_check('文件名去除控制字符',!str_contains($unsafeName,"\r")&&!str_contains($unsafeName,"\n")&&str_contains($unsafeName,'evil'));
$pdo2=new PDO('sqlite::memory:');$pdo2->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo2->exec('CREATE TABLE sc_file (id INTEGER PRIMARY KEY,download_count INTEGER DEFAULT 0)');
$pdo2->exec('CREATE TABLE sc_file_download (id INTEGER PRIMARY KEY AUTOINCREMENT,file_id INTEGER,user_id INTEGER,ip TEXT)');
$pdo2->exec('INSERT INTO sc_file (id,download_count) VALUES (1,0)');
$repo2=new PdoFileRepository($pdo2,1000);
try{$repo2->logDownload(1,1,'127.0.0.1',99);}catch(Throwable){}
file_check('下载审计原子回滚',(int)$pdo2->query('SELECT COUNT(*) FROM sc_file_download')->fetchColumn()===0&&(int)$pdo2->query('SELECT download_count FROM sc_file WHERE id=1')->fetchColumn()===0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function scp_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'Search cache prune tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$dir=sys_get_temp_dir().'/dsh-prune-'.bin2hex(random_bytes(4));
$cache=new FileSearchCache($dir);
$key=SearchCachePolicy::key(['q'=>'prune','surface'=>'search','role'=>'public']);
$cache->set($key,['items'=>[]],60,['surface'=>'search']);
$file=$dir.'/'.sha1($key).'.json';
$data=json_decode((string)file_get_contents($file),true);
$data['expires_at']=time()-1;
file_put_contents($file,json_encode($data,JSON_UNESCAPED_UNICODE));
$lockDir=$dir.'/locks';@mkdir($lockDir,0775,true);
$lockFile=$lockDir.'/'.hash('sha256',$key).'.lock';file_put_contents($lockFile,'');
$dry=$cache->pruneExpired(10,false);
scp_check('dry-run 不删除',$dry['candidates']===1&&$dry['deleted']===0&&is_file($file));
$result=$cache->pruneExpired(10,true);
scp_check('已过期文件删除',$result['deleted']===1&&!is_file($file));
scp_check('锁文件同步清理',$result['locks_deleted']===1&&!is_file($lockFile));
foreach(glob($dir.'/*')?:[] as $f){@unlink($f);}@rmdir($dir);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

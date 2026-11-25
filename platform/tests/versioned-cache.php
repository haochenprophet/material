<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function cache_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '版本化缓存 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'dsh-cache-'.bin2hex(random_bytes(4));
$now=1000;$calls=0;
$cache=new VersionedCache($dir,function()use(&$now){return $now;});
$v1=$cache->remember('enterprise:1',function()use(&$calls){$calls++;return ['name'=>'A'];},60);
$v2=$cache->remember('enterprise:1',function()use(&$calls){$calls++;return ['name'=>'B'];},60);
cache_check('首次/命中',$v1===$v2&&$calls===1);
$cache->invalidate('enterprise:1');
$v3=$cache->remember('enterprise:1',function()use(&$calls){$calls++;return ['name'=>'C'];},60);
cache_check('失效后重载',$v3['name']==='C'&&$calls===2);
$now+=61;
$v4=$cache->remember('enterprise:1',function()use(&$calls){$calls++;return ['name'=>'D'];},60);
cache_check('TTL 过期',$v4['name']==='D'&&$calls===3);
$cache->forget('enterprise:1');
$v5=$cache->remember('enterprise:1',function()use(&$calls){$calls++;return ['name'=>'E'];},60);
cache_check('forget 后重载',$v5['name']==='E'&&$calls===4);
$cache->remember('k2',fn()=>42,60);
cache_check('版本文件存在',is_file($dir.DIRECTORY_SEPARATOR.hash('sha256','enterprise:1').'.version'));
$bad=false;try{$cache->remember('x',fn()=>1,0);}catch(InvalidArgumentException){$bad=true;}
cache_check('TTL 校验',$bad);
cache_check('目录可用',is_dir($dir));
cache_check('不同 key 隔离',$cache->remember('k3',fn()=>99,60)===99);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;
foreach(glob($dir.DIRECTORY_SEPARATOR.'*')?:[] as $f){@unlink($f);}@rmdir($dir);
exit($fail===0?0:1);

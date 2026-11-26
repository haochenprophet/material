<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function src_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'Search result cache tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$dir=sys_get_temp_dir().'/dsh-search-cache-'.bin2hex(random_bytes(4));
$calls=0;
$cache=new SearchResultCache($dir);
$query=['q'=>'电阻 0603','filters'=>['stock'=>'in'],'surface'=>'search','role'=>'public'];
$first=$cache->remember($query,function()use(&$calls){$calls++;return ['items'=>[['id'=>1]],'total'=>1];});
$second=$cache->remember($query,function()use(&$calls){$calls++;return ['items'=>[['id'=>2]],'total'=>1];});
src_check('首次写入',($first['total']??0)===1);
src_check('二次命中',($second['items'][0]['id']??0)===1);
src_check('loader 只调用一次',$calls===1);
$other=$cache->remember(['q'=>'电阻 0603','filters'=>['stock'=>'out'],'surface'=>'search','role'=>'public'],function()use(&$calls){$calls++;return ['items'=>[['id'=>3]],'total'=>1];});
src_check('筛选不同 key 隔离',($other['items'][0]['id']??0)===3 && $calls===2);
$empty=$cache->remember(['q'=>'none','filters'=>[],'surface'=>'search','role'=>'public'],function()use(&$calls){$calls++;return ['items'=>[],'total'=>0];});
src_check('空结果缓存',($empty['total']??-1)===0);
foreach(glob($dir.'/*')?:[] as $f){@unlink($f);}@rmdir($dir);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

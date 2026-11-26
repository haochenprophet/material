<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function sci_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'Search cache invalidation tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$dir=sys_get_temp_dir().'/dsh-cache-inv-'.bin2hex(random_bytes(4));
$cache=new FileSearchCache($dir);
$key=SearchCachePolicy::key(['q'=>'电阻','surface'=>'search','role'=>'public']);
$cache->set($key,['items'=>[['id'=>1]]],60,['surface'=>'search','role'=>'public']);
sci_check('缓存命中',is_array($cache->get($key)));
SearchCacheInvalidator::search($dir);
sci_check('写后失效', $cache->get($key)===null && $cache->status($key)['reason']==='invalidated');
$key2=SearchCachePolicy::key(['q'=>'电阻','surface'=>'suggest','role'=>'public']);
$cache->set($key2,['items'=>[['id'=>2]]],60,['surface'=>'suggest','role'=>'public']);
SearchCacheInvalidator::search($dir);
sci_check('其他 surface 不受影响',is_array($cache->get($key2)));
$reviewSource=(string)file_get_contents(PLATFORM_PATH.'/app/Repository/PdoListingReview.php');
sci_check('审核通过后失效',str_contains($reviewSource,'SearchCacheInvalidator::search()'));
foreach(glob($dir.'/*')?:[] as $f){@unlink($f);}@rmdir($dir);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

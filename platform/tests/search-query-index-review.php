<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function sqi_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'Search query index review tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$file=PLATFORM_PATH.'/database/review/084_search_query_indexes.sql';
sqi_check('评审稿存在',is_file($file));
$sql=is_file($file)?(string)file_get_contents($file):'';
sqi_check('标注未执行',str_contains($sql,'NOT EXECUTED'));
$executable = (string) preg_replace('/^\s*--.*$/m', '', $sql);
sqi_check('无破坏性语句',!preg_match('/\b(DELETE|TRUNCATE|DROP|ALTER\s+TABLE\s+\w+\s+DROP)\b/i',$executable));
sqi_check('索引添加语句',str_contains($sql,'idx_listing_search_filters'));
sqi_check('生命周期索引',str_contains($sql,'idx_listing_live_expiry'));
sqi_check('不重复 FULLTEXT',!str_contains($sql,'ADD FULLTEXT'));
sqi_check('回滚/评审提示',str_contains($sql,'回滚')||str_contains($sql,'EXPLAIN'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

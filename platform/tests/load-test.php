<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function lt_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '压测工具 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$script=PLATFORM_PATH.'/bin/load-test.php';
lt_check('脚本存在',is_file($script));
lt_check('仅 GET',str_contains((string)file_get_contents($script),'only HTTP(S) GET'));
lt_check('有并发参数',str_contains((string)file_get_contents($script),'concurrency'));
lt_check('有延迟分位',str_contains((string)file_get_contents($script),'p95'));
lt_check('不宣称 10k',str_contains((string)file_get_contents($script),'not a 10k production concurrency proof'));
$out=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' --requests=5 --concurrency=2 2>&1');
$r=json_decode((string)$out,true);
lt_check('本地基线输出',is_array($r)&&isset($r['completed'],$r['latency_ms']));
lt_check('请求完成',($r['completed']??0)===5&&($r['errors']??1)===0);
lt_check('不超过上限',str_contains((string)file_get_contents($script),'min(10000'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

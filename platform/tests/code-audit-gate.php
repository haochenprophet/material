<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function cag_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'Code audit gate tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$script=PLATFORM_PATH.'/bin/code-audit.php';
cag_check('audit 脚本存在',is_file($script));
$source=is_file($script)?(string)file_get_contents($script):'';
cag_check('支持 --gate',str_contains($source,"'--gate'"));
cag_check('阻断 critical/high',str_contains($source,"['critical', 'high']"));
$cmd=escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' --gate';
exec($cmd,$out,$code);
cag_check('当前仓库 gate 通过',$code===0,'exit='.$code.' '.implode(' | ',array_slice($out,-2)));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

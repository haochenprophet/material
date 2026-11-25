<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function cs_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'CSRF 审计 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$script=PLATFORM_PATH.'/bin/csrf-audit.php';
cs_check('脚本存在',is_file($script));
$out=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' 2>&1');
$r=json_decode((string)$out,true);
cs_check('JSON 输出',is_array($r));
cs_check('只读',isset($r['notes'])&&str_contains((string)$r['notes'],'no mutation/delete'));
cs_check('POST 路由统计',isset($r['post_routes'])&&$r['post_routes']>=20);
cs_check('缺失列表',array_key_exists('missing',$r)&&is_array($r['missing']));
cs_check('无危险命令',!str_contains((string)$out,'DROP DATABASE')&&!str_contains((string)$out,'DELETE FROM'));
$c=$r['csrf_guarded']??0;$p=$r['post_routes']??1;cs_check('覆盖率',($c/$p)>=0.9);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function dg_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '删除治理 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$script=PLATFORM_PATH.'/bin/delete-guard.php';
dg_check('脚本存在',is_file($script));
$out=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' 2>&1');
$r=json_decode((string)$out,true);
dg_check('JSON 输出',is_array($r));
dg_check('只读',isset($r['notes'])&&str_contains((string)$r['notes'],'no mutation/delete'));
dg_check('策略文件',($r['policy_exists']??false)===true);
dg_check('人工确认标记',($r['requires_human_confirmation']??false)===true);
dg_check('扫描文件',($r['files_scanned']??0)>=1);
dg_check('命中识别',isset($r['hits'])&&is_array($r['hits']));
dg_check('不自动执行',($r['status']??'')==='review_required'||($r['status']??'')==='pass');
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

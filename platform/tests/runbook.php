<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function runbk_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'Runbook tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
runbk_check('文档存在',is_file(PLATFORM_PATH.'/docs/RUNBOOK.md'));
runbk_check('CLI 存在',is_file(PLATFORM_PATH.'/bin/runbook.php'));
$list=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(PLATFORM_PATH.'/bin/runbook.php').' list 2>&1');
$scenarios=json_decode((string)$list,true);
runbk_check('场景 JSON',is_array($scenarios)&&count($scenarios)>=4);
$one=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(PLATFORM_PATH.'/bin/runbook.php').' rollback 2>&1');
$r=json_decode((string)$one,true);
runbk_check('回滚场景',is_array($r)&&($r['scenario']??'')==='rollback');
runbk_check('不自动删除',str_contains((string)$one,'不自动删除数据'));
runbk_check('危险命令检查',!str_contains((string)$one,'DROP DATABASE')&&!str_contains((string)$one,'DELETE FROM'));
runbk_check('文档含备份',str_contains((string)file_get_contents(PLATFORM_PATH.'/docs/RUNBOOK.md'),'备份'));
runbk_check('文档含回滚',str_contains((string)file_get_contents(PLATFORM_PATH.'/docs/RUNBOOK.md'),'rollback-plan'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

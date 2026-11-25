<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function cap_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '容量水位 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$script=PLATFORM_PATH.'/bin/capacity-report.php';
cap_check('脚本存在',is_file($script));
$out=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' 2>&1');
$r=json_decode((string)$out,true);
cap_check('JSON 输出',is_array($r));
cap_check('只读',isset($r['notes'])&&str_contains((string)$r['notes'],'no mutation/delete'));
cap_check('检查项',isset($r['checks'])&&count($r['checks'])>=3);
cap_check('磁盘水位',in_array('disk_used',array_column($r['checks']??[],'name'),true));
cap_check('数据库水位',in_array('db_size',array_column($r['checks']??[],'name'),true));
cap_check('状态字段',isset($r['ok'],$r['critical'],$r['warnings']));
cap_check('无危险命令',!str_contains((string)$out,'DROP DATABASE')&&!str_contains((string)$out,'DELETE FROM'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

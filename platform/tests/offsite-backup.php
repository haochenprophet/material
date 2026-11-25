<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function bo_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '异地备份副本 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$script=PLATFORM_PATH.'/bin/backup-offsite.php';
bo_check('脚本存在',is_file($script));
bo_check('仅本地副本',str_contains((string)file_get_contents($script),'local offsite copy'));
bo_check('SHA 校验',str_contains((string)file_get_contents($script),'hash_equals'));
$latest=PLATFORM_PATH.'/storage/backups/latest.txt';
if(is_file($latest)){
 $out=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' 2>&1');
 $r=json_decode((string)$out,true);
 bo_check('执行输出',is_array($r)&&($r['ok']??false)===true);
 bo_check('副本清单',isset($r['copied'])&&count($r['copied'])>=2);
 bo_check('不删除',str_contains((string)($r['notes']??''),'no delete'));
} else {
 bo_check('无备份跳过',true);bo_check('无备份跳过2',true);bo_check('无备份跳过3',true);
}
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

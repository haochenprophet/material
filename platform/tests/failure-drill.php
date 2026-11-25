<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function fd_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '故障演练 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$script = PLATFORM_PATH . '/bin/failure-drill.php';
fd_check('脚本存在', is_file($script));
$out = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1');
$r = json_decode((string) $out, true);
fd_check('JSON 输出', is_array($r));
fd_check('只读无删除', isset($r['notes']) && str_contains((string) $r['notes'], 'no mutation/delete'));
fd_check('检查项', isset($r['checks']) && count($r['checks']) >= 6);
fd_check('数据库检查', isset($r['checks']) && in_array('database', array_column($r['checks'], 'name'), true));
fd_check('备份检查', in_array('backup_age', array_column($r['checks'] ?? [], 'name'), true));
fd_check('无 fail', ($r['failed'] ?? 1) === 0);
fd_check('不含危险命令', !str_contains((string) $out, 'DROP TABLE') && !str_contains((string) $out, 'DELETE FROM'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

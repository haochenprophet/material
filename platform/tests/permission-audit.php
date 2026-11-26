<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function pa_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '权限审计 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$script=PLATFORM_PATH.'/bin/permission-audit.php';
pa_check('脚本存在',is_file($script));
$out=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' 2>&1');
$r=json_decode((string)$out,true);
pa_check('JSON 输出',is_array($r));
pa_check('只读',isset($r['notes'])&&str_contains((string)$r['notes'],'no mutation/delete'));
pa_check('Auth 检查',isset($r['checks'])&&in_array('auth_checks',array_column($r['checks'],'name'),true));
pa_check('敏感路由',isset($r['sensitive_routes'])&&count($r['sensitive_routes'])>=5);
pa_check('分析页已加保护',str_contains((string)file_get_contents(PLATFORM_PATH.'/views/pages/analytics.php'),'Auth::check'));
pa_check('无危险命令',!str_contains((string)$out,'DROP DATABASE')&&!str_contains((string)$out,'DELETE FROM'));
pa_check('内部架构页需管理员',str_contains((string)file_get_contents(PLATFORM_PATH.'/app/Router.php'),"permission' => 'admin.view', 'layout' => ['title' => '规模架构与容量'"));
pa_check('财务报表需财务权限',str_contains((string)file_get_contents(PLATFORM_PATH.'/app/Router.php'),"permission' => 'settlement.approve', 'layout' => ['title' => '财务报表'"));
pa_check('买家中心需登录权限',str_contains((string)file_get_contents(PLATFORM_PATH.'/app/Router.php'),"'/account' => ['view' => 'account', 'permission' => 'order.view'"));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

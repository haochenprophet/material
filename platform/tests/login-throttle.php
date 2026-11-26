<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function lt_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'Login throttle tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$dir=sys_get_temp_dir().'/dsh-login-throttle-'.bin2hex(random_bytes(4));
$t=new LoginThrottle($dir);
$key='buyer@demo|127.0.0.1';
lt_check('初始不阻断',!$t->blocked($key));
for($i=0;$i<4;$i++){$t->fail($key);}
lt_check('4 次仍在窗口内',!$t->blocked($key));
$t->fail($key);
lt_check('第 5 次阻断',$t->blocked($key));
$t->clear($key);
lt_check('成功后清除',!$t->blocked($key));
$t->fail('other@demo|127.0.0.1');
lt_check('account+IP 隔离',!$t->blocked($key));
foreach(glob($dir.'/*')?:[] as $f){@unlink($f);}@rmdir($dir);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

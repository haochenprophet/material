<?php
declare(strict_types=1);
/**
 * 登录 POST 端到端：防止 Router 与 LoginThrottle 接口漂移导致 500。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function lf_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'Login flow tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
putenv('AUTH_SOURCE=demo');
Auth::logout();
$_SERVER['REQUEST_METHOD']='POST';
$_SERVER['REQUEST_URI']='/login';
$_SERVER['HTTP_HOST']='127.0.0.1:8095';
$_POST=['account'=>'admin@demo','password'=>'demo123','_csrf'=>Cui::csrf(),'next'=>'/account'];
ob_start();
try { CuiRouter::dispatch(); $ok=true; } catch (Throwable $e) { $ok=false; $error=$e->getMessage(); }
ob_end_clean();
lf_check('登录 POST 不抛错', $ok, $error ?? '');
lf_check('登录态建立', Auth::check() && Auth::role()==='admin');
lf_check('账号正确', (Auth::user()['account'] ?? '')==='admin@demo');
Auth::logout();
$_POST=['account'=>'admin@demo','password'=>'wrong','_csrf'=>Cui::csrf(),'next'=>'/'];
ob_start();
try { CuiRouter::dispatch(); $badOk=true; } catch (Throwable $e) { $badOk=false; }
ob_end_clean();
lf_check('错误密码拒绝', $badOk && !Auth::check());
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

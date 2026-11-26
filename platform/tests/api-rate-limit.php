<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function arl_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'API rate limiter tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE api_rate_limit (token_id INTEGER, window_start INTEGER, count INTEGER, PRIMARY KEY(token_id,window_start))');
$limiter=new ApiRateLimiter($pdo);
$now=1_700_000_000;
arl_check('第1次通过',$limiter->hit(1,2,$now));
arl_check('第2次通过',$limiter->hit(1,2,$now));
arl_check('第3次拒绝',!$limiter->hit(1,2,$now));
$count=(int)$pdo->query('SELECT count FROM api_rate_limit WHERE token_id=1')->fetchColumn();
arl_check('计数不超限',$count===2);
arl_check('其他 token 独立',$limiter->hit(2,2,$now));
arl_check('新窗口恢复',$limiter->hit(1,2,$now+60));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

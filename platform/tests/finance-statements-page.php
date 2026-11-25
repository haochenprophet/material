<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function fsp_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '财务报表接线 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$page=PLATFORM_PATH.'/views/pages/finance-statements.php';
fsp_check('页面存在',is_file($page));
$src=(string)file_get_contents($page);
fsp_check('使用引擎',str_contains($src,'new FinancialStatementsEngine'));
fsp_check('利润表',str_contains($src,"income("));
fsp_check('账龄',str_contains($src,'aging('));
fsp_check('现金流',str_contains($src,'cashFlow('));
$router=(string)file_get_contents(PLATFORM_PATH.'/app/Router.php');
fsp_check('路由注册',str_contains($router,"'/finance/statements'"));
fsp_check('零数据安全',str_contains($src,'无真实交易时为零值'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function sh_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '安全加固 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$config=(string)file_get_contents(PLATFORM_PATH.'/config/app.php');
sh_check('调试默认关闭',str_contains($config,"getenv('APP_DEBUG') === '1'"));
sh_check('Secure Cookie 环境化',str_contains($config,"getenv('SESSION_SECURE') === '1'"));
sh_check('Demo 环境化',str_contains($config,"getenv('DEMO_MODE') === '1'"));
$bootstrap=(string)file_get_contents(PLATFORM_PATH.'/app/bootstrap.php');
sh_check('CSP nonce 生成',str_contains($bootstrap,'CSP_NONCE'));
sh_check('CSP script nonce',str_contains($bootstrap,"script-src 'self' 'nonce-"));
sh_check('CSP object-src none',str_contains($bootstrap,"object-src 'none'"));
sh_check('安全头',str_contains($bootstrap,'X-Content-Type-Options')&&str_contains($bootstrap,'X-Frame-Options'));
sh_check('跨源隔离头',str_contains($bootstrap,'Cross-Origin-Opener-Policy')&&str_contains($bootstrap,'Cross-Origin-Resource-Policy'));
$router=(string)file_get_contents(PLATFORM_PATH.'/app/Router.php');
sh_check('支付回调载荷上限',str_contains($router,"'CONTENT_LENGTH'")&&str_contains($router,'1048576')&&str_contains($router,'413'));
sh_check('健康检查防缓存',str_contains($router,'Cache-Control: no-store'));
sh_check('微信原始报文验签',str_contains((string)file_get_contents(PLATFORM_PATH.'/app/Domain/LiveWechatProvider.php'),'rawBody'));
foreach(['messages.php','comments.php','category.php','enterprise-detail.php'] as $f){$src=(string)file_get_contents(PLATFORM_PATH.'/views/pages/'.$f);if($f==='comments.php'){$src.=(string)file_get_contents(PLATFORM_PATH.'/views/components/comment-script.php');}sh_check('内联脚本 nonce '.$f,str_contains($src,'cspNonce'));}
sh_check('CSRF 字段',method_exists('Cui','csrfField'));
sh_check('无 demo 明文',!str_contains($config,"'demo'      => true"));
sh_check('登录页生产隐藏测试账号',str_contains((string)file_get_contents(PLATFORM_PATH.'/views/pages/login.php'),"getenv('DEMO_MODE') === '1'"));
sh_check('API 默认鉴权',str_contains((string)file_get_contents(PLATFORM_PATH.'/app/Security/ApiAuth.php'),"!in_array(\$v, ['0', 'false', 'off', 'no'], true)"));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

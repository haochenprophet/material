<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function oa_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'OpenAPI tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$json=json_decode((string)file_get_contents(PLATFORM_PATH.'/api/openapi.json'),true);
oa_check('JSON 合法',is_array($json));
oa_check('OpenAPI 版本',($json['openapi']??'')==='3.0.3');
oa_check('健康检查',isset($json['paths']['/api/v1/health']));
oa_check('无未实现企业路径',!isset($json['paths']['/api/v1/enterprises']));
$out=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(PLATFORM_PATH.'/bin/openapi-audit.php').' 2>&1');
$r=json_decode((string)$out,true);
oa_check('审计通过',is_array($r)&&($r['ok']??false)===true);
oa_check('路径数',($r['paths']??0)>=10);
oa_check('只读',isset($r['notes'])&&str_contains((string)$r['notes'],'no mutation/delete'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

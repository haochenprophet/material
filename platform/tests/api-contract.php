<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function contract_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'API/上下文契约 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$spec=json_decode((string)file_get_contents(PLATFORM_PATH.'/api/openapi.json'),true);
$contexts=json_decode((string)file_get_contents(PLATFORM_PATH.'/config/bounded-contexts.json'),true);
contract_check('OpenAPI JSON 有效',is_array($spec)&&($spec['openapi']??'')==='3.0.3');
contract_check('版本',($spec['info']['version']??'')!=='');
$paths=$spec['paths']??[];
contract_check('健康检查契约',isset($paths['/health']['get']));
contract_check('企业列表契约',isset($paths['/api/v1/enterprises']['get']));
contract_check('企业详情契约',isset($paths['/api/v1/enterprises/{id}']['get']));
contract_check('财务契约',isset($paths['/api/v1/finance/summary']['get']));
contract_check('集成契约',isset($paths['/api/v1/integration/outbox']['get'])&&isset($paths['/api/v1/integration/sagas/{key}']['get']));
foreach($paths as $path=>$ops){foreach($ops as $method=>$op){contract_check('operationId '.$path,$method!=='parameters'&&isset($op['operationId']));}}
contract_check('上下文配置有效',is_array($contexts)&&count($contexts['contexts']??[])>=6);
contract_check('边界规则',isset($contexts['rules'])&&in_array('no cross-shard transactions',$contexts['rules'],true));
contract_check('服务边界文档',is_file(PLATFORM_PATH.'/docs/SERVICE-BOUNDARIES.md'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

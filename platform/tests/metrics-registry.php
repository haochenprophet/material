<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function met_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '指标注册表 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$m=new MetricsRegistry();
$m->increment('http_requests_total');
$m->increment('http_requests_total',2,['method'=>'GET']);
met_check('counter',$m->counter('http_requests_total')===1.0);
$m->gauge('queue_depth',42);met_check('gauge',$m->gaugeValue('queue_depth')===42.0);
$m->observe('request_ms',10);$m->observe('request_ms',20);$m->observe('request_ms',30);
$s=$m->summary('request_ms');met_check('summary count',$s['count']===3&&$s['sum']===60.0);
met_check('p50/p95',$s['p50']===20.0&&$s['p95']===30.0);
$text=$m->render();met_check('Prometheus 输出',str_contains($text,'http_requests_total')&&str_contains($text,'queue_depth 42'));
met_check('版本信息',str_contains($text,'app_info'));
$bad=false;try{$m->observe('x',-1);}catch(InvalidArgumentException){$bad=true;}met_check('负观测拒绝',$bad);
$bad2=false;try{$m->increment('   ');}catch(InvalidArgumentException){$bad2=true;}met_check('空指标名拒绝',$bad2);
met_check('标签隔离',$m->counter('http_requests_total',['method'=>'GET'])===2.0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

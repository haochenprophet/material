<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function oa_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'AI 辅助运营 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new OpsAssistantEngine();
$an=$e->detectAnomalies(['errors'=>[1,1,1,1,1,1,1,1,1,10],'latency'=>[100,100,100,100,100]]);
oa_check('异常检测',count($an)===1&&$an[0]['metric']==='errors');
oa_check('方向 spike',$an[0]['direction']==='spike');
oa_check('z 值',abs($an[0]['z'])>2);
$an2=$e->detectAnomalies(['traffic'=>[100,100,100,100,10]]);
oa_check('下降异常',$an2[0]['direction']==='drop');
$recs=$e->recommend([['type'=>'outbox_failed','severity'=>'critical'],['type'=>'latency','severity'=>'medium']]);
oa_check('P0 优先',$recs[0]['priority']==='P0');
oa_check('建议动作',str_contains($recs[0]['action'],'重放'));
$recs2=$e->recommend([['type'=>'disk_high','severity'=>'high','value'=>'87%']]);
oa_check('磁盘建议',str_contains($recs2[0]['action'],'禁止自动删除'));
$plan=$e->plan([['type'=>'stockout','severity'=>'high']]);
oa_check('计划输出',$plan['count']===1&&isset($plan['recommendations']));
oa_check('人工确认',$plan['requires_human_confirmation']===true);
oa_check('不自动删除',str_contains($plan['notes'],'不自动删除'));
oa_check('空信号', $e->recommend([])===[]);
oa_check('默认类型', $e->recommend([['type'=>'unknown','severity'=>'low']])[0]['action']==='进入人工排查队列');
oa_check('检测无异常', $e->detectAnomalies(['flat'=>[1,1,1]])===[]);
oa_check('低阈值', count($e->detectAnomalies(['x'=>[1,1,1,2]],1.0))===1);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

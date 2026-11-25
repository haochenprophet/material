<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function al_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '监控告警 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new AlertEngine(['error_rate'=>['threshold'=>5,'severity'=>'critical','cooldown'=>60],'latency'=>['threshold'=>200,'severity'=>'warning']]);
$r=$e->evaluate(['error_rate'=>10,'latency'=>100],1000);
al_check('触发严重告警',count($r)===1&&$r[0]['severity']==='critical');
al_check('升级标记',$r[0]['escalate']===true);
$r2=$e->evaluate(['error_rate'=>10],1030);
al_check('冷却去重',count($r2)===0);
$r3=$e->evaluate(['latency'=>300],1000);
al_check('警告告警',$r3[0]['severity']==='warning'&&$r3[0]['escalate']===false);
$e->silence('latency',600,1000);
$r4=$e->evaluate(['latency'=>300],1400);
al_check('静默',$r4[0]['status']==='silenced'&&$r4[0]['escalate']===false);
al_check('触发列表',in_array('error_rate',$e->firing(1100),true));
$bad=false;try{new AlertEngine([]);}catch(InvalidArgumentException){$bad=true;}al_check('空规则拒绝',$bad);
$bad2=false;try{$e->silence('missing',10);}catch(InvalidArgumentException){$bad2=true;}al_check('未知规则静默拒绝',$bad2);
$bad3=false;try{$e->silence('error_rate',0);}catch(InvalidArgumentException){$bad3=true;}al_check('零静默拒绝',$bad3);
$r5=$e->evaluate(['unknown'=>1],1000);
al_check('未知指标忽略',is_array($r5));
$r6=$e->evaluate(['error_rate'=>1],2000);
al_check('低于阈值清除',count($r6)===0&&!in_array('error_rate',$e->firing(2000),true));
al_check('阈值字段',isset($r[0]['threshold']));
al_check('状态 firing',$r[0]['status']==='firing');
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

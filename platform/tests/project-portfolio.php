<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function pp_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '项目组合 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new ProjectPortfolioEngine();
$g=$e->stageGate('EVT',['BOM','样机','测试'],['BOM','样机']);
pp_check('阶段门未通过',$g['passed']===false&&$g['missing']===['测试']);
$g2=$e->stageGate('EVT',['BOM'],['BOM']);pp_check('阶段门通过',$g2['passed']===true);
$ev=$e->earnedValue(100,90,95);
pp_check('SPI',$ev['spi']===0.9);
pp_check('CPI',$ev['cpi']===0.9474);
pp_check('健康琥珀',$ev['health']==='amber');
pp_check('健康绿',$e->earnedValue(100,100,100)['health']==='green');
pp_check('健康红',$e->earnedValue(100,50,100)['health']==='red');
$r=$e->riskScore([['probability'=>0.8,'impact'=>0.8],['probability'=>0.2,'impact'=>0.2]]);
pp_check('风险评分',$r['score']===0.68);
pp_check('风险关键',$r['critical']===1);
pp_check('风险等级',$r['level']==='medium');
$p=$e->profitability(1000,700,500);
pp_check('利润',$p['profit']===300.0);
pp_check('ROI',$p['roi']===0.6);
$c=$e->changeImpact('minor',2,1000);pp_check('小变更自动批',$c['auto_approved']===true);
$c2=$e->changeImpact('major',10,50000);pp_check('大变更上会',$c2['requires_board']===true);
$bad=false;try{$e->stageGate('',[],[]);}catch(InvalidArgumentException){$bad=true;}pp_check('空阶段拒绝',$bad);
$bad2=false;try{$e->earnedValue(0,0,0);}catch(InvalidArgumentException){$bad2=true;}pp_check('零PV拒绝',$bad2);
$bad3=false;try{$e->riskScore([['probability'=>1.2,'impact'=>1]]);}catch(InvalidArgumentException){$bad3=true;}pp_check('概率越界拒绝',$bad3);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

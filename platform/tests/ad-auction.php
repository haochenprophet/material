<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ad_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '广告竞价 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new AdAuctionEngine();
$r=$e->run([['id'=>'a','bid'=>10,'quality'=>1.0],['id'=>'b','bid'=>8,'quality'=>0.9],['id'=>'c','bid'=>6,'quality'=>0.8]],1);
ad_check('最高 eCPM 胜出',$r['winners'][0]['id']==='a');
ad_check('第二价格清算',$r['winners'][0]['clearing']===7.21);
ad_check('排名',$r['ranked'][0]['id']==='a'&&$r['ranked'][1]['id']==='b');
$r2=$e->run([['id'=>'a','bid'=>10,'quality'=>1.0],['id'=>'b','bid'=>20,'quality'=>0.5]],1);
ad_check('质量加权',$r2['winners'][0]['id']==='a');
$r3=$e->run([['id'=>'a','bid'=>10,'quality'=>1.0],['id'=>'b','bid'=>0.1,'quality'=>1.0]],1);
ad_check('低质低价不胜出',$r3['winners'][0]['id']==='a');
$r4=$e->run([['id'=>'a','bid'=>1,'quality'=>1.0],['id'=>'blocked','bid'=>100,'quality'=>1.0,'blocked'=>true]],1);
ad_check('屏蔽广告',$r4['winners'][0]['id']==='a');
$r5=$e->run([['id'=>'a','bid'=>1,'quality'=>1.0],['id'=>'b','bid'=>100,'quality'=>1.0,'budget'=>0]],1);
ad_check('预算为零',$r5['winners'][0]['id']==='a');
$r6=$e->run([['id'=>'a','bid'=>1,'quality'=>1.0]],1,2.0);
ad_check('底价过滤',$r6['winners']===[]);
$r7=$e->run([['id'=>'a','bid'=>10,'quality'=>1.0],['id'=>'b','bid'=>9,'quality'=>1.0]],2);
ad_check('多广告位',count($r7['winners'])===2);
$bad=false;try{$e->run([['id'=>'','bid'=>1,'quality'=>1]]);}catch(InvalidArgumentException){$bad=true;}ad_check('空广告主拒绝',$bad);
$bad2=false;try{$e->run([],0);}catch(InvalidArgumentException){$bad2=true;}ad_check('非法广告位拒绝',$bad2);
ad_check('清算价非负',$r['clearing_price']>0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

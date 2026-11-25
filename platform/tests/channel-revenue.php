<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ch_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '渠道分润 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new ChannelRevenueEngine([['min'=>0,'rate'=>0.1],['min'=>10000,'rate'=>0.15],['min'=>50000,'rate'=>0.2,'fixed'=>500]]);
$r=$e->settle(5000);
ch_check('基础分润',$r['partner_share']===500.0&&$r['platform_share']===4500.0);
$r2=$e->settle(20000);
ch_check('阶梯分润',$r2['partner_share']===3000.0);
$r3=$e->settle(60000);
ch_check('固定奖励',$r3['partner_share']===12500.0);
$r4=$e->settle(10000,2000);
ch_check('退款后净额',$r4['net']===8000.0&&$r4['partner_share']===800.0);
$bad=false;try{$e->settle(-1);}catch(InvalidArgumentException){$bad=true;}ch_check('负收入拒绝',$bad);
$bad2=false;try{$e->settle(100,200);}catch(InvalidArgumentException){$bad2=true;}ch_check('退款超额拒绝',$bad2);
$bad3=false;try{new ChannelRevenueEngine([]);}catch(InvalidArgumentException){$bad3=true;}ch_check('空阶梯拒绝',$bad3);
$bad4=false;try{new ChannelRevenueEngine([['min'=>0,'rate'=>1.5]]);}catch(InvalidArgumentException){$bad4=true;}ch_check('非法费率拒绝',$bad4);
ch_check('分润守恒',$r3['partner_share']+$r3['platform_share']===$r3['net']);
ch_check('partnerShare 便捷',$e->partnerShare(5000)===500.0);
ch_check('零收入',$e->settle(0)['partner_share']===0.0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

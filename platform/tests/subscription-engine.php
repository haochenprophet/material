<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function sub_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '订阅/会员 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$plans=[
 'basic'=>['price_monthly'=>99,'price_yearly'=>990,'max_seats'=>5,'trial_days'=>14,'features'=>['listing']],
 'pro'=>['price_monthly'=>299,'price_yearly'=>2990,'max_seats'=>20,'trial_days'=>14,'features'=>['listing','analytics']],
];
$s=new SubscriptionEngine($plans);
$sub=$s->subscribe('basic','monthly',2);
sub_check('订阅',$sub['plan']==='basic'&&$sub['seats']===2&&$sub['price']===198.0&&$sub['status']==='active');
$trial=$s->subscribe('pro','yearly',3,true,'2026-11-01');
sub_check('试用',$trial['status']==='trialing'&&$trial['trial_end']==='2026-11-15'&&$trial['price']===8970.0);
$change=$s->changePlan($sub,'pro','2026-11-15');
sub_check('升级',$change['from']==='basic'&&$change['to']==='pro'&&$change['status']==='active');
sub_check('按比例差价',$change['proration']>0);
$cancel=$s->cancel($sub,'2026-11-20');
sub_check('取消',$cancel['status']==='cancelled'&&$cancel['features']===[]);
$q=$s->quote($sub,3);
sub_check('报价',$q['monthly']===297.0&&$q['yearly']===2970.0);
$bad=false;try{$s->subscribe('missing');}catch(InvalidArgumentException){$bad=true;}
sub_check('未知计划拒绝',$bad);
$bad2=false;try{$s->subscribe('basic','weekly');}catch(InvalidArgumentException){$bad2=true;}
sub_check('非法周期拒绝',$bad2);
$bad3=false;try{$s->subscribe('basic','monthly',99);}catch(InvalidArgumentException){$bad3=true;}
sub_check('超席位拒绝',$bad3);
$bad4=false;try{(new SubscriptionEngine([]));}catch(InvalidArgumentException){$bad4=true;}
sub_check('空计划拒绝',$bad4);
sub_check('功能权益',in_array('analytics',$change['features'],true));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

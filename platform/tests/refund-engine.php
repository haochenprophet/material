<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function rf_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '退款引擎 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$r=new RefundEngine();
$a=$r->request('O1',1000,300,'质量问题','k1');
rf_check('部分退款',$a['amount']===300.0&&$a['remaining']===700.0);
$b=$r->request('O1',1000,200,'少发','k2');
rf_check('二次退款',$b['remaining']===500.0&&$b['cumulative']===500.0);
$dup=$r->request('O1',1000,300,'重复','k1');
rf_check('幂等去重',$dup['duplicate']===true&&$dup['remaining']===500.0);
$bad=false;try{$r->request('O1',1000,600,'超额','k3');}catch(RuntimeException){$bad=true;}rf_check('超额拒绝',$bad);
$c=$r->request('O2',1000,1000,'全额退款','k4');
rf_check('全额退款',$c['remaining']===0.0);
$bad2=false;try{$r->request('',1000,100,'x','k');}catch(InvalidArgumentException){$bad2=true;}rf_check('空订单拒绝',$bad2);
$bad3=false;try{$r->request('O3',1000,100,'','k');}catch(InvalidArgumentException){$bad3=true;}rf_check('空原因拒绝',$bad3);
$bad4=false;try{$r->request('O4',1000,0,'x','k');}catch(InvalidArgumentException){$bad4=true;}rf_check('零金额拒绝',$bad4);
$bad5=false;try{$r->request('O5',1000,1001,'x','k');}catch(InvalidArgumentException){$bad5=true;}rf_check('超订单拒绝',$bad5);
$prior=$r->request('O6',1000,100,'历史','k6',['old1'=>200.0]);
rf_check('历史退款累计',$prior['remaining']===700.0&&$prior['cumulative']===300.0);
$bad6=false;try{$r->request('O7',1000,100,'','k');}catch(InvalidArgumentException){$bad6=true;}rf_check('空原因二次',$bad6);
rf_check('退款金额正数',$a['amount']>0);
rf_check('剩余不为负',$b['remaining']>=0);
$bad7=false;try{$r->request('O8',1000,100,'x','');}catch(InvalidArgumentException){$bad7=true;}rf_check('空幂等键拒绝',$bad7);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

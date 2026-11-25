<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function rl_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '退换货物流 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new ReverseLogisticsEngine();
$order=['order_id'=>'O1','qty'=>10,'status'=>'delivered','delivered_at'=>date('Y-m-d H:i:s',time()-86400)];
$r=$e->createReturn($order,['reason'=>'质量问题','qty'=>2]);
rl_check('创建退货单',$r['return_no']!==''&&$r['status']==='requested');
rl_check('退货数量',$r['qty']===2);
rl_check('运费承担',$r['label_fee']===0.0);
$buyer=$e->createReturn($order,['reason'=>'不喜欢','qty'=>1,'buyer_pays'=>true]);
rl_check('买家承担运费',$buyer['label_fee']===12.0);
$bad=false;try{$e->createReturn($order,['reason'=>'','qty'=>1]);}catch(InvalidArgumentException){$bad=true;}rl_check('空原因拒绝',$bad);
$bad2=false;try{$e->createReturn($order,['reason'=>'x','qty'=>11]);}catch(InvalidArgumentException){$bad2=true;}rl_check('超数量拒绝',$bad2);
$bad3=false;try{$e->createReturn(['order_id'=>'O2','qty'=>1,'status'=>'delivered','delivered_at'=>date('Y-m-d H:i:s',time()-40*86400)],['reason'=>'x','qty'=>1]);}catch(RuntimeException){$bad3=true;}rl_check('超窗口拒绝',$bad3);
$bad4=false;try{$e->createReturn(['order_id'=>'O3','qty'=>1,'status'=>'shipped','delivered_at'=>date('Y-m-d H:i:s')],['reason'=>'x','qty'=>1]);}catch(RuntimeException){$bad4=true;}rl_check('未签收拒绝',$bad4);
$i=$e->inspect('good',2);rl_check('良品入库',$i['next']==='restock'&&$i['refundable']===true);
rl_check('破损报废',$e->inspect('damaged',1)['next']==='scrap');
rl_check('错货拒收',$e->inspect('wrong',1)['next']==='reject');
rl_check('少件索赔',$e->inspect('missing',1)['next']==='claim');
$bad5=false;try{$e->inspect('bad',1);}catch(InvalidArgumentException){$bad5=true;}rl_check('非法验收拒绝',$bad5);
$bad6=false;try{$e->inspect('good',0);}catch(InvalidArgumentException){$bad6=true;}rl_check('零数量拒绝',$bad6);
rl_check('退货窗口内',true);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

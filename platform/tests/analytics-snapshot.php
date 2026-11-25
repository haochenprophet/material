<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function snap_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '数据服务/分析快照 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$orders=[
 ['id'=>1,'total'=>100,'paid_amount'=>100,'refund_amount'=>0,'qty'=>2,'status'=>'completed','buyer_user_id'=>1,'seller_org_id'=>10,'created_at'=>'2026-11-01 10:00:00'],
 ['id'=>2,'total'=>200,'paid_amount'=>100,'refund_amount'=>0,'qty'=>3,'status'=>'paid','buyer_user_id'=>2,'seller_org_id'=>10,'created_at'=>'2026-11-02 10:00:00'],
 ['id'=>3,'total'=>50,'paid_amount'=>0,'refund_amount'=>0,'qty'=>1,'status'=>'pending_payment','buyer_user_id'=>1,'seller_org_id'=>20,'created_at'=>'2026-12-01 10:00:00'],
];
$settles=[['net_amount'=>80,'status'=>'paid'],['net_amount'=>20,'status'=>'pending']];
$s=new AnalyticsSnapshot();
$agg=$s->aggregate($orders,$settles);
snap_check('订单/GMV',$agg['orders']===3&&abs($agg['gmv']-350.0)<0.001);
snap_check('已付/退款/待付',$agg['paid']===200.0&&$agg['refund']===0.0&&$agg['outstanding']===150.0);
snap_check('件数/客单价',$agg['units']===6&&abs($agg['aov']-116.67)<0.01);
snap_check('买家/卖家',$agg['buyers']===2&&$agg['sellers']===2);
snap_check('完成率',$agg['completed']===1&&abs($agg['completion_rate']-0.3333)<0.001);
snap_check('结算',$agg['settlement_net']===100.0&&$agg['settled']===80.0&&$agg['pending_settlement']===20.0);
$cmp=$s->compare($agg,['gmv'=>300,'orders'=>2,'paid'=>100,'refund'=>0,'buyers'=>1,'sellers'=>1,'settled'=>50]);
snap_check('环比',$cmp['growth']['gmv']===0.1667&&$cmp['growth']['orders']===0.5);
$series=$s->timeSeries($orders);
snap_check('时间序列',count($series)===3&&$series[0]['bucket']==='2026-11-01');
$top=$s->top($orders,'seller_org_id',2);
snap_check('Top 卖家',$top[0]['id']==='10'&&abs($top[0]['gmv']-300.0)<0.001);
$json=$s->exportJson($agg);
snap_check('JSON 导出',str_contains($json,'"gmv": 350'));
$bad=false;try{$s->timeSeries($orders,'created_at','year');}catch(InvalidArgumentException){$bad=true;}
snap_check('非法粒度拒绝',$bad);
$bad2=false;try{$s->top($orders,'seller_org_id',0);}catch(InvalidArgumentException){$bad2=true;}
snap_check('非法 limit 拒绝',$bad2);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

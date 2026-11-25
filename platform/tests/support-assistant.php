<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function sa_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '智能客服 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new SupportAssistantEngine([
 ['intent'=>'order','keywords'=>['订单','物流','发货'],'answer'=>'订单可在订单中心查询物流。'],
 ['intent'=>'invoice','keywords'=>['发票','开票','税号'],'answer'=>'发票在财务中心申请。'],
 ['intent'=>'return','keywords'=>['退货','退款'],'answer'=>'售后中心可申请退货退款。'],
]);
$r=$e->reply('我的订单什么时候发货');
sa_check('意图识别',$r['intent']==='order');
sa_check('FAQ 回答',str_contains($r['answer'],'订单中心'));
sa_check('置信度',$r['confidence']>=0.6);
sa_check('不升级',$r['escalate']===false);
$r2=$e->reply('发票怎么开');
sa_check('发票意图',$r2['intent']==='invoice');
$r3=$e->reply('我要投诉，退款太慢');
sa_check('负面情绪',$r3['sentiment']==='negative');
sa_check('负面升级',$r3['escalate']===true);
$r4=$e->reply('随便问问');
sa_check('未知意图',$r4['intent']==='unknown'&&$r4['escalate']===true);
$r5=$e->reply('谢谢，速度很快');
sa_check('正面情绪',$r5['sentiment']==='positive');
$bad=false;try{$e->reply('  ');}catch(InvalidArgumentException){$bad=true;}sa_check('空消息拒绝',$bad);
$bad2=false;try{new SupportAssistantEngine([]);}catch(InvalidArgumentException){$bad2=true;}sa_check('空知识库拒绝',$bad2);
sa_check('建议列表',count($r['suggestions'])===3);
sa_check('中性情绪',$e->sentiment('查询一下')==='neutral');
sa_check('退款意图',str_contains($e->reply('退款怎么处理')['answer'],'售后'));
sa_check('多关键词加分',$e->reply('订单物流发货')['score']>=6);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

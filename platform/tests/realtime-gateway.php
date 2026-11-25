<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function rg_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '实时网关 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$g=new RealtimeGateway();
$g->subscribe('messages','u1');$g->subscribe('messages','u2');
$m=$g->publish('messages','message.created',['text'=>'hi']);
rg_check('发布',$m['seq']===1&&$m['event']==='message.created');
rg_check('投递订阅者',count($m['delivered'])===2);
$g->unsubscribe('messages','u2');
$m2=$g->publish('messages','message.created',['text'=>'x']);
rg_check('退订',$m2['delivered']===['u1']);
rg_check('回放',count($g->replay('messages',1))===1);
rg_check('回放全部',count($g->replay('messages',0))===2);
rg_check('SSE 帧',str_starts_with($g->sseFrame([$m]),"id: 1\nevent: message.created\ndata: "));
rg_check('订阅列表',$g->subscribers('messages')===['u2','u1']||$g->subscribers('messages')===['u1']);
$bad=false;try{$g->subscribe('','u');}catch(InvalidArgumentException){$bad=true;}rg_check('空频道拒绝',$bad);
$bad2=false;try{$g->publish('','x');}catch(InvalidArgumentException){$bad2=true;}rg_check('空事件拒绝',$bad2);
rg_check('未知频道空', $g->replay('none')===[]);
rg_check('无订阅投递空', $g->publish('other','x')['delivered']===[]);
rg_check('序号递增', $g->publish('messages','x')['seq']===3);
rg_check('SSE 结尾',str_ends_with($g->sseFrame([$m]),"\n\n"));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function gw_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'BFF/API Gateway tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$g=new ApiGateway();
$g->register('GET','/api/v1/hello',fn()=>['msg'=>'hi']);
$g->register('GET','/api/v1/enterprises/{id}',fn($p)=>['id'=>(int)$p['id']]);
$g->register('GET','/api/v1/me',fn()=>['ok'=>true],['auth'=>true]);
$g->register('GET','/api/v1/limited',fn()=>['ok'=>true],['rate_limit'=>fn()=>false]);
$g->register('POST','/api/v1/echo',fn($p,$c,$b)=>$b);
$g->register('GET','/api/v1/boom',function(){throw new RuntimeException('x');});
$r=$g->handle('GET','/api/v1/hello');
gw_check('基础路由',$r['status']===200&&$r['body']['data']['msg']==='hi');
$r=$g->handle('GET','/api/v1/enterprises/42');
gw_check('路径参数',$r['status']===200&&$r['body']['data']['id']===42);
$r=$g->handle('GET','/api/v1/me');
gw_check('未登录 401',$r['status']===401&&$r['body']['ok']===false);
$r=$g->handle('GET','/api/v1/me',['user_id'=>7]);
gw_check('登录通过',$r['status']===200);
$r=$g->handle('GET','/api/v1/limited',['user_id'=>1]);
gw_check('限流 429',$r['status']===429);
$r=$g->handle('POST','/api/v1/echo',[],['a'=>1]);
gw_check('POST body',$r['status']===200&&$r['body']['data']['a']===1);
$r=$g->handle('GET','/api/v1/missing');
gw_check('404',$r['status']===404);
$r=$g->handle('POST','/api/v1/hello');
gw_check('405',$r['status']===405);
$r=$g->handle('GET','/api/v1/boom');
gw_check('异常 500',$r['status']===500);
$bad=false;try{$g->register('TRACE','/x',fn()=>[]);}catch(InvalidArgumentException){$bad=true;}
gw_check('非法方法拒绝',$bad);
gw_check('统一 envelope',isset($r['body']['ok'])&&isset($r['body']['error']));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

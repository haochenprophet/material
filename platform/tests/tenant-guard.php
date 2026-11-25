<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function tg_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '租户隔离 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$g=new TenantGuard();
$bad=false;try{$g->assert(1);}catch(RuntimeException){$bad=true;}tg_check('未绑定拒绝',$bad);
$g->bind(1);tg_check('绑定租户',$g->tenantId()===1);
$g->assert(1);tg_check('同租户通过',true);
$cross=false;try{$g->assert(2);}catch(RuntimeException){$cross=true;}tg_check('跨租户拒绝',$cross);
tg_check('canAccess',$g->canAccess(1)&&!$g->canAccess(2));
$rows=[['id'=>1,'tenant_id'=>1],['id'=>2,'tenant_id'=>2],['id'=>3,'tenant_id'=>1]];
tg_check('行级过滤',count($g->scope($rows))===2&&$g->scope($rows)[0]['id']===1);
[$sql,$params]=$g->guardSql('SELECT * FROM orders');
tg_check('SQL 绑定',str_contains($sql,'WHERE tenant_id = ?')&&$params===[1]);
[$sql2,$p2]=$g->guardSql('SELECT * FROM orders WHERE status=?');
tg_check('已有 WHERE 追加',str_contains($sql2,'AND tenant_id = ?'));
$v=$g->withTenant(fn($t)=>$t*2);tg_check('租户上下文',$v===2);
$bad2=false;try{(new TenantGuard())->scope($rows);}catch(RuntimeException){$bad2=true;}tg_check('未绑定 scope 拒绝',$bad2);
$bad3=false;try{$g->bind(0);}catch(InvalidArgumentException){$bad3=true;}tg_check('非法租户拒绝',$bad3);
tg_check('默认键参数',$g->scope([['id'=>1,'tenant_id'=>1]],'tenant_id')!==[]);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function re_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '推荐埋点 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_recommendation_event (id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER,entity_type TEXT,entity_id TEXT,event TEXT,algorithm TEXT,score REAL,created_at TEXT)");
$r=new PdoRecommendationEventRepository($pdo);
$r->record(1,'material','m1','impression','hybrid',0.9);
$r->record(1,'material','m1','click','hybrid',0.9);
$r->record(2,'material','m2','impression');
$r->record(2,'material','m2','convert');
$s=$r->stats();
re_check('曝光计数',$s['impression']===2);
re_check('点击计数',$s['click']===1);
re_check('转化计数',$s['convert']===1);
re_check('CTR',$s['ctr']===0.5);
re_check('实体过滤',$r->stats('material')['impression']===2);
re_check('热门点击',count($r->topEntities('click'))===1&&$r->topEntities('click')[0]['entity_id']==='m1');
re_check('用户历史',count($r->forUser(1))===2);
$bad=false;try{$r->record(0,'m','1','click');}catch(InvalidArgumentException){$bad=true;}re_check('非法用户拒绝',$bad);
$bad2=false;try{$r->record(1,'m','1','view');}catch(InvalidArgumentException){$bad2=true;}re_check('非法事件拒绝',$bad2);
$bad3=false;try{$r->record(1,'','1','click');}catch(InvalidArgumentException){$bad3=true;}re_check('空实体拒绝',$bad3);
$bad4=false;try{$r->topEntities('view');}catch(InvalidArgumentException){$bad4=true;}re_check('热门事件拒绝',$bad4);
re_check('限制条数',count($r->topEntities('impression',1))===1);
re_check('未知用户空',$r->forUser(99)===[]);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ei_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '通用互动 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE user (id INTEGER PRIMARY KEY)");
$pdo->exec("CREATE TABLE organization (id INTEGER PRIMARY KEY)");
$pdo->exec("CREATE TABLE store (id INTEGER PRIMARY KEY,status TEXT)");
$pdo->exec("CREATE TABLE material (id INTEGER PRIMARY KEY,deleted_at TEXT)");
$pdo->exec("CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY,status TEXT)");
$pdo->exec("CREATE TABLE sc_bom (id INTEGER PRIMARY KEY)");
$pdo->exec("CREATE TABLE sc_entity_like (id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER,entity_type TEXT,entity_id TEXT,status TEXT,created_at TEXT,updated_at TEXT,UNIQUE(user_id,entity_type,entity_id))");
$pdo->exec("CREATE TABLE sc_entity_favorite (id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER,entity_type TEXT,entity_id TEXT,status TEXT,created_at TEXT,updated_at TEXT,UNIQUE(user_id,entity_type,entity_id))");
$pdo->exec("CREATE TABLE sc_share_event (id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER,entity_type TEXT,entity_id TEXT,channel TEXT,share_token TEXT UNIQUE,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE sc_comment (id INTEGER PRIMARY KEY AUTOINCREMENT,entity_type TEXT,entity_id TEXT,parent_id INTEGER DEFAULT 0,user_id INTEGER,body TEXT,content_type TEXT,media_json TEXT,client_token TEXT,like_count INTEGER DEFAULT 0,reply_count INTEGER DEFAULT 0,status TEXT,created_at TEXT,updated_at TEXT,UNIQUE(entity_type,entity_id,user_id,client_token))");
$pdo->exec("CREATE TABLE sc_comment_like (id INTEGER PRIMARY KEY AUTOINCREMENT,comment_id INTEGER,user_id INTEGER,created_at TEXT)");
$pdo->exec("INSERT INTO user (id) VALUES (7),(8)");
$pdo->exec("INSERT INTO organization (id) VALUES (3)");
$pdo->exec("INSERT INTO store (id,status) VALUES (1,'active')");
$pdo->exec("INSERT INTO material (id,deleted_at) VALUES (5,NULL)");
$pdo->exec("INSERT INTO sc_enterprise (id,status) VALUES (3,'active'),(6,'active')");
$pdo->exec("INSERT INTO sc_bom (id) VALUES (9)");
$s=new EntityInteractionService($pdo);
$st=$s->state('ui','ui-card-1',7);
ei_check('初始计数',$st['counts']===['like'=>0,'favorite'=>0,'comment'=>0,'share'=>0]);
$r=$s->toggle('ui','ui-card-1',7,'like');
ei_check('点赞',$r['active']===true&&$r['counts']['like']===1);
$r=$s->toggle('ui','ui-card-1',7,'like');
ei_check('取消点赞',$r['active']===false&&$r['counts']['like']===0);
$r=$s->toggle('ui','ui-card-1',7,'like');
ei_check('再次点赞',$r['counts']['like']===1);
$f=$s->toggle('ui','ui-card-1',7,'favorite');
ei_check('收藏',$f['active']===true&&$f['counts']['favorite']===1);
$sh=$s->share('ui','ui-card-1',7,'copy');
ei_check('分享',$sh['token']!==''&&$sh['count']===1);
$sh2=$s->share('ui','ui-card-1',8,'wechat');
ei_check('第二用户分享',$sh2['count']===2);
$cid=$s->addComment('ui','ui-card-1',7,'很好用');
ei_check('评论',$cid>0);
$cid2=$s->addComment('ui','ui-card-1',7,'很好用','text',[],0,'token-comment-1');
$cid3=$s->addComment('ui','ui-card-1',7,'很好用','text',[],0,'token-comment-1');
ei_check('评论幂等',$cid2===$cid3&&$pdo->query("SELECT COUNT(*) FROM sc_comment WHERE client_token='token-comment-1'")->fetchColumn()===1);
$list=$s->comments('ui','ui-card-1',0,20,7);
ei_check('评论列表',count($list['items'])===2&&$list['items'][0]['body']==='很好用');
ei_check('评论计数',$s->state('ui','ui-card-1',7)['counts']['comment']===2);
$bad=false;try{$s->toggle('bad','x',7,'like');}catch(InvalidArgumentException){$bad=true;}ei_check('非法类型拒绝',$bad);
$bad2=false;try{$s->toggle('ui','bad id!',7,'like');}catch(InvalidArgumentException){$bad2=true;}ei_check('非法ID拒绝',$bad2);
$bad3=false;try{$s->toggle('material','999',7,'like');}catch(RuntimeException){$bad3=true;}ei_check('不存在对象拒绝',$bad3);
$ok=$s->toggle('material','5',7,'favorite');
ei_check('真实物料收藏',$ok['active']===true);
$bad4=false;try{$s->toggle('ui','ui-card-1',0,'like');}catch(RuntimeException){$bad4=true;}ei_check('未登录拒绝',$bad4);
$bad5=false;try{$s->addComment('ui','ui-card-1',7,'');}catch(InvalidArgumentException){$bad5=true;}ei_check('空评论拒绝',$bad5);
$bad6=false;try{$s->addComment('ui','ui-card-1',7,str_repeat('a',2001));}catch(InvalidArgumentException){$bad6=true;}ei_check('超长评论拒绝',$bad6);
ei_check('分享令牌唯一',$pdo->query('SELECT COUNT(DISTINCT share_token) FROM sc_share_event')->fetchColumn()===2);
ei_check('软状态',$pdo->query("SELECT COUNT(*) FROM sc_entity_like WHERE status='active'")->fetchColumn()===1);
$s->share('ui','ui-card-1',8,'link');
$rate=false;for($i=0;$i<12;$i++){try{$s->share('ui','ui-card-1',8,'link');}catch(RuntimeException){$rate=true;break;}}
ei_check('分享限频',$rate);
$set1=$s->set('ui','ui-card-1',7,'favorite',true);
$set2=$s->set('ui','ui-card-1',7,'favorite',true);
ei_check('目标状态幂等',$set1['counts']['favorite']===1&&$set2['counts']['favorite']===1);
$off=$s->set('ui','ui-card-1',7,'favorite',false);
ei_check('目标状态取消',$off['active']===false&&$off['counts']['favorite']===0);
$off2=$s->set('ui','ui-card-1',7,'favorite',false);
ei_check('取消幂等',$off2['counts']['favorite']===0);
foreach (['store'=>'1','buyer'=>'7','seller'=>'3','enterprise'=>'6','material'=>'5','bom'=>'9','ui'=>'ui-other'] as $t => $i) {
    $st = $s->state($t, $i, 7);
    ei_check('实体解析 ' . $t, $st['entity_type'] === $t && $st['entity_id'] === $i);
}
$demoBom = $s->state('bom', 'demo-bom', 7);
ei_check('演示 BOM 互动保留', $demoBom['entity_id'] === 'demo-bom');
$badBom = false;
try { $s->state('bom', 'not-a-real-bom-code', 7); } catch (Throwable) { $badBom = true; }
ei_check('不存在的 BOM code 拒绝', $badBom);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

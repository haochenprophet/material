<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function cmt_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '通用评论 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_comment (id INTEGER PRIMARY KEY AUTOINCREMENT,entity_type TEXT,entity_id TEXT,parent_id INTEGER DEFAULT 0,user_id INTEGER,body TEXT,content_type TEXT,media_json TEXT,like_count INTEGER DEFAULT 0,reply_count INTEGER DEFAULT 0,status TEXT DEFAULT 'visible',created_at TEXT,updated_at TEXT,client_token TEXT)");
$pdo->exec("CREATE TABLE sc_comment_like (id INTEGER PRIMARY KEY AUTOINCREMENT,comment_id INTEGER,user_id INTEGER,created_at TEXT,UNIQUE(comment_id,user_id))");
$r=new PdoCommentRepository($pdo);
$c1=$r->add('material','p1',1,'这个料不错 👍');
$c2=$r->add('material','p1',2,'有图片', 'image', [['type'=>'image','url'=>'https://example.com/a.jpg']]);
$c3=$r->add('material','p1',3,'视频评论','video',[['type'=>'video','url'=>'https://example.com/a.mp4']]);
cmt_check('文字评论',$c1>0);
cmt_check('图片评论',$c2>$c1);
cmt_check('视频评论',$c3>$c2);
$list=$r->list('material','p1',0,10,1);
cmt_check('评论列表',count($list['items'])===3&&$list['items'][0]['media']===[]);
cmt_check('分页游标',$list['next']===$c3);
$reply=$r->add('material','p1',4,'回复', 'text',[],$c1);
$top=$r->list('material','p1',0,10,1);cmt_check('回复计数',$r->list('material','p1',0,10,1)['items'][0]['reply_count']===1);
$blocked=false;try{$r->softDelete($c1,1);}catch(RuntimeException){$blocked=true;}
cmt_check('有回复时禁止删除',$blocked);
cmt_check('回复列表',count($r->replies($c1,1))===1);
$deep2=$r->add('material','p1',5,'二级回复','text',[],$reply);
$deep3=$r->add('material','p1',6,'三级回复','text',[],$deep2);
$desc=$r->descendants($c1,1);
cmt_check('无限深度后代',count($desc)===3&&(int)$desc[0]['depth']===1&&(int)$desc[2]['depth']===3);
$r->like($c1,2);$r->like($c1,2);$row=$r->list('material','p1',0,10,2)['items'][0];cmt_check('点赞幂等',$row['like_count']===1&&$row['liked']===true);
cmt_check('评论计数',$r->count('material','p1')===6);
$r->softDelete($deep3,6);
$r->softDelete($deep2,5);
$r->softDelete($reply,4);
$parent=$r->list('material','p1',0,10,1)['items'][0];
cmt_check('删除回复回减计数',(int)$parent['reply_count']===0);
$r->softDelete($c1,1);cmt_check('软删除',$r->count('material','p1')===2);
$bad=false;try{$r->add('material','p1',1,'');}catch(InvalidArgumentException){$bad=true;}cmt_check('空评论拒绝',$bad);
$bad2=false;try{$r->add('material','p1',1,'x','image',[['type'=>'image','url'=>'javascript:alert(1)']]);}catch(InvalidArgumentException){$bad2=true;}cmt_check('非法媒体拒绝',$bad2);
$bad3=false;try{$r->add('material','p1',1,'x','text',[],999);}catch(RuntimeException){$bad3=true;}cmt_check('非法父评论拒绝',$bad3);
cmt_check('无限制游标',$r->list('material','p1',$c3,10)['count']===0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

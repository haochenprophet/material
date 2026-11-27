<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function cr_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'Rich comment tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;

$html=CommentText::html("看 https://example.com/a?x=1&y=2 和 @采购 同学\n<script>alert(1)</script>");
cr_check('超链接可点击',str_contains($html,'class="comment-link-inline"')&&str_contains($html,'rel="nofollow ugc noopener noreferrer"'));
cr_check('链接参数保留',str_contains($html,'x=1&amp;y=2'));
cr_check('@提及',str_contains($html,'comment-mention')&&str_contains($html,'@采购'));
cr_check('脚本转义',!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;'));
cr_check('换行保留',str_contains($html,'<br>'));

$pdo=new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_comment_like (id INTEGER PRIMARY KEY AUTOINCREMENT,comment_id INT,user_id INT,created_at TEXT);");
$pdo->exec("CREATE TABLE sc_comment (id INTEGER PRIMARY KEY AUTOINCREMENT,entity_type TEXT,entity_id TEXT,parent_id INT,user_id INT,body TEXT,content_type TEXT,media_json TEXT,client_token TEXT,like_count INT DEFAULT 0,reply_count INT DEFAULT 0,status TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$repo=new PdoCommentRepository($pdo);
$fileUrl='/uploads/comments/2026/11/'.str_repeat('a',20).'.pdf';
$id=$repo->add('ui','rich-1',7,'规格书和链接','text',[
    ['type'=>'file','url'=>$fileUrl,'name'=>'规格书.pdf','size'=>2048,'mime'=>'application/pdf'],
    ['type'=>'link','url'=>'https://example.com/spec','name'=>'规格页'],
]);
cr_check('文件/链接入库',$id>0);
$row=$repo->list('ui','rich-1',0,10,0)['items'][0];
cr_check('媒体数量',count($row['media'])===2);
cr_check('文件元数据',$row['media'][0]['type']==='file'&&$row['media'][0]['name']==='规格书.pdf'&&$row['media'][0]['size']===2048);
cr_check('链接媒体',$row['media'][1]['type']==='link'&&$row['media'][1]['url']==='https://example.com/spec');
$bad=false;try{$repo->add('ui','rich-1',7,'x','text',[['type'=>'file','url'=>'javascript:alert(1)','name'=>'x']]);}catch(Throwable){$bad=true;}
cr_check('文件 URL 拒绝 javascript',$bad);
$bad2=false;try{$repo->add('ui','rich-1',7,'x','text',[['type'=>'image','url'=>'/uploads/comments/../../x.png']]);}catch(Throwable){$bad2=true;}
cr_check('本地媒体路径穿越拒绝',$bad2);
cr_check('上传类型白名单',CommentMediaStorage::MAX_IMAGE===8388608&&CommentMediaStorage::MAX_VIDEO===52428800);
$exts=CommentMediaStorage::supportedExtensions();
cr_check('图片/视频/文件扩展名',in_array('png',$exts,true)&&in_array('mp4',$exts,true)&&in_array('webm',$exts,true)&&in_array('pdf',$exts,true)&&in_array('xlsx',$exts,true));
cr_check('高风险扩展名拒绝',!in_array('php',$exts,true)&&!in_array('svg',$exts,true)&&!in_array('html',$exts,true));

echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

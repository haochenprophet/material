<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function emo_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '表情目录 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$cats=EmojiCatalog::categories();
emo_check('分类数≥12',count($cats)>=12);
emo_check('表情数≥180',EmojiCatalog::count()>=180);
$all=EmojiCatalog::all();
emo_check('每条有 emoji',$all!==[]&&array_reduce($all,static fn(bool $c,array $i):bool=>$c&&$i['emoji']!=='',true));
emo_check('每条有 label',array_reduce($all,static fn(bool $c,array $i):bool=>$c&&trim($i['label'])!=='',true));
emo_check('每条有关键词',array_reduce($all,static fn(bool $c,array $i):bool=>$c&&trim($i['keywords'])!=='',true));
emo_check('有分类标签',array_reduce($all,static fn(bool $c,array $i):bool=>$c&&isset($i['category_label'])&&isset($i['category']),true));
emo_check('唯一 emoji',count(array_unique(array_column($all,'emoji')))===count($all));
emo_check('常用类存在',isset($cats['common'])&&count($cats['common']['items'])>=10);
emo_check('交易类存在',isset($cats['trade'])&&count($cats['trade']['items'])>=10);
emo_check('物流类存在',isset($cats['logistics']));
emo_check('质量类存在',isset($cats['quality']));
emo_check('办公类存在',isset($cats['office']));
emo_check('UTF-8 输出',json_encode($all,JSON_UNESCAPED_UNICODE)!==false);
emo_check('插入值安全',!str_contains(json_encode($all,JSON_UNESCAPED_UNICODE),'<script'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function se_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '搜索排序 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new SearchRankingEngine();
$n=$e->indexDocs('material',[
 ['id'=>'1','title'=>'TE 连接器','body'=>'4Pin 2.54mm 直插','tags'=>['连接器','现货'],'meta'=>['status'=>'published']],
 ['id'=>'2','title'=>'电阻 10K','body'=>'0402 电阻','tags'=>['电阻'],'meta'=>['status'=>'published']],
 ['id'=>'3','title'=>'STM32 MCU','body'=>'LQFP48 连接器替代','tags'=>['MCU'],'meta'=>['status'=>'draft']],
]);
se_check('索引文档',$n===3);
$r=$e->search('material','连接器');
se_check('标题命中',$r[0]['id']==='1');
se_check('过滤状态',count($e->search('material','连接器',['status'=>'published']))===1);
$tokens=$e->tokenize('连接器 现货');
se_check('分词',in_array('连接',$tokens,true)&&in_array('现货',$tokens,true));
se_check('中文双字',in_array('连接',$e->tokenize('连接器'),true));
se_check('摘要',trim($e->search('material','连接器')[0]['snippet'])!=='');
se_check('建议',in_array('TE 连接器',$e->suggest('material','te'),true));
se_check('标签命中',$e->search('material','电阻')[0]['id']==='2');
se_check('空查询全量',count($e->search('material',''))===3);
$bad=false;try{$e->indexDocs('',[]);}catch(InvalidArgumentException){$bad=true;}se_check('空索引名拒绝',$bad);
$bad2=false;try{$e->indexDocs('x',[['title'=>'no id']]);}catch(InvalidArgumentException){$bad2=true;}se_check('缺 id 拒绝',$bad2);
se_check('限制条数',count($e->search('material','',[],1))===1);
se_check('未知索引空',count($e->search('unknown','x'))===0);
se_check('suggest 空前缀', $e->suggest('material','')===[]);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

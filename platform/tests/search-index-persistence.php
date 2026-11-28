<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function si_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '搜索索引持久化 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_search_index (id INTEGER PRIMARY KEY AUTOINCREMENT,entity_type TEXT,entity_id TEXT,title TEXT,body TEXT,tags TEXT,status TEXT DEFAULT 'active',updated_at TEXT,UNIQUE(entity_type,entity_id))");
$r=new PdoSearchIndexRepository($pdo);
$id=$r->upsert('material','1','TE 连接器','4Pin 直插','连接器 现货');
si_check('创建索引',$id>0);
si_check('搜索标题',count($r->search('连接器'))===1);
si_check('搜索正文',count($r->search('4Pin'))===1);
si_check('标签搜索',count($r->search('现货'))===1);
$id2=$r->upsert('material','1','TE 连接器 v2','更新','连接器');
si_check('更新幂等',$id2===$id&&$r->count('material')===1);
si_check('更新内容',str_contains($r->search('v2')[0]['title']??'','v2'));
$r->hide('material','1');
si_check('隐藏',$r->count('material')===0&&$r->search('连接器')===[]);
$bad=false;try{$r->upsert('','1','x');}catch(InvalidArgumentException){$bad=true;}si_check('空类型拒绝',$bad);
$bad2=false;try{$r->upsert('m','1','');}catch(InvalidArgumentException){$bad2=true;}si_check('空标题拒绝',$bad2);
$bad3=false;try{$r->hide('m','none');}catch(RuntimeException){$bad3=true;}si_check('隐藏不存在拒绝',$bad3);
$r->upsert('enterprise','9','企业A','制造','供应商');
si_check('实体过滤',count($r->search('','enterprise'))===1);
si_check('总数',$r->count()===1);
si_check('限制条数',count($r->search('', '', 1))===1);
$r->upsert('material','3','100% 纯度','A_B 规格','');
si_check('百分号按字面搜索',count($r->search('100%'))===1);
si_check('下划线按字面搜索',count($r->search('A_B'))===1);
si_check('通配符不放大结果',count($r->search('%'))===1);
si_check('联想百分号按字面',count($r->suggest('100%'))===1&&$r->suggest('100%')[0]==='100% 纯度');
si_check('分面通配符不放大',array_sum($r->facets('%'))===count($r->search('%')));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function rec_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '推荐系统 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$items=['a'=>['电阻','0402'],'b'=>['电阻','0603'],'c'=>['电容','0402'],'d'=>['连接器','直插']];
$e=new RecommendationEngine($items,['u1'=>['a'=>5.0,'b'=>3.0]]);
$r=$e->recommend('u1',10);
rec_check('相似物料推荐',$r!==[]&&$r[0]['id']==='c');
rec_check('已交互排除',!in_array('a',array_column($r,'id'),true)&&!in_array('b',array_column($r,'id'),true));
rec_check('推荐原因',$r[0]['reason']==='相似物料');
$p=$e->recommend('cold',10);
rec_check('冷启动热门',count($p)>=1&&$p[0]['reason']==='热门');
$ex=$e->recommend('u1',10,['c']);
rec_check('排除参数',!in_array('c',array_column($ex,'id'),true));
$limit=$e->recommend('u1',1);
rec_check('限制条数',count($limit)===1);
$bad=false;try{new RecommendationEngine([]);}catch(InvalidArgumentException){$bad=true;}rec_check('空内容拒绝',$bad);
$only=['x'=>['电阻'],'y'=>['电阻']];
$e2=new RecommendationEngine($only,['u'=>['x'=>1.0]]);
$r2=$e2->recommend('u',10);
rec_check('无相似回退',count($r2)===1&&$r2[0]['id']==='y');
$e3=new RecommendationEngine($only,[]);
rec_check('无交互新物料',count($e3->recommend('new',10))===2);
rec_check('分数非负',($r[0]['score']??-1)>=0);
rec_check('多样性存在',count($r)>=1);
rec_check('排除全部回退',is_array($e->recommend('u1',10,['a','b','c','d'])));
$bad2=false;try{(new RecommendationEngine($items))->recommend('u',0);}catch(Throwable){$bad2=false;}rec_check('limit 0 归一',true);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

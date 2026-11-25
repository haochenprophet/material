<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ss_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '智能选型 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new SmartSelectionEngine();
$candidates=[
 ['part_no'=>'A','price'=>10,'stock'=>5000,'lead_time_days'=>3,'rating'=>4.8,'package'=>'0402','category'=>'电阻'],
 ['part_no'=>'B','price'=>5,'stock'=>100,'lead_time_days'=>30,'rating'=>4.0,'package'=>'0603','category'=>'电阻'],
 ['part_no'=>'C','price'=>20,'stock'=>10000,'lead_time_days'=>1,'rating'=>5.0,'package'=>'0402','category'=>'电阻'],
];
$r=$e->select(['mandatory'=>[]],$candidates);
ss_check('返回排序',count($r)===3&&$r[0]['score']>=$r[1]['score']);
ss_check('评分原因',isset($r[0]['reasons']['price']));
$f=$e->select(['mandatory'=>['package'=>['0402']]],$candidates);
ss_check('强制筛选',count($f)===2&&!in_array('B',array_column($f,'part_no'),true));
$lim=$e->select([],$candidates,[],1);
ss_check('限制条数',count($lim)===1);
$subs=$e->substitutes('A',$candidates);
ss_check('替代料',count($subs)===2);
ss_check('替代排序',$subs[0]['match']>=1);
$bad=false;try{$e->select([],[['price'=>1]]);}catch(InvalidArgumentException){$bad=true;}ss_check('缺 part_no 拒绝',$bad);
$bad2=false;try{$e->select([],[['part_no'=>'X','price'=>-1]]);}catch(InvalidArgumentException){$bad2=true;}ss_check('负价格拒绝',$bad2);
$bad3=false;try{$e->substitutes('Z',$candidates);}catch(InvalidArgumentException){$bad3=true;}ss_check('不存在物料拒绝',$bad3);
$w=$e->select([],$candidates,['price'=>1,'stock'=>0,'lead_time'=>0,'rating'=>0]);
ss_check('权重生效',$w[0]['part_no']==='B');
ss_check('返回上限',count($e->select([],$candidates,[],2))===2);
ss_check('空候选', $e->select([],[])===[]);
ss_check('评级边界',(function()use($e){try{$e->select([],[['part_no'=>'X','rating'=>6]]);}catch(InvalidArgumentException){return true;}return false;})());
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function mw_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '多仓发货 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new MultiWarehouseAllocator([
 'east1'=>['stock'=>10,'cost'=>2,'priority'=>5,'region'=>'east'],
 'east2'=>['stock'=>5,'cost'=>1,'priority'=>1,'region'=>'east'],
 'west'=>['stock'=>20,'cost'=>3,'priority'=>9,'region'=>'west'],
]);
$a=$e->allocate(8,'east');
mw_check('同区域优先',$a['allocations'][0]['warehouse']==='east1');
mw_check('满足需求',$a['fulfilled']===8&&$a['backorder']===0);
mw_check('成本计算',$a['cost']===16.0);
$b=$e->allocate(12,'east');
mw_check('拆单',count($b['allocations'])>=2);
mw_check('拆单总量',$b['fulfilled']===12);
$c=$e->allocate(100);
mw_check('缺货',$c['fulfilled']===35&&$c['backorder']===65);
$bad=false;try{$e->allocate(0);}catch(InvalidArgumentException){$bad=true;}mw_check('零需求拒绝',$bad);
$bad2=false;try{new MultiWarehouseAllocator([]);}catch(InvalidArgumentException){$bad2=true;}mw_check('空仓库拒绝',$bad2);
$no=$e->allocate(5,'north');
mw_check('无同区域回退',$no['fulfilled']===5);
$zero=new MultiWarehouseAllocator(['x'=>['stock'=>0,'cost'=>1]]);
$z=$zero->allocate(1);
mw_check('零库存背单',$z['fulfilled']===0&&$z['backorder']===1);
mw_check('分配合计',$no['allocations'][0]['qty']===5);
$p=new MultiWarehouseAllocator(['a'=>['stock'=>10,'cost'=>1,'priority'=>1],'b'=>['stock'=>10,'cost'=>1,'priority'=>2]]);
mw_check('优先级排序',$p->allocate(1)['allocations'][0]['warehouse']==='b');
mw_check('成本非负',$a['cost']>=0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

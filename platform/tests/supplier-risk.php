<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function sr_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '供应商风险 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new SupplierRiskEngine();
$r=$e->score(['quality'=>90,'delivery'=>80,'price'=>70,'compliance'=>95,'financial'=>85]);
sr_check('综合评分',$r['score']>80);
sr_check('低风险',$r['level']==='low');
$r2=$e->score(['quality'=>40,'delivery'=>40,'price'=>40,'compliance'=>40,'financial'=>40]);
sr_check('高风险',$r2['level']==='critical');
$r3=$e->score(['quality'=>75,'delivery'=>75,'price'=>75,'compliance'=>75,'financial'=>75]);
sr_check('中风险',$r3['level']==='medium');
$c=$e->concentration([0.7,0.2,0.1]);
sr_check('集中度 HHI',$c['hhi']>0.5&&$c['level']==='critical');
$c2=$e->concentration([0.2,0.2,0.2,0.2,0.2]);
sr_check('分散 HHI',$c2['level']==='low');
sr_check('供应商数',$c2['suppliers']===5);
sr_check('高风险动作',in_array('立即启动替代供应商验证',$e->actions('critical'),true));
sr_check('低风险动作',$e->actions('low')[0]==='年度复审');
$bad=false;try{$e->score(['quality'=>101]);}catch(InvalidArgumentException){$bad=true;}sr_check('越界拒绝',$bad);
$bad2=false;try{$e->concentration([]);}catch(InvalidArgumentException){$bad2=true;}sr_check('空占比拒绝',$bad2);
$bad3=false;try{$e->score(['quality'=>50],['quality'=>0,'delivery'=>0,'price'=>0,'compliance'=>0,'financial'=>0]);}catch(InvalidArgumentException){$bad3=true;}sr_check('零权重拒绝',$bad3);
sr_check('维度完整',isset($r['dimensions']['quality']));
$custom=$e->score(['quality'=>100,'delivery'=>100,'price'=>100,'compliance'=>100,'financial'=>100],['quality'=>1,'delivery'=>0,'price'=>0,'compliance'=>0,'financial'=>0]);
sr_check('自定义权重',$custom['score']===100.0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

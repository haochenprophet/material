<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function pe_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '定价实验 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new PricingExperimentEngine();
$r=$e->evaluate(['A'=>['visitors'=>1000,'conversions'=>100,'revenue'=>10000],'B'=>['visitors'=>1000,'conversions'=>120,'revenue'=>13200]]);
pe_check('变体指标',isset($r['variants']['A']['conversion_rate'],$r['variants']['B']['rpv']));
pe_check('赢家',$r['winner']==='B');
pe_check('提升',$r['lift']>0);
pe_check('转化率',$r['variants']['A']['conversion_rate']===0.1);
pe_check('RPv',$r['variants']['B']['rpv']===13.2);
pe_check('显著性字段',isset($r['z'],$r['significant']));
$bad=false;try{$e->evaluate(['A'=>['visitors'=>1,'conversions'=>1]]);}catch(InvalidArgumentException){$bad=true;}pe_check('单变体拒绝',$bad);
$bad2=false;try{$e->evaluate(['A'=>['visitors'=>0,'conversions'=>0,'revenue'=>0],'B'=>['visitors'=>1,'conversions'=>0,'revenue'=>0]]);}catch(InvalidArgumentException){$bad2=true;}pe_check('零访客拒绝',$bad2);
$bad3=false;try{$e->evaluate(['A'=>['visitors'=>10,'conversions'=>11,'revenue'=>0],'B'=>['visitors'=>10,'conversions'=>0,'revenue'=>0]]);}catch(InvalidArgumentException){$bad3=true;}pe_check('转化超额拒绝',$bad3);
$same=$e->evaluate(['A'=>['visitors'=>100,'conversions'=>10,'revenue'=>100],'B'=>['visitors'=>100,'conversions'=>10,'revenue'=>100]]);
pe_check('无差异零提升',$same['lift']===0.0&&$same['significant']===false);
$low=$e->evaluate(['A'=>['visitors'=>10,'conversions'=>1,'revenue'=>100],'B'=>['visitors'=>10,'conversions'=>1,'revenue'=>100]]);
pe_check('低样本不显著',$low['significant']===false);
pe_check('变体排序',array_keys($r['variants'])[0]==='B');
pe_check('负收入拒绝',(function()use($e){try{$e->evaluate(['A'=>['visitors'=>10,'conversions'=>1,'revenue'=>-1],'B'=>['visitors'=>10,'conversions'=>1,'revenue'=>0]]);}catch(InvalidArgumentException){return true;}return false;})());
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

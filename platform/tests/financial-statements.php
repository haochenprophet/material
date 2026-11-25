<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function fs_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '财务报表 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$e=new FinancialStatementsEngine();
$a=$e->aging([['account'=>'A','amount'=>100,'due_days'=>0],['account'=>'B','amount'=>200,'due_days'=>45],['account'=>'C','amount'=>300,'due_days'=>120]]);
fs_check('应收逾期',$a['current']===100.0&&$a['31_60']===200.0&&$a['over_90']===300.0);
fs_check('应收合计',$a['total']===600.0);
$i=$e->income(1000,600,200,0.25);
fs_check('毛利',$i['gross_profit']===400.0);
fs_check('净利',$i['net_profit']===150.0);
fs_check('毛利率',$i['gross_margin']===0.4);
$cf=$e->cashFlow(100,-30,20);
fs_check('现金流',$cf['net']===90.0);
$tb=$e->trialBalance([['account'=>'cash','debit'=>100,'credit'=>0],['account'=>'equity','debit'=>0,'credit'=>100]]);
fs_check('试算平衡',$tb['balanced']===true&&$tb['debit']===100.0);
$tb2=$e->trialBalance([['account'=>'cash','debit'=>100,'credit'=>0],['account'=>'equity','debit'=>0,'credit'=>90]]);
fs_check('不平衡识别',$tb2['balanced']===false);
$b=$e->budgetVariance(1200,1000);
fs_check('预算差异',$b['variance']===200.0&&$b['over_budget']===true);
fs_check('预算比例',$b['variance_pct']===0.2);
$bad=false;try{$e->aging([['amount'=>-1,'due_days'=>0]]);}catch(InvalidArgumentException){$bad=true;}fs_check('负应收拒绝',$bad);
$bad2=false;try{$e->income(-1,0,0);}catch(InvalidArgumentException){$bad2=true;}fs_check('负收入拒绝',$bad2);
$bad3=false;try{$e->trialBalance([['debit'=>-1,'credit'=>0]]);}catch(InvalidArgumentException){$bad3=true;}fs_check('负借贷拒绝',$bad3);
$bad4=false;try{$e->budgetVariance(100,0);}catch(InvalidArgumentException){$bad4=true;}fs_check('零预算拒绝',$bad4);
fs_check('零收入毛利率',$e->income(0,0,0)['gross_margin']===0.0);
fs_check('无应收', $e->aging([])['total']===0.0);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

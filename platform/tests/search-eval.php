<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function se_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'Search evaluator tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$gains=['a'=>2.0,'b'=>1.0];
se_check('完美排序 NDCG=1', SearchEvaluator::ndcg(['a','b','c'],$gains,10) === 1.0);
se_check('反向排序 NDCG<1', SearchEvaluator::ndcg(['b','a','c'],$gains,10) < 1.0);
se_check('首个相关 MRR=1', SearchEvaluator::mrr(['a','b'],$gains) === 1.0);
se_check('第二个相关 MRR=0.5', SearchEvaluator::mrr(['x','a'],$gains) === 0.5);
se_check('无相关 MRR=0', SearchEvaluator::mrr(['x','y'],$gains) === 0.0);
$res=SearchEvaluator::evaluate(static fn(string $q): array => ['ids'=>$q==='hit'?['a']:[]], [
 ['q'=>'hit','gains'=>['a'=>2.0]], ['q'=>'miss','gains'=>['a'=>2.0]],
]);
se_check('零结果率 0.5', $res['zero_result_rate'] === 0.5);
se_check('评测查询数 2', $res['queries'] === 2);
se_check('命中 NDCG=1', $res['ndcg_at_10'] === 0.5);
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

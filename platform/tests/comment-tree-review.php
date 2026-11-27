<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function ctr_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo 'Comment tree review tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$sql=(string)file_get_contents(PLATFORM_PATH.'/database/review/085_comment_tree_indexes.sql');
ctr_check('索引评审稿存在',$sql!=='');
ctr_check('标注未执行',str_contains($sql,'NOT EXECUTED'));
$executable=(string)preg_replace('/^\s*--.*$/m','',$sql);
ctr_check('无破坏性语句',!preg_match('/\b(DELETE|TRUNCATE|DROP|ALTER\s+TABLE\s+\w+\s+DROP)\b/i',$executable));
ctr_check('additive 索引',str_contains($sql,'idx_comment_parent_status'));
$design=(string)file_get_contents(PLATFORM_PATH.'/docs/COMMENT-TREE-DESIGN-2026-11-27.md');
ctr_check('设计文档含邻接表',str_contains($design,'Adjacency List')&&str_contains($design,'Closure Table'));
ctr_check('无限层级说明',str_contains($design,'深度限制：无'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

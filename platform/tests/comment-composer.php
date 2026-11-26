<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function cc_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '评论编辑器 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$_SESSION['auth_user']=['id'=>7,'account'=>'composer@test','name'=>'测试用户','role'=>'buyer'];
$entityType='ui'; $entityId='ui-kit'; $entityLabel='UI 测试物件'; $comments=['count'=>0];
ob_start();
require dirname(__DIR__) . '/views/components/comment-composer.php';
$html=(string)ob_get_clean();
cc_check('渲染表单',str_contains($html,'data-comment-form')&&str_contains($html,'name="body"'));
cc_check('对象名称',str_contains($html,'UI 测试物件')&&str_contains($html,'UI 物件 ·'));
cc_check('字符计数',str_contains($html,'comment-count')&&str_contains($html,'0 / 2000'));
cc_check('表情分类≥12',substr_count($html,'comment-emoji-tab')>=12);
cc_check('表情搜索',str_contains($html,'data-emoji-search'));
cc_check('表情数量≥180',substr_count($html,'class="comment-emoji"')>=180);
cc_check('分类分组',substr_count($html,'data-emoji-group=')>=8);
cc_check('可访问名称',str_contains($html,'aria-label="插入'));
cc_check('媒体折叠',str_contains($html,'comment-media-fields')&&str_contains($html,'name="media_type"'));
cc_check('CSRF',str_contains($html,'name="_csrf"'));
cc_check('幂等 token',str_contains($html,'name="client_token"'));
cc_check('无 JS 提交',str_contains($html,'method="post"')&&str_contains($html,'type="submit"'));
cc_check('社区规范',str_contains($html,'社区规范'));
cc_check('面板可关闭',str_contains($html,'data-emoji-close')&&str_contains($html,'comment-emoji-backdrop'));
cc_check('对话框语义',str_contains($html,'role="dialog"')&&str_contains($html,'aria-modal="true"'));
cc_check('搜索与最近使用',str_contains($html,'data-emoji-recent')&&str_contains($html,'data-emoji-search'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

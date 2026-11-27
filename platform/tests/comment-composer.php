<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass=0;$fail=0;
function cc_check(string $label,bool $ok):void{global $pass,$fail;if($ok){$pass++;echo '  PASS  '.$label.PHP_EOL;}else{$fail++;echo '  FAIL  '.$label.PHP_EOL;}}
echo '评论/回复编辑器 tests · v'.APP_VERSION.PHP_EOL.PHP_EOL;
$_SESSION['auth_user']=['id'=>7,'account'=>'composer@test','name'=>'测试用户','role'=>'buyer'];
$entityType='ui'; $entityId='ui-kit'; $entityLabel='UI 测试物件'; $comments=['count'=>0];
ob_start(); require dirname(__DIR__) . '/views/components/comment-composer.php'; $composer=(string)ob_get_clean();
ob_start(); require dirname(__DIR__) . '/views/components/emoji-dialog.php'; $dialog=(string)ob_get_clean();
$replyParentId=42; $replyAuthorLabel='用户 #2';
ob_start(); require dirname(__DIR__) . '/views/components/reply-composer.php'; $reply=(string)ob_get_clean();
cc_check('评论表单',str_contains($composer,'data-comment-form')&&str_contains($composer,'name="body"'));
cc_check('对象名称',str_contains($composer,'UI 测试物件')&&str_contains($composer,'UI 物件 ·'));
cc_check('评论字符计数',str_contains($composer,'data-comment-counter')&&str_contains($composer,'0 / 2000'));
cc_check('表情触发按钮',str_contains($composer,'data-emoji-open'));
cc_check('媒体折叠',str_contains($composer,'comment-media-fields')&&str_contains($composer,'name="media_type"'));
cc_check('富媒体上传',str_contains($composer,'enctype="multipart/form-data"')&&str_contains($composer,'name="attachments[]"')&&str_contains($composer,'multiple'));
cc_check('文件类型白名单',str_contains($composer,'video/mp4')&&str_contains($composer,'.pdf')&&str_contains($composer,'.docx'));
cc_check('超链接类型',str_contains($composer,'<option value="link">超链接</option>'));
cc_check('评论 CSRF',str_contains($composer,'name="_csrf"'));
cc_check('评论幂等 token',str_contains($composer,'name="client_token"'));
cc_check('评论社区规范',str_contains($composer,'社区规范'));

cc_check('共享表情对话框',str_contains($dialog,'<dialog')&&str_contains($dialog,'role="dialog"')&&str_contains($dialog,'aria-modal="true"'));
cc_check('显式关闭按钮',str_contains($dialog,'data-emoji-close')&&str_contains($dialog,'关闭表情面板'));
cc_check('表情搜索',str_contains($dialog,'data-emoji-search'));
cc_check('最近使用区域',str_contains($dialog,'data-emoji-recent'));
cc_check('表情分类≥12',substr_count($dialog,'comment-emoji-tab')>=12);
cc_check('表情数量≥180',substr_count($dialog,'class="comment-emoji"')>=180);
cc_check('分类分组',substr_count($dialog,'data-emoji-group=')>=12);
cc_check('可访问名称',str_contains($dialog,'aria-label="插入'));
cc_check('无匹配提示',str_contains($dialog,'data-emoji-none'));
cc_check('选中计数预览',str_contains($dialog,'data-emoji-selected-count')&&str_contains($dialog,'已插入'));
cc_check('正文预览',str_contains($dialog,'data-emoji-preview-text'));
cc_check('撤销上一个',str_contains($dialog,'data-emoji-undo'));
cc_check('完成关闭',str_contains($dialog,'data-emoji-close')&&str_contains($dialog,'comment-emoji-done'));

cc_check('回复表单',str_contains($reply,'data-reply-form')&&str_contains($reply,'name="body"'));
cc_check('回复对象',str_contains($reply,'回复 <b>用户 #2</b>')&&str_contains($reply,'内容会公开显示'));
cc_check('回复字符计数',str_contains($reply,'data-comment-counter'));
cc_check('回复表情按钮',str_contains($reply,'data-emoji-open'));
cc_check('回复媒体',str_contains($reply,'reply-media-url-42')&&str_contains($reply,'name="media_type"'));
cc_check('回复取消',str_contains($reply,'data-reply-cancel'));
cc_check('回复 CSRF',str_contains($reply,'name="_csrf"'));
cc_check('回复幂等 token',str_contains($reply,'name="client_token"'));
cc_check('回复 parent_id',str_contains($reply,'name="parent_id" value="42"'));
echo PHP_EOL.'结果：PASS '.$pass.' / FAIL '.$fail.PHP_EOL;exit($fail===0?0:1);

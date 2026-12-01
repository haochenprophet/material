<?php
declare(strict_types=1);
/** Full-featured reply composer: identity, target, count, emoji, upload, link, cancel and submit. */
$replyParentId = (int) ($replyParentId ?? 0);
$replyAuthorLabel = (string) ($replyAuthorLabel ?? ('用户 #' . $replyParentId));
$replyAction = Cui::url('/comments?entity_type=' . rawurlencode((string) $entityType) . '&entity_id=' . rawurlencode((string) $entityId));
if (!Auth::check()) {
    echo '<a class="comment-reply-login" href="' . CuiHtml::e(Cui::url('/login?next=' . rawurlencode('/comments?entity_type=' . $entityType . '&entity_id=' . $entityId))) . '">登录后回复 <b>' . CuiHtml::e($replyAuthorLabel) . '</b></a>';
    return;
}
$replyInitial = mb_substr((string) (Auth::user()['name'] ?? '用'), 0, 1);
?>
<details class="comment-reply-wrap" data-reply-wrap>
  <summary class="comment-action">回复</summary>
  <form method="post" action="<?= CuiHtml::e($replyAction) ?>" class="comment-reply-form" data-reply-form enctype="multipart/form-data">
    <?= Cui::csrfField() ?>
    <input type="hidden" name="action" value="reply">
    <input type="hidden" name="parent_id" value="<?= $replyParentId ?>">
    <input type="hidden" name="client_token" value="<?= bin2hex(random_bytes(16)) ?>">
    <?php if (($commentReturnUrl ?? '') !== ''): ?><input type="hidden" name="return" value="<?= CuiHtml::e((string) $commentReturnUrl) ?>"><?php endif; ?>
    <div class="comment-reply-card">
      <div class="comment-avatar" aria-hidden="true"><?= CuiUserAvatar::render(Auth::user() ?? [], 'sm', (string) (Auth::user()['name'] ?? '')) ?></div>
      <div class="comment-reply-main">
        <div class="comment-reply-target">回复 <b><?= CuiHtml::e($replyAuthorLabel) ?></b><span>内容会公开显示在该评论下</span><?php if (($replyParentExcerpt ?? '') !== ''): ?><q class="comment-reply-quote"><?= CuiHtml::e((string) $replyParentExcerpt) ?><?= mb_strlen((string) $replyParentExcerpt) >= 80 ? '…' : '' ?></q><?php endif; ?></div>
        <label class="sr-only" for="reply-body-<?= $replyParentId ?>">回复内容</label>
        <textarea id="reply-body-<?= $replyParentId ?>" class="comment-textarea comment-textarea-sm" name="body" rows="2" maxlength="2000" placeholder="<?= te('comment.reply_placeholder', ['name' => (string) $replyAuthorLabel]) ?>" data-comment-textarea aria-describedby="reply-help-<?= $replyParentId ?> reply-count-<?= $replyParentId ?>"></textarea>
        <div class="comment-help-row"><span id="reply-help-<?= $replyParentId ?>">针对这条评论回复，避免泄露联系方式；支持图片、视频、文件和链接。</span><span class="comment-count" id="reply-count-<?= $replyParentId ?>" data-comment-counter aria-live="polite">0 / 2000</span></div>
        <div class="comment-toolbar comment-reply-toolbar">
          <button type="button" class="comment-tool comment-emoji-open" data-emoji-open aria-haspopup="dialog">😊 表情</button>
          <details class="comment-tool">
            <summary>📎 上传</summary>
            <div class="comment-media-fields">
              <div class="comment-field comment-upload-field">
                <label for="reply-attachments-<?= $replyParentId ?>">图片 / 视频 / 文件</label>
                <input id="reply-attachments-<?= $replyParentId ?>" class="input comment-file-input" name="attachments[]" type="file" multiple accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,.pdf,.zip,.docx,.xlsx,.txt,.csv">
              </div>
            </div>
          </details>
          <details class="comment-tool">
            <summary>🔗 链接</summary>
            <div class="comment-media-fields">
              <div class="comment-field"><label for="reply-media-type-<?= $replyParentId ?>">类型</label><select id="reply-media-type-<?= $replyParentId ?>" class="input" name="media_type"><option value="">不添加</option><option value="image">图片</option><option value="video">视频</option><option value="file">文件</option><option value="link">超链接</option></select></div>
              <div class="comment-field"><label for="reply-media-url-<?= $replyParentId ?>">URL</label><input id="reply-media-url-<?= $replyParentId ?>" class="input" name="media_url" type="url" placeholder="https://..."></div>
            </div>
          </details>
          <button type="button" class="comment-cancel" data-reply-cancel>取消</button>
          <button type="submit" class="btn btn-primary btn-sm comment-reply-submit">发布回复</button>
        </div>
      </div>
    </div>
  </form>
</details>

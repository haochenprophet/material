<?php
declare(strict_types=1);
/** Comment composer with avatar, toolbar, char counter, object context and accessible controls. */
$commentAction = Cui::url('/comments?entity_type=' . rawurlencode((string) $entityType) . '&entity_id=' . rawurlencode((string) $entityId));
$commentUser = Auth::user();
$commentInitial = $commentUser !== null ? mb_substr((string) ($commentUser['name'] ?? '我'), 0, 1) : '';
$commentTypeLabel = EntityInteractionService::typeLabel((string) $entityType);
$commentLabel = (string) ($commentEntityLabel ?? $entityLabel ?? $commentTypeLabel);
$commentCountValue = (int) ($comments['count'] ?? 0);
?>
<section class="comment-composer" aria-labelledby="comment-composer-title">
  <div class="comment-composer-head">
    <div>
      <h2 id="comment-composer-title"><?= te('comment.compose') ?></h2>
      <p>围绕「<?= CuiHtml::e($commentLabel) ?>」分享使用体验、规格补充或采购问题。</p>
    </div>
    <span class="comment-object"><?= CuiHtml::e($commentTypeLabel) ?> · <b><?= CuiHtml::e($commentLabel) ?></b></span>
  </div>
  <?php if (!empty($commentComposerError ?? null)): ?>
    <div class="alert alert-error comment-composer-error" role="alert"><?= CuiHtml::e((string) ($commentComposerError ?? '')) ?></div>
  <?php endif; ?>
  <?php if (!Auth::check()): ?>
    <div class="comment-login">
      <span class="comment-login-icon" aria-hidden="true">💬</span>
      <div><b>登录后参与讨论</b><p>登录后可发表评论、回复和点赞，评论会展示在你的账号下。</p></div>
      <a class="btn btn-primary btn-sm" href="<?= CuiHtml::e(Cui::url('/login?next=' . rawurlencode('/comments?entity_type=' . $entityType . '&entity_id=' . $entityId))) ?>">去登录</a>
    </div>
  <?php else: ?>
    <form method="post" action="<?= CuiHtml::e($commentAction) ?>" class="comment-form" data-comment-form enctype="multipart/form-data">
      <?= Cui::csrfField() ?>
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="client_token" value="<?= bin2hex(random_bytes(16)) ?>">
      <?php if (($commentReturnUrl ?? '') !== ''): ?><input type="hidden" name="return" value="<?= CuiHtml::e((string) $commentReturnUrl) ?>"><?php endif; ?>
      <div class="comment-composer-body">
        <div class="comment-avatar" aria-hidden="true"><?= $commentUser !== null ? CuiUserAvatar::render($commentUser, 'sm', (string) ($commentUser['name'] ?? '')) : CuiHtml::e($commentInitial) ?></div>
        <div class="comment-composer-main">
          <label class="sr-only" for="comment-body">评论内容</label>
          <textarea id="comment-body" class="comment-textarea" name="body" rows="4" maxlength="2000" placeholder="说点什么…例如：交期、批次、质检或包装体验" aria-describedby="comment-help comment-count" data-comment-textarea></textarea>
          <div class="comment-help-row">
            <span id="comment-help">文明交流，不公开他人隐私；支持图片、视频、文件上传，正文中的 http(s) 链接会自动识别。</span>
            <span id="comment-count" class="comment-count" data-comment-counter aria-live="polite">0 / 2000</span>
          </div>
          <div class="comment-toolbar">
            <button type="button" class="comment-tool comment-emoji-open" data-emoji-open aria-haspopup="dialog">😊 表情 <span class="comment-tool-count"><?= EmojiCatalog::count() ?></span></button>
            <details class="comment-tool comment-media-tool">
              <summary>📎 上传图片 / 视频 / 文件</summary>
              <div class="comment-media-fields">
                <div class="comment-field comment-upload-field">
                  <label for="comment-attachments">选择文件（最多 9 个）</label>
                  <input id="comment-attachments" class="input comment-file-input" name="attachments[]" type="file" multiple accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,.pdf,.zip,.docx,.xlsx,.txt,.csv">
                </div>
              </div>
              <p class="comment-help">图片 ≤ 8MB、视频 ≤ 50MB、文件 ≤ 20MB；仅支持白名单格式。上传后会随评论展示。</p>
            </details>
            <details class="comment-tool comment-media-tool">
              <summary>🔗 添加链接</summary>
              <div class="comment-media-fields">
                <div class="comment-field"><label for="comment-media-type">类型</label><select id="comment-media-type" class="input" name="media_type"><option value="">不添加</option><option value="image">图片</option><option value="video">视频</option><option value="file">文件</option><option value="link">超链接</option></select></div>
                <div class="comment-field"><label for="comment-media-url">URL</label><input id="comment-media-url" class="input" name="media_url" type="url" inputmode="url" placeholder="https://..." aria-describedby="comment-media-help"></div>
              </div>
              <p id="comment-media-help" class="comment-help">外链仅接受 https://；正文中的链接也会自动变成可点击超链接。</p>
            </details>
            <span class="comment-submit-hint">Ctrl / ⌘ + Enter 发布</span>
            <button type="submit" class="btn btn-primary comment-submit">发布评论</button>
          </div>
          <p class="comment-guideline">发布即表示同意 <a href="<?= Cui::url('/service') ?>">社区规范</a>；请勿发布广告、联系方式或侵权内容。</p>
        </div>
      </div>
    </form>
  <?php endif; ?>
</section>

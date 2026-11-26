<?php
declare(strict_types=1);
/** Comment composer with avatar, toolbar, char counter, object context and accessible controls. */
$commentAction = Cui::url('/comments?entity_type=' . rawurlencode((string) $entityType) . '&entity_id=' . rawurlencode((string) $entityId));
$commentUser = Auth::user();
$commentInitial = $commentUser !== null ? mb_substr((string) ($commentUser['name'] ?? '我'), 0, 1) : '';
$commentTypeLabel = EntityInteractionService::typeLabel((string) $entityType);
$commentLabel = (string) ($commentEntityLabel ?? $commentTypeLabel);
$commentCountValue = (int) ($comments['count'] ?? 0);
?>
<section class="comment-composer" aria-labelledby="comment-composer-title">
  <div class="comment-composer-head">
    <div>
      <h2 id="comment-composer-title">发表评论</h2>
      <p>围绕「<?= CuiHtml::e($commentLabel) ?>」分享使用体验、规格补充或采购问题。</p>
    </div>
    <span class="comment-object"><?= CuiHtml::e($commentTypeLabel) ?> · <b><?= CuiHtml::e($commentLabel) ?></b></span>
  </div>
  <?php if (!Auth::check()): ?>
    <div class="comment-login">
      <span class="comment-login-icon" aria-hidden="true">💬</span>
      <div><b>登录后参与讨论</b><p>登录后可发表评论、回复和点赞，评论会展示在你的账号下。</p></div>
      <a class="btn btn-primary btn-sm" href="<?= CuiHtml::e(Cui::url('/login?next=' . rawurlencode('/comments?entity_type=' . $entityType . '&entity_id=' . $entityId))) ?>">去登录</a>
    </div>
  <?php else: ?>
    <form method="post" action="<?= CuiHtml::e($commentAction) ?>" class="comment-form" data-comment-form>
      <?= Cui::csrfField() ?>
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="client_token" value="<?= bin2hex(random_bytes(16)) ?>">
      <div class="comment-composer-body">
        <div class="comment-avatar" aria-hidden="true"><?= CuiHtml::e($commentInitial) ?></div>
        <div class="comment-composer-main">
          <label class="sr-only" for="comment-body">评论内容</label>
          <textarea id="comment-body" class="comment-textarea" name="body" rows="4" maxlength="2000" placeholder="说点什么…例如：交期、批次、质检或包装体验" aria-describedby="comment-help comment-count"></textarea>
          <div class="comment-help-row">
            <span id="comment-help">文明交流，不公开他人隐私；支持图片/视频链接。</span>
            <span id="comment-count" class="comment-count" aria-live="polite">0 / 2000</span>
          </div>
          <div class="comment-toolbar">
            <details class="comment-tool">
              <summary>😊 表情</summary>
              <div class="comment-emoji-panel" role="group" aria-label="插入表情">
                <?php foreach (['👍' => '赞', '🔥' => '热度', '😂' => '笑脸', '❤️' => '喜欢', '🎉' => '庆祝', '🤝' => '握手'] as $emoji => $label): ?>
                  <button type="button" class="comment-emoji" data-emoji="<?= CuiHtml::e($emoji) ?>" aria-label="插入<?= CuiHtml::e($label) ?>"><?= CuiHtml::e($emoji) ?></button>
                <?php endforeach; ?>
              </div>
            </details>
            <details class="comment-tool comment-media-tool">
              <summary>🖼 添加媒体</summary>
              <div class="comment-media-fields">
                <div class="comment-field"><label for="comment-media-type">类型</label><select id="comment-media-type" class="input" name="media_type"><option value="">不添加</option><option value="image">图片</option><option value="video">视频</option></select></div>
                <div class="comment-field"><label for="comment-media-url">媒体链接</label><input id="comment-media-url" class="input" name="media_url" type="url" inputmode="url" placeholder="https://..." aria-describedby="comment-media-help"></div>
              </div>
              <p id="comment-media-help" class="comment-help">仅接受 https:// 图片或视频地址；媒体会随评论展示。</p>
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

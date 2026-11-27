<?php
declare(strict_types=1);
/** Comment thread items; shared by comments page and /comments/older append endpoint. */
foreach (($comments['items'] ?? []) as $c):
?>
  <article class="comment-item" data-comment-item id="comment-<?= (int) $c['id'] ?>">
    <div class="comment-avatar" aria-hidden="true">用</div>
    <div class="comment-item-main">
      <div class="comment-item-head"><b>用户 #<?= (int) $c['user_id'] ?></b><time datetime="<?= CuiHtml::e((string) $c['created_at']) ?>"><?= CuiHtml::e((string) $c['created_at']) ?></time><?php if ((int) ($c['like_count'] ?? 0) > 0): ?><span class="comment-badge">有用 <?= (int) $c['like_count'] ?></span><?php endif; ?></div>
      <div class="comment-body"><?= CommentText::html((string) $c['body']) ?></div>
      <?php $media = $c['media'] ?? []; require PLATFORM_PATH . '/views/components/comment-media.php'; ?>
      <div class="comment-actions">
        <form method="post" action="<?= CuiHtml::e(Cui::url('/comments?entity_type=' . rawurlencode($entityType) . '&entity_id=' . rawurlencode($entityId))) ?>">
          <?= Cui::csrfField() ?><input type="hidden" name="action" value="like"><input type="hidden" name="comment_id" value="<?= (int) $c['id'] ?>"><?php if (($commentReturnUrl ?? '') !== ''): ?><input type="hidden" name="return" value="<?= CuiHtml::e((string) $commentReturnUrl) ?>"><?php endif; ?>
          <button class="comment-action" type="submit" aria-label="点赞此评论，当前 <?= (int) $c['like_count'] ?> 次"><?= $c['liked'] ? '♥ 已赞' : '♡ 点赞' ?> <span><?= (int) $c['like_count'] ?></span></button>
        </form>
        <?php $replyParentId = (int) $c['id']; $replyAuthorLabel = '用户 #' . (int) $c['user_id']; $replyParentExcerpt = mb_substr(trim((string) $c['body']), 0, 80); require PLATFORM_PATH . '/views/components/reply-composer.php'; ?>
      </div>
      <?php $deepReplies = Database::configured() ? (new PdoCommentRepository(Database::pdo()))->descendants((int) $c['id'], $uid, 500) : []; ?>
      <?php if ($deepReplies !== []): ?>
        <div class="comment-replies">
          <?php require PLATFORM_PATH . '/views/components/comment-replies.php'; ?>
        </div>
      <?php endif; ?>
    </div>
  </article>
<?php endforeach; ?>

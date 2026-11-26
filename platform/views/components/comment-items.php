<?php
declare(strict_types=1);
/** Comment thread items; shared by comments page and /comments/older append endpoint. */
foreach (($comments['items'] ?? []) as $c):
?>
  <article class="comment-item" data-comment-item id="comment-<?= (int) $c['id'] ?>">
    <div class="comment-avatar" aria-hidden="true">用</div>
    <div class="comment-item-main">
      <div class="comment-item-head"><b>用户 #<?= (int) $c['user_id'] ?></b><time datetime="<?= CuiHtml::e((string) $c['created_at']) ?>"><?= CuiHtml::e((string) $c['created_at']) ?></time><?php if ((int) ($c['like_count'] ?? 0) > 0): ?><span class="comment-badge">有用 <?= (int) $c['like_count'] ?></span><?php endif; ?></div>
      <div class="comment-body"><?= nl2br(CuiHtml::e((string) $c['body'])) ?></div>
      <?php if (($c['media'] ?? []) !== []): ?>
        <div class="comment-media">
          <?php foreach (($c['media'] ?? []) as $m): ?>
            <?php if (($m['type'] ?? '') === 'image'): ?><a href="<?= CuiHtml::e((string) $m['url']) ?>" target="_blank" rel="noopener noreferrer"><img src="<?= CuiHtml::e((string) $m['url']) ?>" alt="评论图片" loading="lazy"></a><?php else: ?><video controls preload="metadata" src="<?= CuiHtml::e((string) $m['url']) ?>"></video><?php endif; ?>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <div class="comment-actions">
        <form method="post" action="<?= CuiHtml::e(Cui::url('/comments?entity_type=' . rawurlencode($entityType) . '&entity_id=' . rawurlencode($entityId))) ?>">
          <?= Cui::csrfField() ?><input type="hidden" name="action" value="like"><input type="hidden" name="comment_id" value="<?= (int) $c['id'] ?>">
          <button class="comment-action" type="submit" aria-label="点赞此评论，当前 <?= (int) $c['like_count'] ?> 次"><?= $c['liked'] ? '♥ 已赞' : '♡ 点赞' ?> <span><?= (int) $c['like_count'] ?></span></button>
        </form>
        <details class="comment-reply-wrap">
          <summary class="comment-action">回复</summary>
          <?php $replyParentId = (int) $c['id']; $replyAuthorLabel = '用户 #' . (int) $c['user_id']; $replyParentExcerpt = mb_substr(trim((string) $c['body']), 0, 80); require PLATFORM_PATH . '/views/components/reply-composer.php'; ?>
        </details>
      </div>
      <?php $replies = Database::configured() ? (new PdoCommentRepository(Database::pdo()))->replies((int) $c['id'], $uid) : []; ?>
      <?php if ($replies !== []): ?>
        <div class="comment-replies">
          <?php foreach ($replies as $rep): ?>
            <div class="comment-reply">
              <div class="comment-reply-head"><b>用户 #<?= (int) $rep['user_id'] ?></b><time><?= CuiHtml::e((string) $rep['created_at']) ?></time></div>
              <span><?= nl2br(CuiHtml::e((string) $rep['body'])) ?></span>
              <?php if (($rep['media'] ?? []) !== []): ?><div class="comment-media"><?php foreach ($rep['media'] as $rm): ?><?php if (($rm['type'] ?? '') === 'image'): ?><a href="<?= CuiHtml::e((string) $rm['url']) ?>" target="_blank" rel="noopener noreferrer"><img src="<?= CuiHtml::e((string) $rm['url']) ?>" alt="回复图片" loading="lazy"></a><?php else: ?><video controls preload="metadata" src="<?= CuiHtml::e((string) $rm['url']) ?>"></video><?php endif; ?><?php endforeach; ?></div><?php endif; ?>
              <form method="post" action="<?= CuiHtml::e(Cui::url('/comments?entity_type=' . rawurlencode($entityType) . '&entity_id=' . rawurlencode($entityId))) ?>" class="comment-reply-like"><?= Cui::csrfField() ?><input type="hidden" name="action" value="like"><input type="hidden" name="comment_id" value="<?= (int) $rep['id'] ?>"><button class="<?= $rep['liked'] ? 'comment-action is-liked' : 'comment-action' ?>" type="submit"><?= $rep['liked'] ? '♥ 已赞' : '♡ 点赞' ?> <?= (int) $rep['like_count'] ?></button></form>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </article>
<?php endforeach; ?>

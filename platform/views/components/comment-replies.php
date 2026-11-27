<?php
declare(strict_types=1);
/** 任意深度评论后代：扁平渲染 + 视觉缩进上限，避免深层无限缩进撑破页面。 */
$deepReplies = $deepReplies ?? [];
$uid = (int) ($uid ?? 0);
foreach ($deepReplies as $rep):
    $depth = max(1, (int) ($rep['depth'] ?? 1));
    $indent = min($depth, 10) * 14;
    $replyParentId = (int) $rep['id'];
    $replyAuthorLabel = '用户 #' . (int) ($rep['user_id'] ?? 0);
    $replyParentExcerpt = mb_substr(trim((string) ($rep['body'] ?? '')), 0, 80);
?>
  <article class="comment-reply" data-comment-item data-depth="<?= $depth ?>" style="margin-left:<?= $indent ?>px">
    <div class="comment-reply-head">
      <b>用户 #<?= (int) ($rep['user_id'] ?? 0) ?></b>
      <time datetime="<?= CuiHtml::e((string) $rep['created_at']) ?>"><?= CuiHtml::e((string) $rep['created_at']) ?></time>
      <?php if ($depth > 1): ?><span class="comment-depth-label">第 <?= $depth ?> 层</span><?php endif; ?>
    </div>
    <div class="comment-body"><?= nl2br(CuiHtml::e((string) ($rep['body'] ?? ''))) ?></div>
    <?php if (($rep['media'] ?? []) !== []): ?>
      <div class="comment-media">
        <?php foreach ($rep['media'] as $m): ?>
          <?php if (($m['type'] ?? '') === 'image'): ?><a href="<?= CuiHtml::e((string) $m['url']) ?>" target="_blank" rel="noopener noreferrer"><img src="<?= CuiHtml::e((string) $m['url']) ?>" alt="评论图片" loading="lazy"></a><?php else: ?><video controls preload="metadata" src="<?= CuiHtml::e((string) $m['url']) ?>"></video><?php endif; ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <div class="comment-actions">
      <form method="post" action="<?= CuiHtml::e(Cui::url('/comments?entity_type=' . rawurlencode((string) $entityType) . '&entity_id=' . rawurlencode((string) $entityId))) ?>" class="comment-reply-like">
        <?= Cui::csrfField() ?><input type="hidden" name="action" value="like"><input type="hidden" name="comment_id" value="<?= (int) $rep['id'] ?>">
        <button class="<?= $rep['liked'] ? 'comment-action is-liked' : 'comment-action' ?>" type="submit" aria-label="点赞此回复">👍 <?= (int) ($rep['like_count'] ?? 0) ?></button>
      </form>
      <?php require PLATFORM_PATH . '/views/components/reply-composer.php'; ?>
    </div>
  </article>
<?php endforeach; ?>

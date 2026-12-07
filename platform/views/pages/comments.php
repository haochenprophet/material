<?php
declare(strict_types=1);
$entityType = strtolower(trim((string) ($_GET['entity_type'] ?? 'material')));
$entityId = trim((string) ($_GET['entity_id'] ?? ''));
$q = trim((string) ($_GET['q'] ?? ''));
$q = mb_substr($q, 0, 80);
$before = (int) ($_GET['before'] ?? 0);
$comments = ['items' => [], 'next' => 0, 'count' => 0, 'total' => 0, 'has_more' => false];
$uid = Auth::check() ? (int) (Auth::user()['id'] ?? 0) : 0;
$service = null;
$invalid = '';
$entityLabel = '';
if ($entityId !== '' && Database::configured()) {
    try {
        $service = new EntityInteractionService(Database::pdo());
        [$entityType, $entityId] = $service->normalize($entityType, $entityId);
        $entityLabel = $service->entityLabel($entityType, $entityId);
        $comments = $service->commentsThread($entityType, $entityId, $before, 20, $uid);
    } catch (Throwable $e) { $invalid = UserError::message($e, '数据读取失败'); }
}
$notice = Cui::flash('comment_notice'); $error = Cui::flash('comment_error') ?? ($invalid !== '' ? $invalid : null);
$backMap = ['store' => '/shops', 'material' => '/search', 'enterprise' => '/enterprises/' . (int) $entityId, 'buyer' => '/account', 'seller' => '/seller', 'bom' => '/bom', 'ui' => '/ui'];
$backHref = $backMap[$entityType] ?? '/search';
$composeInline = array_key_exists('compose', $_GET);
$composeHref = Cui::url('/comments?entity_type=' . rawurlencode((string) $entityType) . '&entity_id=' . rawurlencode((string) $entityId) . '&compose=1#comment-thread');
$composeLabel = te('comment.compose');
$threadUrl = '/comments?entity_type=' . rawurlencode((string) $entityType) . '&entity_id=' . rawurlencode((string) $entityId);
$searchClearHref = Cui::url($threadUrl . '#comment-thread');
echo '<div class="comment-page">';
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '评论社区']]);
echo CuiPageHeader::render([
    'title' => '评论社区',
    'actions' => [
        '<a class="btn btn-primary" href="' . CuiHtml::e($composeHref) . '" data-comment-compose-open aria-haspopup="dialog">' . $composeLabel . '</a>',
        CuiButton::render(['label' => '返回', 'href' => $backHref]),
    ],
]);
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
$commentComposerError = $error;
if ($entityId === '' || $invalid !== '') {
    echo '<section class="comment-empty"><div class="comment-empty-icon" aria-hidden="true">💬</div><h2>无法打开评论</h2><p>' . ($invalid !== '' ? CuiHtml::e($invalid) : '缺少评论对象，请从物料、店铺、企业或 BOM 页面进入。') . '</p><a class="btn" href="/search">去找物料</a></section>';
    echo '</div>';
    return;
}
$stats = ['total' => 0, 'roots' => 0, 'replies' => 0, 'users' => 0, 'likes' => 0, 'latest' => ''];
$search = ['items' => [], 'count' => 0];
if ($service !== null) {
    try {
        $stats = $service->commentStats($entityType, $entityId);
        if ($q !== '') {
            $search = $service->searchComments($entityType, $entityId, $q, 50, $uid);
        }
    } catch (Throwable $e) {
        if ($commentComposerError === null) { $commentComposerError = UserError::message($e, '评论统计失败'); }
    }
}
$commentEntityLabel = $entityLabel;
?>
<section class="comment-tools" aria-label="<?= te('comment.stats') ?>">
  <form class="comment-search" method="get" action="<?= CuiHtml::e(Cui::url('/comments')) ?>" role="search">
    <input type="hidden" name="entity_type" value="<?= CuiHtml::e($entityType) ?>">
    <input type="hidden" name="entity_id" value="<?= CuiHtml::e($entityId) ?>">
    <div class="comment-search-box">
      <label class="sr-only" for="comment-search-q"><?= te('comment.search_placeholder') ?></label>
      <input id="comment-search-q" class="input comment-search-input" type="search" name="q" value="<?= CuiHtml::e($q) ?>" placeholder="<?= te('comment.search_placeholder') ?>" maxlength="80" autocomplete="off">
      <button class="btn btn-primary comment-search-submit" type="submit"><?= te('comment.search') ?></button>
      <?php if ($q !== ''): ?><a class="btn comment-search-clear" href="<?= CuiHtml::e($searchClearHref) ?>"><?= te('comment.search_clear') ?></a><?php endif; ?>
    </div>
  </form>
  <div class="comment-stats">
    <span class="comment-stat"><b><?= (int) $stats['total'] ?></b><span><?= te('comment.stats_total') ?></span></span>
    <span class="comment-stat"><b><?= (int) $stats['replies'] ?></b><span><?= te('comment.stats_replies') ?></span></span>
    <span class="comment-stat"><b><?= (int) $stats['users'] ?></b><span><?= te('comment.stats_users') ?></span></span>
    <span class="comment-stat"><b><?= (int) $stats['likes'] ?></b><span><?= te('comment.stats_likes') ?></span></span>
  </div>
</section>
<?php
if ($composeInline) {
    // 无 JS 兜底：/comments?...&compose=1 直接渲染表单，提交后重定向回评论树。
    require PLATFORM_PATH . '/views/components/comment-composer.php';
} else {
    // 默认：表单收进弹窗，页面空间留给评论树（无 JS 时上面的 ?compose=1 链接仍可用）。
    echo '<a class="comment-compose-fab" href="' . CuiHtml::e($composeHref) . '" data-comment-compose-open aria-haspopup="dialog"><span aria-hidden="true">✎</span> ' . $composeLabel . '</a>';
    echo '<dialog class="comment-compose-dialog" id="comment-compose-dialog" aria-labelledby="comment-composer-title"' . ($error !== null ? ' data-comment-compose-autoopen="1"' : '') . '>';
    echo '<button type="button" class="comment-compose-close" data-comment-compose-close aria-label="' . te('comment.compose_close') . '">×</button>';
    require PLATFORM_PATH . '/views/components/comment-composer.php';
    echo '</dialog>';
}
if ($q !== '') {
    ?>
<section class="comment-thread comment-search-panel" id="comment-thread" aria-labelledby="comment-search-title">
  <div class="comment-thread-head">
    <div><h2 id="comment-search-title"><?= te('comment.search_results') ?></h2><p><?= te('comment.search_match', ['n' => (int) $search['count']]) ?> · 「<?= CuiHtml::e($q) ?>」</p></div>
  </div>
  <?php if ($search['items'] === []): ?>
    <div class="comment-empty comment-empty-soft"><div class="comment-empty-icon" aria-hidden="true">⌕</div><h3><?= te('comment.search_empty') ?></h3></div>
  <?php else: ?>
    <div class="comment-search-list">
      <?php foreach ($search['items'] as $hit): $hitParentId = (int) ($hit['parent_id'] ?? 0); $hitTarget = $hitParentId > 0 ? $hitParentId : (int) $hit['id']; ?>
        <article class="comment-search-hit">
          <div class="comment-avatar" aria-hidden="true">用</div>
          <div class="comment-search-hit-main">
            <div class="comment-item-head">
              <b>用户 #<?= (int) $hit['user_id'] ?></b>
              <time datetime="<?= CuiHtml::e((string) $hit['created_at']) ?>"><?= CuiHtml::e((string) $hit['created_at']) ?></time>
              <?php if ($hitParentId > 0): ?><span class="comment-badge">回复</span><?php endif; ?>
              <?php if ((int) ($hit['like_count'] ?? 0) > 0): ?><span class="comment-badge">有用 <?= (int) $hit['like_count'] ?></span><?php endif; ?>
            </div>
            <div class="comment-body"><?= CommentText::html((string) $hit['body']) ?></div>
            <?php if ($hitParentId > 0 && ($hit['parent_body'] ?? null) !== null): ?>
              <p class="comment-search-context">回复 用户 #<?= (int) ($hit['parent_user_id'] ?? 0) ?>：<?= CuiHtml::e(mb_substr(trim((string) $hit['parent_body']), 0, 90)) ?></p>
            <?php endif; ?>
            <a class="comment-search-link" href="<?= CuiHtml::e(Cui::url($threadUrl . '#comment-' . $hitTarget)) ?>"><?= te('comment.view_context') ?></a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
    <?php
} else {
    ?>
<section class="comment-thread" id="comment-thread" aria-labelledby="comment-thread-title">
  <div class="comment-thread-head">
    <div><h2 id="comment-thread-title">全部评论</h2><p><?= (int) $stats['total'] ?> 条评论 · 最新优先 · 按时间排序</p></div>
    <span class="comment-thread-object"><?= CuiHtml::e(EntityInteractionService::typeLabel($entityType)) ?> · <?= CuiHtml::e($entityLabel) ?></span>
  </div>
  <?php if ($comments['items'] === []): ?>
    <div class="comment-empty comment-empty-soft"><div class="comment-empty-icon" aria-hidden="true">✎</div><h3>还没有评论</h3><p>成为第一个分享体验的人，帮其他采购者少走弯路。</p></div>
  <?php else: ?>
    <div data-comment-list>
      <?php require PLATFORM_PATH . '/views/components/comment-items.php'; ?>
    </div>
  <?php endif; ?>
  <?php if ((int) $comments['next'] > 0): ?><div class="comment-more"><a class="btn" data-load-older data-before="<?= (int) $comments['next'] ?>" href="<?= CuiHtml::e(Cui::url($threadUrl . '&before=' . (int) $comments['next'])) ?>">加载更早的评论</a></div><?php endif; ?>
</section>
    <?php
}
echo '</div>';
require PLATFORM_PATH . '/views/components/emoji-dialog.php';
require PLATFORM_PATH . '/views/components/comment-script.php';

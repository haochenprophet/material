<?php
declare(strict_types=1);
$entityType = strtolower(trim((string) ($_GET['entity_type'] ?? 'material')));
$entityId = trim((string) ($_GET['entity_id'] ?? ''));
$after = (int) ($_GET['after'] ?? 0);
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
echo '<div class="comment-page">';
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '评论社区']]);
echo CuiPageHeader::render([
    'title' => '评论社区',
    'subtitle' => '围绕「' . ($entityLabel !== '' ? $entityLabel : EntityInteractionService::typeLabel($entityType)) . '」的文字、图片、视频、文件、表情与超链接讨论；支持无限层级回复、点赞与分页。',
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
$commentEntityLabel = $entityLabel;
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
?>
<section class="comment-thread" id="comment-thread" aria-labelledby="comment-thread-title">
  <div class="comment-thread-head">
    <div><h2 id="comment-thread-title">全部评论</h2><p><?= (int) $comments['total'] ?> 条评论 · 最新优先 · 按时间排序</p></div>
    <span class="comment-thread-object"><?= CuiHtml::e(EntityInteractionService::typeLabel($entityType)) ?> · <?= CuiHtml::e($entityLabel) ?></span>
  </div>
  <?php if ($comments['items'] === []): ?>
    <div class="comment-empty comment-empty-soft"><div class="comment-empty-icon" aria-hidden="true">✎</div><h3>还没有评论</h3><p>成为第一个分享体验的人，帮其他采购者少走弯路。</p></div>
  <?php else: ?>
    <div data-comment-list>
      <?php require PLATFORM_PATH . '/views/components/comment-items.php'; ?>
    </div>
  <?php endif; ?>
  <?php if ((int) $comments['next'] > 0): ?><div class="comment-more"><a class="btn" data-load-older data-before="<?= (int) $comments['next'] ?>" href="<?= CuiHtml::e(Cui::url('/comments?entity_type=' . rawurlencode($entityType) . '&entity_id=' . rawurlencode($entityId) . '&before=' . (int) $comments['next'])) ?>">加载更早的评论</a></div><?php endif; ?>
</section>
</div>
<?php require PLATFORM_PATH . '/views/components/emoji-dialog.php'; ?>
<?php require PLATFORM_PATH . '/views/components/comment-script.php'; ?>

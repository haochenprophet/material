<?php
declare(strict_types=1);
$entityType = strtolower(trim((string) ($_GET['entity_type'] ?? 'material')));
$entityId = trim((string) ($_GET['entity_id'] ?? ''));
$after = (int) ($_GET['after'] ?? 0);
$comments = ['items' => [], 'next' => 0, 'count' => 0];
$uid = Auth::check() ? (int) (Auth::user()['id'] ?? 0) : 0;
$service = null;
$invalid = '';
if ($entityId !== '' && Database::configured()) {
    try {
        $service = new EntityInteractionService(Database::pdo());
        [$entityType, $entityId] = $service->normalize($entityType, $entityId);
        $comments = $service->comments($entityType, $entityId, $after, 20, $uid);
    } catch (Throwable $e) { $invalid = $e->getMessage(); }
}
$notice = Cui::flash('comment_notice'); $error = Cui::flash('comment_error') ?? ($invalid !== '' ? $invalid : null);
echo CuiBreadcrumb::render([['label'=>'首页','href'=>'/'],['label'=>'评论']]);
echo CuiPageHeader::render(['title'=>'评论社区','subtitle'=>'文字、图片、视频、表情；支持无限分页、回复、点赞与软删除。','actions'=>[CuiButton::render(['label'=>'返回物料','href'=>'/search'])]]);
if ($notice !== null) { echo '<div class="alert alert-ok">'.CuiHtml::e($notice).'</div>'; }
if ($error !== null) { echo '<div class="alert alert-error">'.CuiHtml::e($error).'</div>'; }
if ($entityId === '' || $invalid !== '') { echo '<section class="service-panel"><p class="hint">'.($invalid !== '' ? CuiHtml::e($invalid) : '缺少评论对象。请从物料/店铺/企业/BOM 等页面进入评论。').'</p></section>'; return; }
echo '<section class="service-panel"><div class="section-head"><h3>发表评论</h3><span>'.CuiHtml::e(EntityInteractionService::typeLabel($entityType)).' · '.CuiHtml::e($entityId).'</span></div>';
if (!Auth::check()) { echo '<p class="hint">登录后可评论。<a href="'.Cui::url('/login?next=' . rawurlencode('/comments?entity_type='.$entityType.'&entity_id='.$entityId)).'">去登录</a></p>'; } else {
    echo '<form method="post" action="'.Cui::url('/comments?entity_type='.rawurlencode($entityType).'&entity_id='.rawurlencode($entityId)).'" class="cat-filter">'.Cui::csrfField().'<input type="hidden" name="action" value="add"><input type="hidden" name="client_token" value="'.bin2hex(random_bytes(16)).'">';
    echo '<div class="filter-group"><span>内容</span><textarea class="input" name="body" rows="3" maxlength="5000" placeholder="说点什么…"></textarea></div>';
    echo '<div class="filter-group"><span>媒体类型</span><select class="input" name="media_type"><option value="">无</option><option value="image">图片</option><option value="video">视频</option></select></div>';
    echo '<div class="filter-group"><span>媒体 URL</span><input class="input" name="media_url" placeholder="https://..."></div>';
    echo '<div class="filter-group"><span>表情</span><span class="cat-filter"><a href="#" data-emoji="👍">👍</a> <a href="#" data-emoji="🔥">🔥</a> <a href="#" data-emoji="😂">😂</a> <a href="#" data-emoji="❤️">❤️</a> <a href="#" data-emoji="🎉">🎉</a></span></div>';
    echo '<div class="filter-actions">'.CuiButton::render(['label'=>'发布评论','variant'=>'primary','type'=>'submit']).'</div></form>';
}
echo '</section>';
echo '<section class="service-panel"><div class="section-head"><h3>最新评论</h3><span>'.$comments['count'].' 条</span></div>';
if ($comments['items'] === []) { echo '<p class="hint">还没有评论，来抢沙发。</p>'; } else {
    foreach ($comments['items'] as $c) {
        echo '<article class="comment-card"><div class="comment-head"><b>用户 #'.(int)$c['user_id'].'</b><span>'.CuiHtml::e((string)$c['created_at']).'</span></div>';
        echo '<div class="comment-body">'.nl2br(CuiHtml::e((string)$c['body'])).'</div>';
        if (($c['media'] ?? []) !== []) { echo '<div class="comment-media">'; foreach (($c['media'] ?? []) as $m) { if (($m['type'] ?? '') === 'image') { echo '<img src="'.CuiHtml::e((string)$m['url']).'" alt="评论图片" loading="lazy">'; } else { echo '<video controls preload="metadata" src="'.CuiHtml::e((string)$m['url']).'"></video>'; } } echo '</div>'; }
        echo '<div class="comment-actions"><form method="post" action="'.Cui::url('/comments?entity_type='.rawurlencode($entityType).'&entity_id='.rawurlencode($entityId)).'" style="display:inline">'.Cui::csrfField().'<input type="hidden" name="action" value="like"><input type="hidden" name="comment_id" value="'.(int)$c['id'].'"><button class="btn btn-sm" type="submit">'.($c['liked'] ? '♥ 已赞' : '♡ 点赞').' '. (int)$c['like_count'].'</button></form>';
        echo '<form method="post" action="'.Cui::url('/comments?entity_type='.rawurlencode($entityType).'&entity_id='.rawurlencode($entityId)).'" class="comment-reply-form">'.Cui::csrfField().'<input type="hidden" name="action" value="reply"><input type="hidden" name="parent_id" value="'.(int)$c['id'].'"><input type="hidden" name="client_token" value="'.bin2hex(random_bytes(16)).'"><input class="input" name="body" maxlength="2000" required placeholder="回复这条评论…"><button class="btn btn-sm" type="submit">回复</button></form></div>';
        $replies = Database::configured() ? (new PdoCommentRepository(Database::pdo()))->replies((int)$c['id'], $uid) : [];
        if ($replies !== []) { echo '<div class="comment-replies">'; foreach ($replies as $rep) { echo '<div class="comment-reply"><b>用户 #'.(int)$rep['user_id'].'</b> '.CuiHtml::e((string)$rep['body']).'</div>'; } echo '</div>'; }
        echo '</article>';
    }
    if ($comments['next'] > 0) { echo '<p><a class="btn" href="'.Cui::url('/comments?entity_type='.rawurlencode($entityType).'&entity_id='.rawurlencode($entityId).'&after='.$comments['next']).'">下一页</a></p>'; }
}
echo '</section>';
?>
<script nonce="<?= CuiHtml::e(Cui::cspNonce()) ?>">
document.querySelectorAll('[data-emoji]').forEach(function(el){el.addEventListener('click',function(e){e.preventDefault();var t=document.querySelector('textarea[name=body]');if(t){t.value+=el.dataset.emoji;t.focus();}});});
</script>

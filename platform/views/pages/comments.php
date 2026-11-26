<?php
declare(strict_types=1);
$entityType = strtolower(trim((string) ($_GET['entity_type'] ?? 'material')));
$entityId = trim((string) ($_GET['entity_id'] ?? ''));
$after = (int) ($_GET['after'] ?? 0);
$comments = ['items' => [], 'next' => 0, 'count' => 0];
$uid = Auth::check() ? (int) (Auth::user()['id'] ?? 0) : 0;
$service = null;
$invalid = '';
$entityLabel = '';
if ($entityId !== '' && Database::configured()) {
    try {
        $service = new EntityInteractionService(Database::pdo());
        [$entityType, $entityId] = $service->normalize($entityType, $entityId);
        $entityLabel = $service->entityLabel($entityType, $entityId);
        $comments = $service->comments($entityType, $entityId, $after, 20, $uid);
    } catch (Throwable $e) { $invalid = $e->getMessage(); }
}
$notice = Cui::flash('comment_notice'); $error = Cui::flash('comment_error') ?? ($invalid !== '' ? $invalid : null);
$backMap = ['store' => '/shops', 'material' => '/search', 'enterprise' => '/enterprises/' . (int) $entityId, 'buyer' => '/account', 'seller' => '/seller', 'bom' => '/bom', 'ui' => '/ui'];
$backHref = $backMap[$entityType] ?? '/search';
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '评论社区']]);
echo CuiPageHeader::render([
    'title' => '评论社区',
    'subtitle' => '围绕「' . ($entityLabel !== '' ? $entityLabel : EntityInteractionService::typeLabel($entityType)) . '」的文字、图片、视频、表情讨论；支持回复、点赞与分页。',
    'actions' => [CuiButton::render(['label' => '返回', 'href' => $backHref])],
]);
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
if ($entityId === '' || $invalid !== '') {
    echo '<section class="comment-empty"><div class="comment-empty-icon" aria-hidden="true">💬</div><h2>无法打开评论</h2><p>' . ($invalid !== '' ? CuiHtml::e($invalid) : '缺少评论对象，请从物料、店铺、企业或 BOM 页面进入。') . '</p><a class="btn" href="/search">去找物料</a></section>';
    return;
}
$commentEntityLabel = $entityLabel;
require PLATFORM_PATH . '/views/components/comment-composer.php';
?>
<section class="comment-thread" aria-labelledby="comment-thread-title">
  <div class="comment-thread-head">
    <div><h2 id="comment-thread-title">全部评论</h2><p><?= (int) $comments['count'] ?> 条当前页可见评论 · 按时间排序</p></div>
    <span class="comment-thread-object"><?= CuiHtml::e(EntityInteractionService::typeLabel($entityType)) ?> · <?= CuiHtml::e($entityLabel) ?></span>
  </div>
  <?php if ($comments['items'] === []): ?>
    <div class="comment-empty comment-empty-soft"><div class="comment-empty-icon" aria-hidden="true">✎</div><h3>还没有评论</h3><p>成为第一个分享体验的人，帮其他采购者少走弯路。</p></div>
  <?php else: ?>
    <?php foreach ($comments['items'] as $c): ?>
      <article class="comment-item" id="comment-<?= (int) $c['id'] ?>">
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
              <form method="post" action="<?= CuiHtml::e(Cui::url('/comments?entity_type=' . rawurlencode($entityType) . '&entity_id=' . rawurlencode($entityId))) ?>" class="comment-reply-form">
                <?= Cui::csrfField() ?><input type="hidden" name="action" value="reply"><input type="hidden" name="parent_id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="client_token" value="<?= bin2hex(random_bytes(16)) ?>">
                <label class="sr-only" for="reply-<?= (int) $c['id'] ?>">回复内容</label><input id="reply-<?= (int) $c['id'] ?>" class="input" name="body" maxlength="2000" required placeholder="回复这条评论…"><button class="btn btn-sm" type="submit">发布回复</button>
              </form>
            </details>
          </div>
          <?php $replies = Database::configured() ? (new PdoCommentRepository(Database::pdo()))->replies((int) $c['id'], $uid) : []; ?>
          <?php if ($replies !== []): ?>
            <div class="comment-replies">
              <?php foreach ($replies as $rep): ?><div class="comment-reply"><b>用户 #<?= (int) $rep['user_id'] ?></b><span><?= CuiHtml::e((string) $rep['body']) ?></span></div><?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
  <?php if ((int) $comments['next'] > 0): ?><div class="comment-more"><a class="btn" href="<?= CuiHtml::e(Cui::url('/comments?entity_type=' . rawurlencode($entityType) . '&entity_id=' . rawurlencode($entityId) . '&after=' . (int) $comments['next'])) ?>">加载更早的评论</a></div><?php endif; ?>
</section>
<script nonce="<?= CuiHtml::e(Cui::cspNonce()) ?>">
(function(){
  var f=document.querySelector('[data-comment-form]'); if(!f) return;
  var t=f.querySelector('textarea[name=body]'), c=f.querySelector('#comment-count'), btn=f.querySelector('.comment-submit');
  function sync(){ if(!t||!c) return; c.textContent=t.value.length+' / 2000'; c.classList.toggle('is-near', t.value.length>1800); }
  if(t){ t.addEventListener('input',sync); sync();
    t.addEventListener('keydown',function(e){ if((e.ctrlKey||e.metaKey)&&e.key==='Enter'){ e.preventDefault(); f.requestSubmit ? f.requestSubmit() : f.submit(); } });
  }
  var search=f.querySelector('[data-emoji-search]'), groups=f.querySelector('[data-emoji-groups]'), none=f.querySelector('[data-emoji-none]'), current='all';
  var recentBox=f.querySelector('[data-emoji-recent]'), recentGrid=f.querySelector('[data-emoji-recent-grid]');
  var recent=[];
  try{ recent=JSON.parse(localStorage.getItem('comment-emoji-recent')||'[]'); if(!Array.isArray(recent)) recent=[]; }catch(err){ recent=[]; }
  function bindEmoji(root){ if(!root) return; root.querySelectorAll('[data-emoji]').forEach(function(e){ e.addEventListener('click',function(){ insertEmoji(e.dataset.emoji||''); }); }); }
  function insertEmoji(emoji){ if(!t||!emoji) return; var start=typeof t.selectionStart==='number'?t.selectionStart:t.value.length; var end=typeof t.selectionEnd==='number'?t.selectionEnd:start; t.value=t.value.slice(0,start)+emoji+t.value.slice(end); t.focus(); try{t.selectionStart=t.selectionEnd=start+emoji.length;}catch(err){} sync(); remember(emoji); }
  function remember(emoji){ recent=[emoji].concat(recent.filter(function(x){return x!==emoji;})).slice(0,8); try{localStorage.setItem('comment-emoji-recent',JSON.stringify(recent));}catch(err){} renderRecent(); }
  function renderRecent(){ if(!recentBox||!recentGrid) return; recentGrid.textContent=''; recent.forEach(function(emoji){ var b=document.createElement('button'); b.type='button'; b.className='comment-emoji'; b.setAttribute('data-emoji',emoji); b.setAttribute('aria-label','最近使用 '+emoji); b.textContent=emoji; recentGrid.appendChild(b); }); recentBox.hidden=recent.length===0; bindEmoji(recentGrid); }
  function filter(){ if(!groups) return; var q=(search&&search.value||'').trim().toLowerCase(); var visible=0;
    groups.querySelectorAll('[data-emoji-group]').forEach(function(g){ var cat=g.getAttribute('data-emoji-group'); var showCat=current==='all'||current===cat; var groupVisible=0;
      g.querySelectorAll('[data-emoji]').forEach(function(b){ var hay=((b.getAttribute('data-label')||'')+' '+(b.getAttribute('data-keywords')||'')+' '+(b.dataset.emoji||'')).toLowerCase(); var show=showCat&&(!q||hay.indexOf(q)!==-1); b.hidden=!show; if(show){groupVisible++;visible++;} });
      g.hidden=!groupVisible;
    });
    if(none) none.hidden=visible!==0;
    if(recentBox) recentBox.hidden=q!==''||recent.length===0;
  }
  f.querySelectorAll('[data-emoji-tab]').forEach(function(tab){ tab.addEventListener('click',function(){ current=tab.getAttribute('data-emoji-tab')||'all'; f.querySelectorAll('[data-emoji-tab]').forEach(function(x){x.classList.toggle('is-active',x===tab);x.setAttribute('aria-selected',x===tab?'true':'false');}); filter(); }); });
  if(search) search.addEventListener('input',filter);
  bindEmoji(f.querySelector('[data-emoji-groups]'));
  renderRecent();
  var emojiTool=f.querySelector('.comment-emoji-tool'), emojiTrigger=emojiTool?emojiTool.querySelector('[data-emoji-trigger]'):null;
  function closeEmoji(){ if(!emojiTool||!emojiTool.open) return; emojiTool.open=false; document.body.classList.remove('emoji-open'); if(emojiTrigger) emojiTrigger.focus(); }
  if(emojiTool){
    emojiTool.addEventListener('toggle',function(){ document.body.classList.toggle('emoji-open',emojiTool.open); if(emojiTrigger) emojiTrigger.setAttribute('aria-expanded',emojiTool.open?'true':'false'); if(emojiTool.open&&search) setTimeout(function(){search.focus();},30); });
    emojiTool.querySelectorAll('[data-emoji-close]').forEach(function(x){ x.addEventListener('click',function(e){ e.preventDefault(); e.stopPropagation(); closeEmoji(); }); });
    document.addEventListener('click',function(e){ if(emojiTool.open&&!emojiTool.contains(e.target)) closeEmoji(); });
    document.addEventListener('keydown',function(e){ if(e.key==='Escape'&&emojiTool.open){ e.preventDefault(); closeEmoji(); } });
  }
})();
</script>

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
  <?php endif; ?>
  <?php if ((int) $comments['next'] > 0): ?><div class="comment-more"><a class="btn" href="<?= CuiHtml::e(Cui::url('/comments?entity_type=' . rawurlencode($entityType) . '&entity_id=' . rawurlencode($entityId) . '&after=' . (int) $comments['next'])) ?>">加载更早的评论</a></div><?php endif; ?>
</section>
<?php require PLATFORM_PATH . '/views/components/emoji-dialog.php'; ?>
<script nonce="<?= CuiHtml::e(Cui::cspNonce()) ?>">
(function(){
  var dialog=document.getElementById('comment-emoji-dialog');
  var activeTextarea=null,lastTrigger=null,current='all',recent=[],selected=[],lastInsertion=null;
  var search=dialog?dialog.querySelector('[data-emoji-search]'):null;
  var groups=dialog?dialog.querySelector('[data-emoji-groups]'):null;
  var none=dialog?dialog.querySelector('[data-emoji-none]'):null;
  var recentBox=dialog?dialog.querySelector('[data-emoji-recent]'):null;
  var recentGrid=dialog?dialog.querySelector('[data-emoji-recent-grid]'):null;
  var selectedCount=dialog?dialog.querySelector('[data-emoji-selected-count]'):null;
  var chips=dialog?dialog.querySelector('[data-emoji-chips]'):null;
  var previewText=dialog?dialog.querySelector('[data-emoji-preview-text]'):null;
  var live=dialog?dialog.querySelector('[data-emoji-live]'):null;
  var undoBtn=dialog?dialog.querySelector('[data-emoji-undo]'):null;
  try{ recent=JSON.parse(localStorage.getItem('comment-emoji-recent')||'[]'); if(!Array.isArray(recent)) recent=[]; }catch(err){ recent=[]; }
  function openDialog(){ if(!dialog) return; if(typeof dialog.showModal==='function'){ if(!dialog.open) dialog.showModal(); } else { dialog.setAttribute('open',''); } document.body.classList.add('emoji-open'); }
  function closeDialog(){ if(!dialog) return; if(typeof dialog.close==='function'&&dialog.open){ dialog.close(); } else { dialog.removeAttribute('open'); } document.body.classList.remove('emoji-open'); if(lastTrigger){ lastTrigger.focus(); lastTrigger=null; } activeTextarea=null; }
  function insertEmoji(emoji, sourceButton){ if(!activeTextarea||!emoji) return; var t=activeTextarea; var start=typeof t.selectionStart==='number'?t.selectionStart:t.value.length; var end=typeof t.selectionEnd==='number'?t.selectionEnd:start; t.value=t.value.slice(0,start)+emoji+t.value.slice(end); t.focus(); try{t.selectionStart=t.selectionEnd=start+emoji.length;}catch(err){} t.dispatchEvent(new Event('input',{bubbles:true})); lastInsertion={text:emoji,start:start}; selected.push(emoji); if(sourceButton){ sourceButton.classList.add('is-picked'); setTimeout(function(){sourceButton.classList.remove('is-picked');},450); } remember(emoji); updatePreview(emoji); }
  function updatePreview(last){ if(selectedCount) selectedCount.textContent=String(selected.length); if(chips){ chips.textContent=''; selected.slice(-12).forEach(function(emoji){ var s=document.createElement('span'); s.textContent=emoji; chips.appendChild(s); }); } if(previewText){ var text=activeTextarea?activeTextarea.value.trim():''; previewText.textContent=text?('正文：'+(text.length>90?'…'+text.slice(-90):text)):'点击表情后，这里显示正文预览'; } if(live) live.textContent=last?('已插入 '+last+'，当前共 '+selected.length+' 个表情'):('已插入 '+selected.length+' 个表情'); if(undoBtn) undoBtn.disabled=!lastInsertion||!activeTextarea; }
  function undoLast(){ if(!lastInsertion||!activeTextarea) return; var t=activeTextarea; var pos=lastInsertion.start; var emoji=lastInsertion.text; if(t.value.slice(pos,pos+emoji.length)===emoji){ t.value=t.value.slice(0,pos)+t.value.slice(pos+emoji.length); t.focus(); try{t.selectionStart=t.selectionEnd=pos;}catch(err){} t.dispatchEvent(new Event('input',{bubbles:true})); selected.pop(); lastInsertion=null; updatePreview(''); } }
  function remember(emoji){ recent=[emoji].concat(recent.filter(function(x){return x!==emoji;})).slice(0,8); try{localStorage.setItem('comment-emoji-recent',JSON.stringify(recent));}catch(err){} renderRecent(); }
  function renderRecent(){ if(!recentBox||!recentGrid) return; recentGrid.textContent=''; recent.forEach(function(emoji){ var b=document.createElement('button'); b.type='button'; b.className='comment-emoji'; b.setAttribute('data-emoji',emoji); b.setAttribute('aria-label','最近使用 '+emoji); b.textContent=emoji; recentGrid.appendChild(b); }); recentBox.hidden=recent.length===0; }
  function filter(){ if(!groups) return; var q=(search&&search.value||'').trim().toLowerCase(); var visible=0; groups.querySelectorAll('[data-emoji-group]').forEach(function(g){ var cat=g.getAttribute('data-emoji-group'); var showCat=current==='all'||current===cat; var groupVisible=0; g.querySelectorAll('[data-emoji]').forEach(function(b){ var hay=((b.getAttribute('data-label')||'')+' '+(b.getAttribute('data-keywords')||'')+' '+(b.dataset.emoji||'')).toLowerCase(); var show=showCat&&(!q||hay.indexOf(q)!==-1); b.hidden=!show; if(show){groupVisible++;visible++;} }); g.hidden=!groupVisible; }); if(none) none.hidden=visible!==0; if(recentBox) recentBox.hidden=q!==''||recent.length===0; }
  function openFor(trigger){ activeTextarea=trigger.closest('form')?trigger.closest('form').querySelector('textarea[name=body]'):null; lastTrigger=trigger; selected=[]; lastInsertion=null; updatePreview(''); openDialog(); if(search){ search.value=''; current='all'; filter(); setTimeout(function(){search.focus();},30); } }
  document.querySelectorAll('[data-emoji-open]').forEach(function(b){ b.addEventListener('click',function(e){ e.preventDefault(); openFor(b); }); });
  if(dialog){
    dialog.querySelectorAll('[data-emoji-close]').forEach(function(b){ b.addEventListener('click',function(e){ e.preventDefault(); closeDialog(); }); });
    dialog.addEventListener('click',function(e){ if(e.target===dialog){ closeDialog(); return; } var b=e.target.closest&&e.target.closest('[data-emoji]'); if(b){ e.preventDefault(); insertEmoji(b.dataset.emoji||'',b); } });
    if(undoBtn) undoBtn.addEventListener('click',function(e){ e.preventDefault(); undoLast(); });
    dialog.addEventListener('close',function(){ document.body.classList.remove('emoji-open'); if(lastTrigger){ lastTrigger.focus(); lastTrigger=null; } activeTextarea=null; selected=[]; lastInsertion=null; });
    dialog.addEventListener('cancel',function(){ document.body.classList.remove('emoji-open'); });
  }
  if(dialog&&search){ search.addEventListener('input',filter); dialog.querySelectorAll('[data-emoji-tab]').forEach(function(tab){ tab.addEventListener('click',function(){ current=tab.getAttribute('data-emoji-tab')||'all'; dialog.querySelectorAll('[data-emoji-tab]').forEach(function(x){x.classList.toggle('is-active',x===tab);x.setAttribute('aria-selected',x===tab?'true':'false');}); filter(); }); }); renderRecent(); }
  document.querySelectorAll('[data-comment-textarea]').forEach(function(t){ var form=t.closest('form'), counter=form?form.querySelector('[data-comment-counter]'):null; function sync(){ if(counter) counter.textContent=t.value.length+' / 2000'; if(counter) counter.classList.toggle('is-near',t.value.length>1800); } t.addEventListener('input',sync); sync(); t.addEventListener('keydown',function(e){ if((e.ctrlKey||e.metaKey)&&e.key==='Enter'){ e.preventDefault(); if(form){ if(form.requestSubmit) form.requestSubmit(); else form.submit(); } } }); });
  document.querySelectorAll('[data-reply-wrap]').forEach(function(d){ d.addEventListener('toggle',function(){ if(d.open){ var t=d.querySelector('textarea'); if(t) setTimeout(function(){t.focus();},30); } }); });
  document.querySelectorAll('[data-reply-cancel]').forEach(function(b){ b.addEventListener('click',function(){ var d=b.closest('[data-reply-wrap]'); if(d) d.open=false; }); });
  document.querySelectorAll('[data-comment-textarea]').forEach(function(t){ function grow(){ t.style.height='auto'; t.style.height=Math.min(Math.max(t.scrollHeight,74),220)+'px'; } t.addEventListener('input',grow); grow(); });
  document.querySelectorAll('form[data-comment-form],form[data-reply-form]').forEach(function(form){ form.addEventListener('submit',function(){ var b=form.querySelector('[type=submit]'); if(b&&!b.disabled){ b.classList.add('is-loading'); b.dataset.label=b.textContent; b.disabled=true; b.textContent='发布中…'; } }); });
})();
</script>

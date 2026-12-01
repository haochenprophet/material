<?php
declare(strict_types=1);
/** Shared comment interactions: emoji dialog, counters, reply focus. */
?>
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
  document.querySelectorAll('[data-emoji-open]').forEach(function(b){ b.removeEventListener('click', function(){}); });
  document.addEventListener('click',function(e){ var b=e.target.closest&&e.target.closest('[data-emoji-open]'); if(b){ e.preventDefault(); var f=b.closest('form'); if(f&&f.querySelector('textarea[name=body]')){ activeTextarea=f.querySelector('textarea[name=body]'); lastTrigger=b; selected=[]; lastInsertion=null; updatePreview(''); openDialog(); if(search){ search.value=''; current='all'; filter(); setTimeout(function(){search.focus();},30); } } } var c=e.target.closest&&e.target.closest('[data-reply-cancel]'); if(c){ var d=c.closest('[data-reply-wrap]'); if(d) d.open=false; } });
  if(dialog){
    dialog.querySelectorAll('[data-emoji-close]').forEach(function(b){ b.addEventListener('click',function(e){ e.preventDefault(); closeDialog(); }); });
    dialog.addEventListener('click',function(e){ if(e.target===dialog){ closeDialog(); return; } var b=e.target.closest&&e.target.closest('[data-emoji]'); if(b){ e.preventDefault(); insertEmoji(b.dataset.emoji||'',b); } });
    if(undoBtn) undoBtn.addEventListener('click',function(e){ e.preventDefault(); undoLast(); });
    dialog.addEventListener('close',function(){ document.body.classList.remove('emoji-open'); if(lastTrigger){ lastTrigger.focus(); lastTrigger=null; } activeTextarea=null; selected=[]; lastInsertion=null; });
    dialog.addEventListener('cancel',function(){ document.body.classList.remove('emoji-open'); });
  }
  document.addEventListener('click',function(e){ var a=e.target.closest&&e.target.closest('[data-load-older]'); if(!a) return; e.preventDefault(); var list=document.querySelector('[data-comment-list]'); if(!list) return; var old=a.textContent; a.classList.add('is-loading'); a.textContent='加载中…'; fetch(a.href,{headers:{'Accept':'text/html'}}).then(function(r){ if(!r.ok) throw new Error('load failed'); var next=parseInt(r.headers.get('X-Comment-Next')||'0',10); return r.text().then(function(html){ var tmp=document.createElement('div'); tmp.innerHTML=html; while(tmp.firstChild) list.appendChild(tmp.firstChild); if(next>0){ var u=new URL(a.href); u.searchParams.set('before',String(next)); a.href=u.toString(); a.dataset.before=String(next); a.classList.remove('is-loading'); a.textContent=old; } else { var more=a.closest('.comment-more'); if(more) more.remove(); } }); }).catch(function(){ a.classList.remove('is-loading'); a.textContent=old; }); });
  document.addEventListener('input',function(e){ var t=e.target.closest&&e.target.closest('[data-comment-textarea]'); if(!t) return; var form=t.closest('form'), counter=form?form.querySelector('[data-comment-counter]'):null; if(counter) counter.textContent=t.value.length+' / 2000'; if(counter) counter.classList.toggle('is-near',t.value.length>1800); t.style.height='auto'; t.style.height=Math.min(Math.max(t.scrollHeight,74),220)+'px'; });
  document.addEventListener('keydown',function(e){ var t=e.target.closest&&e.target.closest('[data-comment-textarea]'); if(!t) return; if((e.ctrlKey||e.metaKey)&&e.key==='Enter'){ e.preventDefault(); var form=t.closest('form'); if(form){ if(form.requestSubmit) form.requestSubmit(); else form.submit(); } } });
  document.addEventListener('submit',function(e){ var form=e.target; if(!form.matches||!form.matches('form[data-comment-form],form[data-reply-form]')) return; var b=form.querySelector('[type=submit]'); if(b&&!b.disabled){ b.classList.add('is-loading'); b.dataset.label=b.textContent; b.disabled=true; b.textContent='发布中…'; } },true);
  document.addEventListener('toggle',function(e){ if(e.target.matches&&e.target.matches('[data-reply-wrap]')&&e.target.open){ var t=e.target.querySelector('textarea'); if(t) setTimeout(function(){t.focus();},30); } },true);

  if(dialog&&search){ search.addEventListener('input',filter); dialog.querySelectorAll('[data-emoji-tab]').forEach(function(tab){ tab.addEventListener('click',function(){ current=tab.getAttribute('data-emoji-tab')||'all'; dialog.querySelectorAll('[data-emoji-tab]').forEach(function(x){x.classList.toggle('is-active',x===tab);x.setAttribute('aria-selected',x===tab?'true':'false');}); filter(); }); }); renderRecent(); }
})();
/* 评论表单弹窗：默认只显示悬浮按钮/页头按钮，表单在 dialog 里；提交后服务端重定向回 #comment-thread。 */
(function(){
  var dialog=document.getElementById('comment-compose-dialog');
  if(!dialog) return;
  var lastTrigger=null;
  function focusFirst(){
    var t=dialog.querySelector('textarea[name=body]');
    var target=t||dialog.querySelector('[data-comment-compose-close]');
    if(target&&typeof target.focus==='function'){ target.focus(); }
  }
  function open(trigger){
    lastTrigger=trigger||document.activeElement;
    if(typeof dialog.showModal==='function'){
      if(!dialog.open){ try{ dialog.showModal(); }catch(err){ dialog.setAttribute('open',''); } }
    } else { dialog.setAttribute('open',''); }
    document.body.classList.add('comment-compose-open');
    setTimeout(focusFirst,40);
  }
  function close(){
    if(typeof dialog.close==='function'&&dialog.open){ dialog.close(); }
    else { dialog.removeAttribute('open'); document.body.classList.remove('comment-compose-open'); }
    if(lastTrigger&&typeof lastTrigger.focus==='function'){ lastTrigger.focus(); }
  }
  document.addEventListener('click',function(e){
    var opener=e.target.closest&&e.target.closest('[data-comment-compose-open]');
    if(opener){ e.preventDefault(); open(opener); return; }
    var closer=e.target.closest&&e.target.closest('[data-comment-compose-close]');
    if(closer){ e.preventDefault(); close(); }
  });
  dialog.addEventListener('click',function(e){ if(e.target===dialog){ close(); } });
  dialog.addEventListener('close',function(){ document.body.classList.remove('comment-compose-open'); });
  dialog.addEventListener('cancel',function(){ document.body.classList.remove('comment-compose-open'); });
  if(dialog.hasAttribute('data-comment-compose-autoopen')){ open(); }
})();
</script>

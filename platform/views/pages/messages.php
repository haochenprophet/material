<?php
declare(strict_types=1);
$conversations = []; $messages = []; $selected = (int) ($_GET['c'] ?? 0); $uid = 0; $notice = Cui::flash('msg_notice'); $error = Cui::flash('msg_error');
$to = (int) ($_GET['to'] ?? 0);
$role = (string) ($_GET['role'] ?? $_GET['contact'] ?? '');
$roleLabels = ['buyer' => '买家', 'seller' => '卖家', 'supplier' => '供应商', 'both' => '企业'];
$contactLabel = $roleLabels[$role] ?? '';
if (Auth::check()) { $uid = (int) (Auth::user()['id'] ?? 0); }
if (Database::configured() && $uid > 0) {
    try {
        $repo = new PdoMessagingRepository(Database::pdo());
        $conversations = $repo->conversations($uid);
        if ($selected > 0 && $repo->isMember($selected, $uid)) {
            $messages = $repo->messages($selected, $uid);
            $repo->markRead($selected, $uid);
        }
    } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
echo CuiBreadcrumb::render([['label'=>'首页','href'=>'/'],['label'=>'消息中心']]);
echo CuiPageHeader::render(['title'=>'消息中心','subtitle'=>'一对一、买家/卖家联系、多人协作会话；页面自动轮询新消息。','actions'=>[CuiButton::render(['label'=>'买家中心','href'=>'/account']),CuiButton::render(['label'=>'卖家工作台','href'=>'/seller'])]]);
echo CuiSectionSearch::render('messages', '', '搜索消息内容');
$unreadTotal = 0; $firstUnread = 0;
foreach ($conversations as $conv) { $n = (int) ($conv['unread'] ?? 0); if ($n > 0) { $unreadTotal += $n; if ($firstUnread === 0) { $firstUnread = (int) $conv['id']; } } }
if (Auth::check()) {
    echo '<div class="msg-priority"><div><b>' . ($unreadTotal > 0 ? '有 ' . $unreadTotal . ' 条未读消息' : '消息已读') . '</b><span>' . count($conversations) . ' 个会话 · 选中会话 ' . ($selected > 0 ? '#' . $selected : '无') . '</span></div>';
    if ($firstUnread > 0) { echo '<a class="btn btn-primary" href="' . Cui::url('/messages?c=' . $firstUnread) . '">处理未读 →</a>'; }
    else { echo '<a class="btn" href="#new-conversation">发起新对话</a>'; }
    echo '</div>';
}
if ($notice !== null) { echo '<div class="alert alert-ok">'.CuiHtml::e($notice).'</div>'; }
if ($error !== null) { echo '<div class="alert alert-error">'.CuiHtml::e($error).'</div>'; }
if (!Auth::check()) { echo '<section class="service-panel"><p class="hint">请先登录后使用消息中心。<a href="'.Cui::url('/login?next=/messages').'">去登录</a></p></section>'; return; }
if ($contactLabel !== '' && $selected === 0) {
    echo '<section class="service-panel"><div class="section-head"><h3>联系'.$contactLabel.'</h3><span>站内私信</span></div>';
    if ($to > 0) {
        echo '<form method="post" action="'.Cui::url('/messages').'" class="cat-filter">'.Cui::csrfField().'<input type="hidden" name="action" value="create"><input type="hidden" name="type" value="direct"><input type="hidden" name="to_user_id" value="'.$to.'">';
        echo '<p class="hint">将向用户 #'.$to.' 发起一对一对话。</p><div class="filter-actions">'.CuiButton::render(['label'=>'发起对话','variant'=>'primary','type'=>'submit']).'</div></form>';
    } else {
        echo '<p class="hint">请在下方新建对话中填写'.$contactLabel.'的用户 ID，或从企业详情页点击“联系'.$contactLabel.'”。</p>';
        echo '<div class="filter-actions">'.CuiButton::render(['label'=>'新建联系','href'=>'/messages#new-conversation']).'</div>';
    }
    echo '</section>';
}
echo '<div class="msg-layout"><aside class="service-panel msg-side"><div class="section-head"><h3>会话</h3><span>'.count($conversations).'</span></div>';
if ($conversations === []) { echo '<p class="hint">暂无会话。</p>'; } else { foreach ($conversations as $c) { $active = (int)$c['id'] === $selected ? ' msg-active' : ''; $title = ($c['type']==='group' ? ($c['title'] ?: '群聊') : ('用户 #'.(int)$c['id'])); echo '<a class="msg-conv'.$active.'" href="'.Cui::url('/messages?c='.(int)$c['id']).'"><b>'.CuiHtml::e($title).'</b><small>'.CuiHtml::e(RichText::plainText((string)($c['last_body']??''))).'</small>'.((int)$c['unread']>0?'<em>'.(int)$c['unread'].'</em>':'').'</a>'; } }
echo '</aside><main class="service-panel msg-main">';
if ($selected === 0) { echo '<p class="hint">选择左侧会话，或新建对话。</p>'; } else {
    echo '<div class="section-head"><h3>会话 #'.$selected.'</h3><span>'.count($messages).' 条消息</span></div>';
if (Auth::role() === 'admin') { echo '<form method="post" action="' . Cui::url('/issues') . '" class="issue-from-message">' . Cui::csrfField() . '<input type="hidden" name="action" value="create"><input type="hidden" name="issue_type" value="customer"><input type="hidden" name="scope_type" value="platform"><input type="hidden" name="source_channel" value="message"><input type="hidden" name="source_ref_type" value="message"><input type="hidden" name="source_ref_id" value="' . $selected . '"><input type="hidden" name="title" value="消息会话 #' . $selected . ' 升级问题"><input type="hidden" name="description" value="来自消息中心会话 #' . $selected . ' 的问题，请结合上下文跟进。"><input type="hidden" name="client_token" value="' . bin2hex(random_bytes(16)) . '"><button class="btn btn-sm" type="submit">转问题</button></form>'; }
    echo '<div class="msg-thread" id="msg-thread" data-c="'.$selected.'" data-last="'.($messages===[]?0:(int)end($messages)['id']).'">';
    foreach ($messages as $m) { $mine = (int)$m['sender_user_id']===$uid; $st=(string)($m['status']??'sent'); $body=in_array($st,['recalled','deleted'],true)?'['.($st==='recalled'?'消息已撤回':'消息已删除').']':(string)$m['body']; echo '<div class="msg-bubble'.($mine?' msg-mine':'').'"><span>用户 #'.(int)$m['sender_user_id'].' · '.CuiHtml::e((string)$m['created_at']).' · '.CuiHtml::e($st).'</span><div class="msg-body">'.(in_array($st,['recalled','deleted'],true)?CuiHtml::e($body):RichText::html($body)).'</div>'; if($mine&&in_array($st,['sent','delivered','read'],true)){echo '<form method="post" action="'.Cui::url('/messages?c='.$selected).'" style="display:inline">'.Cui::csrfField().'<input type="hidden" name="action" value="recall"><input type="hidden" name="message_id" value="'.(int)$m['id'].'"><button class="btn btn-sm" type="submit">撤回</button></form> <form method="post" action="'.Cui::url('/messages?c='.$selected).'" style="display:inline">'.Cui::csrfField().'<input type="hidden" name="action" value="delete"><input type="hidden" name="message_id" value="'.(int)$m['id'].'"><button class="btn btn-sm" type="submit">删除</button></form>';} echo '</div>'; }
    echo '</div>';
    echo '<form method="post" action="'.Cui::url('/messages?c='.$selected).'" class="msg-form">'.Cui::csrfField().'<input type="hidden" name="action" value="send"><input type="hidden" name="conversation_id" value="'.$selected.'">';
    $richName = 'body';
    $richValue = '';
    $richPlaceholder = '输入消息，支持格式、颜色、字体、链接和资源';
    $richRows = 1;
    $richCompact = true;
    $richIssueId = 0;
    $richFieldKey = 'message_body';
    $richTaskKey = '';
    $richOwnerType = 'conversation';
    $richOwnerId = (string) $selected;
    $richUploadUrl = Cui::url('/messages/media/upload');
    $richDisabled = false;
    require PLATFORM_PATH . '/views/components/rich-editor.php';
    echo '<button class="btn btn-primary" type="submit">发送</button></form>';
    echo '<div class="section-head"><h3>会话管理</h3><span>置顶 / 免打扰 / 归档 / 离开</span></div><div class="cat-filter">';
    foreach (['pinned'=>'置顶','muted'=>'免打扰','archived'=>'归档'] as $flag=>$label) { echo '<form method="post" action="'.Cui::url('/messages?c='.$selected).'" style="display:inline">'.Cui::csrfField().'<input type="hidden" name="action" value="state"><input type="hidden" name="conversation_id" value="'.$selected.'"><input type="hidden" name="flag" value="'.$flag.'"><button class="btn btn-sm" type="submit">'.$label.'</button></form> '; }
    echo '<form method="post" action="'.Cui::url('/messages?c='.$selected).'" style="display:inline">'.Cui::csrfField().'<input type="hidden" name="action" value="leave"><input type="hidden" name="conversation_id" value="'.$selected.'"><button class="btn btn-sm" type="submit">离开会话</button></form></div>';
}
echo '</main></div>';
echo '<section class="service-panel" id="new-conversation"><div class="section-head"><h3>新建对话</h3><span>一对一 / 一对多 / 联系买家 / 联系卖家 / 联系供应商</span></div>';
echo '<form method="post" action="'.Cui::url('/messages').'" class="cat-filter">'.Cui::csrfField().'<input type="hidden" name="action" value="create">';
echo '<div class="filter-group"><span>类型</span><select class="input" name="type"><option value="direct">一对一</option><option value="group">一对多（群）</option></select></div>';
echo '<div class="filter-group"><span>对方用户ID</span><input class="input" name="to_user_id" type="number" min="1" value="'.($to > 0 ? $to : '').'" placeholder="买家/卖家/供应商用户ID"></div>';
echo '<div class="filter-group"><span>群名称</span><input class="input" name="title" placeholder="仅群聊"></div>';
echo '<div class="filter-group"><span>其他成员ID</span><input class="input" name="member_ids" placeholder="逗号分隔，群聊用"></div>';
echo '<div class="filter-actions">'.CuiButton::render(['label'=>'创建对话','variant'=>'primary','type'=>'submit']).'</div></form>';
echo '<p class="hint">联系买家/卖家：填写对方用户 ID，选择“一对一”即可。群聊自动包含你和成员列表。</p></section>';
?>
<script nonce="<?= CuiHtml::e(Cui::cspNonce()) ?>">
(function(){
  const thread = document.getElementById('msg-thread'); if(!thread) return;
  let last = parseInt(thread.dataset.last || '0', 10), cid = thread.dataset.c;
  function esc(s){ const d=document.createElement('div'); d.textContent=s; return d.innerHTML; }
  async function poll(){
    try {
      const r = await fetch('/api/messages/poll?c='+encodeURIComponent(cid)+'&after='+last, {headers:{'Accept':'application/json'}});
      if(!r.ok) return;
      const j = await r.json();
      if(!j.ok || !Array.isArray(j.data)) return;
      for(const m of j.data){
        if(m.id<=last) continue;
        const d=document.createElement('div'); d.className='msg-bubble'+(m.mine?' msg-mine':''); const hidden=(m.status==='recalled'||m.status==='deleted'); const bodyHtml=hidden?'[消息已撤回或删除]':(m.body_html||''); d.innerHTML='<span>用户 #'+m.sender_user_id+' · '+esc(m.created_at)+'</span><div class="msg-body">'+bodyHtml+'</div>';
        thread.appendChild(d); last=m.id; thread.dataset.last=String(last); thread.scrollTop=thread.scrollHeight;
      }
    } catch(e){}
  }
  setInterval(poll, 3000);
  fetch('/api/presence/heartbeat', {method:'POST', headers:{'Accept':'application/json'}}).catch(()=>{});
  setInterval(()=>fetch('/api/presence/heartbeat', {method:'POST', headers:{'Accept':'application/json'}}).catch(()=>{}), 60000);
})();
</script>
<script src="<?= CuiHtml::e(Cui::asset('js/rich-editor.js')) ?>" defer></script>

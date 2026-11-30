<?php
declare(strict_types=1);
$types=['buyer'=>'买家服务','seller'=>'卖家服务','merchant'=>'商家服务','enterprise'=>'企业服务'];
$categories=['账号与认证','订单与合同','交付与物流','质量与售后','结算与发票','库存与预测','技术支持','其他'];
$tickets=[];$selected=(int)($_GET['t']??0);$ticket=null;$replies=[];$summary=['total'=>0,'open'=>0,'overdue'=>0,'resolved'=>0];$uid=0;
if(Auth::check()){$u=Auth::user();$uid=(int)($u['id']??0);}
if(Database::configured()&&$uid>0){try{$repo=new PdoServiceTicketRepository(Database::pdo());$tickets=$repo->ticketsForUser($uid);$summary=$repo->summary();if($selected>0){$ticket=$repo->find($selected);if($ticket!==null){$replies=$repo->replies($selected);}}}catch (Throwable $e) { AppLog::warning(__FILE__, $e); }}
$notice=Cui::flash('sv_notice');$error=Cui::flash('sv_error');
echo CuiBreadcrumb::render([['label'=>'首页','href'=>'/'],['label'=>'客户服务']]);
echo CuiPageHeader::render(['title'=>'客户服务平台','subtitle'=>'买家、卖家、商家、企业统一工单；分类、优先级、SLA、回复与解决闭环。','actions'=>[CuiButton::render(['label'=>'问题中心','href'=>'/issues']),CuiButton::render(['label'=>'买家中心','href'=>'/account']),CuiButton::render(['label'=>'消息中心','href'=>'/messages'])]]);
echo CuiSectionSearch::render('help', '', '搜索帮助主题 / 工单流程');
if($notice!==null)echo '<div class="alert alert-ok">'.CuiHtml::e($notice).'</div>';if($error!==null)echo '<div class="alert alert-error">'.CuiHtml::e($error).'</div>';
echo '<div class="kpis"><div class="kpi"><b>'.(int)$summary['total'].'</b><span>工单总数</span><em>累计</em></div><div class="kpi"><b>'.(int)$summary['open'].'</b><span>处理中</span><em>open</em></div><div class="kpi"><b>'.(int)$summary['overdue'].'</b><span>SLA 超时</span><em>due</em></div><div class="kpi"><b>'.(int)$summary['resolved'].'</b><span>已解决</span><em>resolved</em></div></div>';
if(!Auth::check()){echo '<section class="service-panel"><p class="hint">请先登录后提交服务工单。<a href="'.Cui::url('/login?next=/support').'">去登录</a></p></section>';return;}
echo '<section class="service-panel"><div class="section-head"><h3>提交服务工单</h3><span>按业务身份选择</span></div>';
echo '<form method="post" action="'.Cui::url('/support').'" class="cat-filter">'.Cui::csrfField().'<input type="hidden" name="action" value="create">';
echo '<div class="filter-group"><span>服务对象</span><select class="input" name="account_type">';foreach($types as $k=>$v){echo '<option value="'.$k.'">'.$v.'</option>';}echo '</select></div>';
echo '<div class="filter-group"><span>分类</span><select class="input" name="category">';foreach($categories as $c){echo '<option value="'.CuiHtml::e($c).'">'.CuiHtml::e($c).'</option>';}echo '</select></div>';
echo '<div class="filter-group"><span>优先级</span><select class="input" name="priority"><option value="normal">普通</option><option value="high">高</option><option value="urgent">紧急</option><option value="low">低</option></select></div>';
echo '<div class="filter-group"><span>标题</span><input class="input" name="subject" required></div>';
echo '<div class="filter-group"><span>描述</span><input class="input" name="description" required></div>';
echo '<div class="filter-actions">'.CuiButton::render(['label'=>'提交工单','variant'=>'primary','type'=>'submit']).'</div></form></section>';
echo '<section class="service-panel"><div class="section-head"><h3>我的工单</h3><span>'.count($tickets).' 条</span></div>';
if($tickets===[]){echo '<p class="hint">暂无工单。</p>';}else{$rows=[];foreach($tickets as $t){$rows[]=[CuiHtml::e((string)$t['ticket_no']),CuiHtml::e($types[(string)$t['account_type']]??(string)$t['account_type']),CuiHtml::e((string)$t['subject']),CuiBadge::render((string)$t['priority'],'warn'),CuiBadge::render((string)$t['status'],'ok'),((int)$t['overdue']===1?'超时':'正常'),'<a class="btn btn-sm" href="'.Cui::url('/support?t='.(int)$t['id']).'">查看</a>'];}echo CuiTable::render(['工单号','服务','标题','优先级','状态','SLA',''],$rows);}
echo '</section>';
if($ticket!==null){
 echo '<section class="service-panel"><div class="section-head"><h3>'.CuiHtml::e((string)$ticket['ticket_no']).'</h3><span>'.CuiHtml::e((string)$ticket['status']).'</span></div><p>'.nl2br(CuiHtml::e((string)$ticket['description'])).'</p>';
 $rows=[];foreach($replies as $r){$rows[]=[CuiHtml::e((string)$r['author_role']==='staff'?'客服':'我'),CuiHtml::e((string)$r['body']),CuiHtml::e((string)$r['created_at'])];}echo $rows===[]?'<p class="hint">暂无回复。</p>':CuiTable::render(['角色','内容','时间'],$rows);
 echo '<form method="post" action="'.Cui::url('/support?t='.$selected).'" class="cat-filter">'.Cui::csrfField().'<input type="hidden" name="action" value="reply"><input type="hidden" name="ticket_id" value="'.$selected.'"><input class="input" name="body" required placeholder="补充说明"><div class="filter-actions">'.CuiButton::render(['label'=>'回复','variant'=>'primary','type'=>'submit']).'</div></form>';
 echo '</section>';
}

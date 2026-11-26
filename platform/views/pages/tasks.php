<?php
declare(strict_types=1);
$tasks=[];$summary=['todo'=>0,'doing'=>0,'blocked'=>0,'review'=>0,'done'=>0,'cancelled'=>0];$planner=new TaskPlanner();$uid=0;
if(Auth::check()){$uid=(int)(Auth::user()['id']??0);}
if(Database::configured()){try{$repo=new PdoTaskRepository(Database::pdo());$tasks=$repo->list('',null,(string)($_GET['status']??''));$summary=$repo->summary();}catch (Throwable $e) { AppLog::warning(__FILE__, $e); }}
$notice=Cui::flash('task_notice');$error=Cui::flash('task_error');
$roles=['buyer'=>'买家','seller'=>'卖家','merchant'=>'商家','enterprise'=>'企业','platform'=>'平台'];
$statuses=['todo'=>'待办','doing'=>'进行中','blocked'=>'阻塞','review'=>'待验收','done'=>'完成','cancelled'=>'取消'];
echo CuiBreadcrumb::render([['label'=>'首页','href'=>'/'],['label'=>'任务中心']]);
echo CuiPageHeader::render(['title'=>'任务计划中心','subtitle'=>'所有角色的任务计划：优先级、依赖、关键路径、进度、状态与活动日志。','actions'=>[CuiButton::render(['label'=>'项目中心','href'=>'/projects']),CuiButton::render(['label'=>'消息中心','href'=>'/messages'])]]);
if($notice!==null)echo '<div class="alert alert-ok">'.CuiHtml::e($notice).'</div>';if($error!==null)echo '<div class="alert alert-error">'.CuiHtml::e($error).'</div>';
echo '<div class="kpis"><div class="kpi"><b>'.array_sum($summary).'</b><span>任务总数</span><em>全部角色</em></div><div class="kpi"><b>'.(int)$summary['todo'].'</b><span>待办</span><em>todo</em></div><div class="kpi"><b>'.(int)$summary['doing'].'</b><span>进行中</span><em>doing</em></div><div class="kpi"><b>'.(int)$summary['blocked'].'</b><span>阻塞</span><em>blocked</em></div><div class="kpi"><b>'.(int)$summary['done'].'</b><span>完成</span><em>done</em></div></div>';
echo '<section class="service-panel"><div class="section-head"><h3>新建任务</h3><span>RICE/WSJF 排序</span></div>';
if(!Auth::check()){echo '<p class="hint">登录后可创建任务。</p>';}else{
 echo '<form method="post" action="'.Cui::url('/tasks').'" class="cat-filter">'.Cui::csrfField().'<input type="hidden" name="action" value="create">';
 echo '<div class="filter-group"><span>角色</span><select class="input" name="role">';foreach($roles as $k=>$v){echo '<option value="'.$k.'">'.$v.'</option>';}echo '</select></div>';
 echo '<div class="filter-group"><span>标题</span><input class="input" name="title" required></div>';
 echo '<div class="filter-group"><span>优先级</span><select class="input" name="priority"><option value="normal">普通</option><option value="high">高</option><option value="urgent">紧急</option><option value="low">低</option></select></div>';
 echo '<div class="filter-group"><span>截止</span><input class="input" name="due_date" type="date"></div>';
 echo '<div class="filter-group"><span>预估小时</span><input class="input" name="estimate_hours" type="number" min="0" step="0.5" value="4"></div>';
 echo '<div class="filter-group"><span>描述</span><input class="input" name="description"></div>';
 echo '<div class="filter-actions">'.CuiButton::render(['label'=>'创建任务','variant'=>'primary','type'=>'submit']).'</div></form>';
}
echo '</section>';
echo '<section class="service-panel"><div class="section-head"><h3>任务列表</h3><span>'.count($tasks).' 条</span></div>';
if($tasks===[]){echo '<p class="hint">暂无任务。</p>';}else{$rows=[];foreach($tasks as $t){$rows[]=[CuiHtml::e((string)$t['task_no']),CuiHtml::e($roles[$t['role']]??$t['role']),CuiHtml::e((string)$t['title']),CuiBadge::render((string)$t['priority'],'warn'),CuiBadge::render($statuses[$t['status']]??$t['status'],'ok'),(int)$t['progress'].'%',CuiHtml::e((string)($t['due_date']??'')),'<form method="post" action="'.Cui::url('/tasks').'" style="display:inline">'.Cui::csrfField().'<input type="hidden" name="action" value="update"><input type="hidden" name="task_id" value="'.(int)$t['id'].'"><input type="hidden" name="status" value="'.($t['status']==='done'?'doing':'done').'"><input type="hidden" name="progress" value="'.($t['status']==='done'?40:100).'"><button class="btn btn-sm" type="submit">'.($t['status']==='done'?'重开':'完成').'</button></form>']; }echo CuiTable::render(['任务号','角色','标题','优先级','状态','进度','截止','更新'],$rows);}
echo '</section>';

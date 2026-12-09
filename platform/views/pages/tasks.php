<?php
declare(strict_types=1);
$tasks=[];$summary=['todo'=>0,'doing'=>0,'blocked'=>0,'review'=>0,'done'=>0,'cancelled'=>0];$uid=0;$projects=[];$projectMap=[];$deps=[];
$projectId=max(0,(int)($_GET['project_id']??0));$statusFilter=(string)($_GET['status']??'');$dueFilter=(string)($_GET['due']??'');$mineFilter=(string)($_GET['mine']??'');$blockedFilter=(string)($_GET['blocked']??'');
if(Auth::check()){$uid=(int)(Auth::user()['id']??0);}
$ownerFilter=($mineFilter==='1'&&$uid>0)?$uid:null;
if(Database::configured()){
    try{$scRepo=new PdoSupplyChainRepository(Database::pdo());$projects=$scRepo->projects();}catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
    try{$repo=new PdoTaskRepository(Database::pdo());$tasks=$repo->list('',$ownerFilter,$statusFilter,$projectId,$dueFilter);$deps=$repo->dependencyDetails();$summary=$repo->summary($projectId);if($blockedFilter==='1'&&$tasks!==[]){$blockedIds=(new TaskPlanner())->blocked($tasks,$repo->dependencyMap());$tasks=array_values(array_filter($tasks,static fn(array $t):bool=>in_array((int)($t['id']??0),$blockedIds,true)));}}catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
}
foreach($projects as $projectRow){$projectMap[(int)($projectRow['id']??0)]=(string)($projectRow['name']??$projectRow['code']??('#' . (int)($projectRow['id']??0)));}
$notice=Cui::flash('task_notice');$error=Cui::flash('task_error');
$roles=['buyer'=>'买家','seller'=>'卖家','merchant'=>'商家','enterprise'=>'企业','platform'=>'平台'];
$statuses=['todo'=>'待办','doing'=>'进行中','blocked'=>'阻塞','review'=>'待验收','done'=>'完成','cancelled'=>'取消'];
$returnQuery='?project_id='.$projectId.($statusFilter!==''?'&status='.rawurlencode($statusFilter):'').($dueFilter!==''?'&due='.rawurlencode($dueFilter):'').($mineFilter!==''?'&mine='.rawurlencode($mineFilter):'').($blockedFilter!==''?'&blocked='.rawurlencode($blockedFilter):'');
echo CuiBreadcrumb::render([['label'=>'首页','href'=>'/'],['label'=>'任务中心']]);
echo CuiPageHeader::render(['title'=>'任务计划中心','subtitle'=>'所有角色的任务计划：优先级、依赖、关键路径、进度、状态与活动日志。','actions'=>[CuiButton::render(['label'=>'项目中心','href'=>'/projects']),CuiButton::render(['label'=>'消息中心','href'=>'/messages'])]]);
if($notice!==null)echo '<div class="alert alert-ok">'.CuiHtml::e($notice).'</div>';if($error!==null)echo '<div class="alert alert-error">'.CuiHtml::e($error).'</div>';
echo '<form method="get" action="'.Cui::url('/tasks').'" class="cat-filter">';
echo '<input type="hidden" name="due" value="'.CuiHtml::e($dueFilter).'">';
echo '<input type="hidden" name="mine" value="'.CuiHtml::e($mineFilter).'">';
echo '<input type="hidden" name="blocked" value="'.CuiHtml::e($blockedFilter).'">';
echo '<div class="filter-group"><label for="task-project-filter">项目</label><select class="input" name="project_id" id="task-project-filter" aria-label="Project filter"><option value="0">全部项目</option>';
foreach($projects as $projectRow){$projectOptionId=(int)($projectRow['id']??0);echo '<option value="'.$projectOptionId.'"'.($projectId===$projectOptionId?' selected':'').'>'.CuiHtml::e((string)($projectRow['name']??$projectRow['code']??('#'.$projectOptionId))).'</option>';}
echo '</select></div>';
echo '<div class="filter-group"><label for="task-status-filter">状态</label><select class="input" name="status" id="task-status-filter" aria-label="Status filter"><option value="">全部状态</option>';
foreach($statuses as $statusCode=>$statusLabel){echo '<option value="'.CuiHtml::e($statusCode).'"'.($statusFilter===$statusCode?' selected':'').'>'.CuiHtml::e($statusLabel).'</option>';}
echo '</select></div>';
echo '<div class="filter-actions">'.CuiButton::render(['label'=>'筛选','type'=>'submit']).'</div></form>';
if($projectId>0&&!isset($projectMap[$projectId])){echo '<p class="hint">项目 #'.$projectId.' 未登记，已显示空结果。 <a href="'.Cui::url('/tasks').'">清除筛选</a></p>';}
$taskQuery = static function (array $overrides = []) use ($projectId, $statusFilter, $dueFilter, $mineFilter, $blockedFilter): string {
    $query = ['project_id' => $projectId > 0 ? (string) $projectId : '0'];
    foreach (['status' => $statusFilter, 'due' => $dueFilter, 'mine' => $mineFilter, 'blocked' => $blockedFilter] as $key => $value) {
        if ($value !== '') {
            $query[$key] = (string) $value;
        }
    }
    foreach ($overrides as $key => $value) {
        if ($value === '' || $value === null) {
            unset($query[$key]);
        } else {
            $query[$key] = (string) $value;
        }
    }
    return '/tasks?' . http_build_query($query);
};
$dueLinks=[];
foreach(['overdue'=>'Overdue','today'=>'Due today','unowned'=>'Unowned'] as $dueCode=>$dueLabel){
    $dueLinks[]='<a class="btn btn-sm'.($dueFilter===$dueCode?' btn-primary':'').'" href="'.Cui::url($taskQuery(['due'=>$dueCode])).'">'.$dueLabel.'</a>';
}
if($dueLinks!==[]){echo '<div class="cat-filter"><span class="hint">Due filter: </span>'.implode(' ',$dueLinks).'</div>';}
if($blockedFilter==='1'){echo '<p class="hint">Blocked view = tasks with at least one incomplete dependency; task status blocked is tracked separately.</p>';}
$quickLinks=[];
$quickLinks[]='<a class="btn btn-sm'.($mineFilter==='1'?' btn-primary':'').'" href="'.Cui::url($taskQuery(['mine'=>'1'])).'">My tasks</a>';
$quickLinks[]='<a class="btn btn-sm'.($blockedFilter==='1'?' btn-primary':'').'" href="'.Cui::url($taskQuery(['blocked'=>'1'])).'">Blocked</a>';
echo '<div class="cat-filter"><span class="hint">View: </span>'.implode(' ',$quickLinks).'</div>';
echo '<div class="kpis"><div class="kpi"><b>'.array_sum($summary).'</b><span>任务总数</span><em>全部角色</em></div><div class="kpi"><b>'.(int)$summary['todo'].'</b><span>待办</span><em>todo</em></div><div class="kpi"><b>'.(int)$summary['doing'].'</b><span>进行中</span><em>doing</em></div><div class="kpi"><b>'.(int)$summary['blocked'].'</b><span>阻塞</span><em>blocked</em></div><div class="kpi"><b>'.(int)$summary['done'].'</b><span>完成</span><em>done</em></div></div>';
echo '<section class="service-panel"><div class="section-head"><h3>新建任务</h3><span>RICE/WSJF 排序</span></div>';
if(!Auth::check()){echo '<p class="hint">登录后可创建任务。</p>';}else{
 echo '<form method="post" action="'.Cui::url('/tasks').'" class="cat-filter">'.Cui::csrfField().'<input type="hidden" name="action" value="create"><input type="hidden" name="return" value="'.CuiHtml::e('/tasks'.$returnQuery).'">';
 echo '<div class="filter-group"><span>角色</span><select class="input" name="role">';foreach($roles as $k=>$v){echo '<option value="'.$k.'">'.$v.'</option>';}echo '</select></div>';
 echo '<div class="filter-group"><label for="task-new-project-filter">项目</label><select class="input" name="project_id" id="task-new-project-filter" aria-label="New task project"><option value="0">不关联项目</option>';
 foreach($projects as $projectRow){$projectOptionId=(int)($projectRow['id']??0);echo '<option value="'.$projectOptionId.'"'.($projectId===$projectOptionId?' selected':'').'>'.CuiHtml::e((string)($projectRow['name']??$projectRow['code']??('#'.$projectOptionId))).'</option>';}
 echo '</select></div>';
 echo '<div class="filter-group"><span>标题</span><input class="input" name="title" required></div>';
 echo '<div class="filter-group"><span>优先级</span><select class="input" name="priority"><option value="normal">普通</option><option value="high">高</option><option value="urgent">紧急</option><option value="low">低</option></select></div>';
 echo '<div class="filter-group"><span>截止</span><input class="input" name="due_date" type="date"></div>';
 echo '<div class="filter-group"><span>预估小时</span><input class="input" name="estimate_hours" type="number" min="0" step="0.5" value="4"></div>';
 echo '<div class="filter-group"><span>描述</span><input class="input" name="description"></div>';
 echo '<div class="filter-actions">'.CuiButton::render(['label'=>'创建任务','variant'=>'primary','type'=>'submit']).'</div></form>';
}
echo '</section>';
echo '<section class="service-panel"><div class="section-head"><h3>任务列表</h3><span>'.count($tasks).' 条'.($projectId>0?' · 项目 #'.$projectId:'').'</span></div>';
if($tasks===[]){echo '<p class="hint">暂无任务。</p>';}else{$rows=[];foreach($tasks as $t){$depLabel='—';if(isset($deps[(int)$t['id']])){$depParts=[];$depTitles=[];foreach($deps[(int)$t['id']] as $dep){$depMark=($dep['status']??'')==='done'?'':'!';$depParts[]='#'.(int)$dep['id'].'('.$depMark.$dep['status'].')';$depTitles[]=(string)($dep['title']??'');}$depLabel='<span title="'.CuiHtml::e(implode(', ',$depTitles)).'">'.implode(' ',$depParts).'</span>';}$taskProjectId=(int)($t['project_id']??0);$projectLabel=$taskProjectId>0?($projectMap[$taskProjectId]??('#' . $taskProjectId)):'—';$taskDepBlocked=false;if(isset($deps[(int)$t['id']])){foreach($deps[(int)$t['id']] as $dep){if(!in_array((string)($dep['status']??''),['done','cancelled'],true)){$taskDepBlocked=true;}}}
$taskAction='<form method="post" action="'.Cui::url('/tasks').'" style="display:inline">'.Cui::csrfField().'<input type="hidden" name="action" value="update"><input type="hidden" name="return" value="'.CuiHtml::e('/tasks'.$returnQuery).'"><input type="hidden" name="task_id" value="'.(int)$t['id'].'"><input type="hidden" name="status" value="'.($t['status']==='done'?'doing':'done').'"><input type="hidden" name="progress" value="'.($t['status']==='done'?40:100).'"><button class="btn btn-sm" type="submit">'.($t['status']==='done'?'重开':'完成').'</button></form>';
if($taskDepBlocked&&$t['status']!=='done'){$taskAction='<button class="btn btn-sm" type="button" disabled title="Blocked by incomplete dependencies">Blocked</button>';}
$rows[]=[CuiHtml::e((string)$t['task_no']),CuiHtml::e($roles[$t['role']]??$t['role']),CuiHtml::e((string)$t['title']),CuiHtml::e($projectLabel),CuiBadge::render((string)$t['priority'],'warn'),CuiBadge::render($statuses[$t['status']]??$t['status'],'ok'),(int)$t['progress'].'%',CuiHtml::e((string)($t['due_date']??'')),$depLabel,$taskAction]; }echo CuiTable::render(['任务号','角色','标题','项目','优先级','状态','进度','截止','依赖','更新'],$rows);}
echo '</section>';

<?php
declare(strict_types=1);
$cases=[];$summary=['total'=>0,'open'=>0,'at_risk'=>0,'closed'=>0];$selected=(int)($_GET['c']??0);$case=null;$events=[];$notifications=[];
if(Database::configured()){try{$repo=new PdoSupplyFollowupRepository(Database::pdo());$cases=$repo->cases();$summary=$repo->summary();if($selected>0){$case=$repo->find($selected);if($case!==null){$events=$repo->events($selected);$notifications=$repo->notifications($selected);}}}catch (Throwable $e) { AppLog::warning(__FILE__, $e); }}
$notice=Cui::flash('fu_notice');$error=Cui::flash('fu_error');
$stages=['material_ready'=>'备料','production'=>'生产','transport'=>'运输','logistics'=>'物流','delivery'=>'交付','inspection'=>'检验','payment'=>'付款','closed'=>'关闭'];
$next=['material_ready'=>'production','production'=>'transport','transport'=>'logistics','logistics'=>'delivery','delivery'=>'inspection','inspection'=>'payment','payment'=>'closed'];
echo CuiBreadcrumb::render([['label'=>'首页','href'=>'/'],['label'=>'企业模块','href'=>'/enterprise'],['label'=>'供应链跟单']]);
echo CuiPageHeader::render(['title'=>'供应链跟单跟料','subtitle'=>'物料、生产、运输、物流、交付、检验、付款全流程跟踪；阶段推进自动通知供应商/采购/平台。','actions'=>[CuiButton::render(['label'=>'企业物料流程','href'=>'/enterprise/materials']),CuiButton::render(['label'=>'消息中心','href'=>'/messages'])]]);
if($notice!==null)echo '<div class="alert alert-ok">'.CuiHtml::e($notice).'</div>';if($error!==null)echo '<div class="alert alert-error">'.CuiHtml::e($error).'</div>';
echo '<div class="kpis"><div class="kpi"><b>'.(int)$summary['total'].'</b><span>跟单总数</span><em>累计</em></div><div class="kpi"><b>'.(int)$summary['open'].'</b><span>进行中</span><em>open</em></div><div class="kpi"><b>'.(int)$summary['at_risk'].'</b><span>逾期风险</span><em>due</em></div><div class="kpi"><b>'.(int)$summary['closed'].'</b><span>已关闭</span><em>closed</em></div></div>';
echo '<div class="dev-columns"><section class="service-panel"><div class="section-head"><h3>建立跟单</h3><span>物料/供应商/项目</span></div>';
if(!Auth::check()){echo '<p class="hint">需要登录。</p>';}else{
 echo '<form method="post" action="'.Cui::url('/enterprise/followup').'" class="cat-filter">'.Cui::csrfField().'<input type="hidden" name="action" value="create">';
 echo '<div class="filter-group"><span>物料号</span><input class="input" name="material_part" required></div>';
 echo '<div class="filter-group"><span>物料名称</span><input class="input" name="material_name" required></div>';
 echo '<div class="filter-group"><span>供应商ID</span><input class="input" name="supplier_id" type="number" min="1"></div>';
 echo '<div class="filter-group"><span>采购单号</span><input class="input" name="po_ref" placeholder="PO-..."></div>';
 echo '<div class="filter-actions">'.CuiButton::render(['label'=>'建立跟单','variant'=>'primary','type'=>'submit']).'</div></form>';
}
echo '</section><section class="service-panel"><div class="section-head"><h3>跟单列表</h3><span>'.count($cases).' 条</span></div>';
if($cases===[]){echo '<p class="hint">暂无跟单。</p>';}else{$rows=[];foreach($cases as $c){$rows[]=[CuiHtml::e((string)$c['case_no']),CuiHtml::e((string)$c['material_part']),CuiHtml::e((string)$c['material_name']),CuiBadge::render($stages[$c['stage']]??$c['stage'],'warn'),((int)$c['overdue']===1?'逾期':'正常'),CuiHtml::e((string)($c['due_at']??'')),'<a class="btn btn-sm" href="'.Cui::url('/enterprise/followup?c='.(int)$c['id']).'">详情</a>'];}echo CuiTable::render(['跟单号','物料','名称','阶段','时效','截止',''],$rows);}
echo '</section></div>';
if($case!==null){
 $stageKey=(string)$case['stage'];$nextStage=$next[$stageKey]??null;
 echo '<section class="service-panel"><div class="section-head"><h3>跟单 '.CuiHtml::e((string)$case['case_no']).'</h3><span>'.CuiHtml::e($stages[$stageKey]??$stageKey).'</span></div>';
 if($nextStage!==null&&Auth::check()){echo '<form method="post" action="'.Cui::url('/enterprise/followup?c='.$selected).'" class="cat-filter">'.Cui::csrfField().'<input type="hidden" name="action" value="advance"><input type="hidden" name="case_id" value="'.$selected.'"><input type="hidden" name="stage" value="'.$nextStage.'"><input class="input" name="note" placeholder="推进备注"><div class="filter-actions">'.CuiButton::render(['label'=>'推进到'.($stages[$nextStage]??$nextStage),'variant'=>'primary','type'=>'submit']).'</div></form>';}
 echo '<div class="section-head"><h3>阶段事件</h3></div>';$rows=[];foreach($events as $e){$rows[]=[CuiHtml::e((string)$e['created_at']),CuiBadge::render($stages[$e['stage']]??$e['stage'],'warn'),CuiHtml::e((string)($e['event_type']??'')),CuiHtml::e((string)($e['note']??''))];}echo $rows===[]?'<p class="hint">暂无事件。</p>':CuiTable::render(['时间','阶段','事件','备注'],$rows);
 echo '<div class="section-head"><h3>自动通知</h3><span>供应商 / 采购 / 平台</span></div>';$rows=[];foreach($notifications as $n){$rows[]=[CuiHtml::e((string)$n['recipient_type']),CuiHtml::e((string)$n['title']),CuiHtml::e((string)$n['body']),CuiBadge::render((string)$n['status'],'warn'),CuiHtml::e((string)$n['created_at'])];}echo $rows===[]?'<p class="hint">暂无通知。</p>':CuiTable::render(['接收方','标题','内容','状态','时间'],$rows);
 echo '</section>';
}
